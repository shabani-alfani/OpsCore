<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class FileSyncJob extends Model
{
    use SoftDeletes;

    protected $fillable = ['created_by', 'source_server_id', 'destination_server_id', 'name', 'source_path', 'destination_path', 'sync_type', 'sync_direction', 'interval_seconds', 'conflict_policy', 'delete_destination_extras', 'checksum_verification', 'include_patterns', 'exclude_patterns', 'desired_state', 'runtime_state', 'last_started_at', 'last_run_at', 'last_success_at', 'last_failure_at', 'next_run_at', 'last_error_message'];

    protected function casts(): array
    {
        return ['delete_destination_extras' => 'boolean', 'checksum_verification' => 'boolean', 'include_patterns' => 'array', 'exclude_patterns' => 'array', 'last_started_at' => 'datetime', 'last_run_at' => 'datetime', 'last_success_at' => 'datetime', 'last_failure_at' => 'datetime', 'next_run_at' => 'datetime'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function sourceServer(): BelongsTo
    {
        return $this->belongsTo(FileServer::class, 'source_server_id');
    }

    public function destinationServer(): BelongsTo
    {
        return $this->belongsTo(FileServer::class, 'destination_server_id');
    }
}
