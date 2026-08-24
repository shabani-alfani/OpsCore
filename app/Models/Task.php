<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Task extends Model
{
    use HasFactory;

    public const PRIORITIES = ['low', 'medium', 'high', 'critical'];

    public const STATUSES = ['pending'];

    public const RECURRENCES = ['none', 'daily', 'weekly', 'monthly', 'yearly'];

    protected $fillable = [
        'created_by', 'title', 'description', 'recipient_email', 'recipient_phone',
        'scheduled_at', 'deadline_at', 'priority', 'status', 'recurrence',
        'repeat_interval', 'repeat_until', 'email_enabled', 'sms_enabled',
        'scheduled_reminder_sent_at', 'deadline_escalation_sent_at',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
            'deadline_at' => 'datetime',
            'repeat_until' => 'datetime',
            'email_enabled' => 'boolean',
            'sms_enabled' => 'boolean',
            'scheduled_reminder_sent_at' => 'datetime',
            'deadline_escalation_sent_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function notificationLogs(): HasMany
    {
        return $this->hasMany(TaskNotificationLog::class)->latest();
    }

    public function reminderStatus(): string
    {
        if (! $this->scheduled_reminder_sent_at) {
            return $this->scheduled_at->isFuture() ? 'SCHEDULED' : 'PENDING';
        }

        $logs = $this->relationLoaded('notificationLogs')
            ? $this->notificationLogs->where('type', 'REMINDER')
            : $this->notificationLogs()->where('type', 'REMINDER')->get();

        if ($logs->isEmpty()) {
            return 'NO CHANNEL';
        }
        if ($logs->contains('delivery_status', 'SENT')) {
            return 'SENT';
        }
        if ($logs->contains('delivery_status', 'FAILED')) {
            return 'FAILED';
        }

        return 'SKIPPED';
    }
}
