<?php

namespace Tests\Feature;

use App\Models\SiteMonitor;
use App\Models\User;
use App\Services\SiteMonitorNotificationService;
use App\Services\SiteMonitorService;
use App\Services\SiteTargetNormalizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SiteMonitorTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_normalizes_domain_ip_port_and_ipv6_targets(): void
    {
        $normalizer = app(SiteTargetNormalizer::class);

        $domain = $normalizer->normalize('example.com');
        $ip = $normalizer->normalize('203.0.113.10');
        $port = $normalizer->normalize('203.0.113.10:8080');
        $url = $normalizer->normalize('http://api.example.com/health?ready=1');
        $ipv6 = $normalizer->normalize('https://[2001:db8::1]:8443/health');

        $this->assertSame('https://example.com/', $domain['normalized_url']);
        $this->assertSame('https://203.0.113.10/', $ip['normalized_url']);
        $this->assertSame('https://203.0.113.10:8080/', $port['normalized_url']);
        $this->assertSame('http://api.example.com/health?ready=1', $url['normalized_url']);
        $this->assertSame('2001:db8::1', $ipv6['host']);
        $this->assertSame('https://[2001:db8::1]:8443/health', $ipv6['normalized_url']);
    }

    public function test_authenticated_user_can_register_a_site_monitor(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/site-monitors', [
            'name' => 'Public website',
            'target' => '203.0.113.10:8080',
            'check_interval_minutes' => 5,
            'timeout_seconds' => 15,
        ]);

        $response->assertCreated()->assertJsonPath('monitor.normalized_url', 'https://203.0.113.10:8080/');
        $this->assertDatabaseHas('site_monitors', ['created_by' => $user->id, 'host' => '203.0.113.10', 'port' => 8080, 'current_status' => 'UNKNOWN']);
    }

    public function test_site_checks_persist_availability_results(): void
    {
        $monitor = SiteMonitor::factory()->create(['normalized_url' => 'https://example.test/health']);
        $service = new class extends SiteMonitorService
        {
            public function performCheck(SiteMonitor $monitor): array
            {
                return ['status' => 'UP', 'http_status' => 204, 'response_time_ms' => 42, 'final_url' => $monitor->normalized_url, 'error_message' => null];
            }
        };

        $service->check($monitor, true);

        $this->assertDatabaseHas('site_monitor_check_results', ['site_monitor_id' => $monitor->id, 'status' => 'UP', 'http_status' => 204, 'response_time_ms' => 42]);
        $this->assertSame('UP', $monitor->fresh()->current_status);
    }

    public function test_users_cannot_view_another_users_site_monitor(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $monitor = SiteMonitor::factory()->create(['created_by' => $owner->id]);

        $this->actingAs($other)->getJson('/site-monitors/'.$monitor->id)->assertForbidden();
    }

    public function test_saved_alert_email_receives_one_outage_and_one_recovery_notification(): void
    {
        config(['mail.default' => 'array']);
        $monitor = SiteMonitor::factory()->create(['email' => 'alerts@example.test', 'current_status' => 'DOWN']);
        $notifier = app(SiteMonitorNotificationService::class);

        $notifier->sendAutomaticTransition($monitor, 'UNKNOWN');
        $notifier->sendAutomaticTransition($monitor, 'DOWN');
        $monitor->update(['current_status' => 'UP']);
        $notifier->sendAutomaticTransition($monitor->fresh(), 'DOWN');

        $this->assertDatabaseCount('site_monitor_notification_logs', 2);
        $this->assertDatabaseHas('site_monitor_notification_logs', ['site_monitor_id' => $monitor->id, 'channel' => 'EMAIL', 'recipient' => 'alerts@example.test']);
    }
}
