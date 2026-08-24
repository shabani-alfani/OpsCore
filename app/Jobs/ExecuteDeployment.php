<?php

namespace App\Jobs;

use App\Models\Deployment;
use App\Services\Deployment\DeploymentEngine;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ExecuteDeployment implements ShouldQueue
{
    use Queueable;

    public int $timeout = 3600;

    public int $tries = 1;

    public function __construct(public int $deploymentId)
    {
        $this->onQueue((string) config('deployment.queue', 'deployments'));
    }

    public function handle(DeploymentEngine $engine): void
    {
        if ($deployment = Deployment::find($this->deploymentId)) {
            $engine->execute($deployment);
        }
    }
}
