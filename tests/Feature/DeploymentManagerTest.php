<?php

namespace Tests\Feature;

use App\Jobs\ExecuteDeployment;
use App\Models\Deployment;
use App\Models\DeploymentCredential;
use App\Models\DeploymentProject;
use App\Models\SshGateway;
use App\Models\User;
use App\Services\DatabaseMonitoring\SshTunnelManager;
use App\Services\Deployment\GitRepositoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Queue;
use Mockery\MockInterface;
use Tests\TestCase;

class DeploymentManagerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['deployment.allowed_roots' => ['/var/www', '/srv/apps']]);
    }

    public function test_authenticated_user_can_open_deployment_manager(): void
    {
        $this->actingAs(User::factory()->create())->get('/deployment-manager')->assertOk()->assertSee('Deployment Manager')->assertSee('Register Project');
    }

    public function test_credential_is_encrypted_and_secret_is_never_returned(): void
    {
        $user = User::factory()->create();
        $secret = 'ghp_super_secret_value';
        $response = $this->actingAs($user)->postJson('/deployment-manager/credentials', ['name' => 'GitHub deploy', 'credential_type' => 'GIT_TOKEN', 'username' => 'deploy', 'secret' => $secret]);
        $response->assertCreated()->assertJsonMissing(['secret' => $secret])->assertJsonPath('credential.configured', true);
        $credential = DeploymentCredential::firstOrFail();
        $this->assertNotSame($secret, $credential->getRawOriginal('encrypted_secret'));
        $this->assertSame($secret, Crypt::decryptString($credential->getRawOriginal('encrypted_secret')));
        $this->assertArrayNotHasKey('encrypted_secret', $credential->toArray());
    }

    public function test_project_registration_rejects_traversal_and_embedded_repository_credentials(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->postJson('/deployment-projects', $this->validProject(['project_path' => '/var/www/../etc', 'repository_url' => 'https://token@github.com/acme/app.git']))->assertUnprocessable()->assertJsonValidationErrors(['project_path', 'repository_url']);
    }

    public function test_user_cannot_link_another_users_credential(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $credential = new DeploymentCredential(['created_by' => $other->id, 'name' => 'Private', 'credential_type' => 'GIT_TOKEN']);
        $credential->setSecret('secret');
        $credential->save();
        $this->actingAs($owner)->postJson('/deployment-projects', $this->validProject(['repository_visibility' => 'PRIVATE', 'git_credential_id' => $credential->id]))->assertUnprocessable()->assertJsonValidationErrors('git_credential_id');
    }

    public function test_user_can_test_and_register_a_verified_ssh_deployment_target_by_key_path(): void
    {
        $user = User::factory()->create();
        $keyPath = tempnam(sys_get_temp_dir(), 'opscore-test-key-');
        file_put_contents($keyPath, 'test-private-key');
        chmod($keyPath, 0600);
        $fingerprint = 'SHA256:'.base64_encode(str_repeat('a', 32));
        $this->mock(SshTunnelManager::class, function (MockInterface $mock) use ($fingerprint): void {
            $mock->shouldReceive('testGateway')->twice()->andReturnUsing(function (SshGateway $gateway) use ($fingerprint): array {
                $gateway->trusted_host_key = 'target.example.test ssh-ed25519 AAAATEST';
                $gateway->host_key_type = 'ssh-ed25519';
                $gateway->host_key_fingerprint = $fingerprint;
                $gateway->host_key_verified_at = now();

                return ['success' => true, 'latency_ms' => 12, 'message' => 'SSH connection succeeded.', 'fingerprint' => $fingerprint, 'failure_code' => null];
            });
        });
        $payload = ['ssh_gateway_name' => 'Production Web 01', 'ssh_host' => 'target.example.test', 'ssh_port' => 2222, 'ssh_username' => 'deployer', 'ssh_authentication_method' => 'PRIVATE_KEY', 'ssh_credential_path' => $keyPath];

        try {
            $this->actingAs($user)->postJson('/deployment-manager/ssh-targets/test', $payload)->assertOk()->assertJsonPath('result.fingerprint', $fingerprint);
            $response = $this->actingAs($user)->postJson('/deployment-manager/ssh-targets', [...$payload, 'trusted_fingerprint' => $fingerprint])->assertCreated()->assertJsonPath('target.name', 'Production Web 01')->assertJsonPath('target.host_key_fingerprint', $fingerprint);
            $gateway = SshGateway::findOrFail($response->json('target.id'));
            $this->assertSame($keyPath, $gateway->credentialPath());
            $this->assertTrue($gateway->isHostKeyVerified());
            $this->assertArrayNotHasKey('encrypted_credential_path', $response->json('target'));
        } finally {
            @unlink($keyPath);
        }
    }

    public function test_direct_ssh_project_rejects_an_unverified_target(): void
    {
        $user = User::factory()->create();
        $gateway = new SshGateway(['created_by' => $user->id, 'name' => 'Unverified target', 'host' => 'target.example.test', 'port' => 22, 'username' => 'deployer', 'authentication_method' => 'PRIVATE_KEY', 'status' => 'UNKNOWN']);
        $gateway->setCredential('private-key');
        $gateway->save();

        $this->actingAs($user)->postJson('/deployment-projects', $this->validProject(['target_mode' => 'SSH_DIRECT', 'ssh_gateway_id' => $gateway->id]))->assertUnprocessable()->assertJsonValidationErrors('ssh_gateway_id');
    }

    public function test_production_deployment_requires_exact_typed_confirmation_and_queues_exact_commit(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $project = DeploymentProject::create(['created_by' => $user->id, ...$this->projectAttributes(['environment' => 'PRODUCTION'])]);
        $this->mock(GitRepositoryService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('resolve')->andReturn(str_repeat('a', 40));
        });
        $this->actingAs($user)->postJson("/deployment-projects/{$project->id}/deploy", ['production_confirmation' => 'wrong'])->assertUnprocessable();
        $this->actingAs($user)->postJson("/deployment-projects/{$project->id}/deploy", ['production_confirmation' => $project->name])->assertStatus(202)->assertJsonPath('deployment.status', 'QUEUED')->assertJsonPath('deployment.target_commit', str_repeat('a', 40));
        Queue::assertPushed(ExecuteDeployment::class);
        $this->assertDatabaseCount('deployments', 1);
    }

    public function test_duplicate_active_deployment_is_rejected(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $project = DeploymentProject::create(['created_by' => $user->id, ...$this->projectAttributes()]);
        Deployment::create(['deployment_project_id' => $project->id, 'requested_by' => $user->id, 'deployment_number' => 'DPL-1', 'status' => 'RUNNING', 'source_reference' => 'main']);
        $this->actingAs($user)->postJson("/deployment-projects/{$project->id}/deploy")->assertConflict();
        Queue::assertNothingPushed();
    }

    public function test_approval_flow_does_not_dispatch_until_approved(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $project = DeploymentProject::create(['created_by' => $user->id, ...$this->projectAttributes(['requires_approval' => true])]);
        $this->mock(GitRepositoryService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('resolve')->andReturn(str_repeat('b', 40));
        });
        $created = $this->actingAs($user)->postJson("/deployment-projects/{$project->id}/deploy")->assertStatus(202)->assertJsonPath('deployment.status', 'WAITING_APPROVAL');
        Queue::assertNothingPushed();
        $id = $created->json('deployment.id');
        $this->actingAs($user)->postJson("/deployments/{$id}/approve", ['approval_confirmation' => 'APPROVE'])->assertOk()->assertJsonPath('deployment.status', 'QUEUED');
        Queue::assertPushed(ExecuteDeployment::class);
    }

    public function test_rollback_queues_previous_application_commit_without_database_rollback_command(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $project = DeploymentProject::create(['created_by' => $user->id, ...$this->projectAttributes(['technology' => 'LARAVEL', 'migration_enabled' => true])]);
        $deployment = Deployment::create(['deployment_project_id' => $project->id, 'requested_by' => $user->id, 'deployment_number' => 'DPL-OK', 'status' => 'SUCCEEDED', 'source_reference' => 'main', 'previous_commit' => str_repeat('c', 40), 'target_commit' => str_repeat('d', 40)]);
        $response = $this->actingAs($user)->postJson("/deployments/{$deployment->id}/rollback")->assertStatus(202)->assertJsonPath('deployment.target_commit', str_repeat('c', 40));
        $commands = collect($response->json('deployment.plan'))->pluck('command')->flatten()->filter()->implode(' ');
        $this->assertStringNotContainsString('migrate:rollback', $commands);
        Queue::assertPushed(ExecuteDeployment::class);
    }

    private function validProject(array $overrides = []): array
    {
        return [...$this->projectAttributes(), ...$overrides];
    }

    private function projectAttributes(array $overrides = []): array
    {
        return [...['name' => 'Ops Portal', 'description' => null, 'environment' => 'STAGING', 'technology' => 'STATIC_FRONTEND', 'status' => 'ACTIVE', 'target_mode' => 'LOCAL', 'project_path' => '/var/www/ops-portal', 'repository_url' => 'https://github.com/acme/ops-portal.git', 'repository_provider' => 'GITHUB', 'repository_visibility' => 'PUBLIC', 'source_type' => 'BRANCH', 'source_reference' => 'main', 'deployment_strategy' => 'IN_PLACE', 'process_manager' => 'NONE', 'process_name' => null, 'queue_system' => 'NONE', 'health_check_type' => 'NONE', 'health_url' => null, 'expected_http_status' => 200, 'expected_response_text' => null, 'observation_seconds' => 0, 'notification_email' => null, 'notification_phone' => null, 'email_notifications_enabled' => false, 'sms_notifications_enabled' => false, 'maintenance_mode_enabled' => false, 'migration_enabled' => false, 'backup_before_migration' => true, 'auto_rollback' => false, 'requires_approval' => false, 'keep_releases' => 5, 'profile_options' => ['build_script' => 'build']], ...$overrides];
    }
}
