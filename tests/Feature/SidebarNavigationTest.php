<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SidebarNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_primary_module_pages_use_the_requested_sidebar_groups_and_order(): void
    {
        $user = User::factory()->create();

        foreach (['dashboard', 'core-tasks', 'server-monitor', 'database-monitor', 'ssl-monitor', 'site-monitor', 'deployment-manager', 'file-manager'] as $route) {
            $html = $this->actingAs($user)->get(route($route))->assertOk()->getContent();
            preg_match('/<aside class="(?:opscore-)?sidebar".*?<\/aside>/s', $html, $matches);
            $sidebar = $matches[0] ?? '';

            $this->assertNotSame('', $sidebar, "The {$route} page did not render the OpsCore sidebar.");

            $labels = ['Dashboard', 'Task Core', 'Monitoring', 'Server Monitor', 'Database Monitor', 'SSL Monitor', 'Site Monitor', 'Operation', 'Deployment', 'File Manager'];
            $position = -1;
            foreach ($labels as $label) {
                $next = strpos($sidebar, $label);
                $this->assertNotFalse($next, "The {$route} sidebar is missing {$label}.");
                $this->assertGreaterThan($position, $next, "The {$route} sidebar has {$label} in the wrong group or order.");
                $position = $next;
            }

            $this->assertStringNotContainsString('Buy &amp; Sell', $sidebar);
            $this->assertStringNotContainsString('Trading', $sidebar);
        }
    }
}
