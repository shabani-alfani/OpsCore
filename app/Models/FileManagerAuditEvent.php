<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FileManagerAuditEvent extends Model
{
    protected $fillable = ['user_id', 'file_server_id', 'file_transfer_id', 'sync_job_id', 'schedule_id', 'event_type', 'ip_address', 'metadata'];

    protected function casts(): array
    {
        return ['metadata' => 'array'];
    }
}
