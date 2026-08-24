<?php

namespace App\Services\Deployment;

use App\Jobs\ExecuteDeployment;
use App\Models\Deployment;
use App\Models\DeploymentStep;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class DeploymentEngine
{
    public function __construct(private DeploymentProfileService $profiles, private DeploymentPreflightService $preflight, private GitRepositoryService $git, private DeploymentProcessRunnerContract $runner, private DeploymentHealthService $health, private DeploymentBackupProviderContract $backups, private DeploymentAuditService $audit, private DeploymentNotificationService $notifications) {}

    public function execute(Deployment $deployment): void
    {
        $deployment->load('project.gitCredential', 'requester');
        $project = $deployment->project;
        try {
            Cache::lock('deployment-project-'.$project->id, (int) config('deployment.lock_seconds', 3600))->block(1, function () use ($deployment, $project): void {
                if (Deployment::query()->where('deployment_project_id', $project->id)->where('id', '!=', $deployment->id)->where('status', 'RUNNING')->exists()) {
                    throw new RuntimeException('Another deployment is already running for this project.');
                }
                $deployment->update(['status' => 'RUNNING', 'started_at' => now()]);
                $this->audit->record($project, $deployment, $deployment->requester, 'DEPLOYMENT_STARTED');
                $this->notifications->send($deployment->fresh('project'), 'STARTED');
                $plan = $deployment->plan ?: $this->profiles->plan($project);
                if ($deployment->steps()->doesntExist()) {
                    foreach ($plan as $order => $item) {
                        DeploymentStep::create(['deployment_id' => $deployment->id, 'step_key' => $item['key'], 'step_name' => $item['name'], 'execution_order' => $order + 1, 'status' => 'PENDING', 'command_display' => $item['command'] ? implode(' ', array_map(fn ($v) => $v === '__TARGET_SHA__' ? '[resolved commit]' : (basename((string) $v) === (string) $v ? $v : basename((string) $v)), $item['command'])) : null, 'stop_on_failure' => $item['stop_on_failure'], 'timeout_seconds' => $item['timeout']]);
                    }
                }
                foreach ($deployment->steps()->get() as $step) {
                    $this->executeStep($deployment, $step, $plan[$step->execution_order - 1]);
                }
                $deployment->refresh();
                $duration = $deployment->started_at ? $deployment->started_at->diffInSeconds(now()) : 0;
                $deployment->update(['status' => $deployment->deployment_type === 'ROLLBACK' ? 'ROLLED_BACK' : 'SUCCEEDED', 'finished_at' => now(), 'duration_seconds' => $duration]);
                $project->update(['current_commit' => $deployment->target_commit, 'last_success_at' => now()]);
                $this->audit->record($project, $deployment, $deployment->requester, $deployment->deployment_type === 'ROLLBACK' ? 'ROLLBACK_SUCCEEDED' : 'DEPLOYMENT_SUCCEEDED');
                $this->notifications->send($deployment->fresh('project'), $deployment->deployment_type === 'ROLLBACK' ? 'ROLLED_BACK' : 'SUCCEEDED');
            });
        } catch (LockTimeoutException) {
            $this->fail($deployment, 'PROJECT_LOCKED', 'Another deployment currently owns the project lock.');
        } catch (Throwable $exception) {
            $this->fail($deployment, 'DEPLOYMENT_FAILED', $exception->getMessage());
        }
    }

    private function executeStep(Deployment $deployment, DeploymentStep $step, array $definition): void
    {
        $project = $deployment->project;
        $started = now();
        $step->update(['status' => 'RUNNING', 'started_at' => $started]);
        try {
            if ($step->step_key === 'preflight') {
                $metrics = $this->preflight->inspect($project);
                $target = $deployment->target_commit ?: $this->git->resolve($project);
                $deployment->update(['previous_commit' => $metrics['current_commit'], 'target_commit' => $target, 'pre_metrics' => $metrics]);
                $result = ['successful' => true, 'exit_code' => 0, 'output' => 'Preflight passed. Clean worktree, approved path, sufficient disk, target '.$target.'.', 'error' => ''];
            } elseif ($step->step_key === 'backup') {
                $backup = $this->backups->createVerifiedBackup($deployment);
                $deployment->update(['pre_metrics' => [...($deployment->pre_metrics ?? []), 'backup' => $backup]]);
                $result = ['successful' => true, 'exit_code' => 0, 'output' => 'Backup provider confirmed a verified recovery point.', 'error' => ''];
            } elseif ($step->step_key === 'health') {
                $health = $this->health->verify($project);
                $deployment->update(['post_metrics' => ['health' => $health]]);
                $result = ['successful' => true, 'exit_code' => 0, 'output' => $health['message'], 'error' => ''];
            } else {
                $command = array_map(fn ($part) => $part === '__TARGET_SHA__' ? (string) $deployment->fresh()->target_commit : $part, $definition['command']);
                $result = str_starts_with($step->step_key, 'fetch') || $step->step_key === 'checkout' ? $this->git->run($project, $command, $project->project_path, $definition['timeout']) : $this->runner->run($command, $project->project_path, $definition['timeout']);
            }
            $step->update(['status' => $result['successful'] ? 'SUCCEEDED' : 'FAILED', 'finished_at' => now(), 'duration_seconds' => $started->diffInSeconds(now()), 'exit_code' => $result['exit_code'], 'sanitized_output' => $result['output'], 'sanitized_error' => $result['error']]);
            if (! $result['successful'] && $step->stop_on_failure) {
                throw new RuntimeException($result['error'] ?: "Deployment step {$step->step_name} failed.");
            }
        } catch (Throwable $exception) {
            $step->update(['status' => 'FAILED', 'finished_at' => now(), 'duration_seconds' => $started->diffInSeconds(now()), 'sanitized_error' => mb_substr($exception->getMessage(), 0, 200000)]);
            throw $exception;
        }
    }

    private function fail(Deployment $deployment, string $code, string $summary): void
    {
        $deployment->refresh();
        if (in_array($deployment->status, Deployment::FINAL_STATUSES, true)) {
            return;
        }
        $deployment->update(['status' => 'FAILED', 'error_code' => $code, 'error_summary' => mb_substr($summary, 0, 10000), 'finished_at' => now(), 'duration_seconds' => $deployment->started_at?->diffInSeconds(now())]);
        $this->audit->record($deployment->project, $deployment, $deployment->requester, 'DEPLOYMENT_FAILED', ['error_code' => $code]);
        $this->notifications->send($deployment->fresh('project'), 'FAILED');
        $healthFailed = $deployment->steps()->where('step_key', 'health')->where('status', 'FAILED')->exists();
        if ($deployment->deployment_type === 'DEPLOY' && $healthFailed && $deployment->project->auto_rollback && $deployment->previous_commit) {
            $rollback = Deployment::create(['deployment_project_id' => $deployment->project->id, 'requested_by' => $deployment->requested_by, 'rollback_of_id' => $deployment->id, 'deployment_number' => 'RBK-AUTO-'.now()->format('YmdHis').'-'.Str::upper(Str::random(4)), 'deployment_type' => 'ROLLBACK', 'status' => 'QUEUED', 'source_reference' => $deployment->previous_commit, 'target_commit' => $deployment->previous_commit, 'previous_commit' => $deployment->target_commit, 'plan' => $this->profiles->rollbackPlan($deployment->project)]);
            $this->audit->record($deployment->project, $rollback, $deployment->requester, 'AUTOMATIC_ROLLBACK_QUEUED', ['failed_deployment' => $deployment->deployment_number]);
            ExecuteDeployment::dispatch($rollback->id);
        }
    }
}
