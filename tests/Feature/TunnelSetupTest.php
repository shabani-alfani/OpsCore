<?php

namespace Tests\Feature;

use App\Models\ManagedTunnel;
use App\Models\SshGateway;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TunnelSetupTest extends TestCase
{
    use RefreshDatabase;

    public function test_tunnel_setup_uses_the_primary_operations_navigation(): void
    {
        $this->actingAs(User::factory()->create())->get(route('setup.tunnels'))
            ->assertOk()
            ->assertSee('Task Core')
            ->assertSee('Monitoring')
            ->assertSee('Operation')
            ->assertSee('Deployment')
            ->assertSee('File Manager')
            ->assertSee('Tunnel Setup')
            ->assertSee('Create Tunnel')
            ->assertDontSee('Notification Setup');
    }

    public function test_user_can_create_database_and_server_tunnels_with_existing_encrypted_gateway(): void
    {
        $user = User::factory()->create();
        $gateway = $this->gateway($user);
        $database = $this->payload($gateway, ['name' => 'Private MySQL', 'tunnel_type' => 'DATABASE', 'service_type' => 'MYSQL', 'database_engine' => 'MYSQL', 'target_port' => 3306, 'database_username' => 'monitor', 'database_credential' => 'db-secret']);
        $this->actingAs($user)->postJson(route('setup.tunnels.store'), $database)->assertCreated()->assertJsonPath('tunnel.runtime_state', 'OFF')->assertJsonMissing(['db-secret', 'ssh-secret']);
        $server = $this->payload($gateway, ['name' => 'Private SSH', 'tunnel_type' => 'SERVER', 'service_type' => 'SSH', 'database_engine' => null, 'target_port' => 22]);
        $this->actingAs($user)->postJson(route('setup.tunnels.store'), $server)->assertCreated();
        $this->assertDatabaseCount('managed_tunnels', 2);
        $this->assertNotSame('db-secret', ManagedTunnel::where('name', 'Private MySQL')->value('encrypted_database_credential'));
    }

    public function test_generated_command_contains_no_stored_secrets(): void
    {
        $user = User::factory()->create();
        $gateway = $this->gateway($user);
        $tunnel = ManagedTunnel::create(['created_by' => $user->id, 'ssh_gateway_id' => $gateway->id, 'name' => 'DB command', 'environment' => 'PRODUCTION', 'tunnel_type' => 'DATABASE', 'service_type' => 'MYSQL', 'database_engine' => 'MYSQL', 'target_host' => '10.60.82.44', 'target_port' => 3306, 'database_username' => 'monitor', 'access_mode' => 'MANUAL_COMMAND']);
        $tunnel->setDatabaseCredential('db-secret');
        $tunnel->save();
        $response = $this->actingAs($user)->postJson(route('setup.tunnels.command', $tunnel), ['local_port' => 3307, 'local_key_path' => '~/.ssh/id_ed25519'])->assertOk();
        $response->assertJsonFragment(['local_host' => '127.0.0.1', 'local_port' => 3307])->assertJsonMissing(['ssh-secret', 'db-secret']);
        $this->assertStringContainsString('127.0.0.1:3307:10.60.82.44:3306', str_replace("'", '', $response->json('command')));
        $this->assertDatabaseHas('tunnel_audit_events', ['managed_tunnel_id' => $tunnel->id, 'event_type' => 'TUNNEL_COMMAND_GENERATED']);
    }

    public function test_tunnel_ownership_is_enforced_and_start_requires_trusted_host_key(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $gateway = $this->gateway($owner);
        $tunnel = ManagedTunnel::create(['created_by' => $owner->id, 'ssh_gateway_id' => $gateway->id, 'name' => 'Owned tunnel', 'environment' => 'PRODUCTION', 'tunnel_type' => 'SERVER', 'service_type' => 'SSH', 'target_host' => '10.0.0.8', 'target_port' => 22, 'access_mode' => 'MONITORING']);
        $this->actingAs($other)->getJson(route('setup.tunnels.show', $tunnel))->assertForbidden();
        $this->actingAs($owner)->postJson(route('setup.tunnels.control', $tunnel), ['action' => 'start'])->assertUnprocessable()->assertJsonFragment(['message' => 'Inspect and trust the SSH host-key fingerprint before switching this tunnel on.']);
        $this->assertFalse($tunnel->fresh()->desired_enabled);
    }

    private function gateway(User $user): SshGateway
    {
        $gateway = new SshGateway(['created_by' => $user->id, 'name' => 'Production Gateway', 'host' => '41.59.225.53', 'port' => 1022, 'username' => 'opscore', 'authentication_method' => 'PASSWORD', 'status' => 'UNKNOWN']);
        $gateway->setCredential('ssh-secret');
        $gateway->save();

        return $gateway;
    }

    private function payload(SshGateway $gateway, array $overrides = []): array
    {
        return array_merge(['name' => 'Tunnel', 'description' => null, 'environment' => 'PRODUCTION', 'tunnel_type' => 'DATABASE', 'service_type' => 'MYSQL', 'database_engine' => 'MYSQL', 'target_host' => '10.60.82.44', 'target_port' => 3306, 'database_username' => null, 'database_credential' => null, 'access_mode' => 'MONITORING', 'switch_on' => false, 'ssh_gateway_id' => $gateway->id, 'ssh_port' => 22, 'ssh_authentication_method' => 'PRIVATE_KEY', 'server_alive_interval' => 60, 'server_alive_count_max' => 3, 'connect_timeout_seconds' => 10], $overrides);
    }
}
