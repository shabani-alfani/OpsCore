<?php

namespace Tests\Feature;

use App\Jobs\ExecuteFileTransfer;
use App\Models\FileServer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class FileManagerTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_open_file_manager(): void
    {
        $this->get('/file-manager')->assertRedirect('/login');
    }

    public function test_owner_can_open_tabbed_file_manager(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get('/file-manager')->assertOk()->assertSee('File Browser')->assertSee('Scheduled Transfers')->assertSee('Browser shell')->assertSee('Disabled');
    }

    public function test_rendered_file_manager_javascript_is_valid(): void
    {
        $user = User::factory()->create();
        $html = $this->actingAs($user)->get('/file-manager')->assertOk()->getContent();
        preg_match_all('#<script(?: [^>]*)?>(.*?)</script>#s', $html, $matches);
        $script = implode("\n", array_filter($matches[1]));
        $this->assertStringContainsString('browser-archive', $script);
        $this->assertStringContainsString('browser-extract', $script);
        $temporary = tempnam(sys_get_temp_dir(), 'opscore-file-manager-').'.js';
        file_put_contents($temporary, $script);
        try {
            $process = new Process(['node', '--check', $temporary]);
            $process->run();
            $this->assertTrue($process->isSuccessful(), $process->getErrorOutput());
        } finally {
            @unlink($temporary);
        }
    }

    public function test_user_cannot_browse_another_users_server(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        $server = $this->server($owner);
        $this->actingAs($intruder)->getJson(route('file-manager.servers.browse', [$server, 'path' => '/srv/data']))->assertForbidden();
    }

    public function test_valid_transfer_is_persisted_and_queued(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $source = $this->server($user, 'Source');
        $destination = $this->server($user, 'Destination');
        $response = $this->actingAs($user)->postJson(route('file-manager.transfers.store'), [
            'source_server_id' => $source->id,
            'destination_server_id' => $destination->id,
            'source_path' => '/srv/data/report.csv',
            'destination_path' => '/srv/data/report.csv',
            'existing_file_policy' => 'FAIL',
            'checksum_verification' => true,
            'compression_enabled' => false,
            'delete_source_after_success' => false,
        ]);
        $response->assertOk()->assertJsonPath('transfer.status', 'QUEUED');
        $this->assertDatabaseHas('file_transfers', ['source_server_id' => $source->id, 'destination_server_id' => $destination->id, 'status' => 'QUEUED']);
        Queue::assertPushed(ExecuteFileTransfer::class);
    }

    public function test_transfer_rejects_path_outside_owned_root(): void
    {
        $user = User::factory()->create();
        $source = $this->server($user, 'Source');
        $destination = $this->server($user, 'Destination');
        $this->actingAs($user)->postJson(route('file-manager.transfers.store'), [
            'source_server_id' => $source->id, 'destination_server_id' => $destination->id,
            'source_path' => '/etc/passwd', 'destination_path' => '/srv/data/passwd',
            'existing_file_policy' => 'FAIL', 'checksum_verification' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors('source_path');
    }

    private function server(User $user, string $name = 'Files'): FileServer
    {
        $server = FileServer::create([
            'created_by' => $user->id, 'name' => $name, 'environment' => 'DEVELOPMENT', 'operating_system' => 'LINUX',
            'connection_mode' => 'DIRECT_SSH', 'host' => 'files.example.test', 'ssh_port' => 22, 'ssh_username' => 'opscore',
            'status' => 'ONLINE', 'sftp_available' => true, 'access_mode' => 'READ_WRITE',
        ]);
        $server->roots()->create(['path' => '/srv/data', 'can_read' => true, 'can_write' => true, 'can_delete' => true]);

        return $server;
    }
}
