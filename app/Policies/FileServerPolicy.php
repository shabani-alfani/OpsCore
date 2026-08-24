<?php

namespace App\Policies;

use App\Models\FileServer;
use App\Models\User;

class FileServerPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->exists;
    }

    public function create(User $user): bool
    {
        return $user->exists;
    }

    public function view(User $user, FileServer $server): bool
    {
        return $server->created_by === $user->id;
    }

    public function update(User $user, FileServer $server): bool
    {
        return $this->view($user, $server);
    }

    public function delete(User $user, FileServer $server): bool
    {
        return $this->view($user, $server);
    }

    public function browse(User $user, FileServer $server): bool
    {
        return $this->view($user, $server) && $server->status !== 'DISABLED';
    }

    public function write(User $user, FileServer $server): bool
    {
        return $this->browse($user, $server);
    }
}
