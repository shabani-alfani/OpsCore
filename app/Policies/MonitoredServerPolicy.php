<?php

namespace App\Policies;

use App\Models\MonitoredServer;
use App\Models\User;

class MonitoredServerPolicy
{
    public function create(User $user): bool
    {
        return $user->exists;
    }

    public function view(User $user, MonitoredServer $server): bool
    {
        return $server->created_by === $user->id;
    }

    public function update(User $user, MonitoredServer $server): bool
    {
        return $this->view($user, $server);
    }

    public function delete(User $user, MonitoredServer $server): bool
    {
        return $this->view($user, $server);
    }
}
