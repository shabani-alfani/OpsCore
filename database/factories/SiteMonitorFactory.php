<?php

namespace Database\Factories;

use App\Models\SiteMonitor;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SiteMonitor> */
class SiteMonitorFactory extends Factory
{
    protected $model = SiteMonitor::class;

    public function definition(): array
    {
        return [
            'created_by' => User::factory(),
            'name' => fake()->company().' website',
            'target' => 'https://example.test/health',
            'normalized_url' => 'https://example.test/health',
            'host' => 'example.test',
            'port' => 443,
            'scheme' => 'https',
            'check_interval_minutes' => 5,
            'timeout_seconds' => 15,
            'monitoring_status' => 'ACTIVE',
            'current_status' => 'UNKNOWN',
            'is_active' => true,
        ];
    }
}
