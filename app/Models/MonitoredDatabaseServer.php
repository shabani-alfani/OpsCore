<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Crypt;

class MonitoredDatabaseServer extends Model
{
    use HasFactory, SoftDeletes;

    public const ENGINES = ['POSTGRESQL', 'MYSQL'];

    public const CONNECTION_MODES = ['DIRECT', 'SSH_TUNNEL'];

    public const CONNECTIVITY = ['UNKNOWN', 'UP', 'DOWN'];

    public const HEALTH = ['UNKNOWN', 'HEALTHY', 'WARNING', 'HIGH', 'CRITICAL', 'MAINTENANCE'];

    protected $fillable = ['created_by', 'linked_server_id', 'managed_tunnel_id', 'name', 'engine', 'connection_mode', 'host', 'port', 'username', 'encrypted_password', 'default_database', 'ssl_mode', 'environment', 'description', 'email', 'phone', 'monitoring_enabled', 'fast_interval_seconds', 'performance_interval_seconds', 'maintenance_interval_seconds', 'connection_timeout_seconds', 'query_timeout_seconds', 'thresholds', 'connectivity_status', 'health_status', 'stress_score', 'server_version', 'last_checked_at', 'last_success_at', 'last_failure_at', 'is_active'];

    protected $hidden = ['encrypted_password'];

    protected function casts(): array
    {
        return ['port' => 'integer', 'monitoring_enabled' => 'boolean', 'is_active' => 'boolean', 'fast_interval_seconds' => 'integer', 'performance_interval_seconds' => 'integer', 'maintenance_interval_seconds' => 'integer', 'connection_timeout_seconds' => 'integer', 'query_timeout_seconds' => 'integer', 'stress_score' => 'integer', 'thresholds' => 'array', 'last_checked_at' => 'datetime', 'last_success_at' => 'datetime', 'last_failure_at' => 'datetime'];
    }

    public function setMonitoringPassword(string $password): void
    {
        $this->encrypted_password = Crypt::encryptString($password);
    }

    public function monitoringPassword(): string
    {
        return Crypt::decryptString($this->encrypted_password);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function linkedServer(): BelongsTo
    {
        return $this->belongsTo(MonitoredServer::class, 'linked_server_id');
    }

    public function managedTunnel(): BelongsTo
    {
        return $this->belongsTo(ManagedTunnel::class);
    }

    public function databases(): HasMany
    {
        return $this->hasMany(DatabaseServerDatabase::class, 'database_server_id');
    }

    public function snapshots(): HasMany
    {
        return $this->hasMany(DatabaseMetricSnapshot::class, 'database_server_id')->latest('captured_at');
    }

    public function incidents(): HasMany
    {
        return $this->hasMany(DatabaseIncident::class, 'database_server_id')->latest('started_at');
    }

    public function alerts(): HasMany
    {
        return $this->hasMany(DatabaseAlertEvent::class, 'database_server_id')->latest();
    }

    public function tunnel(): HasOne
    {
        return $this->hasOne(DatabaseServerTunnel::class, 'database_server_id');
    }

    public function threshold(string $key, mixed $default): mixed
    {
        return data_get($this->thresholds ?? [], $key, $default);
    }
}
