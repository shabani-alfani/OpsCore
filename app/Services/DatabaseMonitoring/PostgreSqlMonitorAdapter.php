<?php

namespace App\Services\DatabaseMonitoring;

use App\Models\MonitoredDatabaseServer;
use Throwable;

class PostgreSqlMonitorAdapter extends AbstractPdoDatabaseMonitorAdapter
{
    public function testConnection(MonitoredDatabaseServer $server): array
    {
        $started = hrtime(true);
        try {
            $pdo = $this->connect($server);
            $pdo->exec('SET statement_timeout TO '.((int) $server->query_timeout_seconds * 1000));
            $pdo->query('SELECT 1')->fetchColumn();

            return ['connection_success' => true, 'connection_latency_ms' => $this->elapsed($started), 'connectivity_status' => 'UP', 'server_version' => (string) $pdo->query('SHOW server_version')->fetchColumn(), 'error_message' => null];
        } catch (Throwable $exception) {
            return $this->failure($started, $exception);
        }
    }

    public function collectFastMetrics(MonitoredDatabaseServer $server): array
    {
        $connection = $this->testConnection($server);
        if (! $connection['connection_success']) {
            return $connection;
        }
        try {
            $pdo = $this->connect($server);
            $pdo->exec('SET statement_timeout TO '.((int) $server->query_timeout_seconds * 1000));
            $activity = $this->one($pdo, "SELECT count(*) AS connections_current, count(*) FILTER (WHERE state='active') AS active_sessions, count(*) FILTER (WHERE state='idle') AS idle_sessions, count(*) FILTER (WHERE state='idle in transaction') AS idle_in_transaction FROM pg_stat_activity");
            $maximum = (int) $pdo->query('SHOW max_connections')->fetchColumn();
            $stats = $this->one($pdo, 'SELECT xact_commit, xact_rollback, deadlocks, blks_hit, blks_read FROM pg_stat_database WHERE datname = current_database()');
            $long = (int) ($this->one($pdo, "SELECT count(*) AS value FROM pg_stat_activity WHERE state='active' AND query_start IS NOT NULL AND now()-query_start > interval '30 seconds'")['value'] ?? 0);
            $blocked = (int) ($this->one($pdo, 'SELECT count(DISTINCT blocked.pid) AS value FROM pg_locks blocked JOIN pg_locks blocking ON blocked.locktype=blocking.locktype AND blocked.database IS NOT DISTINCT FROM blocking.database AND blocked.relation IS NOT DISTINCT FROM blocking.relation AND blocked.pid<>blocking.pid WHERE NOT blocked.granted AND blocking.granted')['value'] ?? 0);
            $size = (int) ($pdo->query('SELECT pg_database_size(current_database())')->fetchColumn() ?: 0);
            $current = (int) ($activity['connections_current'] ?? 0);
            $reads = (float) ($stats['blks_read'] ?? 0);
            $hits = (float) ($stats['blks_hit'] ?? 0);

            return [...$connection, 'connections_current' => $current, 'connections_max' => $maximum, 'connection_utilization' => $maximum ? round($current / $maximum * 100, 2) : null, 'active_sessions' => (int) ($activity['active_sessions'] ?? 0), 'idle_sessions' => (int) ($activity['idle_sessions'] ?? 0), 'idle_in_transaction' => (int) ($activity['idle_in_transaction'] ?? 0), 'blocked_sessions' => $blocked, 'long_running_queries' => $long, 'database_size_bytes' => $size, 'metrics' => ['xact_commit' => (int) ($stats['xact_commit'] ?? 0), 'xact_rollback' => (int) ($stats['xact_rollback'] ?? 0), 'deadlocks' => (int) ($stats['deadlocks'] ?? 0), 'blks_hit' => $hits, 'blks_read' => $reads, 'cache_efficiency' => ($hits + $reads) > 0 ? round($hits / ($hits + $reads) * 100, 4) : null]];
        } catch (Throwable $exception) {
            return $this->failure(hrtime(true), $exception);
        }
    }

    public function collectPerformanceMetrics(MonitoredDatabaseServer $server): array
    {
        $fast = $this->collectFastMetrics($server);
        if (! ($fast['connection_success'] ?? false)) {
            return $fast;
        }
        $pdo = $this->connect($server);
        $statementAvailable = (bool) $this->safe(fn () => $pdo->query("SELECT EXISTS (SELECT 1 FROM pg_extension WHERE extname='pg_stat_statements')")->fetchColumn(), false);
        $fast['metrics']['pg_stat_statements_available'] = $statementAvailable;
        if ($statementAvailable) {
            $fast['metrics']['top_queries'] = $this->safe(fn () => $this->rows($pdo, 'SELECT queryid, calls, total_exec_time, mean_exec_time, max_exec_time, rows, left(query, 500) AS query FROM pg_stat_statements ORDER BY total_exec_time DESC LIMIT 20'), []);
        }

        return $fast;
    }

    public function collectMaintenanceMetrics(MonitoredDatabaseServer $server): array
    {
        $fast = $this->collectFastMetrics($server);
        if (! ($fast['connection_success'] ?? false)) {
            return $fast;
        }
        $pdo = $this->connect($server);
        $tables = $this->safe(fn () => $this->rows($pdo, 'SELECT schemaname, relname, n_live_tup, n_dead_tup, last_vacuum, last_autovacuum, last_analyze, last_autoanalyze FROM pg_stat_user_tables ORDER BY n_dead_tup DESC LIMIT 50'), []);
        $totalDead = array_sum(array_map(fn ($row) => (int) $row['n_dead_tup'], $tables));
        $totalLive = array_sum(array_map(fn ($row) => (int) $row['n_live_tup'], $tables));
        $fast['dead_tuple_ratio'] = ($totalLive + $totalDead) ? round($totalDead / ($totalLive + $totalDead) * 100, 4) : 0;
        $fast['metrics']['tables'] = $tables;
        $fast['metrics']['oldest_xid_age'] = $this->safe(fn () => (int) $pdo->query("SELECT max(age(relfrozenxid)) FROM pg_class WHERE relkind IN ('r','m')")->fetchColumn(), null);

        return $fast;
    }

    public function collectSessions(MonitoredDatabaseServer $server): array
    {
        $pdo = $this->connect($server);

        return $this->rows($pdo, 'SELECT pid, datname, usename, application_name, client_addr::text AS client_address, state, wait_event_type, wait_event, xact_start, query_start, state_change, left(query, 1000) AS query FROM pg_stat_activity WHERE pid <> pg_backend_pid() ORDER BY query_start NULLS LAST LIMIT 200');
    }

    public function collectLocks(MonitoredDatabaseServer $server): array
    {
        $pdo = $this->connect($server);

        return $this->rows($pdo, 'SELECT blocked.pid AS blocked_pid, blocking.pid AS blocking_pid, blocked_activity.application_name AS blocked_application, blocking_activity.application_name AS blocking_application, blocked_activity.client_addr::text AS blocked_client, blocking_activity.client_addr::text AS blocking_client, left(blocked_activity.query,1000) AS blocked_query, left(blocking_activity.query,1000) AS blocking_query, blocked.locktype, extract(epoch FROM now()-blocked_activity.query_start)::int AS wait_seconds FROM pg_locks blocked JOIN pg_stat_activity blocked_activity ON blocked_activity.pid=blocked.pid JOIN pg_locks blocking ON blocked.locktype=blocking.locktype AND blocked.database IS NOT DISTINCT FROM blocking.database AND blocked.relation IS NOT DISTINCT FROM blocking.relation AND blocked.pid<>blocking.pid JOIN pg_stat_activity blocking_activity ON blocking_activity.pid=blocking.pid WHERE NOT blocked.granted AND blocking.granted ORDER BY wait_seconds DESC LIMIT 100');
    }

    public function discoverDatabases(MonitoredDatabaseServer $server): array
    {
        $pdo = $this->connect($server);

        return $this->rows($pdo, "SELECT datname AS name, pg_database_size(datname)::bigint AS size_bytes, datname IN ('template0','template1','postgres') AS is_system FROM pg_database WHERE datallowconn ORDER BY datname");
    }
}
