<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DatabaseServerTunnel extends Model
{
    public const STATES = ['STOPPED', 'STARTING', 'UP', 'DEGRADED', 'DOWN', 'RECONNECTING', 'DISABLED'];

    public const DESIRED_STATES = ['ENABLED', 'DISABLED'];

    protected $fillable = ['database_server_id', 'ssh_gateway_id', 'remote_db_host', 'remote_db_port', 'local_bind_host', 'local_port', 'server_alive_interval', 'server_alive_count_max', 'connect_timeout_seconds', 'desired_state', 'current_state', 'process_identifier', 'started_at', 'last_healthy_at', 'last_checked_at', 'next_retry_at', 'last_failure_at', 'last_error_code', 'last_error_message', 'restart_count'];

    protected function casts(): array
    {
        return ['remote_db_port' => 'integer', 'local_port' => 'integer', 'server_alive_interval' => 'integer', 'server_alive_count_max' => 'integer', 'connect_timeout_seconds' => 'integer', 'process_identifier' => 'integer', 'restart_count' => 'integer', 'started_at' => 'datetime', 'last_healthy_at' => 'datetime', 'last_checked_at' => 'datetime', 'next_retry_at' => 'datetime', 'last_failure_at' => 'datetime'];
    }

    public function databaseServer(): BelongsTo
    {
        return $this->belongsTo(MonitoredDatabaseServer::class, 'database_server_id');
    }

    public function gateway(): BelongsTo
    {
        return $this->belongsTo(SshGateway::class, 'ssh_gateway_id');
    }
}
