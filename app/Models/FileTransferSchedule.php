<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class FileTransferSchedule extends Model
{
    use SoftDeletes;

    protected $fillable = ['created_by', 'source_server_id', 'destination_server_id', 'name', 'source_path', 'destination_path', 'schedule_type', 'schedule_expression', 'timezone', 'compression_enabled', 'compression_format', 'archive_name_template', 'checksum_verification', 'existing_file_policy', 'retention_type', 'retention_value', 'delete_source_after_success', 'notification_policy', 'enabled', 'last_run_at', 'last_success_at', 'last_failure_at', 'next_run_at', 'total_runs', 'successful_runs'];

    protected function casts(): array
    {
        return ['compression_enabled' => 'boolean', 'checksum_verification' => 'boolean', 'delete_source_after_success' => 'boolean', 'enabled' => 'boolean', 'last_run_at' => 'datetime', 'last_success_at' => 'datetime', 'last_failure_at' => 'datetime', 'next_run_at' => 'datetime'];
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

    public function successRate(): int
    {
        return $this->total_runs ? (int) round(($this->successful_runs / $this->total_runs) * 100) : 0;
    }
}
