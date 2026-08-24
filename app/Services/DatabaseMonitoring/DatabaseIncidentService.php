<?php

namespace App\Services\DatabaseMonitoring;

use App\Models\DatabaseIncident;
use App\Models\MonitoredDatabaseServer;

class DatabaseIncidentService
{
    public function reconcile(MonitoredDatabaseServer $server, array $metrics, array $health): void
    {
        $connectionType = $server->connection_mode === 'SSH_TUNNEL' && ! empty($metrics['failure_code']) ? (string) $metrics['failure_code'] : 'DB_CONNECTION_FAILED';
        $connectionDetails = [
            'DB_CONNECTION_FAILED' => ['CRITICAL', 'Database connectivity failed', 'The database server did not accept the monitoring connection.'],
            'DATABASE_AUTHENTICATION_FAILED' => ['CRITICAL', 'Database authentication failed', 'The tunnel was available but the database credentials were rejected.'],
            'PRIVATE_DB_HOST_UNREACHABLE' => ['CRITICAL', 'Private database target unreachable', 'The SSH tunnel was available but the private database target did not accept the connection.'],
            'DATABASE_CONNECTION_FAILED' => ['CRITICAL', 'Database connection failed', 'The database connection could not be established.'],
        ][$connectionType] ?? ['CRITICAL', 'Database connectivity failed', 'The database server did not accept the monitoring connection.'];
        $checks = [
            $connectionType => [! ($metrics['connection_success'] ?? false), ...$connectionDetails],
            'HIGH_CONNECTION_UTILIZATION' => [(float) ($metrics['connection_utilization'] ?? 0) >= (float) $server->threshold('connections_critical', 95), 'CRITICAL', 'Connection capacity is nearly exhausted', sprintf('Connection utilization is %.1f%%.', (float) ($metrics['connection_utilization'] ?? 0))],
            'BLOCKING_DETECTED' => [(int) ($metrics['blocked_sessions'] ?? 0) >= (int) $server->threshold('blocked_warning', 1), 'HIGH', 'Blocking sessions detected', ((int) ($metrics['blocked_sessions'] ?? 0)).' blocked session(s) observed.'],
            'LONG_RUNNING_QUERY' => [(int) ($metrics['long_running_queries'] ?? 0) >= (int) $server->threshold('long_queries_warning', 1), 'WARNING', 'Long-running queries detected', ((int) ($metrics['long_running_queries'] ?? 0)).' long-running query/queries observed.'],
        ];
        foreach ($checks as $type => [$breached, $severity, $title, $summary]) {
            $this->reconcileType($server, $type, $breached, $severity, $title, $summary, $metrics);
        }
    }

    public function reconcileTransport(MonitoredDatabaseServer $server, array $metrics): void
    {
        if ($server->connection_mode !== 'SSH_TUNNEL') {
            return;
        }
        if (empty($metrics['transport_error'])) {
            DatabaseIncident::query()->where('database_server_id', $server->id)->where('incident_type', 'like', 'SSH_%')->whereIn('status', ['PENDING', 'OPEN'])->get()->each(function (DatabaseIncident $incident) use ($server, $metrics): void {
                $this->reconcileType($server, $incident->incident_type, false, $incident->severity, $incident->title, $incident->summary ?: 'SSH transport recovered.', $metrics);
            });

            return;
        }
        $type = (string) ($metrics['transport_error'] ?: 'SSH_TUNNEL_UNAVAILABLE');
        $details = [
            'SSH_HOST_KEY_UNVERIFIED' => ['CRITICAL', 'SSH host key is not trusted', 'The bastion host key must be inspected and trusted before monitoring can start.'],
            'SSH_HOST_KEY_MISMATCH' => ['CRITICAL', 'SSH host key changed', 'The bastion fingerprint changed. OpsCore refused to open the tunnel.'],
            'SSH_BASTION_UNREACHABLE' => ['CRITICAL', 'SSH bastion unreachable', 'OpsCore could not reach the configured SSH gateway. The private database was not tested.'],
            'SSH_AUTHENTICATION_FAILED' => ['CRITICAL', 'SSH authentication failed', 'The bastion rejected the configured SSH credential.'],
            'SSH_TUNNEL_FAILED' => ['HIGH', 'SSH tunnel failed', 'The managed SSH forwarding process could not be started or kept alive.'],
            'SSH_TUNNEL_TIMEOUT' => ['HIGH', 'SSH tunnel timed out', 'The local loopback forwarding port did not become available in time.'],
            'SSH_TUNNEL_UNAVAILABLE' => ['HIGH', 'SSH tunnel unavailable', 'The configured SSH tunnel is not currently available.'],
        ][$type] ?? ['HIGH', 'SSH tunnel unavailable', 'The configured SSH transport is unavailable.'];
        [$severity, $title, $summary] = $details;
        $this->reconcileType($server, $type, ! empty($metrics['transport_error']), $severity, $title, $summary, $metrics);
    }

    private function reconcileType(MonitoredDatabaseServer $server, string $type, bool $breached, string $severity, string $title, string $summary, array $metrics): void
    {
        $incident = DatabaseIncident::query()->where('database_server_id', $server->id)->where('incident_type', $type)->whereIn('status', ['PENDING', 'OPEN'])->latest('id')->first();
        $threshold = (int) $server->threshold('failure_samples', 2);
        $recovery = (int) $server->threshold('recovery_samples', 2);
        if ($breached) {
            if (! $incident) {
                $incident = DatabaseIncident::create(['database_server_id' => $server->id, 'incident_type' => $type, 'severity' => $severity, 'status' => 'PENDING', 'title' => $title, 'summary' => $summary, 'evidence' => $this->evidence($metrics)]);
            } else {
                $incident->update(['severity' => $severity, 'summary' => $summary, 'evidence' => $this->evidence($metrics), 'breach_count' => $incident->breach_count + 1, 'recovery_count' => 0]);
            }
            if ($incident->fresh()->status === 'PENDING' && $incident->fresh()->breach_count >= $threshold) {
                $incident->update(['status' => 'OPEN']);
                $this->notify($server, $incident->fresh(), 'OPEN');
            }

            return;
        }
        if (! $incident) {
            return;
        }
        $incident->increment('recovery_count');
        if ($incident->fresh()->recovery_count >= $recovery) {
            $incident->update(['status' => 'RESOLVED', 'resolved_at' => now()]);
            $this->notify($server, $incident->fresh(), 'RECOVERY');
        }
    }

    private function evidence(array $metrics): array
    {
        return collect($metrics)->except(['metrics', 'error_message'])->all();
    }

    private function notify(MonitoredDatabaseServer $server, DatabaseIncident $incident, string $type): void
    {
        $notifier = app(DatabaseMonitorNotificationService::class);
        if ($server->email) {
            $notifier->send($server, $incident, $type, 'EMAIL', $server->email);
        } if ($server->phone) {
            $notifier->send($server, $incident, $type, 'SMS', $server->phone);
        }
    }
}
