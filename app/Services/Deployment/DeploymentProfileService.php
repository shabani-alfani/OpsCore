<?php

namespace App\Services\Deployment;

use App\Models\DeploymentProject;
use RuntimeException;

class DeploymentProfileService
{
    /** @return array<int,array<string,mixed>> */
    public function plan(DeploymentProject $project): array
    {
        $steps = [
            $this->step('preflight', 'Pre-deployment safety checks', null, 60),
            $this->step('fetch', 'Fetch approved source references', [config('deployment.git_binary'), 'fetch', '--prune', $project->repository_url], 300),
            $this->step('checkout', 'Switch to the resolved commit', [config('deployment.git_binary'), 'checkout', '--detach', '__TARGET_SHA__'], 120),
        ];
        $composer = [config('deployment.composer_binary'), 'install', '--no-interaction', '--no-dev', '--prefer-dist', '--optimize-autoloader'];
        $npm = [config('deployment.npm_binary'), 'ci', '--no-audit', '--no-fund'];
        $build = [config('deployment.npm_binary'), 'run', (string) data_get($project->profile_options, 'build_script', 'build')];
        switch ($project->technology) {
            case 'LARAVEL':
                if ($project->maintenance_mode_enabled) {
                    $steps[] = $this->step('maintenance_on', 'Enable maintenance mode', [config('deployment.php_binary'), 'artisan', 'down', '--retry=60'], 60, false);
                }
                $steps[] = $this->step('composer', 'Install production Composer dependencies', $composer, 900);
                if ($project->migration_enabled && $project->backup_before_migration) {
                    $steps[] = $this->step('backup', 'Create and verify a database backup', null, 1800);
                }
                if ($project->migration_enabled) {
                    $steps[] = $this->step('migrate', 'Run forward-only database migrations', [config('deployment.php_binary'), 'artisan', 'migrate', '--force'], 600);
                }
                $steps[] = $this->step('config_cache', 'Rebuild Laravel configuration cache', [config('deployment.php_binary'), 'artisan', 'config:cache'], 120);
                $steps[] = $this->step('route_cache', 'Rebuild Laravel route cache', [config('deployment.php_binary'), 'artisan', 'route:cache'], 120);
                $steps[] = $this->step('view_cache', 'Rebuild Laravel view cache', [config('deployment.php_binary'), 'artisan', 'view:cache'], 120);
                if ($project->queue_system === 'HORIZON') {
                    $steps[] = $this->step('queue_restart', 'Terminate Horizon for supervisor restart', [config('deployment.php_binary'), 'artisan', 'horizon:terminate'], 60);
                } elseif ($project->queue_system === 'LARAVEL_QUEUE') {
                    $steps[] = $this->step('queue_restart', 'Restart Laravel queue workers', [config('deployment.php_binary'), 'artisan', 'queue:restart'], 60);
                }
                if ($project->maintenance_mode_enabled) {
                    $steps[] = $this->step('maintenance_off', 'Disable maintenance mode', [config('deployment.php_binary'), 'artisan', 'up'], 60, false);
                }
                break;
            case 'NEXTJS': case 'ANGULAR': case 'NODEJS':
                $steps[] = $this->step('dependencies', 'Install locked Node dependencies', $npm, 900);
                $steps[] = $this->step('build', 'Build approved application profile', $build, 1200);
                if ($project->process_manager === 'PM2') {
                    $steps[] = $this->step('process_reload', 'Reload the registered PM2 process', [config('deployment.pm2_binary'), 'reload', (string) $project->process_name, '--update-env'], 120);
                    $steps[] = $this->step('process_verify', 'Verify the registered PM2 process', [config('deployment.pm2_binary'), 'describe', (string) $project->process_name], 60);
                }
                break;
            case 'GENERIC_PHP': $steps[] = $this->step('composer', 'Install production Composer dependencies', $composer, 900);
                break;
            case 'STATIC_FRONTEND': break;
            default: throw new RuntimeException('No approved deployment profile exists for this technology.');
        }
        if ($project->process_manager === 'SYSTEMD') {
            throw new RuntimeException('Systemd reload is not enabled because no allow-listed service-control agent is configured.');
        }
        $steps[] = $this->step('health', 'Verify application health and observation window', null, max(30, $project->observation_seconds + 30));

        return array_values($steps);
    }

    /** @return array<int,array<string,mixed>> */
    public function rollbackPlan(DeploymentProject $project): array
    {
        $safe = $project->replicate();
        $safe->migration_enabled = false;
        $safe->backup_before_migration = false;

        return $this->plan($safe);
    }

    private function step(string $key, string $name, ?array $command, int $timeout, bool $stop = true): array
    {
        return ['key' => $key, 'name' => $name, 'command' => $command, 'timeout' => $timeout, 'stop_on_failure' => $stop];
    }
}
