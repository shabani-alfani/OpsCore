<?php

namespace App\Services\DatabaseMonitoring;

use App\Models\MonitoredDatabaseServer;

class DatabaseHealthEvaluator
{
    public function evaluate(MonitoredDatabaseServer $server, array $metrics): array
    {
        if (! ($metrics['connection_success'] ?? false)) {
            return ['health_status' => 'CRITICAL', 'stress_score' => 100, 'contributors' => [['domain' => 'Connectivity', 'score' => 100, 'reason' => 'Database server is unreachable.']]];
        }
        $contributors = [];
        $add = function (string $domain, int $score, string $reason) use (&$contributors): void {
            if ($score > 0) {
                $contributors[] = compact('domain', 'score', 'reason');
            }
        };
        $utilization = (float) ($metrics['connection_utilization'] ?? 0);
        $connectionScore = $utilization >= (float) $server->threshold('connections_critical', 95) ? 35 : ($utilization >= (float) $server->threshold('connections_high', 85) ? 20 : ($utilization >= (float) $server->threshold('connections_warning', 70) ? 10 : 0));
        $add('Connection pressure', $connectionScore, sprintf('Connections are %.1f%% of configured capacity.', $utilization));
        $blocked = (int) ($metrics['blocked_sessions'] ?? 0);
        $add('Lock contention', $blocked >= (int) $server->threshold('blocked_critical', 10) ? 45 : ($blocked >= (int) $server->threshold('blocked_warning', 1) ? 15 : 0), "{$blocked} blocked session(s) observed.");
        $long = (int) ($metrics['long_running_queries'] ?? 0);
        $add('Query pressure', $long >= (int) $server->threshold('long_queries_critical', 10) ? 25 : ($long >= (int) $server->threshold('long_queries_warning', 1) ? 10 : 0), "{$long} long-running query/queries observed.");
        $idle = (int) ($metrics['idle_in_transaction'] ?? 0);
        $add('Transaction health', $idle >= (int) $server->threshold('idle_transaction_warning', 3) ? 10 : 0, "{$idle} idle-in-transaction session(s) observed.");
        $deadRatio = (float) ($metrics['dead_tuple_ratio'] ?? 0);
        $add('Maintenance', $deadRatio >= (float) $server->threshold('dead_tuple_critical', 30) ? 15 : ($deadRatio >= (float) $server->threshold('dead_tuple_warning', 15) ? 7 : 0), sprintf('Dead tuple ratio is %.1f%%.', $deadRatio));
        $score = min(100, array_sum(array_column($contributors, 'score')));
        $health = $score >= 85 ? 'CRITICAL' : ($score >= 70 ? 'HIGH' : ($score >= 30 ? 'WARNING' : 'HEALTHY'));

        return compact('health', 'score', 'contributors') + ['health_status' => $health, 'stress_score' => $score];
    }
}
