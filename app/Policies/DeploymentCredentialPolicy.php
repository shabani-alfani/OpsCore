<?php

namespace App\Policies;

use App\Models\DeploymentCredential;
use App\Models\User;

class DeploymentCredentialPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, DeploymentCredential $credential): bool
    {
        return $credential->created_by === $user->id;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, DeploymentCredential $credential): bool
    {
        return $credential->created_by === $user->id;
    }

    public function delete(User $user, DeploymentCredential $credential): bool
    {
        return $credential->created_by === $user->id;
    }
}
