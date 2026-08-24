<?php

namespace App\Services\Deployment;

use Symfony\Component\Process\Process;

class DeploymentProcessRunner implements DeploymentProcessRunnerContract
{
    public function __construct(private DeploymentCommandPolicy $policy, private DeploymentRedactor $redactor) {}

    public function run(array $command, string $workingDirectory, int $timeoutSeconds, array $environment = [], array $secrets = []): array
    {
        $this->policy->assertAllowed($command);
        $process = new Process($command, $workingDirectory, $environment, null, $timeoutSeconds);
        $process->run();

        return ['successful' => $process->isSuccessful(), 'exit_code' => $process->getExitCode(), 'output' => $this->redactor->clean($process->getOutput(), $secrets), 'error' => $this->redactor->clean($process->getErrorOutput(), $secrets)];
    }
}
