<?php

namespace Tests\Feature;

use App\Models\DatabaseServerTunnel;
use App\Models\MonitoredDatabaseServer;
use App\Models\SshGateway;
use App\Models\User;
use App\Services\DatabaseMonitoring\DatabaseConnectionResolver;
use App\Services\DatabaseMonitoring\DatabaseHealthEvaluator;
use App\Services\DatabaseMonitoring\DatabaseIncidentService;
use App\Services\DatabaseMonitoring\DatabaseMonitorService;
use App\Services\DatabaseMonitoring\SshTunnelManager;
use App\Services\DatabaseMonitoring\SshTunnelUnavailableException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class DatabaseMonitorTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $overrides = []): array
    {
        return [...['name' => 'Production PostgreSQL', 'engine' => 'POSTGRESQL', 'host' => 'db.example.test', 'port' => 5432, 'username' => 'opscore_monitor', 'password' => 'do-not-store-me', 'default_database' => 'postgres', 'ssl_mode' => 'prefer', 'environment' => 'PRODUCTION', 'fast_interval_seconds' => 60, 'performance_interval_seconds' => 300, 'maintenance_interval_seconds' => 1800, 'connection_timeout_seconds' => 10, 'query_timeout_seconds' => 15, 'monitoring_enabled' => true], ...$overrides];
    }

    public function test_authorized_user_can_register_a_database_server_with_an_encrypted_credential(): void
    {
        $user = User::factory()->create();
        $response = $this->actingAs($user)->postJson('/database-monitors', $this->payload());

        $response->assertCreated()->assertJsonMissing(['encrypted_password'])->assertJsonPath('server.name', 'Production PostgreSQL');
        $server = MonitoredDatabaseServer::firstOrFail();
        $this->assertNotSame('do-not-store-me', $server->getRawOriginal('encrypted_password'));
        $this->assertSame('do-not-store-me', $server->monitoringPassword());
    }

    public function test_registration_rejects_invalid_host_and_port(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->postJson('/database-monitors', $this->payload(['host' => 'bad host!', 'port' => 70000]))->assertUnprocessable()->assertJsonValidationErrors(['host', 'port']);
    }

    public function test_database_server_can_be_registered_without_a_password_when_its_engine_allows_it(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->postJson('/database-monitors', $this->payload(['password' => '']))->assertCreated();

        $this->assertSame('', MonitoredDatabaseServer::firstOrFail()->monitoringPassword());
    }

    public function test_another_user_cannot_view_a_database_monitor(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $server = MonitoredDatabaseServer::factory()->create(['created_by' => $owner->id]);
        $this->actingAs($other)->getJson('/database-monitors/'.$server->id)->assertForbidden();
    }

    public function test_owner_can_trigger_a_database_email_notification(): void
    {
        Mail::fake();
        config(['mail.default' => 'smtp']);
        $owner = User::factory()->create();
        $server = MonitoredDatabaseServer::factory()->create(['created_by' => $owner->id, 'email' => 'alerts@example.test']);

        $this->actingAs($owner)->postJson("/database-monitors/{$server->id}/notifications", [
            'channel' => 'EMAIL',
            'recipient' => 'alerts@example.test',
        ])->assertOk()->assertJsonPath('notification.channel', 'EMAIL')->assertJsonPath('notification.delivery_status', 'SENT');

        $this->assertDatabaseHas('database_alert_events', [
            'database_server_id' => $server->id,
            'type' => 'TEST',
            'channel' => 'EMAIL',
            'recipient' => 'alerts@example.test',
            'delivery_status' => 'SENT',
        ]);
    }

    public function test_database_notification_requires_a_valid_recipient_for_its_channel(): void
    {
        $owner = User::factory()->create();
        $server = MonitoredDatabaseServer::factory()->create(['created_by' => $owner->id]);

        $this->actingAs($owner)->postJson("/database-monitors/{$server->id}/notifications", [
            'channel' => 'SMS',
            'recipient' => 'not-a-phone-number',
        ])->assertUnprocessable()->assertJsonValidationErrors('recipient');
    }

    public function test_authorized_user_can_register_an_ssh_tunnel_database_with_encrypted_gateway_credential(): void
    {
        $user = User::factory()->create();
        $credential = "-----BEGIN PRIVATE KEY-----\nnot-a-real-key\n-----END PRIVATE KEY-----";
        $response = $this->actingAs($user)->postJson('/database-monitors', $this->payload([
            'connection_mode' => 'SSH_TUNNEL',
            'host' => '10.60.82.44',
            'port' => 3306,
            'engine' => 'MYSQL',
            'ssh_gateway_name' => 'Private network gateway',
            'ssh_host' => '41.59.225.53',
            'ssh_port' => 1022,
            'ssh_username' => 'opscore_tunnel',
            'ssh_authentication_method' => 'PRIVATE_KEY',
            'ssh_credential' => $credential,
            'server_alive_interval' => 60,
            'server_alive_count_max' => 3,
            'ssh_connect_timeout_seconds' => 10,
        ]));

        $response->assertCreated()->assertJsonPath('server.connection_mode', 'SSH_TUNNEL')->assertJsonMissing(['encrypted_credential' => $credential, 'trusted_host_key' => $credential]);
        $gateway = SshGateway::firstOrFail();
        $this->assertNotSame($credential, $gateway->getRawOriginal('encrypted_credential'));
        $this->assertSame($credential, $gateway->credential());
        $this->assertDatabaseHas('database_server_tunnels', ['ssh_gateway_id' => $gateway->id, 'remote_db_host' => '10.60.82.44', 'remote_db_port' => 3306, 'local_bind_host' => '127.0.0.1']);
    }

    public function test_ssh_passphrase_is_encrypted_and_not_returned(): void
    {
        $user = User::factory()->create();
        $credential = "-----BEGIN PRIVATE KEY-----\nnot-a-real-key\n-----END PRIVATE KEY-----";
        $passphrase = 'private-key-passphrase';
        $response = $this->actingAs($user)->postJson('/database-monitors', $this->payload([
            'connection_mode' => 'SSH_TUNNEL',
            'ssh_gateway_name' => 'Passphrase gateway',
            'ssh_host' => 'bastion.example.test',
            'ssh_port' => 22,
            'ssh_username' => 'opscore_tunnel',
            'ssh_authentication_method' => 'PRIVATE_KEY',
            'ssh_credential' => $credential,
            'ssh_passphrase' => $passphrase,
        ]));

        $response->assertCreated()->assertJsonMissing([$credential, $passphrase]);
        $gateway = SshGateway::where('name', 'Passphrase gateway')->firstOrFail();
        $this->assertNotSame($passphrase, $gateway->getRawOriginal('encrypted_passphrase'));
        $this->assertSame($passphrase, $gateway->passphrase());
    }

    public function test_ssh_private_key_path_is_encrypted_and_not_returned(): void
    {
        $user = User::factory()->create();
        $path = tempnam(sys_get_temp_dir(), 'opscore-test-key-');
        file_put_contents($path, "-----BEGIN PRIVATE KEY-----\nnot-a-real-key\n-----END PRIVATE KEY-----");

        try {
            $response = $this->actingAs($user)->postJson('/database-monitors', $this->payload([
                'connection_mode' => 'SSH_TUNNEL',
                'ssh_gateway_name' => 'Path gateway',
                'ssh_host' => 'bastion.example.test',
                'ssh_port' => 22,
                'ssh_username' => 'opscore_tunnel',
                'ssh_authentication_method' => 'PRIVATE_KEY',
                'ssh_credential_path' => $path,
            ]));

            $response->assertCreated()->assertJsonMissing([$path]);
            $gateway = SshGateway::where('name', 'Path gateway')->firstOrFail();
            $this->assertNotSame($path, $gateway->getRawOriginal('encrypted_credential_path'));
            $this->assertSame($path, $gateway->credentialPath());
            $this->assertSame('', $gateway->credential());
        } finally {
            @unlink($path);
        }
    }

    public function test_ssh_jumper_can_be_tested_before_gateway_is_saved(): void
    {
        $user = User::factory()->create();
        $path = tempnam(sys_get_temp_dir(), 'opscore-test-key-');
        file_put_contents($path, "-----BEGIN PRIVATE KEY-----\nnot-a-real-key\n-----END PRIVATE KEY-----");
        $this->mock(SshTunnelManager::class, function ($mock): void {
            $mock->shouldReceive('testGateway')->once()->andReturn(['success' => true, 'latency_ms' => 24, 'message' => 'SSH jumper connection and authentication succeeded.', 'fingerprint' => 'SHA256:test', 'failure_code' => null]);
        });

        try {
            $this->actingAs($user)->postJson('/database-monitors/test-ssh', [
                'ssh_gateway_name' => 'Unsaved gateway test',
                'ssh_host' => 'bastion.example.test',
                'ssh_port' => 1022,
                'ssh_username' => 'shabani_alfani',
                'ssh_authentication_method' => 'PRIVATE_KEY',
                'ssh_credential_path' => $path,
            ])->assertOk()->assertJsonPath('result.success', true)->assertJsonPath('result.latency_ms', 24);

            $this->assertDatabaseCount('ssh_gateways', 0);
        } finally {
            @unlink($path);
        }
    }

    public function test_unverified_tunnel_never_resolves_as_a_database_endpoint(): void
    {
        $server = MonitoredDatabaseServer::factory()->create(['connection_mode' => 'SSH_TUNNEL']);
        $gateway = SshGateway::create(['created_by' => $server->created_by, 'name' => 'Unverified gateway', 'host' => 'bastion.example.test', 'port' => 22, 'username' => 'monitor', 'authentication_method' => 'PRIVATE_KEY']);
        $gateway->setCredential('credential');
        $gateway->save();
        DatabaseServerTunnel::create(['database_server_id' => $server->id, 'ssh_gateway_id' => $gateway->id, 'remote_db_host' => $server->host, 'remote_db_port' => $server->port, 'local_bind_host' => '127.0.0.1', 'desired_state' => 'ENABLED', 'current_state' => 'STOPPED']);

        try {
            app(DatabaseConnectionResolver::class)->resolve($server);
            $this->fail('Expected unverified SSH tunnel to be rejected.');
        } catch (SshTunnelUnavailableException $exception) {
            $this->assertSame('SSH_HOST_KEY_UNVERIFIED', $exception->reason);
        }
    }

    public function test_loopback_is_the_only_allowed_tunnel_bind_address(): void
    {
        $server = MonitoredDatabaseServer::factory()->create(['connection_mode' => 'SSH_TUNNEL']);
        $gateway = SshGateway::create(['created_by' => $server->created_by, 'name' => 'Loopback test gateway', 'host' => 'bastion.example.test', 'port' => 22, 'username' => 'monitor', 'authentication_method' => 'PRIVATE_KEY']);
        $gateway->setCredential('credential');
        $gateway->trusted_host_key = 'bastion.example.test ssh-ed25519 AAAA';
        $gateway->host_key_fingerprint = 'SHA256:test';
        $gateway->host_key_verified_at = now();
        $gateway->save();
        DatabaseServerTunnel::create(['database_server_id' => $server->id, 'ssh_gateway_id' => $gateway->id, 'remote_db_host' => $server->host, 'remote_db_port' => $server->port, 'local_bind_host' => '0.0.0.0', 'desired_state' => 'ENABLED', 'current_state' => 'UP', 'local_port' => 43001]);

        try {
            app(DatabaseConnectionResolver::class)->resolve($server);
            $this->fail('Expected non-loopback forwarding to be rejected.');
        } catch (SshTunnelUnavailableException $exception) {
            $this->assertSame('SSH_LOCAL_BIND_INVALID', $exception->reason);
        }
    }

    public function test_an_on_demand_tunnel_endpoint_is_used_during_a_database_check(): void
    {
        $server = MonitoredDatabaseServer::factory()->create(['connection_mode' => 'SSH_TUNNEL']);
        $server->setAttribute('opscore_temporary_tunnel_port', 45678);

        $this->assertSame(['host' => '127.0.0.1', 'port' => 45678], app(DatabaseConnectionResolver::class)->resolve($server));
    }

    public function test_database_discovery_automatically_uses_an_on_demand_ssh_tunnel(): void
    {
        $server = MonitoredDatabaseServer::factory()->create(['connection_mode' => 'SSH_TUNNEL']);
        $this->mock(SshTunnelManager::class, function ($mock): void {
            $mock->shouldReceive('withTemporaryTunnel')->once()->andReturn([
                ['name' => 'private_business_db', 'size_bytes' => 2048, 'is_system' => false],
            ]);
        });

        $this->assertSame(1, app(DatabaseMonitorService::class)->discover($server));
        $this->assertDatabaseHas('database_server_databases', ['database_server_id' => $server->id, 'name' => 'private_business_db', 'size_bytes' => 2048]);
    }

    public function test_transport_failure_creates_a_truthful_ssh_incident_and_not_a_database_down_incident(): void
    {
        $server = MonitoredDatabaseServer::factory()->create(['connection_mode' => 'SSH_TUNNEL', 'thresholds' => ['failure_samples' => 1]]);
        app(DatabaseIncidentService::class)->reconcileTransport($server, ['transport_error' => 'SSH_BASTION_UNREACHABLE', 'connection_success' => false]);

        $this->assertDatabaseHas('database_incidents', ['database_server_id' => $server->id, 'incident_type' => 'SSH_BASTION_UNREACHABLE', 'status' => 'OPEN']);
        $this->assertDatabaseMissing('database_incidents', ['database_server_id' => $server->id, 'incident_type' => 'DB_CONNECTION_FAILED']);
    }

    public function test_database_monitor_page_exposes_tunnel_configuration_without_secrets(): void
    {
        $user = User::factory()->create();
        $gateway = SshGateway::create(['created_by' => $user->id, 'name' => 'UI gateway', 'host' => 'bastion.example.test', 'port' => 22, 'username' => 'monitor', 'authentication_method' => 'PRIVATE_KEY']);
        $gateway->setCredential('never-show-this');
        $gateway->save();

        $response = $this->actingAs($user)->get('/database-monitor');
        $response->assertOk()->assertSee('SSH tunnel / bastion configuration')->assertSee('Test SSH Jumper')->assertSee('UI gateway')->assertDontSee('never-show-this');
    }

    public function test_another_user_cannot_control_an_ssh_tunnel(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $server = MonitoredDatabaseServer::factory()->create(['created_by' => $owner->id, 'connection_mode' => 'SSH_TUNNEL']);

        $this->actingAs($other)->postJson("/database-monitors/{$server->id}/ssh/control", ['action' => 'restart'])->assertForbidden();
    }

    public function test_unavailable_ssh_tunnel_keeps_database_health_unknown_without_a_false_database_down_incident(): void
    {
        $server = MonitoredDatabaseServer::factory()->create(['connection_mode' => 'SSH_TUNNEL', 'thresholds' => ['failure_samples' => 1]]);
        $gateway = SshGateway::create(['created_by' => $server->created_by, 'name' => 'Unverified gateway', 'host' => 'bastion.example.test', 'port' => 22, 'username' => 'monitor', 'authentication_method' => 'PRIVATE_KEY']);
        $gateway->setCredential('credential');
        $gateway->save();
        DatabaseServerTunnel::create(['database_server_id' => $server->id, 'ssh_gateway_id' => $gateway->id, 'remote_db_host' => $server->host, 'remote_db_port' => $server->port, 'local_bind_host' => '127.0.0.1', 'desired_state' => 'ENABLED', 'current_state' => 'STOPPED']);

        app(DatabaseMonitorService::class)->collect($server, 'FAST', true);

        $this->assertDatabaseHas('database_metric_snapshots', ['database_server_id' => $server->id, 'connectivity_status' => 'UNKNOWN', 'health_status' => 'UNKNOWN']);
        $this->assertDatabaseMissing('database_incidents', ['database_server_id' => $server->id, 'incident_type' => 'DB_CONNECTION_FAILED']);
    }

    public function test_stress_evaluator_distinguishes_reachability_from_health(): void
    {
        $server = MonitoredDatabaseServer::factory()->create();
        $result = app(DatabaseHealthEvaluator::class)->evaluate($server, ['connection_success' => true, 'connection_utilization' => 97, 'blocked_sessions' => 12, 'long_running_queries' => 2, 'idle_in_transaction' => 0]);

        $this->assertSame('CRITICAL', $result['health_status']);
        $this->assertGreaterThanOrEqual(85, $result['stress_score']);
    }

    public function test_incidents_open_after_sustained_breach_and_resolve_after_sustained_recovery(): void
    {
        config(['mail.default' => 'array']);
        $server = MonitoredDatabaseServer::factory()->create(['email' => 'alerts@example.test', 'thresholds' => ['failure_samples' => 2, 'recovery_samples' => 2]]);
        $service = app(DatabaseIncidentService::class);
        $down = ['connection_success' => false, 'connection_utilization' => null, 'blocked_sessions' => 0, 'long_running_queries' => 0];
        $up = ['connection_success' => true, 'connection_utilization' => 2, 'blocked_sessions' => 0, 'long_running_queries' => 0];

        $service->reconcile($server, $down, []);
        $service->reconcile($server, $down, []);
        $this->assertDatabaseHas('database_incidents', ['database_server_id' => $server->id, 'incident_type' => 'DB_CONNECTION_FAILED', 'status' => 'OPEN']);
        $service->reconcile($server, $up, []);
        $service->reconcile($server, $up, []);
        $this->assertDatabaseHas('database_incidents', ['database_server_id' => $server->id, 'incident_type' => 'DB_CONNECTION_FAILED', 'status' => 'RESOLVED']);
        $this->assertDatabaseCount('database_alert_events', 2);
    }
}
