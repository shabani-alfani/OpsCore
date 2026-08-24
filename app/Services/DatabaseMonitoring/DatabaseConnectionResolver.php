<?php

namespace App\Services\DatabaseMonitoring;

use App\Models\MonitoredDatabaseServer;

class DatabaseConnectionResolver
{
    /** @return array{host:string,port:int} */
    public function resolve(MonitoredDatabaseServer $server): array
    {
        $temporaryPort = (int) $server->getAttribute('opscore_temporary_tunnel_port');
        if ($temporaryPort > 0) {
            return ['host' => '127.0.0.1', 'port' => $temporaryPort];
        }

        if ($server->connection_mode === 'DIRECT') {
            return ['host' => $server->host, 'port' => $server->port];
        }

        $tunnel = $server->relationLoaded('tunnel') ? $server->tunnel : $server->tunnel()->with('gateway')->first();
        if (! $tunnel || ! $tunnel->gateway) {
            throw new SshTunnelUnavailableException('SSH_TUNNEL_NOT_CONFIGURED', 'SSH tunnel configuration is missing.');
        }
        if (! $tunnel->gateway->isHostKeyVerified()) {
            throw new SshTunnelUnavailableException('SSH_HOST_KEY_UNVERIFIED', 'The SSH bastion host key has not been verified.');
        }
        if ($tunnel->local_bind_host !== '127.0.0.1') {
            throw new SshTunnelUnavailableException('SSH_LOCAL_BIND_INVALID', 'SSH forwarding is restricted to the OpsCore loopback interface.');
        }
        if ($tunnel->current_state !== 'UP' || ! $tunnel->local_port || ! $this->listening('127.0.0.1', $tunnel->local_port)) {
            throw new SshTunnelUnavailableException('SSH_TUNNEL_UNAVAILABLE', 'The managed SSH tunnel is not currently available.');
        }

        return ['host' => '127.0.0.1', 'port' => $tunnel->local_port];
    }

    public function listening(string $host, int $port): bool
    {
        $socket = @stream_socket_client("tcp://{$host}:{$port}", $error, $message, 0.5);
        if (! $socket) {
            return false;
        }
        fclose($socket);

        return true;
    }
}
