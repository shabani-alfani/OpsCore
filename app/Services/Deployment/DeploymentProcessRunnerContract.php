<?php

namespace App\Services\Deployment;

interface DeploymentProcessRunnerContract
{
    /** @param array<int,string> $command @param array<string,string> $environment */
    public function run(array $command, string $workingDirectory, int $timeoutSeconds, array $environment = [], array $secrets = []): array;
}
