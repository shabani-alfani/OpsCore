<?php

namespace App\Services;

use App\Models\ManagedTunnel;

class TunnelCommandGenerator
{
    public function generate(ManagedTunnel $tunnel, int $localPort, ?string $localKeyPath = null): array
    {
        $gateway = $tunnel->gateway;
        $parts = ['ssh'];
        if ($localKeyPath) {
            $parts[] = '-i '.escapeshellarg($localKeyPath);
        }
        $parts[] = '-p '.(int) $gateway->port;
        $parts[] = '-o ExitOnForwardFailure=yes';
        $parts[] = '-o ServerAliveInterval='.(int) $tunnel->server_alive_interval;
        $parts[] = '-o ServerAliveCountMax='.(int) $tunnel->server_alive_count_max;
        $parts[] = '-N';
        $parts[] = '-L '.escapeshellarg('127.0.0.1:'.$localPort.':'.$tunnel->target_host.':'.$tunnel->target_port);
        $parts[] = escapeshellarg($gateway->username.'@'.$gateway->host);
        $command = implode(" \\\n  ", $parts);
        $client = match ($tunnel->service_type) {
            'MYSQL' => ['title' => 'MySQL Workbench / DBeaver', 'text' => "Run the command locally, keep it open, then use Standard TCP/IP with host 127.0.0.1, port {$localPort}, and database user ".($tunnel->database_username ?: '<database-user>').'.'],
            'POSTGRESQL' => ['title' => 'pgAdmin / psql', 'text' => "Run the command locally, then connect to 127.0.0.1:{$localPort} with database user ".($tunnel->database_username ?: '<database-user>').'.'],
            'SSH' => ['title' => 'Private SSH server', 'text' => "Run the command locally, then use: ssh -p {$localPort} <server-user>@127.0.0.1"],
            'HTTP' => ['title' => 'Private web application', 'text' => "Open http://127.0.0.1:{$localPort} after starting the command."],
            'HTTPS' => ['title' => 'Private web application', 'text' => "Open https://127.0.0.1:{$localPort} after starting the command."],
            default => ['title' => $tunnel->service_type.' client', 'text' => "Point the approved client to 127.0.0.1:{$localPort} after starting the command."],
        };

        return ['command' => $command, 'local_host' => '127.0.0.1', 'local_port' => $localPort, 'client' => $client, 'explanation' => ['-p selects the bastion SSH port.', 'ExitOnForwardFailure=yes fails if forwarding cannot start.', 'ServerAlive options detect a dead SSH session.', '-N prevents an interactive shell.', '-L creates a loopback-only local forward to the private target.']];
    }
}
