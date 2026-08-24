# OpsCore SSH tunnel manager

OpsCore uses the operating system OpenSSH client only from the backend. The browser stores structured settings; it never receives an SSH command, a private key, or a database password.

## Required host software

- `/usr/bin/ssh`
- `/usr/bin/ssh-keyscan`
- `/usr/bin/ssh-keygen`
- PHP PDO driver for every monitored engine (`pdo_mysql`, `pdo_pgsql`)
- A service account that can create private files under the system temporary directory and bind loopback TCP ports

The local development host exposes PHP-FPM and `php artisan serve`; no Supervisor, Horizon, or systemd tunnel-worker configuration was detected. Before enabling persistent private-network monitoring in production, run the dedicated manager under the production service supervisor. Do not run it through a web request or grant the web user sudo.

Example systemd service (adapt the deployment path and service account):

```ini
[Unit]
Description=OpsCore database SSH tunnel manager
After=network-online.target

[Service]
Type=simple
User=opscore
WorkingDirectory=/srv/opscore
ExecStart=/usr/bin/php artisan database:tunnels:manage
Restart=always
RestartSec=5
NoNewPrivileges=true
PrivateTmp=true

[Install]
WantedBy=multi-user.target
```

## Safety model

- Tunnel commands are passed to Symfony Process as argument arrays, never a shell command.
- Forwarded ports bind only to `127.0.0.1` and are allocated under a cross-process Laravel lock.
- The manager requires a trusted SSH host-key fingerprint; a changed fingerprint prevents a connection.
- SSH private keys are encrypted in OpsCore, materialized as `0600` temporary files only while an SSH process runs, then removed.
- Password authentication is deliberately unavailable unless a secure non-interactive host integration is added. OpsCore does not use `sshpass` or expose passwords in process arguments.
- The long-running `database:tunnels:manage` command owns persistent SSH processes. Browser start/stop/restart actions only request state changes in the database.

## Operations

1. Register the database with **SSH Tunnel / Bastion Host** selected.
2. Open its Connection tab, inspect the displayed host-key fingerprint, and independently verify it with the bastion administrator.
3. Trust the fingerprint, test SSH, then test the database through the temporary backend tunnel.
4. Start/restart requests are picked up by the supervised manager.

The scheduled database collectors use `127.0.0.1:<allocated-port>` only after the manager records a healthy tunnel. If the bastion/tunnel is unavailable, database connectivity and health remain `UNKNOWN`; OpsCore does not create a misleading `DB_CONNECTION_FAILED` incident.
