<?php

namespace App\Services\Deployment;

use App\Models\Deployment;
use RuntimeException;

class NullDeploymentBackupProvider implements DeploymentBackupProviderContract
{
    public function isAvailable(): bool
    {
        return false;
    }

    public function createVerifiedBackup(Deployment $deployment): array
    {
        throw new RuntimeException('No verified deployment backup provider is configured.');
    }
}
