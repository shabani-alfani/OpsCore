<?php

namespace App\Policies;

use App\Models\FileSyncJob;
use App\Models\User;

class FileSyncJobPolicy
{
    public function create(User $user): bool
    {
        return $user->exists;
    }

    public function view(User $user, FileSyncJob $job): bool
    {
        return $job->created_by === $user->id;
    }

    public function update(User $user, FileSyncJob $job): bool
    {
        return $this->view($user, $job);
    }

    public function delete(User $user, FileSyncJob $job): bool
    {
        return $this->view($user, $job);
    }
}
