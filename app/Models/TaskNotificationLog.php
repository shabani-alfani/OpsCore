<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaskNotificationLog extends Model
{
    use HasFactory;

    public const CHANNELS = ['EMAIL', 'SMS'];

    public const DELIVERY_STATUSES = ['QUEUED', 'SENT', 'FAILED', 'SKIPPED'];

    protected $fillable = [
        'task_id', 'type', 'channel', 'recipient', 'message', 'delivery_status', 'provider_response', 'sent_at',
    ];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime'];
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }
}
