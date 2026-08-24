<?php

namespace App\Policies;

use App\Models\MonitoredDatabaseServer;
use App\Models\User;

class MonitoredDatabaseServerPolicy
{
    public function create(User $user): bool
    {
        return $user->exists;
    }

    public function view(User $user, MonitoredDatabaseServer $server): bool
    {
        return $server->created_by === $user->id;
    }

    public function update(User $user, MonitoredDatabaseServer $server): bool
    {
        return $this->view($user, $server);
    }

    public function delete(User $user, MonitoredDatabaseServer $server): bool
    {
        return $this->view($user, $server);
    }
}
