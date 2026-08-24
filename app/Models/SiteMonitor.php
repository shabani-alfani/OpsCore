<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class SiteMonitor extends Model
{
    use HasFactory, SoftDeletes;

    public const STATUSES = ['UP', 'DOWN', 'DEGRADED', 'UNKNOWN'];

    public const MONITORING_STATUSES = ['ACTIVE', 'PAUSED', 'DISABLED'];

    protected $fillable = ['created_by', 'name', 'target', 'normalized_url', 'host', 'port', 'scheme', 'check_interval_minutes', 'timeout_seconds', 'email', 'phone', 'monitoring_status', 'current_status', 'last_http_status', 'last_response_time_ms', 'last_checked_at', 'last_error', 'is_active'];

    protected function casts(): array
    {
        return ['port' => 'integer', 'check_interval_minutes' => 'integer', 'timeout_seconds' => 'integer', 'last_http_status' => 'integer', 'last_response_time_ms' => 'integer', 'last_checked_at' => 'datetime', 'is_active' => 'boolean'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function checkResults(): HasMany
    {
        return $this->hasMany(SiteMonitorCheckResult::class)->latest('checked_at');
    }

    public function notificationLogs(): HasMany
    {
        return $this->hasMany(SiteMonitorNotificationLog::class)->latest();
    }
}
