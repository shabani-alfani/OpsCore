<?php

namespace App\Services\Deployment;

use App\Models\Deployment;

interface DeploymentBackupProviderContract
{
    public function isAvailable(): bool;

    /** @return array<string,mixed> */
    public function createVerifiedBackup(Deployment $deployment): array;
}
