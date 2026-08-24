<?php

namespace App\Policies;

use App\Models\SiteMonitor;
use App\Models\User;

class SiteMonitorPolicy
{
    public function create(User $user): bool
    {
        return $user->exists;
    }

    public function view(User $user, SiteMonitor $monitor): bool
    {
        return $monitor->created_by === $user->id;
    }

    public function update(User $user, SiteMonitor $monitor): bool
    {
        return $this->view($user, $monitor);
    }

    public function delete(User $user, SiteMonitor $monitor): bool
    {
        return $this->view($user, $monitor);
    }
}
