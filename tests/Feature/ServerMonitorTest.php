<?php

namespace Tests\Feature;

use App\Models\MonitoredServer;
use App\Models\User;
use App\Services\ServerMonitorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ServerMonitorTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Production API', 'domain' => 'api.example.com', 'site' => 'Operations',
            'check_method' => 'HTTPS', 'check_interval_minutes' => 5, 'timeout_seconds' => 10,
            'failure_threshold' => 2, 'recovery_threshold' => 2, 'notifications_enabled' => false,
            'recovery_notification_enabled' => false, 'maintenance_mode' => false,
        ], $overrides);
    }

    public function test_an_authenticated_user_can_register_a_server_monitor(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->postJson(route('server-monitors.store'), $this->payload())
            ->assertCreated()->assertJsonPath('server.name', 'Production API')->assertJsonPath('server.current_status', 'UNKNOWN');
        $this->assertDatabaseHas('monitored_servers', ['created_by' => $user->id, 'name' => 'Production API', 'check_method' => 'HTTPS', 'current_status' => 'UNKNOWN']);
    }

    public function test_server_monitor_requires_a_target_and_valid_tcp_port(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->postJson(route('server-monitors.store'), $this->payload(['domain' => null, 'ip_address' => null, 'check_method' => 'TCP', 'expected_port' => null]))
            ->assertUnprocessable()->assertJsonValidationErrors(['domain', 'expected_port']);
    }

    public function test_owner_can_update_and_soft_delete_but_another_user_cannot_view(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $server = MonitoredServer::create(['created_by' => $owner->id, ...$this->payload()]);
        $this->actingAs($other)->getJson(route('server-monitors.show', $server))->assertForbidden();
        $this->actingAs($owner)->putJson(route('server-monitors.update', $server), $this->payload(['name' => 'Updated API']))->assertOk()->assertJsonPath('server.name', 'Updated API');
        $this->actingAs($owner)->deleteJson(route('server-monitors.destroy', $server))->assertOk();
        $this->assertSoftDeleted('monitored_servers', ['id' => $server->id]);
    }

    public function test_thresholds_create_and_resolve_an_incident_with_persisted_history(): void
    {
        $user = User::factory()->create();
        $server = MonitoredServer::create(['created_by' => $user->id, ...$this->payload(['check_method' => 'PING'])]);
        $down = new class extends ServerMonitorService
        {
            public function performCheck(MonitoredServer $server): array
            {
                return ['status' => 'DOWN', 'response_time_ms' => 12, 'error_message' => 'Unreachable', 'http_status_code' => null, 'raw_output' => null, 'packet_loss' => null];
            }
        };
        $up = new class extends ServerMonitorService
        {
            public function performCheck(MonitoredServer $server): array
            {
                return ['status' => 'UP', 'response_time_ms' => 8, 'error_message' => null, 'http_status_code' => null, 'raw_output' => null, 'packet_loss' => null];
            }
        };
        $down->check($server, true);
        $down->check($server->fresh(), true);
        $this->assertDatabaseHas('monitored_servers', ['id' => $server->id, 'current_status' => 'DOWN', 'consecutive_failures' => 2]);
        $this->assertDatabaseCount('server_incidents', 1);
        $this->assertDatabaseCount('server_check_results', 2);
        $up->check($server->fresh(), true);
        $up->check($server->fresh(), true);
        $this->assertDatabaseHas('monitored_servers', ['id' => $server->id, 'current_status' => 'UP', 'consecutive_successes' => 2]);
        $this->assertDatabaseHas('server_incidents', ['server_id' => $server->id, 'incident_type' => 'RECOVERED']);
        $this->assertDatabaseCount('server_check_results', 4);
    }

    public function test_manual_availability_check_updates_status_immediately_without_waiting_for_thresholds(): void
    {
        $user = User::factory()->create();
        $server = MonitoredServer::create(['created_by' => $user->id, ...$this->payload(['failure_threshold' => 3, 'recovery_threshold' => 3])]);
        $monitor = new class extends ServerMonitorService
        {
            public function performCheck(MonitoredServer $server): array
            {
                return ['status' => 'UP', 'response_time_ms' => 34, 'error_message' => null, 'http_status_code' => 200, 'raw_output' => null, 'packet_loss' => null];
            }
        };
        $monitor->check($server, true);
        $this->assertDatabaseHas('monitored_servers', ['id' => $server->id, 'current_status' => 'UP', 'consecutive_successes' => 1]);
    }

    public function test_owner_can_send_selected_email_and_sms_notifications(): void
    {
        Mail::fake();
        config(['mail.default' => 'smtp']);
        config(['sms.provider' => 'custom', 'sms.api_key' => 'test-key', 'sms.system_id' => 'system-id', 'sms.gateway_url' => 'https://sms.test/send', 'sms.mobile_service_id' => '2132', 'sms.sender_id' => '15200']);
        Http::fake(['https://sms.test/send' => Http::response(['success' => true, 'messageId' => 'message-123'])]);
        $user = User::factory()->create();
        $server = MonitoredServer::create(['created_by' => $user->id, ...$this->payload(['email' => 'ops@example.com', 'phone' => '+255712345678'])]);

        $this->actingAs($user)->postJson(route('server-monitors.notifications.send', $server), ['channel' => 'EMAIL', 'recipient' => 'ops@example.com'])
            ->assertOk()->assertJsonPath('notification.delivery_status', 'SENT')->assertJsonPath('notification.channel', 'EMAIL');
        $this->actingAs($user)->postJson(route('server-monitors.notifications.send', $server), ['channel' => 'SMS', 'recipient' => '+255712345678'])
            ->assertOk()->assertJsonPath('notification.delivery_status', 'SENT')->assertJsonPath('notification.channel', 'SMS');
        Http::assertSent(fn ($request): bool => $request->url() === 'https://sms.test/send' && $request->hasHeader('hash') && $request->hasHeader('sysId') && str_contains($request->body(), '255712345678'));
        $this->assertDatabaseHas('server_notification_logs', ['server_id' => $server->id, 'channel' => 'EMAIL', 'delivery_status' => 'SENT']);
        $this->assertDatabaseHas('server_notification_logs', ['server_id' => $server->id, 'channel' => 'SMS', 'delivery_status' => 'SENT']);
    }
}
