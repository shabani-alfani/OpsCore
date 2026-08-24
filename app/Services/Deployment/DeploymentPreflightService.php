<?php

namespace App\Services\Deployment;

use App\Models\DeploymentProject;
use RuntimeException;

class DeploymentPreflightService
{
    public function __construct(private GitRepositoryService $git, private DeploymentBackupProviderContract $backups) {}

    public function inspect(DeploymentProject $project): array
    {
        if ($project->target_mode !== 'LOCAL') {
            throw new RuntimeException('Remote execution is fail-closed until a verified deployment agent is configured for this target. Registration, preview, and audit remain available.');
        }
        if (! is_dir($project->project_path)) {
            throw new RuntimeException('The registered project path does not exist on the OpsCore host.');
        }
        if (! is_dir($project->project_path.'/.git')) {
            throw new RuntimeException('The registered project path is not a Git working tree.');
        }
        if ($project->deployment_strategy === 'ATOMIC') {
            throw new RuntimeException('Atomic deployment requires a pre-provisioned release root and shared resources. This target is not marked as provisioned.');
        }
        if ($project->isProduction() && $project->migration_enabled && $project->backup_before_migration && ! $this->backups->isAvailable()) {
            throw new RuntimeException('Production migration blocked: no verified backup provider is configured.');
        }
        if ($project->monitored_server_id && in_array($project->monitoredServer?->current_status, ['DOWN', 'MAINTENANCE'], true)) {
            throw new RuntimeException('Deployment blocked: the linked Server Monitor target is not available.');
        }
        if ($project->database_server_id && ($project->databaseServer?->connectivity_status === 'DOWN' || in_array($project->databaseServer?->health_status, ['HIGH', 'CRITICAL'], true))) {
            throw new RuntimeException('Deployment blocked: the linked Database Monitor reports an unsafe state.');
        }
        $status = $this->git->run($project, [config('deployment.git_binary'), 'status', '--porcelain'], $project->project_path, 30);
        if (! $status['successful']) {
            throw new RuntimeException('Unable to inspect the deployment working tree.');
        }
        if (trim($status['output']) !== '') {
            throw new RuntimeException('Deployment blocked: the registered working tree contains local changes.');
        }
        $current = $this->git->run($project, [config('deployment.git_binary'), 'rev-parse', 'HEAD'], $project->project_path, 30);
        if (! $current['successful'] || ! preg_match('/^[a-f0-9]{40}$/i', trim($current['output']))) {
            throw new RuntimeException('Unable to determine the current application commit.');
        }
        $free = @disk_free_space($project->project_path);
        if ($free !== false && $free < 100 * 1024 * 1024) {
            throw new RuntimeException('Deployment blocked: less than 100 MB is available on the target filesystem.');
        }

        return ['current_commit' => strtolower(trim($current['output'])), 'disk_free_bytes' => $free === false ? null : (int) $free, 'working_tree_clean' => true, 'server_monitor_status' => $project->monitoredServer?->current_status, 'database_connectivity' => $project->databaseServer?->connectivity_status, 'database_health' => $project->databaseServer?->health_status];
    }
}
