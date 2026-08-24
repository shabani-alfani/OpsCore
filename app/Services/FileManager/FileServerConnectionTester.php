<?php

namespace App\Services\FileManager;

use App\Models\DeploymentCredential;
use App\Models\FileServer;
use App\Models\FileServerRoot;
use App\Models\ManagedTunnel;
use App\Models\SshGateway;
use App\Models\User;
use App\Services\DatabaseMonitoring\SshHostKeyInspector;
use App\Services\DatabaseMonitoring\SshTunnelManager;
use RuntimeException;

class FileServerConnectionTester
{
    public function __construct(private SshTunnelManager $tunnels, private SshHostKeyInspector $hostKeys, private SftpRemoteFileService $files, private RemotePathPolicy $paths) {}

    public function test(User $user, array $data): array
    {
        $server = new FileServer(['created_by' => $user->id, ...$data]);
        $server->setRelation('roots', collect($data['roots'])->map(fn (array $root) => new FileServerRoot([
            ...$root,
            'path' => $this->paths->normalize($root['path']),
        ])));

        if ($data['connection_mode'] === 'DIRECT_SSH') {
            $gateway = SshGateway::query()->whereKey($data['ssh_gateway_id'])->where('created_by', $user->id)->firstOrFail();
            if (! $gateway->isHostKeyVerified()) {
                throw new RuntimeException('The selected direct SSH profile is not host-key verified.');
            }
            $server->forceFill(['host' => $gateway->host, 'ssh_port' => $gateway->port, 'ssh_username' => $gateway->username, 'trusted_host_key' => $gateway->trusted_host_key, 'host_key_type' => $gateway->host_key_type, 'host_key_fingerprint' => $gateway->host_key_fingerprint, 'host_key_verified_at' => $gateway->host_key_verified_at, 'host_key_verified_by' => $gateway->host_key_verified_by]);
            $server->setRelation('gateway', $gateway);
        } else {
            $tunnel = ManagedTunnel::query()->with('gateway')->whereKey($data['managed_tunnel_id'])->where('created_by', $user->id)->firstOrFail();
            $credential = DeploymentCredential::query()->whereKey($data['target_credential_id'])->where('created_by', $user->id)->firstOrFail();
            $server->forceFill(['host' => $tunnel->target_host, 'ssh_port' => $tunnel->target_port]);
            $entry = $this->tunnels->openForward($tunnel->gateway, $tunnel->target_host, $tunnel->target_port, $tunnel->server_alive_interval, $tunnel->server_alive_count_max, $tunnel->connect_timeout_seconds);
            try {
                $key = $this->hostKeys->inspect('127.0.0.1', (int) $entry['port']);
            } finally {
                $this->tunnels->closeForward($entry);
            }
            $server->forceFill(['trusted_host_key' => $key['key'], 'host_key_type' => $key['type'], 'host_key_fingerprint' => $key['fingerprint'], 'host_key_verified_at' => now(), 'host_key_verified_by' => $user->id]);
            $server->setRelation('managedTunnel', $tunnel);
            $server->setRelation('targetCredential', $credential);
        }

        $result = $this->files->test($server);

        return ['result' => $result, 'server' => $server];
    }
}
