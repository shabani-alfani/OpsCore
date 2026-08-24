<?php

namespace App\Policies;

use App\Models\FileTransferSchedule;
use App\Models\User;

class FileTransferSchedulePolicy
{
    public function create(User $user): bool
    {
        return $user->exists;
    }

    public function view(User $user, FileTransferSchedule $schedule): bool
    {
        return $schedule->created_by === $user->id;
    }

    public function update(User $user, FileTransferSchedule $schedule): bool
    {
        return $this->view($user, $schedule);
    }

    public function delete(User $user, FileTransferSchedule $schedule): bool
    {
        return $this->view($user, $schedule);
    }
}
