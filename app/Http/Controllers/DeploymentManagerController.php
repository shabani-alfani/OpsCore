<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreDeploymentCredentialRequest;
use App\Http\Requests\StoreDeploymentProjectRequest;
use App\Http\Requests\StoreDeploymentSshTargetRequest;
use App\Http\Requests\TestSshGatewayRequest;
use App\Jobs\ExecuteDeployment;
use App\Models\Deployment;
use App\Models\DeploymentCredential;
use App\Models\DeploymentProject;
use App\Models\ManagedTunnel;
use App\Models\MonitoredDatabaseServer;
use App\Models\MonitoredServer;
use App\Models\SshGateway;
use App\Services\DatabaseMonitoring\SshGatewayService;
use App\Services\DatabaseMonitoring\SshTunnelManager;
use App\Services\Deployment\DeploymentAuditService;
use App\Services\Deployment\DeploymentProfileService;
use App\Services\Deployment\GitRepositoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class DeploymentManagerController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', DeploymentProject::class);
        $owner = $request->user()->id;
        $projects = DeploymentProject::query()->where('created_by', $owner)->with(['monitoredServer:id,name', 'deployments' => fn ($q) => $q->latest()->limit(1)])->latest()->get();
        $deployments = Deployment::query()->whereHas('project', fn ($q) => $q->where('created_by', $owner))->with('project:id,name,environment')->latest()->limit(50)->get();

        return response(view('deployment-manager', ['projects' => $projects, 'deployments' => $deployments,
            'servers' => MonitoredServer::query()->where('created_by', $owner)->where('is_active', true)->orderBy('name')->get(),
            'databaseServers' => MonitoredDatabaseServer::query()->where('created_by', $owner)->where('is_active', true)->orderBy('name')->get(),
            'gateways' => SshGateway::query()->where('created_by', $owner)->orderBy('name')->get(),
            'tunnels' => ManagedTunnel::query()->where('created_by', $owner)->orderBy('name')->get(),
            'credentials' => DeploymentCredential::query()->where('created_by', $owner)->orderBy('name')->get(['id', 'name', 'credential_type', 'username', 'last_used_at']),
            'summary' => ['projects' => $projects->count(), 'production' => $projects->where('environment', 'PRODUCTION')->count(), 'running' => $deployments->whereIn('status', Deployment::ACTIVE_STATUSES)->count(), 'failed' => $deployments->where('status', 'FAILED')->count()],
        ]));
    }

    public function store(StoreDeploymentProjectRequest $request, DeploymentAuditService $audit): JsonResponse
    {
        Gate::authorize('create', DeploymentProject::class);
        $data = $this->ownedReferences($request, $request->validated());
        $project = DeploymentProject::create(['created_by' => $request->user()->id, ...$data]);
        $audit->record($project, null, $request->user(), 'PROJECT_REGISTERED', ['environment' => $project->environment, 'technology' => $project->technology]);

        return response()->json(['message' => 'Deployment project registered.', 'project' => $this->projectPayload($project)], 201);
    }

    public function show(DeploymentProject $project): JsonResponse
    {
        Gate::authorize('view', $project);
        $project->load(['deployments' => fn ($q) => $q->with('steps')->latest()->limit(50), 'auditEvents' => fn ($q) => $q->latest()->limit(50), 'monitoredServer', 'databaseServer', 'managedTunnel.gateway']);

        return response()->json(['project' => $this->projectPayload($project, true)]);
    }

    public function update(StoreDeploymentProjectRequest $request, DeploymentProject $project, DeploymentAuditService $audit): JsonResponse
    {
        Gate::authorize('update', $project);
        $project->update($this->ownedReferences($request, $request->validated()));
        $audit->record($project, null, $request->user(), 'PROJECT_UPDATED');

        return response()->json(['message' => 'Deployment project updated.', 'project' => $this->projectPayload($project->fresh())]);
    }

    public function destroy(Request $request, DeploymentProject $project, DeploymentAuditService $audit): JsonResponse
    {
        Gate::authorize('delete', $project);
        if ($project->deployments()->whereIn('status', Deployment::ACTIVE_STATUSES)->exists()) {
            return response()->json(['message' => 'An active deployment must finish or be cancelled before this project can be disabled.'], 422);
        }
        $project->update(['status' => 'DISABLED']);
        $audit->record($project, null, $request->user(), 'PROJECT_DISABLED');
        $project->delete();

        return response()->json(['message' => 'Deployment project disabled. History and audit records were retained.']);
    }

    public function storeCredential(StoreDeploymentCredentialRequest $request, DeploymentAuditService $audit): JsonResponse
    {
        Gate::authorize('create', DeploymentCredential::class);
        $data = $request->validated();
        $credential = new DeploymentCredential(['created_by' => $request->user()->id, 'name' => $data['name'], 'credential_type' => $data['credential_type'], 'username' => $data['username'] ?? null]);
        $credential->setSecret($data['secret']);
        $credential->setPassphrase($data['passphrase'] ?? null);
        $credential->save();
        $audit->record(null, null, $request->user(), 'DEPLOYMENT_CREDENTIAL_REGISTERED', ['credential_type' => $credential->credential_type]);

        return response()->json(['message' => 'Credential encrypted and stored.', 'credential' => ['id' => $credential->id, 'name' => $credential->name, 'credential_type' => $credential->credential_type, 'configured' => true]], 201);
    }

    public function testSshTarget(TestSshGatewayRequest $request, SshGatewayService $gateways, SshTunnelManager $manager): JsonResponse
    {
        Gate::authorize('create', DeploymentProject::class);
        $gateway = $gateways->buildForTest($request->user(), $request->validated());
        $result = $manager->testGateway($gateway);

        return response()->json([
            'message' => $result['message'],
            'result' => $result,
        ], $result['success'] ? 200 : 422);
    }

    public function storeSshTarget(StoreDeploymentSshTargetRequest $request, SshGatewayService $gateways, SshTunnelManager $manager, DeploymentAuditService $audit): JsonResponse
    {
        Gate::authorize('create', DeploymentProject::class);
        $data = $request->validated();
        $probe = $gateways->buildForTest($request->user(), $data);
        $result = $manager->testGateway($probe);
        if (! $result['success']) {
            return response()->json(['message' => $result['message'], 'result' => $result], 422);
        }
        if (! hash_equals((string) $result['fingerprint'], (string) $data['trusted_fingerprint'])) {
            return response()->json(['message' => 'The SSH host-key fingerprint changed between testing and registration. The target was not saved.'], 422);
        }

        $gateway = $gateways->resolveFor($request->user(), $data);
        $gateway->forceFill([
            'trusted_host_key' => $probe->trusted_host_key,
            'host_key_type' => $probe->host_key_type,
            'host_key_fingerprint' => $probe->host_key_fingerprint,
            'host_key_verified_at' => now(),
            'host_key_verified_by' => $request->user()->id,
            'status' => 'HEALTHY',
            'last_checked_at' => now(),
        ])->save();
        $audit->record(null, null, $request->user(), 'DEPLOYMENT_SSH_TARGET_REGISTERED', [
            'gateway_id' => $gateway->id,
            'host' => $gateway->host,
            'fingerprint' => $gateway->host_key_fingerprint,
        ]);

        return response()->json([
            'message' => 'SSH deployment target tested, trusted, and registered.',
            'target' => $gateways->safePayload($gateway),
        ], 201);
    }

    public function testRepository(DeploymentProject $project, GitRepositoryService $git, DeploymentAuditService $audit): JsonResponse
    {
        Gate::authorize('update', $project);
        $result = $git->test($project);
        $project->update(['latest_remote_commit' => $result['commit'], 'last_update_check_at' => now()]);
        $audit->record($project, null, request()->user(), 'REPOSITORY_TEST_SUCCEEDED', ['commit' => $result['commit']]);

        return response()->json(['message' => 'Repository connection successful.', 'result' => $result]);
    }

    public function preview(DeploymentProject $project, DeploymentProfileService $profiles, GitRepositoryService $git): JsonResponse
    {
        Gate::authorize('deploy', $project);
        $target = $git->resolve($project);
        $plan = $profiles->plan($project);

        return response()->json(['message' => 'Read-only deployment preview generated.', 'preview' => ['project' => $project->name, 'environment' => $project->environment, 'strategy' => $project->deployment_strategy, 'requested_source' => $project->source_reference, 'resolved_commit' => $target, 'production_confirmation_required' => $project->isProduction(), 'approval_required' => $project->requires_approval, 'steps' => collect($plan)->map(fn ($s, $i) => ['order' => $i + 1, 'key' => $s['key'], 'name' => $s['name'], 'timeout_seconds' => $s['timeout']])->all()]]);
    }

    public function deploy(Request $request, DeploymentProject $project, DeploymentProfileService $profiles, GitRepositoryService $git, DeploymentAuditService $audit): JsonResponse
    {
        Gate::authorize('deploy', $project);
        $request->validate(['production_confirmation' => ['nullable', 'string', 'max:120']]);
        if ($project->isProduction() && $request->input('production_confirmation') !== $project->name) {
            return response()->json(['message' => "Type the exact project name ({$project->name}) to confirm this production deployment.", 'errors' => ['production_confirmation' => ['Production confirmation did not match.']]], 422);
        }
        if ($project->deployments()->whereIn('status', Deployment::ACTIVE_STATUSES)->exists()) {
            return response()->json(['message' => 'A deployment or approval is already active for this project.'], 409);
        }
        $target = $git->resolve($project);
        $plan = $profiles->plan($project);
        $deployment = DB::transaction(fn () => Deployment::create(['deployment_project_id' => $project->id, 'requested_by' => $request->user()->id, 'deployment_number' => 'DPL-'.now()->format('YmdHis').'-'.Str::upper(Str::random(5)), 'deployment_type' => 'DEPLOY', 'status' => $project->requires_approval ? 'WAITING_APPROVAL' : 'QUEUED', 'source_reference' => $project->source_reference, 'target_commit' => $target, 'previous_commit' => $project->current_commit, 'plan' => $plan]));
        $audit->record($project, $deployment, $request->user(), $project->requires_approval ? 'DEPLOYMENT_APPROVAL_REQUESTED' : 'DEPLOYMENT_QUEUED', ['target_commit' => $target]);
        if (! $project->requires_approval) {
            ExecuteDeployment::dispatch($deployment->id);
        }

        return response()->json(['message' => $project->requires_approval ? 'Deployment is waiting for approval.' : 'Deployment queued.', 'deployment' => $this->deploymentPayload($deployment)], 202);
    }

    public function approve(Request $request, Deployment $deployment, DeploymentAuditService $audit): JsonResponse
    {
        $deployment->load('project');
        Gate::authorize('approve', $deployment->project);
        if ($deployment->status !== 'WAITING_APPROVAL') {
            return response()->json(['message' => 'Only a deployment waiting for approval can be approved.'], 422);
        }
        $request->validate(['approval_confirmation' => ['required', 'in:APPROVE']]);
        $deployment->update(['status' => 'QUEUED', 'approved_by' => $request->user()->id]);
        $audit->record($deployment->project, $deployment, $request->user(), 'DEPLOYMENT_APPROVED');
        ExecuteDeployment::dispatch($deployment->id);

        return response()->json(['message' => 'Deployment approved and queued.', 'deployment' => $this->deploymentPayload($deployment->fresh())]);
    }

    public function cancel(Request $request, Deployment $deployment, DeploymentAuditService $audit): JsonResponse
    {
        $deployment->load('project');
        Gate::authorize('deploy', $deployment->project);
        if (! in_array($deployment->status, ['WAITING_APPROVAL', 'QUEUED'], true)) {
            return response()->json(['message' => 'This deployment can no longer be cancelled safely.'], 422);
        }
        $deployment->update(['status' => 'CANCELLED', 'finished_at' => now()]);
        $audit->record($deployment->project, $deployment, $request->user(), 'DEPLOYMENT_CANCELLED');

        return response()->json(['message' => 'Deployment cancelled.', 'deployment' => $this->deploymentPayload($deployment->fresh())]);
    }

    public function deployment(Deployment $deployment): JsonResponse
    {
        $deployment->load(['project', 'steps', 'notifications']);
        Gate::authorize('view', $deployment->project);

        return response()->json(['deployment' => $this->deploymentPayload($deployment, true)]);
    }

    public function rollback(Request $request, Deployment $deployment, DeploymentProfileService $profiles, DeploymentAuditService $audit): JsonResponse
    {
        $deployment->load('project');
        Gate::authorize('rollback', $deployment->project);
        if ($deployment->status !== 'SUCCEEDED' || ! $deployment->previous_commit) {
            return response()->json(['message' => 'This deployment has no verified application commit to roll back to.'], 422);
        }
        if ($deployment->project->isProduction() && $request->input('production_confirmation') !== $deployment->project->name) {
            return response()->json(['message' => 'Type the exact project name to confirm this production rollback.'], 422);
        }
        if ($deployment->project->deployments()->whereIn('status', Deployment::ACTIVE_STATUSES)->exists()) {
            return response()->json(['message' => 'Another deployment is active for this project.'], 409);
        }
        $rollback = Deployment::create(['deployment_project_id' => $deployment->project->id, 'requested_by' => $request->user()->id, 'rollback_of_id' => $deployment->id, 'deployment_number' => 'RBK-'.now()->format('YmdHis').'-'.Str::upper(Str::random(5)), 'deployment_type' => 'ROLLBACK', 'status' => 'QUEUED', 'source_reference' => $deployment->previous_commit, 'target_commit' => $deployment->previous_commit, 'previous_commit' => $deployment->target_commit, 'plan' => $profiles->rollbackPlan($deployment->project)]);
        $audit->record($deployment->project, $rollback, $request->user(), 'ROLLBACK_QUEUED', ['rollback_of' => $deployment->deployment_number]);
        ExecuteDeployment::dispatch($rollback->id);

        return response()->json(['message' => 'Application rollback queued. Database migrations will not be reversed automatically.', 'deployment' => $this->deploymentPayload($rollback)], 202);
    }

    private function ownedReferences(Request $request, array $data): array
    {
        $owner = $request->user()->id;
        $references = ['monitored_server_id' => MonitoredServer::class, 'database_server_id' => MonitoredDatabaseServer::class, 'ssh_gateway_id' => SshGateway::class, 'managed_tunnel_id' => ManagedTunnel::class, 'git_credential_id' => DeploymentCredential::class, 'target_credential_id' => DeploymentCredential::class];
        foreach ($references as $key => $model) {
            if (! empty($data[$key]) && ! $model::query()->whereKey($data[$key])->where('created_by', $owner)->exists()) {
                abort(403, 'A selected linked resource is not available to this user.');
            }
        }

        return $data;
    }

    private function projectPayload(DeploymentProject $project, bool $details = false): array
    {
        $data = $project->toArray();
        $data['git_credential_configured'] = (bool) $project->git_credential_id;
        $data['target_credential_configured'] = (bool) $project->target_credential_id;
        unset($data['git_credential'], $data['target_credential']);
        if (! $details) {
            unset($data['audit_events']);
        }

        return $data;
    }

    private function deploymentPayload(Deployment $deployment, bool $details = false): array
    {
        $data = $deployment->toArray();
        if (! $details) {
            unset($data['plan']);
        }

        return $data;
    }
}
