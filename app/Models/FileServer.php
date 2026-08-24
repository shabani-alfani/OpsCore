<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class FileServer extends Model
{
    use SoftDeletes;

    public const ENVIRONMENTS = ['PRODUCTION', 'STAGING', 'UAT', 'TESTING', 'DEVELOPMENT'];

    public const CONNECTION_MODES = ['DIRECT_SSH', 'SSH_TUNNEL'];

    public const STATUSES = ['UNKNOWN', 'ONLINE', 'OFFLINE', 'HOST_KEY_CHANGED', 'DISABLED'];

    protected $fillable = ['created_by', 'monitored_server_id', 'ssh_gateway_id', 'managed_tunnel_id', 'target_credential_id', 'name', 'description', 'notification_email', 'notification_phone', 'environment', 'operating_system', 'connection_mode', 'host', 'ssh_port', 'ssh_username', 'trusted_host_key', 'host_key_type', 'host_key_fingerprint', 'host_key_verified_at', 'host_key_verified_by', 'status', 'sftp_available', 'access_mode', 'last_checked_at', 'last_error_message'];

    protected $hidden = ['trusted_host_key'];

    protected function casts(): array
    {
        return ['ssh_port' => 'integer', 'sftp_available' => 'boolean', 'host_key_verified_at' => 'datetime', 'last_checked_at' => 'datetime'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function monitoredServer(): BelongsTo
    {
        return $this->belongsTo(MonitoredServer::class);
    }

    public function gateway(): BelongsTo
    {
        return $this->belongsTo(SshGateway::class, 'ssh_gateway_id');
    }

    public function managedTunnel(): BelongsTo
    {
        return $this->belongsTo(ManagedTunnel::class);
    }

    public function targetCredential(): BelongsTo
    {
        return $this->belongsTo(DeploymentCredential::class, 'target_credential_id');
    }

    public function roots(): HasMany
    {
        return $this->hasMany(FileServerRoot::class);
    }

    public function sourceTransfers(): HasMany
    {
        return $this->hasMany(FileTransfer::class, 'source_server_id');
    }

    public function destinationTransfers(): HasMany
    {
        return $this->hasMany(FileTransfer::class, 'destination_server_id');
    }

    public function isProduction(): bool
    {
        return $this->environment === 'PRODUCTION';
    }

    public function isHostKeyVerified(): bool
    {
        return (bool) ($this->trusted_host_key && $this->host_key_fingerprint && $this->host_key_verified_at);
    }
}
