<?php

namespace Tests\Unit;

use App\Services\FileManager\LocalArchiveService;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

class LocalArchiveServiceTest extends TestCase
{
    public function test_safe_zip_is_extracted_inside_staging_directory(): void
    {
        $workspace = sys_get_temp_dir().'/opscore-archive-'.bin2hex(random_bytes(6));
        mkdir($workspace, 0700, true);
        $archive = $workspace.'/safe.zip';
        $zip = new ZipArchive;
        $zip->open($archive, ZipArchive::CREATE);
        $zip->addFromString('folder/readme.txt', 'safe');
        $zip->close();

        app(LocalArchiveService::class)->extract($archive, $workspace.'/out');
        $this->assertSame('safe', file_get_contents($workspace.'/out/folder/readme.txt'));
    }

    public function test_zip_slip_entry_is_rejected_before_extraction(): void
    {
        $workspace = sys_get_temp_dir().'/opscore-archive-'.bin2hex(random_bytes(6));
        mkdir($workspace, 0700, true);
        $archive = $workspace.'/unsafe.zip';
        $zip = new ZipArchive;
        $zip->open($archive, ZipArchive::CREATE);
        $zip->addFromString('../escaped.txt', 'blocked');
        $zip->close();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('entry escapes the destination');
        app(LocalArchiveService::class)->extract($archive, $workspace.'/out');
    }
}
