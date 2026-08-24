<?php

namespace App\Services\DatabaseMonitoring;

use App\Models\DatabaseMetricSnapshot;
use App\Models\DatabaseServerDatabase;
use App\Models\MonitoredDatabaseServer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

class DatabaseMonitorService
{
    public function __construct(private DatabaseHealthEvaluator $health, private DatabaseIncidentService $incidents, private SshTunnelManager $tunnels) {}

    public function adapter(MonitoredDatabaseServer $server): DatabaseMonitorAdapter
    {
        return $server->engine === 'MYSQL' ? app(MySqlMonitorAdapter::class) : app(PostgreSqlMonitorAdapter::class);
    }

    public function testConnection(MonitoredDatabaseServer $server): array
    {
        return $this->adapter($server)->testConnection($server);
    }

    public function collect(MonitoredDatabaseServer $server, string $tier = 'FAST', bool $force = false): ?DatabaseMetricSnapshot
    {
        if (! $force && (! $server->is_active || ! $server->monitoring_enabled)) {
            return null;
        }
        $lock = Cache::lock("database-monitor:{$server->id}:{$tier}", max(65, $server->query_timeout_seconds + 10));
        if (! $lock->get()) {
            return null;
        }
        try {
            $server->refresh();
            $adapter = $this->adapter($server);
            $collector = fn (): array => match ($tier) {
                'PERFORMANCE' => $adapter->collectPerformanceMetrics($server), 'MAINTENANCE' => $adapter->collectMaintenanceMetrics($server), default => $adapter->collectFastMetrics($server)
            };
            if ($server->connection_mode === 'SSH_TUNNEL') {
                $started = hrtime(true);
                try {
                    $metrics = $this->tunnels->withTemporaryTunnel($server, $collector);
                } catch (Throwable $exception) {
                    $code = $exception instanceof SshTunnelUnavailableException ? $exception->reason : 'SSH_TUNNEL_FAILED';
                    $metrics = ['connection_success' => false, 'connection_latency_ms' => max(1, (int) round((hrtime(true) - $started) / 1_000_000)), 'connectivity_status' => 'UNKNOWN', 'error_message' => mb_substr($exception->getMessage(), 0, 1000), 'transport_error' => $code, 'failure_code' => $code, 'metrics' => []];
                }
            } else {
                $metrics = $collector();
            }

            return $this->record($server, $tier, $metrics);
        } finally {
            optional($lock)->release();
        }
    }

    public function processDue(string $tier): int
    {
        $column = strtolower($tier).'_interval_seconds';
        $count = 0;
        MonitoredDatabaseServer::query()->where('is_active', true)->where('monitoring_enabled', true)->orderBy('id')->each(function (MonitoredDatabaseServer $server) use ($tier, $column, &$count): void {
            $last = $server->snapshots()->where('collector', $tier)->latest('captured_at')->first()?->captured_at;
            if ($last && $last->gt(now()->subSeconds($server->$column))) {
                return;
            } try {
                if ($this->collect($server, $tier)) {
                    $count++;
                }
            } catch (Throwable $exception) {
                report($exception);
            }
        });

        return $count;
    }

    public function discover(MonitoredDatabaseServer $server): int
    {
        $records = $this->withDatabaseConnection($server, fn (): array => $this->adapter($server)->discoverDatabases($server));
        foreach ($records as $record) {
            DatabaseServerDatabase::updateOrCreate(['database_server_id' => $server->id, 'name' => $record['name']], ['size_bytes' => (int) ($record['size_bytes'] ?? 0), 'is_system' => in_array(strtolower((string) ($record['is_system'] ?? '')), ['1', 'true', 't'], true), 'last_seen_at' => now()]);
        }

        return count($records);
    }

    public function sessions(MonitoredDatabaseServer $server): array
    {
        return $this->withDatabaseConnection($server, fn (): array => $this->adapter($server)->collectSessions($server));
    }

    public function locks(MonitoredDatabaseServer $server): array
    {
        return $this->withDatabaseConnection($server, fn (): array => $this->adapter($server)->collectLocks($server));
    }

    private function withDatabaseConnection(MonitoredDatabaseServer $server, callable $callback): mixed
    {
        $server->refresh();

        return $server->connection_mode === 'SSH_TUNNEL' ? $this->tunnels->withTemporaryTunnel($server, $callback) : $callback();
    }

    private function record(MonitoredDatabaseServer $server, string $tier, array $metrics): DatabaseMetricSnapshot
    {
        $previous = $server->snapshots()->where('collector', 'FAST')->latest('captured_at')->first();
        $elapsed = $previous ? max(1, now()->diffInSeconds($previous->captured_at)) : null;
        $engine = $metrics['metrics'] ?? [];
        $commitKey = $server->engine === 'MYSQL' ? 'commits_total' : 'xact_commit';
        $rollbackKey = $server->engine === 'MYSQL' ? 'rollbacks_total' : 'xact_rollback';
        $previousEngine = $previous?->metrics ?? [];
        $commitDelta = $elapsed ? max(0, (int) ($engine[$commitKey] ?? 0) - (int) ($previousEngine[$commitKey] ?? 0)) : 0;
        $rollbackDelta = $elapsed ? max(0, (int) ($engine[$rollbackKey] ?? 0) - (int) ($previousEngine[$rollbackKey] ?? 0)) : 0;
        $deadlockDelta = $elapsed ? max(0, (int) ($engine['deadlocks'] ?? 0) - (int) ($previousEngine['deadlocks'] ?? 0)) : 0;
        $metrics['transactions_per_second'] = $elapsed ? round(($commitDelta + $rollbackDelta) / $elapsed, 4) : null;
        $metrics['rollback_ratio'] = ($commitDelta + $rollbackDelta) ? round($rollbackDelta / ($commitDelta + $rollbackDelta) * 100, 4) : null;
        $metrics['deadlocks_delta'] = $deadlockDelta;
        $metrics['cache_efficiency'] = $engine['cache_efficiency'] ?? null;
        $health = ! empty($metrics['transport_error']) ? ['health_status' => 'UNKNOWN', 'stress_score' => 0, 'contributors' => ['transport' => $metrics['transport_error']]] : $this->health->evaluate($server, $metrics);
        $metrics['health_status'] = $health['health_status'];
        $metrics['stress_score'] = $health['stress_score'];
        $metrics['metrics']['stress_contributors'] = $health['contributors'];
        $snapshot = DB::transaction(function () use ($server, $tier, $metrics): DatabaseMetricSnapshot {
            $now = now();
            $snapshot = $server->snapshots()->create(['collector' => $tier, 'captured_at' => $now, ...collect($metrics)->only(['connection_success', 'connection_latency_ms', 'connections_current', 'connections_max', 'connection_utilization', 'active_sessions', 'idle_sessions', 'idle_in_transaction', 'blocked_sessions', 'long_running_queries', 'deadlocks_delta', 'transactions_per_second', 'rollback_ratio', 'cache_efficiency', 'database_size_bytes', 'query_latency_ms', 'dead_tuple_ratio', 'connectivity_status', 'health_status', 'stress_score', 'metrics', 'error_message'])->all()]);
            $server->update(['connectivity_status' => $metrics['connectivity_status'], 'health_status' => $metrics['health_status'], 'stress_score' => $metrics['stress_score'], 'server_version' => $metrics['server_version'] ?? $server->server_version, 'last_checked_at' => $now, 'last_success_at' => ($metrics['connection_success'] ?? false) ? $now : $server->last_success_at, 'last_failure_at' => ! ($metrics['connection_success'] ?? false) ? $now : $server->last_failure_at]);

            return $snapshot;
        });
        $fresh = $server->fresh();
        $this->incidents->reconcileTransport($fresh, $metrics);
        if (empty($metrics['transport_error'])) {
            $this->incidents->reconcile($fresh, $metrics, $health);
        }

        return $snapshot;
    }
}
