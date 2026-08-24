<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Crypt;

class ManagedTunnel extends Model
{
    use SoftDeletes;

    public const TYPES = ['DATABASE', 'SERVER'];

    public const SERVICES = ['MYSQL', 'POSTGRESQL', 'SSH', 'RDP', 'HTTP', 'HTTPS', 'CUSTOM_TCP'];

    public const STATES = ['OFF', 'STARTING', 'ON', 'DEGRADED', 'RECONNECTING', 'ERROR', 'EXPIRED', 'DISABLED'];

    protected $fillable = ['created_by', 'ssh_gateway_id', 'name', 'description', 'environment', 'tunnel_type', 'service_type', 'database_engine', 'target_host', 'target_port', 'database_username', 'encrypted_database_credential', 'access_mode', 'desired_enabled', 'runtime_state', 'runtime_bind_address', 'runtime_port', 'server_alive_interval', 'server_alive_count_max', 'connect_timeout_seconds', 'process_identifier', 'last_started_at', 'last_stopped_at', 'last_healthy_at', 'last_checked_at', 'next_retry_at', 'last_failure_at', 'last_error_code', 'last_error_message', 'restart_count'];

    protected $hidden = ['encrypted_database_credential'];

    protected function casts(): array
    {
        return ['desired_enabled' => 'boolean', 'target_port' => 'integer', 'runtime_port' => 'integer', 'server_alive_interval' => 'integer', 'server_alive_count_max' => 'integer', 'connect_timeout_seconds' => 'integer', 'process_identifier' => 'integer', 'restart_count' => 'integer', 'last_started_at' => 'datetime', 'last_stopped_at' => 'datetime', 'last_healthy_at' => 'datetime', 'last_checked_at' => 'datetime', 'next_retry_at' => 'datetime', 'last_failure_at' => 'datetime'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function gateway(): BelongsTo
    {
        return $this->belongsTo(SshGateway::class, 'ssh_gateway_id');
    }

    public function monitors(): HasMany
    {
        return $this->hasMany(MonitoredDatabaseServer::class);
    }

    public function auditEvents(): HasMany
    {
        return $this->hasMany(TunnelAuditEvent::class);
    }

    public function setDatabaseCredential(?string $value): void
    {
        if ($value !== null && $value !== '') {
            $this->encrypted_database_credential = Crypt::encryptString($value);
        }
    }

    public function databaseCredential(): string
    {
        return $this->encrypted_database_credential ? Crypt::decryptString($this->encrypted_database_credential) : '';
    }
}
