<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeploymentStep extends Model
{
    protected $fillable = ['deployment_id', 'step_key', 'step_name', 'execution_order', 'status', 'command_display', 'stop_on_failure', 'timeout_seconds', 'started_at', 'finished_at', 'duration_seconds', 'exit_code', 'sanitized_output', 'sanitized_error'];

    protected function casts(): array
    {
        return ['stop_on_failure' => 'boolean', 'timeout_seconds' => 'integer', 'started_at' => 'datetime', 'finished_at' => 'datetime', 'duration_seconds' => 'integer', 'exit_code' => 'integer'];
    }

    public function deployment(): BelongsTo
    {
        return $this->belongsTo(Deployment::class);
    }
}
