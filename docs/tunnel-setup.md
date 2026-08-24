# OpsCore Tunnel Setup

Tunnel Setup centralizes SSH gateway profiles and loopback-only forwarding for private database and server targets.

## Runtime services

Run the Laravel scheduler as already documented for monitor collection. Run the tunnel manager as a separate supervised, continuously restarted process:

```bash
php artisan tunnels:manage
```

A one-pass health/reconciliation check is available for diagnostics:

```bash
php artisan tunnels:manage --once
```

The manager reconciles `desired_enabled` with the runtime state, allocates an unused local port, starts OpenSSH with argument arrays, verifies the listener, applies backoff after failures, and only binds monitoring endpoints to `127.0.0.1`.

## Security model

- SSH credentials, private-key paths, passphrases, and optional database credentials are encrypted using Laravel Crypt.
- Saved secrets are hidden from models/API responses and excluded from tunnel audit metadata.
- Strict SSH host-key validation is mandatory. A fingerprint must be inspected, verified out-of-band, and explicitly trusted before a tunnel can start.
- Monitoring listeners are loopback-only. Tunnel commands are generated without passwords, private keys, database credentials, or passphrases.
- Temporary browser-managed external DBA access is disabled because this deployment has no approved management interface plus source-restricting firewall helper. The UI clearly directs administrators to Produce Command instead.

## Manual DBA/client access

Use **Actions → Produce Command**, choose a free local port and optionally enter the key path on the administrator's computer. Run the generated command locally.

- MySQL Workbench/DBeaver: Standard TCP/IP, host `127.0.0.1`, generated local port.
- pgAdmin/psql: host `127.0.0.1`, generated local port.
- Private SSH: `ssh -p <local-port> <server-user>@127.0.0.1`.
- HTTP/HTTPS: open the generated loopback URL while the command remains running.

## Process supervisor example

Use the deployment's existing supervisor/systemd standard. The service account must be able to read configured key paths and execute the configured OpenSSH binary. Never grant the web account unrestricted `sudo` or firewall access.
