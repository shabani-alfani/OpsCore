<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Deployment extends Model
{
    public const ACTIVE_STATUSES = ['WAITING_APPROVAL', 'QUEUED', 'RUNNING', 'ROLLING_BACK'];

    public const FINAL_STATUSES = ['SUCCEEDED', 'FAILED', 'CANCELLED', 'ROLLED_BACK'];

    protected $fillable = ['deployment_project_id', 'requested_by', 'approved_by', 'rollback_of_id', 'deployment_number', 'deployment_type', 'status', 'source_reference', 'previous_commit', 'target_commit', 'previous_release_path', 'new_release_path', 'plan', 'pre_metrics', 'post_metrics', 'error_code', 'error_summary', 'cancellation_safe', 'started_at', 'finished_at', 'duration_seconds'];

    protected function casts(): array
    {
        return ['plan' => 'array', 'pre_metrics' => 'array', 'post_metrics' => 'array', 'cancellation_safe' => 'boolean', 'started_at' => 'datetime', 'finished_at' => 'datetime', 'duration_seconds' => 'integer'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(DeploymentProject::class, 'deployment_project_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function rollbackOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'rollback_of_id');
    }

    public function steps(): HasMany
    {
        return $this->hasMany(DeploymentStep::class)->orderBy('execution_order');
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(DeploymentNotificationEvent::class);
    }
}
