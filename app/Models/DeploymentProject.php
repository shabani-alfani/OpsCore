<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class DeploymentProject extends Model
{
    use SoftDeletes;

    public const ENVIRONMENTS = ['DEVELOPMENT', 'TESTING', 'UAT', 'STAGING', 'PRODUCTION'];

    public const TECHNOLOGIES = ['LARAVEL', 'NEXTJS', 'ANGULAR', 'NODEJS', 'GENERIC_PHP', 'STATIC_FRONTEND', 'OTHER'];

    public const TARGET_MODES = ['LOCAL', 'SSH_DIRECT', 'MANAGED_TUNNEL'];

    public const STRATEGIES = ['IN_PLACE', 'ATOMIC'];

    public const SOURCE_TYPES = ['BRANCH', 'TAG', 'COMMIT'];

    protected $fillable = ['created_by', 'monitored_server_id', 'database_server_id', 'ssh_gateway_id', 'managed_tunnel_id', 'git_credential_id', 'target_credential_id', 'name', 'description', 'environment', 'technology', 'status', 'target_mode', 'project_path', 'repository_url', 'repository_provider', 'repository_visibility', 'source_type', 'source_reference', 'deployment_strategy', 'process_manager', 'process_name', 'queue_system', 'health_check_type', 'health_url', 'expected_http_status', 'expected_response_text', 'observation_seconds', 'notification_email', 'notification_phone', 'email_notifications_enabled', 'sms_notifications_enabled', 'maintenance_mode_enabled', 'migration_enabled', 'backup_before_migration', 'auto_rollback', 'requires_approval', 'keep_releases', 'profile_options', 'current_commit', 'latest_remote_commit', 'last_update_check_at', 'last_success_at'];

    protected function casts(): array
    {
        return ['profile_options' => 'array', 'expected_http_status' => 'integer', 'observation_seconds' => 'integer', 'keep_releases' => 'integer', 'email_notifications_enabled' => 'boolean', 'sms_notifications_enabled' => 'boolean', 'maintenance_mode_enabled' => 'boolean', 'migration_enabled' => 'boolean', 'backup_before_migration' => 'boolean', 'auto_rollback' => 'boolean', 'requires_approval' => 'boolean', 'last_update_check_at' => 'datetime', 'last_success_at' => 'datetime'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function monitoredServer(): BelongsTo
    {
        return $this->belongsTo(MonitoredServer::class);
    }

    public function databaseServer(): BelongsTo
    {
        return $this->belongsTo(MonitoredDatabaseServer::class);
    }

    public function sshGateway(): BelongsTo
    {
        return $this->belongsTo(SshGateway::class);
    }

    public function managedTunnel(): BelongsTo
    {
        return $this->belongsTo(ManagedTunnel::class);
    }

    public function gitCredential(): BelongsTo
    {
        return $this->belongsTo(DeploymentCredential::class, 'git_credential_id');
    }

    public function targetCredential(): BelongsTo
    {
        return $this->belongsTo(DeploymentCredential::class, 'target_credential_id');
    }

    public function deployments(): HasMany
    {
        return $this->hasMany(Deployment::class);
    }

    public function auditEvents(): HasMany
    {
        return $this->hasMany(DeploymentAuditEvent::class);
    }

    public function isProduction(): bool
    {
        return $this->environment === 'PRODUCTION';
    }
}
