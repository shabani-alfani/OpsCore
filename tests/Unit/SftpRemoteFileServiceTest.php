<?php

namespace Tests\Unit;

use App\Services\FileManager\SftpRemoteFileService;
use ReflectionMethod;
use Tests\TestCase;

class SftpRemoteFileServiceTest extends TestCase
{
    public function test_it_only_uses_supported_sftp_commands_for_remote_path_resolution(): void
    {
        $source = file_get_contents(app_path('Services/FileManager/SftpRemoteFileService.php'));

        $this->assertIsString($source);
        $this->assertStringNotContainsString("['realpath '.", $source);
        $this->assertStringNotContainsString("['ls -ld '.", $source);
        $this->assertStringContainsString("['cd '.\$this->quote(\$path), 'pwd']", $source);
    }

    public function test_it_parses_standard_and_absolute_sftp_long_listings(): void
    {
        $service = app(SftpRemoteFileService::class);
        $method = new ReflectionMethod($service, 'parseListing');
        $entries = $method->invoke(
            $service,
            "-rw-r--r--    1 deploy deploy 42 Aug 24 12:10 report one.txt\n".
            "-rw-------    1 deploy deploy 7 Jan  2 2025 /var/www/html/.secret\n",
            '/var/www/html',
            true,
        );

        $this->assertSame('report one.txt', $entries[0]['name']);
        $this->assertSame('/var/www/html/report one.txt', $entries[0]['path']);
        $this->assertSame('.secret', $entries[1]['name']);
        $this->assertSame('/var/www/html/.secret', $entries[1]['path']);
    }
}
