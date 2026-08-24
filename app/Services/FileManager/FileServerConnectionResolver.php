<?php

namespace App\Services\FileManager;

use App\Models\FileServer;
use App\Services\DatabaseMonitoring\SshTunnelManager;
use RuntimeException;

class FileServerConnectionResolver
{
    public function __construct(private SshTunnelManager $tunnels) {}

    public function resolve(FileServer $server): ResolvedFileConnection
    {
        $server->loadMissing(['gateway', 'managedTunnel.gateway', 'targetCredential']);
        if (! $server->isHostKeyVerified()) {
            throw new RuntimeException('The file server host key has not been verified.');
        }

        if ($server->connection_mode === 'DIRECT_SSH') {
            $gateway = $server->gateway;
            if (! $gateway || ! $gateway->hasCredential() || ! $gateway->isHostKeyVerified()) {
                throw new RuntimeException('The direct SSH profile is unavailable or unverified.');
            }

            return new ResolvedFileConnection(
                $server->host,
                (int) $server->ssh_port,
                $server->ssh_username,
                $gateway->authentication_method,
                $gateway->credential(),
                $gateway->credentialPath(),
                $gateway->passphrase(),
                (string) $server->trusted_host_key,
            );
        }

        $tunnel = $server->managedTunnel;
        $credential = $server->targetCredential;
        if (! $tunnel || $tunnel->tunnel_type !== 'SERVER' || $tunnel->service_type !== 'SSH') {
            throw new RuntimeException('The selected SSH tunnel is unavailable.');
        }
        if (! $credential || ! in_array($credential->credential_type, ['TARGET_SSH_KEY', 'TARGET_SSH_PASSWORD'], true)) {
            throw new RuntimeException('The private target SSH credential is unavailable.');
        }
        $entry = $this->tunnels->openForward($tunnel->gateway, $server->host, (int) $server->ssh_port, $tunnel->server_alive_interval, $tunnel->server_alive_count_max, $tunnel->connect_timeout_seconds);

        return new ResolvedFileConnection(
            '127.0.0.1',
            (int) $entry['port'],
            $server->ssh_username,
            $credential->credential_type === 'TARGET_SSH_PASSWORD' ? 'PASSWORD' : 'PRIVATE_KEY',
            $credential->secret(),
            '',
            $credential->passphrase(),
            (string) $server->trusted_host_key,
            fn () => $this->tunnels->closeForward($entry),
        );
    }
}
