<?php

namespace App\Services\Deployment;

use App\Models\Deployment;
use App\Models\DeploymentAuditEvent;
use App\Models\DeploymentProject;
use App\Models\User;

class DeploymentAuditService
{
    public function record(?DeploymentProject $project, ?Deployment $deployment, ?User $user, string $event, array $metadata = []): void
    {
        DeploymentAuditEvent::create(['deployment_project_id' => $project?->id, 'deployment_id' => $deployment?->id, 'user_id' => $user?->id, 'event_type' => $event, 'ip_address' => request()?->ip(), 'metadata' => $this->safe($metadata)]);
    }

    private function safe(array $metadata): array
    {
        unset($metadata['secret'], $metadata['token'], $metadata['password'], $metadata['credential']);

        return $metadata;
    }
}
