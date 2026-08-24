<?php

namespace App\Console\Commands;

use App\Services\TaskReminderService;
use Illuminate\Console\Command;

class SendTaskReminders extends Command
{
    protected $signature = 'tasks:send-reminders';

    protected $description = 'Send due Core Task reminders and deadline escalations.';

    public function handle(TaskReminderService $reminders): int
    {
        $count = $reminders->processDue();
        $this->info("Processed {$count} due task reminder(s).");

        return self::SUCCESS;
    }
}
