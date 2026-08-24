<?php

namespace App\Services\DatabaseMonitoring;

use App\Models\MonitoredDatabaseServer;
use PDO;
use RuntimeException;

class DatabaseConnectionFactory
{
    public function __construct(private DatabaseConnectionResolver $resolver) {}

    public function connect(MonitoredDatabaseServer $server): PDO
    {
        return $this->connectAt($server, ...$this->resolver->resolve($server));
    }

    public function connectAt(MonitoredDatabaseServer $server, string $host, int $port): PDO
    {
        $password = $server->monitoringPassword();
        if ($server->engine === 'POSTGRESQL') {
            $dsn = sprintf('pgsql:host=%s;port=%d;dbname=%s;connect_timeout=%d;sslmode=%s', $host, $port, $server->default_database ?: 'postgres', $server->connection_timeout_seconds, $server->ssl_mode);
        } elseif ($server->engine === 'MYSQL') {
            $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $host, $port, $server->default_database ?: 'information_schema');
        } else {
            throw new RuntimeException('Unsupported database engine.');
        }

        return new PDO($dsn, $server->username, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => $server->connection_timeout_seconds, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
    }
}
