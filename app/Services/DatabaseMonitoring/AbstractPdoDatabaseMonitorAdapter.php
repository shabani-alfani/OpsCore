<?php

namespace App\Services\DatabaseMonitoring;

use App\Models\MonitoredDatabaseServer;
use PDO;
use Throwable;

abstract class AbstractPdoDatabaseMonitorAdapter implements DatabaseMonitorAdapter
{
    public function __construct(protected DatabaseConnectionFactory $connections) {}

    protected function connect(MonitoredDatabaseServer $server): PDO
    {
        return $this->connections->connect($server);
    }

    protected function one(PDO $pdo, string $query): array
    {
        $row = $pdo->query($query)->fetch();

        return $row ?: [];
    }

    protected function rows(PDO $pdo, string $query): array
    {
        return $pdo->query($query)->fetchAll();
    }

    protected function safe(callable $callback, mixed $fallback = null): mixed
    {
        try {
            return $callback();
        } catch (Throwable) {
            return $fallback;
        }
    }

    protected function elapsed(int $startedAt): int
    {
        return max(1, (int) round((hrtime(true) - $startedAt) / 1_000_000));
    }

    protected function failure(int $startedAt, Throwable $exception): array
    {
        $transportError = $exception instanceof SshTunnelUnavailableException ? $exception->reason : null;
        $failureCode = $transportError ?: $this->failureCode($exception);

        return ['connection_success' => false, 'connection_latency_ms' => $this->elapsed($startedAt), 'connectivity_status' => $transportError ? 'UNKNOWN' : 'DOWN', 'error_message' => mb_substr($exception->getMessage(), 0, 1000), 'transport_error' => $transportError, 'failure_code' => $failureCode, 'metrics' => []];
    }

    private function failureCode(Throwable $exception): string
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
}
