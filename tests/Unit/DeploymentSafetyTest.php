<?php

namespace Tests\Unit;

use App\Models\DeploymentProject;
use App\Services\Deployment\DeploymentCommandPolicy;
use App\Services\Deployment\DeploymentProfileService;
use App\Services\Deployment\DeploymentRedactor;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class DeploymentSafetyTest extends TestCase
{
    #[DataProvider('dangerousCommands')]
    public function test_dangerous_commands_are_blocked(array $command): void
    {
        $this->expectException(RuntimeException::class);
        app(DeploymentCommandPolicy::class)->assertAllowed($command);
    }

    public static function dangerousCommands(): array
    {
        return [[['php', 'artisan', 'migrate:fresh']], [['php', 'artisan', 'migrate:refresh']], [['php', 'artisan', 'db:wipe']], [['git', 'reset', '--hard']], [['sh', '-c', 'rm -rf /']]];
    }

    public function test_redactor_removes_explicit_and_pattern_secrets(): void
    {
        $value = app(DeploymentRedactor::class)->clean("token=abc123\nPASSWORD=hunter2\nAuthorization: Bearer xyz\nhttps://me:pass@example.test/repo", ['hunter2']);
        $this->assertStringNotContainsString('abc123', $value);
        $this->assertStringNotContainsString('hunter2', $value);
        $this->assertStringNotContainsString('xyz', $value);
        $this->assertStringNotContainsString('me:pass', $value);
    }

    public function test_laravel_profile_is_allowlisted_and_forward_only(): void
    {
        $project = new DeploymentProject(['technology' => 'LARAVEL', 'maintenance_mode_enabled' => true, 'migration_enabled' => true, 'backup_before_migration' => true, 'queue_system' => 'LARAVEL_QUEUE', 'profile_options' => []]);
        $plan = app(DeploymentProfileService::class)->plan($project);
        $commands = collect($plan)->pluck('command')->filter();
        $keys = collect($plan)->pluck('key');
        $this->assertLessThan($keys->search('migrate'), $keys->search('backup'));
        $this->assertTrue($commands->contains(fn ($command) => in_array('migrate', $command, true) && in_array('--force', $command, true)));
        $display = $commands->flatten()->implode(' ');
        $this->assertStringNotContainsString('migrate:fresh', $display);
        $this->assertStringNotContainsString('migrate:rollback', $display);
        $this->assertStringNotContainsString('db:wipe', $display);
    }
}
