<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class SslMonitor extends Model
{
    use HasFactory, SoftDeletes;

    public const STATUSES = ['VALID', 'EXPIRING', 'EXPIRED', 'ERROR', 'UNKNOWN'];

    public const MONITORING_STATUSES = ['ACTIVE', 'PAUSED', 'DISABLED'];

    protected $fillable = ['created_by', 'name', 'domain', 'port', 'check_interval_minutes', 'timeout_seconds', 'expiry_warning_days', 'email', 'phone', 'monitoring_status', 'current_status', 'issuer', 'valid_from_at', 'valid_to_at', 'days_remaining', 'last_checked_at', 'last_error', 'is_active'];

    protected function casts(): array
    {
        return ['port' => 'integer', 'check_interval_minutes' => 'integer', 'timeout_seconds' => 'integer', 'expiry_warning_days' => 'integer', 'days_remaining' => 'integer', 'valid_from_at' => 'datetime', 'valid_to_at' => 'datetime', 'last_checked_at' => 'datetime', 'is_active' => 'boolean'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function checkResults(): HasMany
    {
        return $this->hasMany(SslMonitorCheckResult::class)->latest('checked_at');
    }

    public function notificationLogs(): HasMany
    {
        return $this->hasMany(SslMonitorNotificationLog::class)->latest();
    }
}
