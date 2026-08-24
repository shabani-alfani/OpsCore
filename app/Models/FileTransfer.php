<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FileTransfer extends Model
{
    public const STATUSES = ['PENDING', 'QUEUED', 'PREPARING', 'TRANSFERRING', 'VERIFYING', 'SUCCESS', 'FAILED', 'FAILED_VERIFICATION', 'CANCEL_REQUESTED', 'CANCELLED', 'RETRYING'];

    protected $fillable = ['transfer_number', 'source_server_id', 'destination_server_id', 'sync_job_id', 'schedule_id', 'requested_by', 'source_path', 'destination_path', 'transfer_method', 'trigger_type', 'status', 'existing_file_policy', 'checksum_verification', 'compression_enabled', 'compression_format', 'delete_source_after_success', 'bytes_total', 'bytes_transferred', 'files_total', 'files_completed', 'files_skipped', 'files_failed', 'checksum_algorithm', 'source_checksum', 'destination_checksum', 'attempt', 'resume_supported', 'started_at', 'finished_at', 'error_code', 'error_message', 'metadata'];

    protected function casts(): array
    {
        return ['checksum_verification' => 'boolean', 'compression_enabled' => 'boolean', 'delete_source_after_success' => 'boolean', 'resume_supported' => 'boolean', 'metadata' => 'array', 'started_at' => 'datetime', 'finished_at' => 'datetime', 'bytes_total' => 'integer', 'bytes_transferred' => 'integer'];
    }

    public function sourceServer(): BelongsTo
    {
        return $this->belongsTo(FileServer::class, 'source_server_id');
    }

    public function destinationServer(): BelongsTo
    {
        return $this->belongsTo(FileServer::class, 'destination_server_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function syncJob(): BelongsTo
    {
        return $this->belongsTo(FileSyncJob::class, 'sync_job_id');
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(FileTransferSchedule::class, 'schedule_id');
    }

    public function progressPercent(): int
    {
        return $this->bytes_total ? min(100, (int) floor(($this->bytes_transferred / $this->bytes_total) * 100)) : ($this->status === 'SUCCESS' ? 100 : 0);
    }
}
