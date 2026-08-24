<?php

namespace App\Providers;

use App\Models\DeploymentCredential;
use App\Models\DeploymentProject;
use App\Models\FileServer;
use App\Models\FileSyncJob;
use App\Models\FileTransfer;
use App\Models\FileTransferSchedule;
use App\Models\ManagedTunnel;
use App\Models\MonitoredDatabaseServer;
use App\Models\MonitoredServer;
use App\Models\SiteMonitor;
use App\Models\SslMonitor;
use App\Models\Task;
use App\Policies\DeploymentCredentialPolicy;
use App\Policies\DeploymentProjectPolicy;
use App\Policies\FileServerPolicy;
use App\Policies\FileSyncJobPolicy;
use App\Policies\FileTransferPolicy;
use App\Policies\FileTransferSchedulePolicy;
use App\Policies\ManagedTunnelPolicy;
use App\Policies\MonitoredDatabaseServerPolicy;
use App\Policies\MonitoredServerPolicy;
use App\Policies\SiteMonitorPolicy;
use App\Policies\SslMonitorPolicy;
use App\Policies\TaskPolicy;
use App\Services\Deployment\DeploymentBackupProviderContract;
use App\Services\Deployment\DeploymentProcessRunner;
use App\Services\Deployment\DeploymentProcessRunnerContract;
use App\Services\Deployment\NullDeploymentBackupProvider;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(DeploymentProcessRunnerContract::class, DeploymentProcessRunner::class);
        $this->app->bind(DeploymentBackupProviderContract::class, NullDeploymentBackupProvider::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(Task::class, TaskPolicy::class);
        Gate::policy(MonitoredServer::class, MonitoredServerPolicy::class);
        Gate::policy(SslMonitor::class, SslMonitorPolicy::class);
        Gate::policy(SiteMonitor::class, SiteMonitorPolicy::class);
        Gate::policy(MonitoredDatabaseServer::class, MonitoredDatabaseServerPolicy::class);
        Gate::policy(ManagedTunnel::class, ManagedTunnelPolicy::class);
        Gate::policy(DeploymentProject::class, DeploymentProjectPolicy::class);
        Gate::policy(DeploymentCredential::class, DeploymentCredentialPolicy::class);
        Gate::policy(FileServer::class, FileServerPolicy::class);
        Gate::policy(FileTransfer::class, FileTransferPolicy::class);
        Gate::policy(FileSyncJob::class, FileSyncJobPolicy::class);
        Gate::policy(FileTransferSchedule::class, FileTransferSchedulePolicy::class);
    }
}
