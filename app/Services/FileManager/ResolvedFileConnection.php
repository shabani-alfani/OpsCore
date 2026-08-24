<?php

namespace App\Services\FileManager;

use Closure;

class ResolvedFileConnection
{
    private bool $closed = false;

    public function __construct(
        public readonly string $host,
        public readonly int $port,
        public readonly string $username,
        public readonly string $authenticationMethod,
        public readonly string $secret,
        public readonly string $credentialPath,
        public readonly string $passphrase,
        public readonly string $trustedHostKey,
        private readonly ?Closure $cleanup = null,
    ) {}

    public function close(): void
    {
        if (! $this->closed && $this->cleanup) {
            ($this->cleanup)();
        }
        $this->closed = true;
    }

    public function __destruct()
    {
        $this->close();
    }
}
