<?php

namespace App\Services\DatabaseMonitoring;

use App\Models\MonitoredDatabaseServer;
use Throwable;

class MySqlMonitorAdapter extends AbstractPdoDatabaseMonitorAdapter
{
    public function testConnection(MonitoredDatabaseServer $server): array
    {
        $started = hrtime(true);
        try {
            $pdo = $this->connect($server);
            $pdo->exec('SET SESSION MAX_EXECUTION_TIME='.(int) $server->query_timeout_seconds * 1000);
            $pdo->query('SELECT 1')->fetchColumn();

            return ['connection_success' => true, 'connection_latency_ms' => $this->elapsed($started), 'connectivity_status' => 'UP', 'server_version' => (string) $pdo->query('SELECT VERSION()')->fetchColumn(), 'error_message' => null];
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
            $rows = $this->rows($pdo, "SHOW GLOBAL STATUS WHERE Variable_name IN ('Threads_connected','Threads_running','Threads_cached','Connections','Com_commit','Com_rollback','Innodb_deadlocks','Innodb_buffer_pool_read_requests','Innodb_buffer_pool_reads')");
            $status = [];
            foreach ($rows as $row) {
                $status[strtolower($row['Variable_name'])] = (float) $row['Value'];
            }
            $max = (int) ($this->one($pdo, "SHOW GLOBAL VARIABLES LIKE 'max_connections'")['Value'] ?? 0);
            $processes = $this->rows($pdo, 'SHOW FULL PROCESSLIST');
            $active = count(array_filter($processes, fn ($row) => strtoupper((string) ($row['Command'] ?? '')) !== 'SLEEP'));
            $long = count(array_filter($processes, fn ($row) => (int) ($row['Time'] ?? 0) > 30 && strtoupper((string) ($row['Command'] ?? '')) !== 'SLEEP'));
            $current = (int) ($status['threads_connected'] ?? 0);
            $requests = (float) ($status['innodb_buffer_pool_read_requests'] ?? 0);
            $reads = (float) ($status['innodb_buffer_pool_reads'] ?? 0);
            $size = (int) ($this->one($pdo, 'SELECT COALESCE(SUM(data_length+index_length),0) AS size_bytes FROM information_schema.tables WHERE table_schema NOT IN (\'mysql\',\'information_schema\',\'performance_schema\',\'sys\')')['size_bytes'] ?? 0);

            return [...$connection, 'connections_current' => $current, 'connections_max' => $max, 'connection_utilization' => $max ? round($current / $max * 100, 2) : null, 'active_sessions' => $active, 'idle_sessions' => max(0, count($processes) - $active), 'idle_in_transaction' => null, 'blocked_sessions' => null, 'long_running_queries' => $long, 'database_size_bytes' => $size, 'metrics' => ['connections_total' => (int) ($status['connections'] ?? 0), 'commits_total' => (int) ($status['com_commit'] ?? 0), 'rollbacks_total' => (int) ($status['com_rollback'] ?? 0), 'deadlocks' => (int) ($status['innodb_deadlocks'] ?? 0), 'buffer_pool_read_requests' => $requests, 'buffer_pool_reads' => $reads, 'cache_efficiency' => $requests ? round((1 - ($reads / $requests)) * 100, 4) : null]];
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
        $available = (bool) $this->safe(fn () => $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='performance_schema' AND table_name='events_statements_summary_by_digest'")->fetchColumn(), false);
        $fast['metrics']['performance_schema_available'] = $available;
        if ($available) {
            $fast['metrics']['top_queries'] = $this->safe(fn () => $this->rows($pdo, 'SELECT DIGEST AS queryid, COUNT_STAR AS calls, SUM_TIMER_WAIT/1000000000000 AS total_exec_time, AVG_TIMER_WAIT/1000000000000 AS mean_exec_time, MAX_TIMER_WAIT/1000000000000 AS max_exec_time, SUM_ROWS_SENT AS rows, LEFT(DIGEST_TEXT,500) AS query FROM performance_schema.events_statements_summary_by_digest ORDER BY SUM_TIMER_WAIT DESC LIMIT 20'), []);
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
        $fast['metrics']['tables'] = $this->safe(fn () => $this->rows($pdo, "SELECT table_schema AS schemaname, table_name AS relname, table_rows AS n_live_tup, data_length, index_length, data_free FROM information_schema.tables WHERE table_schema NOT IN ('mysql','information_schema','performance_schema','sys') ORDER BY (data_length+index_length) DESC LIMIT 50"), []);

        return $fast;
    }

    public function collectSessions(MonitoredDatabaseServer $server): array
    {
        $pdo = $this->connect($server);

        return array_map(fn ($row) => ['pid' => $row['Id'], 'datname' => $row['db'], 'usename' => $row['User'], 'application_name' => null, 'client_address' => $row['Host'], 'state' => $row['Command'], 'wait_event_type' => null, 'wait_event' => $row['State'], 'query_start' => null, 'query' => mb_substr((string) $row['Info'], 0, 1000), 'duration_seconds' => $row['Time']], $this->rows($pdo, 'SHOW FULL PROCESSLIST'));
    }

    public function collectLocks(MonitoredDatabaseServer $server): array
    {
        $pdo = $this->connect($server);

        return $this->safe(fn () => $this->rows($pdo, 'SELECT r.trx_mysql_thread_id AS blocked_pid, b.trx_mysql_thread_id AS blocking_pid, r.trx_query AS blocked_query, b.trx_query AS blocking_query, TIMESTAMPDIFF(SECOND,r.trx_wait_started,NOW()) AS wait_seconds FROM information_schema.innodb_lock_waits w JOIN information_schema.innodb_trx r ON r.trx_id=w.requesting_trx_id JOIN information_schema.innodb_trx b ON b.trx_id=w.blocking_trx_id ORDER BY wait_seconds DESC LIMIT 100'), []);
    }

    public function discoverDatabases(MonitoredDatabaseServer $server): array
    {
        $pdo = $this->connect($server);

        return $this->rows($pdo, "SELECT schema_name AS name, COALESCE((SELECT SUM(data_length+index_length) FROM information_schema.tables t WHERE t.table_schema=s.schema_name),0) AS size_bytes, schema_name IN ('mysql','information_schema','performance_schema','sys') AS is_system FROM information_schema.schemata s ORDER BY schema_name");
    }
}
