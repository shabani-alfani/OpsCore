<?php

namespace App\Services\DatabaseMonitoring;

use App\Models\DatabaseServerTunnel;
use App\Models\ManagedTunnel;
use App\Models\MonitoredDatabaseServer;
use App\Models\SshGateway;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

class SshTunnelManager
{
    /** @var array<int,array{process:Process,key_file:?string,known_hosts:string,askpass:?string}> */
    private array $processes = [];

    public function __construct(private SshHostKeyInspector $hostKeys, private DatabaseConnectionFactory $connections) {}

    public function maintainOnce(): int
    {
        $count = 0;
        DatabaseServerTunnel::query()->with(['gateway', 'databaseServer'])->where('desired_state', 'ENABLED')->orderBy('id')->each(function (DatabaseServerTunnel $tunnel) use (&$count): void {
            if ($tunnel->next_retry_at?->isFuture()) {
                return;
            }
            try {
                $this->ensure($tunnel);
                $count++;
            } catch (Throwable $exception) {
                $this->markFailed($tunnel, $exception);
            }
        });
        foreach ($this->processes as $tunnelId => $entry) {
            if (! $entry['process']->isRunning()) {
                $this->markFailed(DatabaseServerTunnel::findOrFail($tunnelId), new RuntimeException('Managed SSH process stopped unexpectedly.'));
            }
        }

        return $count;
    }

    public function ensure(DatabaseServerTunnel $tunnel): void
    {
        $tunnel->loadMissing('gateway');
        if ($tunnel->desired_state !== 'ENABLED') {
            return;
        }
        $this->hostKeys->verify($tunnel->gateway);
        if ($tunnel->current_state === 'RECONNECTING') {
            $this->stopManaged($tunnel);
            $tunnel->update(['local_port' => null, 'process_identifier' => null]);
        }
        if ($tunnel->current_state === 'UP' && $tunnel->local_port && $this->listening($tunnel->local_port) && $this->processIsOwned($tunnel)) {
            $tunnel->update(['last_checked_at' => now(), 'last_healthy_at' => now(), 'next_retry_at' => null, 'last_error_code' => null, 'last_error_message' => null]);

            return;
        }
        if (isset($this->processes[$tunnel->id]) && $this->processes[$tunnel->id]['process']->isRunning()) {
            return;
        }
        $this->start($tunnel);
    }

    public function requestStart(DatabaseServerTunnel $tunnel): void
    {
        $tunnel->update(['desired_state' => 'ENABLED', 'current_state' => 'STARTING', 'next_retry_at' => null, 'last_error_code' => null, 'last_error_message' => null]);
    }

    public function requestStop(DatabaseServerTunnel $tunnel): void
    {
        $tunnel->update(['desired_state' => 'DISABLED', 'current_state' => 'DISABLED', 'next_retry_at' => null]);
    }

    public function requestRestart(DatabaseServerTunnel $tunnel): void
    {
        $tunnel->update(['desired_state' => 'ENABLED', 'current_state' => 'RECONNECTING', 'next_retry_at' => null, 'restart_count' => $tunnel->restart_count + 1, 'last_error_code' => null, 'last_error_message' => null]);
        if (isset($this->processes[$tunnel->id])) {
            $this->stopManaged($tunnel);
        }
    }

    /** @return array{connection_success:bool,connection_latency_ms:int,connectivity_status:string,server_version:?string,error_message:?string,tunnel_status:string,failure_code:?string} */
    public function testDatabase(MonitoredDatabaseServer $server): array
    {
        $tunnel = $server->tunnel()->with('gateway')->first();
        if (! $tunnel) {
            throw new SshTunnelUnavailableException('SSH_TUNNEL_NOT_CONFIGURED', 'Configure an SSH tunnel before testing through it.');
        }
        try {
            $entry = $this->startTemporary($tunnel);
        } catch (Throwable $exception) {
            return ['connection_success' => false, 'connection_latency_ms' => 0, 'connectivity_status' => 'UNKNOWN', 'server_version' => null, 'error_message' => $this->safeError($exception), 'tunnel_status' => 'DOWN', 'failure_code' => $exception instanceof SshTunnelUnavailableException ? $exception->reason : 'SSH_TUNNEL_FAILED'];
        }
        $started = hrtime(true);
        try {
            $pdo = $this->connections->connectAt($server, '127.0.0.1', $entry['port']);
            $pdo->query('SELECT 1')->fetchColumn();
            $version = $server->engine === 'MYSQL' ? (string) $pdo->query('SELECT VERSION()')->fetchColumn() : (string) $pdo->query('SHOW server_version')->fetchColumn();

            return ['connection_success' => true, 'connection_latency_ms' => max(1, (int) round((hrtime(true) - $started) / 1_000_000)), 'connectivity_status' => 'UP', 'server_version' => $version, 'error_message' => null, 'tunnel_status' => 'UP', 'failure_code' => null];
        } catch (Throwable $exception) {
            return ['connection_success' => false, 'connection_latency_ms' => max(1, (int) round((hrtime(true) - $started) / 1_000_000)), 'connectivity_status' => 'DOWN', 'server_version' => null, 'error_message' => $this->safeError($exception), 'tunnel_status' => 'UP', 'failure_code' => $this->databaseFailureCode($exception)];
        } finally {
            $this->terminate($entry['process'], $entry['key_file'], $entry['known_hosts'], $entry['askpass']);
        }
    }

    /** @return array{success:bool,latency_ms:int,message:string} */
    public function testSsh(DatabaseServerTunnel $tunnel): array
    {
        $started = hrtime(true);
        try {
            $entry = $this->startTemporary($tunnel, '127.0.0.1', 1);
            $this->terminate($entry['process'], $entry['key_file'], $entry['known_hosts'], $entry['askpass']);
            $tunnel->gateway()->update(['status' => 'HEALTHY', 'last_checked_at' => now()]);

            return ['success' => true, 'latency_ms' => max(1, (int) round((hrtime(true) - $started) / 1_000_000)), 'message' => 'SSH connection and host-key verification succeeded.', 'failure_code' => null];
        } catch (Throwable $exception) {
            $tunnel->gateway()->update(['status' => $exception instanceof SshTunnelUnavailableException && $exception->reason === 'SSH_HOST_KEY_MISMATCH' ? 'HOST_KEY_CHANGED' : 'DOWN', 'last_checked_at' => now()]);

            return ['success' => false, 'latency_ms' => max(1, (int) round((hrtime(true) - $started) / 1_000_000)), 'message' => $this->safeError($exception), 'failure_code' => $exception instanceof SshTunnelUnavailableException ? $exception->reason : 'SSH_TUNNEL_FAILED'];
        }
    }

    /** @return array{success:bool,latency_ms:int,message:string,fingerprint:?string,failure_code:?string} */
    public function testGateway(SshGateway $gateway): array
    {
        $started = hrtime(true);
        $key = null;
        try {
            // Host-key inspection is performed for this test only. It is not trusted or saved;
            // the administrator must still save the gateway and explicitly trust the fingerprint.
            $key = $this->hostKeys->inspect($gateway->host, (int) $gateway->port);
            $gateway->trusted_host_key = $key['key'];
            $gateway->host_key_type = $key['type'];
            $gateway->host_key_fingerprint = $key['fingerprint'];
            $gateway->host_key_verified_at = now();
            $tunnel = new DatabaseServerTunnel(['remote_db_host' => '127.0.0.1', 'remote_db_port' => 1, 'local_bind_host' => '127.0.0.1', 'server_alive_interval' => 60, 'server_alive_count_max' => 3, 'connect_timeout_seconds' => 10]);
            $tunnel->setRelation('gateway', $gateway);
            $entry = $this->startTemporary($tunnel, '127.0.0.1', 1);
            $this->terminate($entry['process'], $entry['key_file'], $entry['known_hosts'], $entry['askpass']);

            return ['success' => true, 'latency_ms' => max(1, (int) round((hrtime(true) - $started) / 1_000_000)), 'message' => 'SSH jumper connection and authentication succeeded.', 'fingerprint' => $key['fingerprint'], 'failure_code' => null];
        } catch (Throwable $exception) {
            return ['success' => false, 'latency_ms' => max(1, (int) round((hrtime(true) - $started) / 1_000_000)), 'message' => $this->safeError($exception), 'fingerprint' => $key['fingerprint'] ?? null, 'failure_code' => $exception instanceof SshTunnelUnavailableException ? $exception->reason : $this->sshFailureCode($exception)];
        }
    }

    /** @return array{process:Process,key_file:?string,known_hosts:string,askpass:?string,port:int} */
    public function openForward(SshGateway $gateway, string $targetHost, int $targetPort, int $keepalive = 60, int $keepaliveCount = 3, int $timeout = 10, ?int $preferredPort = null): array
    {
        $tunnel = new DatabaseServerTunnel(['remote_db_host' => $targetHost, 'remote_db_port' => $targetPort, 'local_bind_host' => '127.0.0.1', 'server_alive_interval' => $keepalive, 'server_alive_count_max' => $keepaliveCount, 'connect_timeout_seconds' => $timeout]);
        $tunnel->setRelation('gateway', $gateway);
        $this->hostKeys->verify($gateway);

        return Cache::lock('database-tunnels:local-port', 20)->block(10, function () use ($tunnel, $targetHost, $targetPort, $preferredPort): array {
            $port = $this->availablePort($preferredPort);
            $entry = $this->spawn($tunnel, $port, $targetHost, $targetPort);
            try {
                $this->waitForListener($entry['process'], $port, $tunnel->connect_timeout_seconds);
            } catch (Throwable $exception) {
                $this->terminate($entry['process'], $entry['key_file'], $entry['known_hosts'], $entry['askpass']);
                throw $exception;
            }

            return [...$entry, 'port' => $port];
        });
    }

    /** @param array{process:Process,key_file:?string,known_hosts:string,askpass:?string} $entry */
    public function closeForward(array $entry): void
    {
        $this->terminate($entry['process'], $entry['key_file'], $entry['known_hosts'], $entry['askpass']);
    }

    public function withTemporaryTunnel(MonitoredDatabaseServer $server, callable $callback): mixed
    {
        $tunnel = $server->tunnel()->with('gateway')->first();
        if (! $tunnel) {
            throw new SshTunnelUnavailableException('SSH_TUNNEL_NOT_CONFIGURED', 'Configure an SSH tunnel before checking this database.');
        }

        if ($tunnel->current_state === 'UP' && $tunnel->local_port && $this->listening((int) $tunnel->local_port)) {
            return $callback();
        }

        $tunnel->update(['current_state' => 'STARTING', 'last_error_code' => null, 'last_error_message' => null]);
        try {
            $entry = $this->startTemporary($tunnel);
        } catch (Throwable $exception) {
            $this->markFailed($tunnel, $exception);
            throw $exception;
        }

        $server->setAttribute('opscore_temporary_tunnel_port', $entry['port']);
        try {
            $result = $callback();
            $tunnel->update(['current_state' => 'STOPPED', 'local_port' => null, 'process_identifier' => null, 'last_checked_at' => now(), 'last_healthy_at' => now(), 'next_retry_at' => null, 'last_error_code' => null, 'last_error_message' => null]);
            $tunnel->gateway()->update(['status' => 'HEALTHY', 'last_checked_at' => now()]);

            return $result;
        } finally {
            $server->offsetUnset('opscore_temporary_tunnel_port');
            $this->terminate($entry['process'], $entry['key_file'], $entry['known_hosts'], $entry['askpass']);
            if ($tunnel->fresh()?->current_state === 'STARTING') {
                $tunnel->update(['current_state' => 'STOPPED', 'local_port' => null, 'process_identifier' => null, 'last_checked_at' => now()]);
            }
        }
    }

    public function stopDisabled(): void
    {
        foreach (DatabaseServerTunnel::query()->where('desired_state', 'DISABLED')->get() as $tunnel) {
            if (isset($this->processes[$tunnel->id])) {
                $this->stopManaged($tunnel);
            } elseif ($tunnel->process_identifier) {
                $this->stopOwnedProcess($tunnel);
            }
            $tunnel->update(['current_state' => 'DISABLED', 'process_identifier' => null, 'local_port' => null, 'last_checked_at' => now()]);
        }
    }

    private function start(DatabaseServerTunnel $tunnel): void
    {
        Cache::lock('database-tunnels:local-port', 20)->block(10, function () use ($tunnel): void {
            $fresh = $tunnel->fresh(['gateway']);
            $port = $this->availablePort($fresh->local_port);
            $fresh->update(['local_port' => $port, 'local_bind_host' => '127.0.0.1', 'current_state' => 'STARTING']);
            $entry = $this->spawn($fresh->refresh()->load('gateway'), $port, $fresh->remote_db_host, $fresh->remote_db_port);
            try {
                $this->waitForListener($entry['process'], $port, $fresh->connect_timeout_seconds);
            } catch (Throwable $exception) {
                $this->terminate($entry['process'], $entry['key_file'], $entry['known_hosts'], $entry['askpass']);
                throw $exception;
            }
            $fresh->update(['current_state' => 'UP', 'process_identifier' => $entry['process']->getPid(), 'started_at' => now(), 'last_checked_at' => now(), 'last_healthy_at' => now(), 'next_retry_at' => null, 'restart_count' => 0, 'last_error_code' => null, 'last_error_message' => null]);
            $fresh->gateway()->update(['status' => 'HEALTHY', 'last_checked_at' => now()]);
            $this->processes[$fresh->id] = $entry;
        });
    }

    /** @return array{process:Process,key_file:?string,known_hosts:string,askpass:?string,port:int} */
    private function startTemporary(DatabaseServerTunnel $tunnel, ?string $remoteHost = null, ?int $remotePort = null): array
    {
        $tunnel->loadMissing('gateway');
        $this->hostKeys->verify($tunnel->gateway);

        return Cache::lock('database-tunnels:local-port', 20)->block(10, function () use ($tunnel, $remoteHost, $remotePort): array {
            $port = $this->availablePort(null);
            $entry = $this->spawn($tunnel, $port, $remoteHost ?: $tunnel->remote_db_host, $remotePort ?: $tunnel->remote_db_port);
            try {
                $this->waitForListener($entry['process'], $port, $tunnel->connect_timeout_seconds);
            } catch (Throwable $exception) {
                $this->terminate($entry['process'], $entry['key_file'], $entry['known_hosts'], $entry['askpass']);
                throw $exception;
            }

            return [...$entry, 'port' => $port];
        });
    }

    /** @return array{process:Process,key_file:?string,known_hosts:string,askpass:?string} */
    private function spawn(DatabaseServerTunnel $tunnel, int $port, string $remoteHost, int $remotePort): array
    {
        $gateway = $tunnel->gateway;
        $keyFile = null;
        $keyPath = null;
        $askpass = null;
        $authentication = $gateway->authentication_method;
        if ($authentication === 'PRIVATE_KEY') {
            $credentialPath = $gateway->credentialPath();
            if ($credentialPath !== '') {
                // A configured server path is used in place; never delete it during cleanup.
                $keyPath = $this->usablePrivateKeyPath($credentialPath);
            } else {
                $keyFile = $this->temporaryFile('opscore-ssh-key-', $gateway->credential());
                $keyPath = $keyFile;
            }
            if ($gateway->passphrase() !== '') {
                $askpass = $this->temporaryAskpass($gateway->passphrase());
            }
        } elseif ($authentication === 'PASSWORD') {
            $askpass = $this->temporaryAskpass($gateway->credential());
        } else {
            throw new SshTunnelUnavailableException('SSH_AUTHENTICATION_UNSUPPORTED', 'The selected SSH authentication method is not supported.');
        }
        $knownHosts = $this->temporaryFile('opscore-known-hosts-', $gateway->trusted_host_key."\n");
        $arguments = [
            (string) config('database_monitor.ssh_binary', '/usr/bin/ssh'), '-p', (string) $gateway->port,
            '-o', 'ExitOnForwardFailure=yes', '-o', 'IdentitiesOnly=yes',
            '-o', 'ServerAliveInterval='.$tunnel->server_alive_interval, '-o', 'ServerAliveCountMax='.$tunnel->server_alive_count_max,
            '-o', 'ConnectTimeout='.$tunnel->connect_timeout_seconds, '-o', 'StrictHostKeyChecking=yes', '-o', 'UserKnownHostsFile='.$knownHosts,
            '-o', 'NumberOfPasswordPrompts=1',
        ];
        if ($keyPath) {
            $arguments = [...$arguments, '-i', $keyPath, '-o', 'BatchMode='.($askpass ? 'no' : 'yes'), '-o', 'PasswordAuthentication=no'];
        } else {
            $arguments = [...$arguments, '-o', 'BatchMode=no', '-o', 'PubkeyAuthentication=no', '-o', 'PreferredAuthentications=password'];
        }
        $arguments = [...$arguments, '-N', '-L', "127.0.0.1:{$port}:{$remoteHost}:{$remotePort}", "{$gateway->username}@{$gateway->host}"];
        $process = new Process($arguments);
        $process->setTimeout(null);
        if ($askpass) {
            $process->setEnv(['SSH_ASKPASS' => $askpass, 'SSH_ASKPASS_REQUIRE' => 'force', 'DISPLAY' => ':0']);
        }
        $process->start();

        return ['process' => $process, 'key_file' => $keyFile, 'known_hosts' => $knownHosts, 'askpass' => $askpass];
    }

    private function usablePrivateKeyPath(string $path): string
    {
        $resolved = realpath($path);
        if (! $resolved || ! is_file($resolved) || ! is_readable($resolved)) {
            throw new SshTunnelUnavailableException('SSH_KEY_FILE_UNAVAILABLE', 'The configured SSH private-key path is missing or unreadable on the OpsCore server.');
        }

        return $resolved;
    }

    private function waitForListener(Process $process, int $port, int $timeout): void
    {
        $until = microtime(true) + max(2, min(30, $timeout));
        while (microtime(true) < $until) {
            if (! $process->isRunning()) {
                $failure = new RuntimeException(trim($process->getErrorOutput()) ?: 'SSH process exited before the tunnel became available.');
                throw new SshTunnelUnavailableException($this->sshFailureCode($failure), $this->safeError($failure));
            }
            if ($this->listening($port)) {
                return;
            }
            usleep(100000);
        }
        $this->terminate($process, null, null);
        throw new SshTunnelUnavailableException('SSH_TUNNEL_TIMEOUT', 'Timed out waiting for the local SSH forwarding port.');
    }

    private function availablePort(?int $preferred): int
    {
        if ($preferred && ! $this->listening($preferred)) {
            return $preferred;
        }
        for ($attempt = 0; $attempt < 30; $attempt++) {
            $socket = @stream_socket_server('tcp://127.0.0.1:0', $error, $message);
            if (! $socket) {
                continue;
            }
            $name = stream_socket_get_name($socket, false);
            fclose($socket);
            $port = (int) substr((string) strrchr((string) $name, ':'), 1);
            if ($port > 0 && ! DatabaseServerTunnel::query()->where('local_port', $port)->exists() && ! ManagedTunnel::query()->where('runtime_port', $port)->exists()) {
                return $port;
            }
        }
        throw new RuntimeException('Unable to allocate a local loopback port for the SSH tunnel.');
    }

    private function listening(int $port): bool
    {
        $socket = @stream_socket_client("tcp://127.0.0.1:{$port}", $error, $message, 0.3);
        if (! $socket) {
            return false;
        }
        fclose($socket);

        return true;
    }

    private function stopManaged(DatabaseServerTunnel $tunnel): void
    {
        $entry = $this->processes[$tunnel->id] ?? null;
        if (! $entry) {
            if ($tunnel->process_identifier) {
                $this->stopOwnedProcess($tunnel);
            }

return;
        }
        $this->terminate($entry['process'], $entry['key_file'], $entry['known_hosts'], $entry['askpass']);
        unset($this->processes[$tunnel->id]);
    }

    private function terminate(Process $process, ?string $keyFile, ?string $knownHosts, ?string $askpass = null): void
    {
        if ($process->isRunning()) {
            $process->stop(2);
        }
        foreach (array_filter([$keyFile, $knownHosts, $askpass]) as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
    }

    private function temporaryFile(string $prefix, string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), $prefix);
        if (! $path) {
            throw new RuntimeException('Unable to create a secure temporary SSH file.');
        }
        chmod($path, 0600);
        file_put_contents($path, $contents, LOCK_EX);

        return $path;
    }

    private function temporaryAskpass(string $secret): string
    {
        return $this->temporaryFile('opscore-ssh-askpass-', "#!/bin/sh\nexec /usr/bin/printf '%s\\n' ".escapeshellarg($secret)."\n");
    }

    private function markFailed(DatabaseServerTunnel $tunnel, Throwable $exception): void
    {
        $code = $exception instanceof SshTunnelUnavailableException ? $exception->reason : $this->sshFailureCode($exception);
        $attempt = min(max(0, (int) $tunnel->restart_count), count((array) config('database_monitor.tunnel_backoff_seconds', [5, 15, 30, 60])) - 1);
        $delay = (int) ((array) config('database_monitor.tunnel_backoff_seconds', [5, 15, 30, 60]))[$attempt];
        $tunnel->update(['current_state' => 'DOWN', 'process_identifier' => null, 'last_checked_at' => now(), 'last_failure_at' => now(), 'next_retry_at' => now()->addSeconds($delay), 'restart_count' => $tunnel->restart_count + 1, 'last_error_code' => $code, 'last_error_message' => $this->safeError($exception)]);
        $gatewayStatus = $code === 'SSH_HOST_KEY_MISMATCH' ? 'HOST_KEY_CHANGED' : (in_array($code, ['SSH_BASTION_UNREACHABLE', 'SSH_AUTHENTICATION_FAILED'], true) ? 'DOWN' : 'UNKNOWN');
        $tunnel->gateway()->update(['status' => $gatewayStatus, 'last_checked_at' => now()]);
    }

    private function processIsOwned(DatabaseServerTunnel $tunnel): bool
    {
        if (! $tunnel->process_identifier) {
            return false;
        }
        if (isset($this->processes[$tunnel->id])) {
            return $this->processes[$tunnel->id]['process']->isRunning();
        }
        $command = $this->processCommand((int) $tunnel->process_identifier);

        return $command !== null && str_contains($command, '127.0.0.1:'.$tunnel->local_port.':'.$tunnel->remote_db_host.':'.$tunnel->remote_db_port);
    }

    private function processCommand(int $pid): ?string
    {
        if ($pid <= 1) {
            return null;
        }
        $process = new Process(['ps', '-p', (string) $pid, '-o', 'command=']);
        $process->setTimeout(2);
        $process->run();

        return $process->isSuccessful() ? trim($process->getOutput()) : null;
    }

    private function stopOwnedProcess(DatabaseServerTunnel $tunnel): void
    {
        if (! $tunnel->process_identifier || ! $this->processIsOwned($tunnel)) {
            return;
        }
        $killer = new Process(['kill', '-TERM', (string) $tunnel->process_identifier]);
        $killer->setTimeout(2);
        $killer->run();
    }

    private function databaseFailureCode(Throwable $exception): string
    {
        $message = strtolower($exception->getMessage());
        if (str_contains($message, 'access denied') || str_contains($message, 'authentication failed') || str_contains($message, 'password')) {
            return 'DATABASE_AUTHENTICATION_FAILED';
        }
        if (str_contains($message, 'timed out') || str_contains($message, 'connection refused') || str_contains($message, 'no route') || str_contains($message, 'could not connect')) {
            return 'PRIVATE_DB_HOST_UNREACHABLE';
        }

        return 'DATABASE_CONNECTION_FAILED';
    }

    private function sshFailureCode(Throwable $exception): string
    {
        $message = strtolower($exception->getMessage());
        if (str_contains($message, 'permission denied') || str_contains($message, 'authentication failed') || str_contains($message, 'publickey') || str_contains($message, 'password')) {
            return 'SSH_AUTHENTICATION_FAILED';
        }
        if (str_contains($message, 'could not resolve hostname') || str_contains($message, 'connection timed out') || str_contains($message, 'connection refused') || str_contains($message, 'no route')) {
            return 'SSH_BASTION_UNREACHABLE';
        }

        return 'SSH_TUNNEL_FAILED';
    }

    private function safeError(Throwable $exception): string
    {
        return mb_substr(preg_replace('/(?:-----BEGIN [^-]+-----).*?(?:-----END [^-]+-----)/s', '[redacted credential]', $exception->getMessage()) ?: 'SSH operation failed.', 0, 1000);
    }
}
