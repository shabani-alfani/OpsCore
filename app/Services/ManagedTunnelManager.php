<?php

namespace App\Services;

use App\Models\ManagedTunnel;
use App\Services\DatabaseMonitoring\SshTunnelManager;
use PDO;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

class ManagedTunnelManager
{
    /** @var array<int,array> */
    private array $processes = [];

    public function __construct(private SshTunnelManager $ssh, private TunnelAuditService $audit) {}

    public function requestStart(ManagedTunnel $tunnel): void
    {
        if (! $tunnel->gateway->isHostKeyVerified()) {
            throw new RuntimeException('Inspect and trust the SSH host-key fingerprint before switching this tunnel on.');
        }
        $tunnel->update(['desired_enabled' => true, 'runtime_state' => 'STARTING', 'next_retry_at' => null, 'last_error_code' => null, 'last_error_message' => null]);
    }

    public function requestStop(ManagedTunnel $tunnel): void
    {
        $tunnel->update(['desired_enabled' => false, 'next_retry_at' => null]);
    }

    public function requestRestart(ManagedTunnel $tunnel): void
    {
        if (! $tunnel->gateway->isHostKeyVerified()) {
            throw new RuntimeException('Inspect and trust the SSH host-key fingerprint before restarting this tunnel.');
        }
        $tunnel->update(['desired_enabled' => true, 'runtime_state' => 'RECONNECTING', 'next_retry_at' => null, 'restart_count' => $tunnel->restart_count + 1]);
    }

    public function reconcile(): int
    {
        $handled = 0;
        ManagedTunnel::query()->with('gateway')->orderBy('id')->each(function (ManagedTunnel $tunnel) use (&$handled): void {
            if (! $tunnel->desired_enabled || $tunnel->runtime_state === 'DISABLED') {
                $this->stop($tunnel);

                return;
            }
            if ($tunnel->next_retry_at?->isFuture()) {
                return;
            }
            try {
                $this->ensure($tunnel);
                $handled++;
            } catch (Throwable $exception) {
                $this->failed($tunnel, $exception);
            }
        });

        return $handled;
    }

    public function test(ManagedTunnel $tunnel): array
    {
        $started = hrtime(true);
        $entry = $this->ssh->openForward($tunnel->gateway, $tunnel->target_host, $tunnel->target_port, $tunnel->server_alive_interval, $tunnel->server_alive_count_max, $tunnel->connect_timeout_seconds);
        try {
            $version = null;
            if ($tunnel->tunnel_type === 'DATABASE' && $tunnel->database_username) {
                $driver = $tunnel->service_type === 'POSTGRESQL' ? 'pgsql' : 'mysql';
                $dsn = $driver === 'pgsql' ? "pgsql:host=127.0.0.1;port={$entry['port']};dbname=postgres;connect_timeout={$tunnel->connect_timeout_seconds}" : "mysql:host=127.0.0.1;port={$entry['port']};dbname=information_schema;charset=utf8mb4";
                $pdo = new PDO($dsn, $tunnel->database_username, $tunnel->databaseCredential(), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => $tunnel->connect_timeout_seconds]);
                $pdo->query('SELECT 1')->fetchColumn();
                $version = (string) $pdo->query($driver === 'pgsql' ? 'SHOW server_version' : 'SELECT VERSION()')->fetchColumn();
            }

            return ['success' => true, 'latency_ms' => max(1, (int) round((hrtime(true) - $started) / 1_000_000)), 'version' => $version, 'message' => $version ? 'SSH forwarding and database SELECT 1 succeeded.' : 'SSH forwarding and the private target listener succeeded.'];
        } finally {
            $this->ssh->closeForward($entry);
        }
    }

    private function ensure(ManagedTunnel $tunnel): void
    {
        if ($tunnel->runtime_state === 'RECONNECTING') {
            $this->stop($tunnel, false);
        }
        if (isset($this->processes[$tunnel->id]) && $this->processes[$tunnel->id]['process']->isRunning()) {
            if (! $this->listener((int) $tunnel->runtime_port)) {
                throw new RuntimeException('The SSH process is running but its local forwarding listener is unavailable.');
            }
            $tunnel->update(['runtime_state' => 'ON', 'last_checked_at' => now(), 'last_healthy_at' => now(), 'last_error_code' => null, 'last_error_message' => null]);

            return;
        }
        $this->stop($tunnel, false);
        $entry = $this->ssh->openForward($tunnel->gateway, $tunnel->target_host, $tunnel->target_port, $tunnel->server_alive_interval, $tunnel->server_alive_count_max, $tunnel->connect_timeout_seconds);
        $this->processes[$tunnel->id] = $entry;
        $tunnel->update(['runtime_state' => 'ON', 'runtime_bind_address' => '127.0.0.1', 'runtime_port' => $entry['port'], 'process_identifier' => $entry['process']->getPid(), 'last_started_at' => now(), 'last_checked_at' => now(), 'last_healthy_at' => now(), 'next_retry_at' => null, 'restart_count' => 0, 'last_error_code' => null, 'last_error_message' => null]);
        $this->audit->record($tunnel, null, 'TUNNEL_STARTED', ['bind' => '127.0.0.1', 'port' => $entry['port']]);
    }

    private function stop(ManagedTunnel $tunnel, bool $update = true): void
    {
        if (isset($this->processes[$tunnel->id])) {
            $this->ssh->closeForward($this->processes[$tunnel->id]);
            unset($this->processes[$tunnel->id]);
        } elseif ($tunnel->process_identifier) {
            $this->stopOwnedProcess($tunnel);
        }
        if ($update && ($tunnel->runtime_state !== 'OFF' || $tunnel->runtime_port)) {
            $tunnel->update(['runtime_state' => 'OFF', 'runtime_port' => null, 'process_identifier' => null, 'last_stopped_at' => now()]);
        }
    }

    private function failed(ManagedTunnel $tunnel, Throwable $exception): void
    {
        $delays = (array) config('tunnels.backoff_seconds', [5, 15, 30, 60]);
        $attempt = min($tunnel->restart_count, count($delays) - 1);
        $tunnel->update(['runtime_state' => 'ERROR', 'runtime_port' => null, 'process_identifier' => null, 'last_checked_at' => now(), 'last_failure_at' => now(), 'next_retry_at' => now()->addSeconds((int) $delays[$attempt]), 'restart_count' => $tunnel->restart_count + 1, 'last_error_code' => 'TUNNEL_START_FAILED', 'last_error_message' => mb_substr($exception->getMessage(), 0, 1000)]);
        $this->audit->record($tunnel, null, 'TUNNEL_FAILED', ['error_code' => 'TUNNEL_START_FAILED']);
    }

    private function listener(int $port): bool
    {
        if ($port < 1) {
            return false;
        } $socket = @stream_socket_client("tcp://127.0.0.1:{$port}", $e, $m, .3);
        if (! $socket) {
            return false;
        } fclose($socket);

        return true;
    }

    private function stopOwnedProcess(ManagedTunnel $tunnel): void
    {
        $pid = (int) $tunnel->process_identifier;
        if ($pid <= 1 || ! $tunnel->runtime_port) {
            return;
        }
        $reader = new Process(['ps', '-p', (string) $pid, '-o', 'command=']);
        $reader->setTimeout(2);
        $reader->run();
        if (! $reader->isSuccessful()) {
            return;
        }
        $command = trim($reader->getOutput());
        $forward = '127.0.0.1:'.$tunnel->runtime_port.':'.$tunnel->target_host.':'.$tunnel->target_port;
        $destination = $tunnel->gateway->username.'@'.$tunnel->gateway->host;
        if (! str_contains($command, $forward) || ! str_contains($command, $destination)) {
            return;
        }
        $killer = new Process(['kill', '-TERM', (string) $pid]);
        $killer->setTimeout(2);
        $killer->run();
    }
}
