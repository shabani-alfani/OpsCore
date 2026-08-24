<?php

namespace App\Policies;

use App\Models\SslMonitor;
use App\Models\User;

class SslMonitorPolicy
{
    public function create(User $user): bool
    {
        return $user->exists;
    }

    public function view(User $user, SslMonitor $monitor): bool
    {
        return $monitor->created_by === $user->id;
    }

    public function update(User $user, SslMonitor $monitor): bool
    {
        return $this->view($user, $monitor);
    }

    public function delete(User $user, SslMonitor $monitor): bool
    {
        return $this->view($user, $monitor);
    }
}
