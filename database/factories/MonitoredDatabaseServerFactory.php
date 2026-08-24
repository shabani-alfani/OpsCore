<?php

namespace Database\Factories;

use App\Models\MonitoredDatabaseServer;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Crypt;

/** @extends Factory<MonitoredDatabaseServer> */
class MonitoredDatabaseServerFactory extends Factory
{
    protected $model = MonitoredDatabaseServer::class;

    public function definition(): array
    {
        return ['created_by' => User::factory(), 'name' => 'PostgreSQL Production', 'engine' => 'POSTGRESQL', 'host' => 'db.example.test', 'port' => 5432, 'username' => 'opscore_monitor', 'encrypted_password' => Crypt::encryptString('secret'), 'default_database' => 'postgres', 'ssl_mode' => 'prefer', 'environment' => 'PRODUCTION', 'monitoring_enabled' => true, 'fast_interval_seconds' => 60, 'performance_interval_seconds' => 300, 'maintenance_interval_seconds' => 1800, 'connection_timeout_seconds' => 10, 'query_timeout_seconds' => 15, 'thresholds' => [], 'connectivity_status' => 'UNKNOWN', 'health_status' => 'UNKNOWN', 'stress_score' => 0, 'is_active' => true];
    }
}
