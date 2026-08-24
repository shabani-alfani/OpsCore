<?php

namespace App\Policies;

use App\Models\DeploymentProject;
use App\Models\User;

class DeploymentProjectPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, DeploymentProject $project): bool
    {
        return $project->created_by === $user->id;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, DeploymentProject $project): bool
    {
        return $project->created_by === $user->id;
    }

    public function delete(User $user, DeploymentProject $project): bool
    {
        return $project->created_by === $user->id;
    }

    public function deploy(User $user, DeploymentProject $project): bool
    {
        return $project->created_by === $user->id && $project->status === 'ACTIVE';
    }

    public function rollback(User $user, DeploymentProject $project): bool
    {
        return $this->deploy($user, $project);
    }

    public function approve(User $user, DeploymentProject $project): bool
    {
        return $project->created_by === $user->id;
    }
}
