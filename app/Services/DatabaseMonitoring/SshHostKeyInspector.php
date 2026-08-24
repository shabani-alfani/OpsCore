<?php

namespace App\Services\DatabaseMonitoring;

use App\Models\SshGateway;
use RuntimeException;
use Symfony\Component\Process\Process;

class SshHostKeyInspector
{
    /** @return array{key:string,type:string,fingerprint:string} */
    public function inspect(string $host, int $port, int $timeout = 10, ?string $preferredType = null): array
    {
        $scan = new Process([$this->keyscanBinary(), '-p', (string) $port, '-T', (string) max(1, min(30, $timeout)), $host]);
        $scan->setTimeout(max(2, min(35, $timeout + 3)));
        $scan->run();
        if (! $scan->isSuccessful()) {
            $diagnostic = trim($scan->getErrorOutput());
            $message = "Could not inspect the SSH host key at {$host}:{$port}. Verify the bastion address, SSH port, firewall, and SSH service.";
            if ($diagnostic !== '') {
                $message .= ' '.mb_substr(preg_replace('/\s+/', ' ', $diagnostic), 0, 300);
            }
            throw new SshTunnelUnavailableException('SSH_BASTION_UNREACHABLE', $message);
        }
        $keys = collect(preg_split('/\R/', $scan->getOutput()))
            ->map(fn (string $line) => trim($line))
            ->filter(fn (string $line) => $line !== '' && ! str_starts_with($line, '#'))
            ->values();
        $typeOf = static fn (string $line): string => (string) (preg_split('/\s+/', $line)[1] ?? '');
        $key = $preferredType ? $keys->first(fn (string $line) => $typeOf($line) === $preferredType) : null;
        foreach (['ssh-ed25519', 'ecdsa-sha2-nistp256', 'rsa-sha2-512', 'rsa-sha2-256', 'ssh-rsa'] as $type) {
            if ($key) {
                break;
            }
            $key = $keys->first(fn (string $line) => $typeOf($line) === $type);
        }
        $key ??= $keys->first();
        if (! $key) {
            throw new RuntimeException('Unable to fetch an SSH host key from the bastion.');
        }

        $fingerprint = new Process([$this->keygenBinary(), '-lf', '-']);
        $fingerprint->setInput($key."\n");
        $fingerprint->setTimeout(5);
        $fingerprint->run();
        if (! $fingerprint->isSuccessful() || ! preg_match('/\s(SHA256:[^\s]+)/', $fingerprint->getOutput(), $matches)) {
            throw new RuntimeException('Unable to calculate the SSH host-key fingerprint.');
        }
        $parts = preg_split('/\s+/', $key);
        if (count($parts) < 3) {
            throw new RuntimeException('The bastion returned an invalid SSH host key.');
        }

        return ['key' => $key, 'type' => $parts[1], 'fingerprint' => $matches[1]];
    }

    public function verify(SshGateway $gateway): void
    {
        if (! $gateway->isHostKeyVerified()) {
            throw new SshTunnelUnavailableException('SSH_HOST_KEY_UNVERIFIED', 'The bastion host key must be trusted before connecting.');
        }
        $current = $this->inspect($gateway->host, $gateway->port, 10, $gateway->host_key_type);
        if (! hash_equals((string) $gateway->host_key_fingerprint, $current['fingerprint'])) {
            $gateway->update(['status' => 'HOST_KEY_CHANGED', 'last_checked_at' => now()]);
            throw new SshTunnelUnavailableException('SSH_HOST_KEY_MISMATCH', 'SSH host key changed. The tunnel was not opened.');
        }
    }

    private function keyscanBinary(): string
    {
        return (string) config('database_monitor.ssh_keyscan_binary', '/usr/bin/ssh-keyscan');
    }

    private function keygenBinary(): string
    {
        return (string) config('database_monitor.ssh_keygen_binary', '/usr/bin/ssh-keygen');
    }
}
