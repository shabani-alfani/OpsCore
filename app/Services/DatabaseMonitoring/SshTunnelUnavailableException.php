<?php

namespace App\Services\DatabaseMonitoring;

use RuntimeException;

class SshTunnelUnavailableException extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }
}
