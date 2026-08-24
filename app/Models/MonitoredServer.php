<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class MonitoredServer extends Model
{
    use HasFactory, SoftDeletes;

    public const CHECK_METHODS = ['PING', 'TCP', 'HTTP', 'HTTPS'];

    public const STATUSES = ['UP', 'DOWN', 'DEGRADED', 'UNKNOWN', 'MAINTENANCE'];

    public const MONITORING_STATUSES = ['ACTIVE', 'PAUSED', 'DISABLED'];

    protected $fillable = [
        'created_by', 'name', 'domain', 'ip_address', 'site', 'phone', 'email', 'description',
        'check_method', 'expected_port', 'check_interval_minutes', 'timeout_seconds',
        'failure_threshold', 'recovery_threshold', 'notifications_enabled',
        'recovery_notification_enabled', 'maintenance_mode', 'maintenance_start_at',
        'maintenance_end_at', 'monitoring_status', 'is_active',
        'current_status', 'last_checked_at', 'last_up_at', 'last_down_at',
        'last_response_time_ms', 'consecutive_failures', 'consecutive_successes',
    ];

    protected function casts(): array
    {
        return [
            'expected_port' => 'integer', 'check_interval_minutes' => 'integer',
            'timeout_seconds' => 'integer', 'failure_threshold' => 'integer',
            'recovery_threshold' => 'integer', 'last_response_time_ms' => 'integer',
            'consecutive_failures' => 'integer', 'consecutive_successes' => 'integer',
            'notifications_enabled' => 'boolean', 'recovery_notification_enabled' => 'boolean',
            'maintenance_mode' => 'boolean', 'is_active' => 'boolean',
            'maintenance_start_at' => 'datetime', 'maintenance_end_at' => 'datetime',
            'last_checked_at' => 'datetime', 'last_up_at' => 'datetime', 'last_down_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function checkResults(): HasMany
    {
        return $this->hasMany(ServerCheckResult::class, 'server_id');
    }

    public function incidents(): HasMany
    {
        return $this->hasMany(ServerIncident::class, 'server_id');
    }

    public function notificationLogs(): HasMany
    {
        return $this->hasMany(ServerNotificationLog::class, 'server_id');
    }

    public function target(): string
    {
        return $this->domain ?: (string) $this->ip_address;
    }
}
