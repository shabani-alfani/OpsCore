<?php

namespace App\Services\DatabaseMonitoring;

use App\Models\MonitoredDatabaseServer;

interface DatabaseMonitorAdapter
{
    public function testConnection(MonitoredDatabaseServer $server): array;

    public function collectFastMetrics(MonitoredDatabaseServer $server): array;

    public function collectPerformanceMetrics(MonitoredDatabaseServer $server): array;

    public function collectMaintenanceMetrics(MonitoredDatabaseServer $server): array;

    public function collectSessions(MonitoredDatabaseServer $server): array;

    public function collectLocks(MonitoredDatabaseServer $server): array;

    public function discoverDatabases(MonitoredDatabaseServer $server): array;
}
