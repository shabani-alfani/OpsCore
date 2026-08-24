<?php

namespace App\Services;

use App\Models\Task;
use Illuminate\Support\Facades\Cache;
use Throwable;

class TaskReminderService
{
    public function processDue(): int
    {
        $processed = 0;

        Task::query()->where('status', 'pending')->orderBy('id')->each(function (Task $task) use (&$processed): void {
            try {
                if ($this->process($task)) {
                    $processed++;
                }
            } catch (Throwable $exception) {
                report($exception);
            }
        });

        return $processed;
    }

    private function process(Task $task): bool
    {
        $lock = Cache::lock("task-reminder:{$task->id}", 65);
        if (! $lock->get()) {
            return false;
        }

        try {
            $task->refresh();
            if ($task->status !== 'pending') {
                return false;
            }

            $now = now();
            if (! $task->scheduled_reminder_sent_at && $task->scheduled_at->lessThanOrEqualTo($now)) {
                app(TaskNotificationService::class)->sendAutomatic($task, 'REMINDER');
                $task->update(['scheduled_reminder_sent_at' => $now]);

                return true;
            }

            if (! $task->deadline_escalation_sent_at && $task->deadline_at->lessThanOrEqualTo($now)) {
                app(TaskNotificationService::class)->sendAutomatic($task, 'ESCALATION');
                $task->update(['deadline_escalation_sent_at' => $now]);

                return true;
            }

            return false;
        } finally {
            optional($lock)->release();
        }
    }
}
