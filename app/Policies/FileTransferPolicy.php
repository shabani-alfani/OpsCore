<?php

namespace App\Policies;

use App\Models\FileTransfer;
use App\Models\User;

class FileTransferPolicy
{
    public function create(User $user): bool
    {
        return $user->exists;
    }

    public function view(User $user, FileTransfer $transfer): bool
    {
        return $transfer->sourceServer()->where('created_by', $user->id)->exists() && $transfer->destinationServer()->where('created_by', $user->id)->exists();
    }

    public function update(User $user, FileTransfer $transfer): bool
    {
        return $this->view($user, $transfer);
    }
}
