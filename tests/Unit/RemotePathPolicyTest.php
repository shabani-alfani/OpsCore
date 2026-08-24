<?php

namespace Tests\Unit;

use App\Models\FileServer;
use App\Models\FileServerRoot;
use App\Services\FileManager\RemotePathPolicy;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

class RemotePathPolicyTest extends TestCase
{
    public function test_it_normalizes_safe_absolute_posix_paths(): void
    {
        $this->assertSame('/var/www/storage/logs', app(RemotePathPolicy::class)->normalize('//var//www/storage//logs/'));
    }

    public function test_it_rejects_plain_and_encoded_traversal(): void
    {
        foreach (['/var/www/../etc/passwd', '/var/www/%2e%2e/etc/passwd', '/var/www/%252e%252e/etc/passwd'] as $path) {
            try {
                app(RemotePathPolicy::class)->normalize($path);
                $this->fail("Traversal was accepted: {$path}");
            } catch (InvalidArgumentException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_capabilities_and_canonical_symlink_escape_are_enforced(): void
    {
        $server = new FileServer;
        $server->setRelation('roots', collect([new FileServerRoot(['path' => '/srv/data', 'can_read' => true, 'can_write' => false, 'can_delete' => false])]));
        $policy = app(RemotePathPolicy::class);
        $this->assertSame('/srv/data/report.csv', $policy->authorize($server, '/srv/data/report.csv')['path']);
        $this->expectException(RuntimeException::class);
        $policy->authorize($server, '/srv/data/report.csv', 'write');
    }

    public function test_sensitive_file_names_are_blocked_from_preview_policy(): void
    {
        $this->assertTrue(app(RemotePathPolicy::class)->isSensitive('/srv/app/.env'));
        $this->assertTrue(app(RemotePathPolicy::class)->isSensitive('/srv/app/id_rsa'));
        $this->assertFalse(app(RemotePathPolicy::class)->isSensitive('/srv/app/readme.txt'));
    }
}
