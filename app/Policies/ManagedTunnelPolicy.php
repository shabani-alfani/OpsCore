<?php

namespace App\Policies;

use App\Models\ManagedTunnel;
use App\Models\User;

class ManagedTunnelPolicy
{
    public function create(User $user): bool
    {
        return $user->exists;
    }

    public function view(User $user, ManagedTunnel $tunnel): bool
    {
        return $tunnel->created_by === $user->id;
    }

    public function update(User $user, ManagedTunnel $tunnel): bool
    {
        return $this->view($user, $tunnel);
    }

    public function delete(User $user, ManagedTunnel $tunnel): bool
    {
        return $this->view($user, $tunnel);
    }
}
