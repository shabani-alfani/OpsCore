<?php

namespace Tests\Feature;

use App\Models\SslMonitor;
use App\Models\User;
use App\Services\SslMonitorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SslMonitorTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $overrides = []): array
    {
        return array_merge(['name' => 'Public website', 'domain' => 'example.com', 'port' => 443, 'check_interval_minutes' => 60, 'timeout_seconds' => 15, 'expiry_warning_days' => 30], $overrides);
    }

    public function test_authenticated_user_can_register_an_ssl_monitor(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson(route('ssl-monitors.store'), $this->payload())
            ->assertCreated()->assertJsonPath('monitor.current_status', 'UNKNOWN')->assertJsonPath('monitor.domain', 'example.com');

        $this->assertDatabaseHas('ssl_monitors', ['created_by' => $user->id, 'name' => 'Public website', 'port' => 443]);
    }

    public function test_certificate_check_records_expiring_status_and_history(): void
    {
        $user = User::factory()->create();
        $monitor = SslMonitor::create(['created_by' => $user->id, ...$this->payload(['expiry_warning_days' => 30])]);
        $service = new class extends SslMonitorService
        {
            public function performCheck(SslMonitor $monitor): array
            {
                return ['status' => 'EXPIRING', 'issuer' => 'Example Certificate Authority', 'valid_from_at' => now()->subYear(), 'valid_to_at' => now()->addDays(12), 'days_remaining' => 12, 'error_message' => null];
            }
        };

        $service->check($monitor, true);

        $this->assertDatabaseHas('ssl_monitors', ['id' => $monitor->id, 'current_status' => 'EXPIRING', 'days_remaining' => 12]);
        $this->assertDatabaseHas('ssl_monitor_check_results', ['ssl_monitor_id' => $monitor->id, 'status' => 'EXPIRING', 'issuer' => 'Example Certificate Authority']);
    }

    public function test_ssl_monitor_is_private_to_its_owner(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $monitor = SslMonitor::create(['created_by' => $owner->id, ...$this->payload()]);

        $this->actingAs($other)->getJson(route('ssl-monitors.show', $monitor))->assertForbidden();
    }

    public function test_owner_can_trigger_an_ssl_email_notification(): void
    {
        Mail::fake();
        config(['mail.default' => 'smtp']);
        $user = User::factory()->create();
        $monitor = SslMonitor::create(['created_by' => $user->id, ...$this->payload(['email' => 'ops@example.com'])]);

        $this->actingAs($user)->postJson(route('ssl-monitors.notifications.send', $monitor), ['channel' => 'EMAIL', 'recipient' => 'ops@example.com'])
            ->assertOk()->assertJsonPath('notification.channel', 'EMAIL')->assertJsonPath('notification.delivery_status', 'SENT');

        $this->assertDatabaseHas('ssl_monitor_notification_logs', ['ssl_monitor_id' => $monitor->id, 'channel' => 'EMAIL', 'recipient' => 'ops@example.com', 'delivery_status' => 'SENT']);
    }
}
