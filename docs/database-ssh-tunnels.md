# OpsCore private database monitoring

OpsCore supports `DIRECT` and `SSH_TUNNEL` database connections. The browser only submits validated configuration; SSH and database connections are made by Laravel on the monitoring host.

## Runtime

Run the dedicated manager as the same service account that runs the Laravel workers:

```text
php artisan database:tunnels:manage
```

The manager is intentionally long-running. It starts only configured, host-key-verified tunnels, binds every forward to `127.0.0.1`, records tunnel state in `database_server_tunnels`, and retries failures with the configured backoff. Do not run it from a web request and do not run `--once` under a scheduler, because a one-shot process cannot own a persistent tunnel safely.

The repository does not contain an existing Supervisor, systemd, Docker, or PM2 process definition, so deployment must register the command with the process supervisor already used by the host. A Supervisor-style example is:

```ini
[program:opscore-database-tunnels]
command=/usr/bin/php /var/www/opscore/artisan database:tunnels:manage
directory=/var/www/opscore
user=opscore
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
stdout_logfile=/var/log/opscore/database-tunnels.log
stderr_logfile=/var/log/opscore/database-tunnels-error.log
```

The application does not require `sudo` and never accepts an SSH command string or arbitrary SSH options from the browser.

## Credentials and host keys

Database passwords are stored in `monitored_database_servers.encrypted_password`. SSH credentials, optional key passphrases, private-key paths, and trusted host-key material are encrypted in `ssh_gateways`. A private-key path is resolved on the OpsCore server (never on the user's computer) and must point to a readable file. API responses expose gateway identity, status, and fingerprint only; they never expose those encrypted values or raw process arguments.

Before a tunnel can start, an administrator must inspect the bastion fingerprint and explicitly trust it. A later fingerprint mismatch stops the tunnel and records `SSH_HOST_KEY_MISMATCH`.

The registration form also provides **Test SSH Jumper**. It performs a backend-only host-key and SSH authentication test without saving the gateway. The test does not trust the fingerprint permanently; save the gateway and explicitly trust the fingerprint before monitoring starts.

## Failure domains

Tunnel failures remain separate from database health. Examples include `SSH_BASTION_UNREACHABLE`, `SSH_AUTHENTICATION_FAILED`, `SSH_HOST_KEY_MISMATCH`, `SSH_TUNNEL_FAILED`, `PRIVATE_DB_HOST_UNREACHABLE`, and `DATABASE_AUTHENTICATION_FAILED`. When the bastion or tunnel is unavailable, database connectivity and health remain `UNKNOWN`; OpsCore does not report a false database outage.

## Port allocation

The manager allocates an available loopback port under a cache lock and stores it on the tunnel record. Each tunnel has its own local endpoint, and the database resolver uses `127.0.0.1:<allocated-port>` without embedding SSH logic in the MySQL or PostgreSQL adapters.
