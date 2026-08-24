# OpsCore Deployment Manager operations

Deployment Manager executes only registered projects under `DEPLOYMENT_ALLOWED_ROOTS`. Run its queue with a dedicated unprivileged operating-system account that owns only those application paths:

```bash
php artisan queue:work --queue=deployments --tries=1 --timeout=3600
```

Keep that worker under the existing service supervisor. Do not run it as root and do not grant unrestricted `sudo`. The worker needs the configured Git, PHP, Composer, npm, and PM2 binaries only when a registered technology profile uses them.

For private Git over SSH, provision the Git host key in the worker account's `known_hosts`. OpsCore deliberately uses `StrictHostKeyChecking=yes`. For HTTPS tokens, a temporary `GIT_ASKPASS` helper receives the encrypted-at-rest token through process environment, never through the repository URL or command arguments.

Production migrations are fail-closed while the application is bound to `NullDeploymentBackupProvider`. Integrate an external provider by implementing `DeploymentBackupProviderContract`; its backup call must return only after it has verified a recoverable backup. An environment flag alone does not bypass this control. Deployment Manager never runs `migrate:fresh`, `migrate:refresh`, `db:wipe`, `git reset --hard`, automatic database rollback, or user-supplied shell commands.

Remote SSH execution, systemd reloads, and atomic releases stay blocked until a separately provisioned, host-key-verified deployment agent and release-root contract are available. A project can be registered for planning, but the preflight will refuse unsafe execution.
