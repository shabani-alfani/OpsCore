<?php

namespace App\Services;

use App\Models\Task;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class TaskService
{
    public function create(array $data, User $creator): Task
    {
        return DB::transaction(fn (): Task => Task::create([
            'created_by' => $creator->id,
            ...$this->taskAttributes($data),
        ]));
    }

    public function update(Task $task, array $data): Task
    {
        return DB::transaction(function () use ($task, $data): Task {
            $attributes = $this->taskAttributes($data);
            $resetReminder = $task->isDirty(array_keys($attributes));
            $task->update($attributes);
            if ($resetReminder) {
                $task->update(['scheduled_reminder_sent_at' => null, 'deadline_escalation_sent_at' => null]);
            }

            return $task->refresh();
        });
    }

    private function taskAttributes(array $data): array
    {
        $timezone = config('tasks.timezone');
        $scheduledAt = Carbon::createFromFormat('Y-m-d H:i', $data['task_date'].' '.$data['task_time'], $timezone);
        $deadlineAt = Carbon::createFromFormat('Y-m-d H:i', $data['deadline_date'].' '.$data['deadline_time'], $timezone);
        $repeatUntil = filled($data['repeat_until'] ?? null)
            ? Carbon::createFromFormat('Y-m-d', $data['repeat_until'], $timezone)->endOfDay()
            : null;

        return [
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'recipient_email' => $data['recipient_email'] ?? null,
            'recipient_phone' => $data['recipient_phone'] ?? null,
            // PostgreSQL's timestamptz column preserves the configured task timezone.
            'scheduled_at' => $scheduledAt,
            'deadline_at' => $deadlineAt,
            'priority' => $data['priority'],
            'status' => 'pending',
            'recurrence' => $data['recurrence'],
            'repeat_interval' => $data['recurrence'] === 'none' ? null : $data['repeat_interval'],
            'repeat_until' => $repeatUntil,
            'email_enabled' => $data['email_enabled'],
            'sms_enabled' => $data['sms_enabled'],
        ];
    }
}
