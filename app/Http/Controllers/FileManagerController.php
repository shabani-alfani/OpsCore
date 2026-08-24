<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreFileServerRequest;
use App\Http\Requests\StoreFileSyncJobRequest;
use App\Http\Requests\StoreFileTransferRequest;
use App\Http\Requests\StoreFileTransferScheduleRequest;
use App\Jobs\ExecuteFileSync;
use App\Jobs\ExecuteFileTransfer;
use App\Models\DeploymentCredential;
use App\Models\FileManagerAuditEvent;
use App\Models\FileServer;
use App\Models\FileSyncJob;
use App\Models\FileTransfer;
use App\Models\FileTransferSchedule;
use App\Models\ManagedTunnel;
use App\Models\SshGateway;
use App\Services\FileManager\FileManagerAuditService;
use App\Services\FileManager\FileScheduleCalculator;
use App\Services\FileManager\FileServerConnectionTester;
use App\Services\FileManager\FileSyncManager;
use App\Services\FileManager\FileTransferFactory;
use App\Services\FileManager\ProtectedStagingService;
use App\Services\FileManager\RemotePathPolicy;
use App\Services\FileManager\SftpRemoteFileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use RuntimeException;
use Throwable;

class FileManagerController extends Controller
{
    public function index(Request $request)
    {
        $owner = $request->user()->id;
        $servers = FileServer::query()->where('created_by', $owner)->with('roots')->latest()->get();

        return view('file-manager', [
            'servers' => $servers,
            'gateways' => SshGateway::query()->where('created_by', $owner)->whereNotNull('host_key_verified_at')->orderBy('name')->get(),
            'tunnels' => ManagedTunnel::query()->where('created_by', $owner)->where('tunnel_type', 'SERVER')->where('service_type', 'SSH')->with('gateway')->orderBy('name')->get(),
            'credentials' => DeploymentCredential::query()->where('created_by', $owner)->whereIn('credential_type', ['TARGET_SSH_KEY', 'TARGET_SSH_PASSWORD'])->orderBy('name')->get(),
            'transfers' => FileTransfer::query()->whereHas('sourceServer', fn ($q) => $q->where('created_by', $owner))->with(['sourceServer', 'destinationServer'])->latest()->limit(100)->get(),
            'syncJobs' => FileSyncJob::query()->where('created_by', $owner)->with(['sourceServer', 'destinationServer'])->latest()->get(),
            'schedules' => FileTransferSchedule::query()->where('created_by', $owner)->with(['sourceServer', 'destinationServer'])->latest()->get(),
            'history' => FileManagerAuditEvent::query()->where('user_id', $owner)->latest()->limit(150)->get(),
        ]);
    }

    public function testServer(StoreFileServerRequest $request, FileServerConnectionTester $tester): JsonResponse
    {
        $tested = $tester->test($request->user(), $request->validated());

        return response()->json(['ok' => true, ...$tested['result'], 'host_key_fingerprint' => $tested['server']->host_key_fingerprint]);
    }

    public function storeServer(StoreFileServerRequest $request, FileServerConnectionTester $tester, RemotePathPolicy $paths, FileManagerAuditService $audit): JsonResponse
    {
        $data = $request->validated();
        $tested = $tester->test($request->user(), $data);
        $server = DB::transaction(function () use ($data, $tested, $request, $paths): FileServer {
            $connection = $tested['server'];
            $server = FileServer::create([
                ...collect($data)->except(['roots', 'trusted_fingerprint'])->all(),
                'created_by' => $request->user()->id,
                'trusted_host_key' => $connection->trusted_host_key,
                'host_key_type' => $connection->host_key_type,
                'host_key_fingerprint' => $connection->host_key_fingerprint,
                'host_key_verified_at' => now(),
                'host_key_verified_by' => $request->user()->id,
                'status' => 'ONLINE', 'sftp_available' => true, 'access_mode' => $tested['result']['access'], 'last_checked_at' => now(),
            ]);
            foreach ($data['roots'] as $root) {
                $server->roots()->create([...$root, 'path' => $paths->normalize($root['path'])]);
            }

            return $server;
        });
        $audit->record('FILE_SERVER_REGISTERED', $request->user(), server: $server);

        return response()->json(['ok' => true, 'message' => 'File server tested and registered successfully.', 'server' => $server->load('roots')]);
    }

    public function updateServer(StoreFileServerRequest $request, FileServer $fileServer, FileServerConnectionTester $tester, RemotePathPolicy $paths, FileManagerAuditService $audit): JsonResponse
    {
        $this->authorize('update', $fileServer);
        $data = $request->validated();
        $tested = $tester->test($request->user(), $data);
        DB::transaction(function () use ($fileServer, $data, $tested, $request, $paths): void {
            $connection = $tested['server'];
            $fileServer->update([...collect($data)->except(['roots', 'trusted_fingerprint'])->all(), 'trusted_host_key' => $connection->trusted_host_key, 'host_key_type' => $connection->host_key_type, 'host_key_fingerprint' => $connection->host_key_fingerprint, 'host_key_verified_at' => now(), 'host_key_verified_by' => $request->user()->id, 'status' => 'ONLINE', 'sftp_available' => true, 'access_mode' => $tested['result']['access'], 'last_checked_at' => now(), 'last_error_message' => null]);
            $fileServer->roots()->delete();
            foreach ($data['roots'] as $root) {
                $fileServer->roots()->create([...$root, 'path' => $paths->normalize($root['path'])]);
            }
        });
        $audit->record('FILE_SERVER_UPDATED', $request->user(), server: $fileServer);

        return response()->json(['ok' => true, 'message' => 'File server updated and re-tested successfully.']);
    }

    public function testSavedServer(Request $request, FileServer $fileServer, SftpRemoteFileService $files, FileManagerAuditService $audit): JsonResponse
    {
        $this->authorize('view', $fileServer);
        try {
            $result = $files->test($fileServer);
            $fileServer->update(['status' => 'ONLINE', 'sftp_available' => true, 'access_mode' => $result['access'], 'last_checked_at' => now(), 'last_error_message' => null]);
            $audit->record('FILE_SERVER_TEST_SUCCEEDED', $request->user(), server: $fileServer);

            return response()->json(['ok' => true, ...$result]);
        } catch (Throwable $exception) {
            $fileServer->update(['status' => str_contains(strtolower($exception->getMessage()), 'host key') ? 'HOST_KEY_CHANGED' : 'OFFLINE', 'sftp_available' => false, 'last_checked_at' => now(), 'last_error_message' => mb_substr($exception->getMessage(), 0, 2000)]);
            $audit->record('FILE_SERVER_TEST_FAILED', $request->user(), server: $fileServer);

            return response()->json(['ok' => false, 'message' => $exception->getMessage()], 422);
        }
    }

    public function toggleServer(Request $request, FileServer $fileServer): JsonResponse
    {
        $this->authorize('update', $fileServer);
        $fileServer->update(['status' => $fileServer->status === 'DISABLED' ? 'UNKNOWN' : 'DISABLED']);

        return response()->json(['ok' => true, 'status' => $fileServer->status]);
    }

    public function browse(Request $request, FileServer $fileServer, SftpRemoteFileService $files): JsonResponse
    {
        $this->authorize('browse', $fileServer);
        $data = $request->validate(['path' => ['required', 'string', 'max:2048'], 'hidden' => ['nullable', 'boolean']]);

        return response()->json(['ok' => true, ...$files->listDirectory($fileServer, $data['path'], (bool) ($data['hidden'] ?? false))]);
    }

    public function createDirectory(Request $request, FileServer $fileServer, SftpRemoteFileService $files, FileManagerAuditService $audit): JsonResponse
    {
        $this->authorize('write', $fileServer);
        $data = $request->validate(['path' => ['required', 'string', 'max:2048'], 'name' => ['required', 'string', 'max:255']]);
        $created = $files->createDirectory($fileServer, $data['path'], $data['name']);
        $audit->record('DIRECTORY_CREATED', $request->user(), server: $fileServer, metadata: ['path' => $created]);

        return response()->json(['ok' => true, 'message' => 'Directory created.', 'path' => $created]);
    }

    public function rename(Request $request, FileServer $fileServer, SftpRemoteFileService $files, FileManagerAuditService $audit): JsonResponse
    {
        $this->authorize('write', $fileServer);
        $data = $request->validate(['source' => ['required', 'string', 'max:2048'], 'destination' => ['required', 'string', 'max:2048']]);
        $files->rename($fileServer, $data['source'], $data['destination']);
        $audit->record('REMOTE_PATH_RENAMED', $request->user(), server: $fileServer, metadata: $data);

        return response()->json(['ok' => true, 'message' => 'Remote path renamed.']);
    }

    public function delete(Request $request, FileServer $fileServer, SftpRemoteFileService $files, FileManagerAuditService $audit): JsonResponse
    {
        $this->authorize('write', $fileServer);
        $data = $request->validate(['path' => ['required', 'string', 'max:2048'], 'directory' => ['required', 'boolean'], 'confirmation' => [Rule::requiredIf($fileServer->isProduction()), 'nullable', 'string']]);
        if ($fileServer->isProduction() && $data['confirmation'] !== basename($data['path'])) {
            throw new RuntimeException('Type the exact file or directory name to confirm production deletion.');
        }
        $files->delete($fileServer, $data['path'], $data['directory']);
        $audit->record('REMOTE_PATH_DELETED', $request->user(), server: $fileServer, metadata: ['path' => $data['path']]);

        return response()->json(['ok' => true, 'message' => 'Remote path deleted.']);
    }

    public function preview(Request $request, FileServer $fileServer, SftpRemoteFileService $files): JsonResponse
    {
        $this->authorize('browse', $fileServer);
        $data = $request->validate(['path' => ['required', 'string', 'max:2048']]);

        return response()->json(['ok' => true, 'contents' => $files->readSmallText($fileServer, $data['path'])]);
    }

    public function checksum(Request $request, FileServer $fileServer, SftpRemoteFileService $files, FileManagerAuditService $audit): JsonResponse
    {
        $this->authorize('browse', $fileServer);
        $data = $request->validate(['path' => ['required', 'string', 'max:2048']]);
        $checksum = $files->checksum($fileServer, $data['path']);
        $audit->record('REMOTE_CHECKSUM_CALCULATED', $request->user(), server: $fileServer, metadata: ['path' => $data['path']]);

        return response()->json(['ok' => true, 'algorithm' => 'SHA-256', 'checksum' => $checksum]);
    }

    public function archive(Request $request, FileServer $fileServer, SftpRemoteFileService $files, LocalArchiveService $archives, ProtectedStagingService $staging, FileManagerAuditService $audit): JsonResponse
    {
        $this->authorize('write', $fileServer);
        $data = $request->validate([
            'source_path' => ['required', 'string', 'max:2048'],
            'archive_path' => ['required', 'string', 'max:2048'],
            'format' => ['required', Rule::in(['ZIP', 'TAR', 'TAR_GZ'])],
        ]);
        $workspace = $staging->directory('archive-'.bin2hex(random_bytes(8)));
        try {
            $source = $files->stat($fileServer, $data['source_path']);
            if ($source['type'] === 'DIRECTORY') {
                $localSource = $files->downloadDirectoryToLocal($fileServer, $data['source_path'], $workspace.'/source')['local_path'];
            } elseif ($source['type'] === 'FILE') {
                $localSource = $workspace.'/'.basename($source['path']);
                $files->downloadToLocal($fileServer, $data['source_path'], $localSource);
            } else {
                throw new RuntimeException('Symbolic links and special files cannot be archived.');
            }
            $localArchive = $workspace.'/payload'.match ($data['format']) {
                'ZIP' => '.zip',
                'TAR' => '.tar',
                default => '.tar.gz',
            };
            $archives->create($localSource, $localArchive, $data['format']);
            $files->uploadFromLocal($fileServer, $localArchive, $data['archive_path']);
            $audit->record('REMOTE_ARCHIVE_CREATED', $request->user(), server: $fileServer, metadata: ['source_path' => $data['source_path'], 'archive_path' => $data['archive_path'], 'format' => $data['format']]);

            return response()->json(['ok' => true, 'message' => 'Archive created and uploaded successfully.', 'path' => $data['archive_path']]);
        } finally {
            $staging->remove($workspace);
        }
    }

    public function extract(Request $request, FileServer $fileServer, SftpRemoteFileService $files, LocalArchiveService $archives, ProtectedStagingService $staging, RemotePathPolicy $paths, FileManagerAuditService $audit): JsonResponse
    {
        $this->authorize('write', $fileServer);
        $data = $request->validate(['archive_path' => ['required', 'string', 'max:2048'], 'destination_path' => ['required', 'string', 'max:2048']]);
        $workspace = $staging->directory('extract-'.bin2hex(random_bytes(8)));
        try {
            $localArchive = $workspace.'/'.basename($data['archive_path']);
            $files->downloadToLocal($fileServer, $data['archive_path'], $localArchive);
            $extracted = $archives->extract($localArchive, $workspace.'/extracted');
            foreach (new \FilesystemIterator($extracted, \FilesystemIterator::SKIP_DOTS) as $entry) {
                if ($entry->isLink()) {
                    continue;
                }
                $remote = $paths->child($data['destination_path'], $entry->getFilename());
                if ($entry->isDir()) {
                    $files->uploadDirectoryFromLocal($fileServer, $entry->getPathname(), $remote);
                } elseif ($entry->isFile()) {
                    $files->uploadFromLocal($fileServer, $entry->getPathname(), $remote);
                }
            }
            $audit->record('REMOTE_ARCHIVE_EXTRACTED', $request->user(), server: $fileServer, metadata: ['archive_path' => $data['archive_path'], 'destination_path' => $data['destination_path']]);

            return response()->json(['ok' => true, 'message' => 'Archive inspected for path traversal and extracted successfully.']);
        } finally {
            $staging->remove($workspace);
        }
    }

    public function upload(Request $request, FileServer $fileServer, SftpRemoteFileService $files, ProtectedStagingService $staging, RemotePathPolicy $paths, FileManagerAuditService $audit): JsonResponse
    {
        $this->authorize('write', $fileServer);
        $data = $request->validate(['path' => ['required', 'string', 'max:2048'], 'file' => ['required', 'file', 'max:'.(int) (config('file_manager.max_upload_bytes', 1073741824) / 1024)]]);
        $workspace = $staging->directory('upload-'.bin2hex(random_bytes(8)));
        try {
            $local = $workspace.'/'.$data['file']->getClientOriginalName();
            $data['file']->move($workspace, basename($local));
            $remote = $paths->child($data['path'], basename($local));
            $files->uploadFromLocal($fileServer, $local, $remote);
            $audit->record('FILE_UPLOADED', $request->user(), server: $fileServer, metadata: ['path' => $remote, 'size' => filesize($local)]);

            return response()->json(['ok' => true, 'message' => 'File uploaded successfully.', 'path' => $remote]);
        } finally {
            $staging->remove($workspace);
        }
    }

    public function createDownload(Request $request, FileServer $fileServer): JsonResponse
    {
        $this->authorize('browse', $fileServer);
        $data = $request->validate(['path' => ['required', 'string', 'max:2048']]);
        $token = Crypt::encryptString(json_encode(['server' => $fileServer->id, 'path' => $data['path'], 'user' => $request->user()->id], JSON_THROW_ON_ERROR));
        $url = URL::temporarySignedRoute('file-manager.download', now()->addMinutes(5), ['token' => $token]);

        return response()->json(['ok' => true, 'url' => $url]);
    }

    public function download(Request $request, SftpRemoteFileService $files, ProtectedStagingService $staging)
    {
        abort_unless($request->hasValidSignature(), 403);
        $payload = json_decode(Crypt::decryptString((string) $request->query('token')), true, flags: JSON_THROW_ON_ERROR);
        abort_unless((int) $payload['user'] === (int) $request->user()->id, 403);
        $server = FileServer::findOrFail($payload['server']);
        $this->authorize('browse', $server);
        $workspace = $staging->directory('download-'.bin2hex(random_bytes(8)));
        $target = $workspace.'/'.basename($payload['path']);
        $files->downloadToLocal($server, $payload['path'], $target);

        return response()->download($target)->deleteFileAfterSend(true);
    }

    public function storeTransfer(StoreFileTransferRequest $request, FileTransferFactory $factory): JsonResponse
    {
        $transfer = $factory->create($request->safe()->except('production_confirmation'), $request->user());

        return response()->json(['ok' => true, 'message' => 'Transfer queued.', 'transfer' => $transfer]);
    }

    public function transfer(Request $request, FileTransfer $fileTransfer): JsonResponse
    {
        $this->authorize('view', $fileTransfer);

        return response()->json(['ok' => true, 'transfer' => $fileTransfer->load(['sourceServer', 'destinationServer']), 'progress' => $fileTransfer->progressPercent()]);
    }

    public function cancelTransfer(Request $request, FileTransfer $fileTransfer): JsonResponse
    {
        $this->authorize('update', $fileTransfer);
        if (in_array($fileTransfer->status, ['SUCCESS', 'FAILED', 'FAILED_VERIFICATION', 'CANCELLED'], true)) {
            return response()->json(['ok' => false, 'message' => 'This transfer is already finished.'], 422);
        }
        $fileTransfer->update(['status' => 'CANCEL_REQUESTED']);

        return response()->json(['ok' => true, 'message' => 'Cancellation requested.']);
    }

    public function retryTransfer(Request $request, FileTransfer $fileTransfer): JsonResponse
    {
        $this->authorize('update', $fileTransfer);
        abort_unless(in_array($fileTransfer->status, ['FAILED', 'FAILED_VERIFICATION', 'CANCELLED'], true), 422);
        $fileTransfer->update(['status' => 'RETRYING', 'finished_at' => null]);
        ExecuteFileTransfer::dispatch($fileTransfer->id);

        return response()->json(['ok' => true, 'message' => 'Transfer retry queued.']);
    }

    public function storeSync(StoreFileSyncJobRequest $request): JsonResponse
    {
        $job = FileSyncJob::create([...$request->safe()->except('production_confirmation'), 'created_by' => $request->user()->id, 'desired_state' => 'STOPPED', 'runtime_state' => 'STOPPED']);

        return response()->json(['ok' => true, 'message' => 'Sync job created.', 'job' => $job]);
    }

    public function syncPreview(Request $request, FileSyncJob $syncJob, FileSyncManager $manager): JsonResponse
    {
        $this->authorize('view', $syncJob);

        return response()->json(['ok' => true, ...$manager->preview($syncJob)]);
    }

    public function syncControl(Request $request, FileSyncJob $syncJob): JsonResponse
    {
        $this->authorize('update', $syncJob);
        $action = $request->validate(['action' => ['required', Rule::in(['START', 'STOP', 'RUN_NOW'])]])['action'];
        if ($action === 'STOP') {
            $syncJob->update(['desired_state' => 'STOPPED', 'runtime_state' => 'STOPPED', 'next_run_at' => null]);
        } else {
            $syncJob->update(['desired_state' => $syncJob->sync_type === 'ONE_TIME' ? 'STOPPED' : 'RUNNING', 'runtime_state' => 'QUEUED', 'last_started_at' => now(), 'next_run_at' => now()->addSeconds($syncJob->interval_seconds)]);
            ExecuteFileSync::dispatch($syncJob->id);
        }

        return response()->json(['ok' => true, 'message' => "Sync {$action} accepted.", 'state' => $syncJob->fresh()->runtime_state]);
    }

    public function storeSchedule(StoreFileTransferScheduleRequest $request, FileScheduleCalculator $calculator): JsonResponse
    {
        $schedule = FileTransferSchedule::create([...$request->safe()->except('production_confirmation'), 'created_by' => $request->user()->id]);
        $schedule->update(['next_run_at' => $calculator->next($schedule)]);

        return response()->json(['ok' => true, 'message' => 'Transfer schedule created.', 'schedule' => $schedule]);
    }

    public function scheduleControl(Request $request, FileTransferSchedule $schedule, FileTransferFactory $factory, FileScheduleCalculator $calculator): JsonResponse
    {
        $this->authorize('update', $schedule);
        $action = $request->validate(['action' => ['required', Rule::in(['ENABLE', 'DISABLE', 'RUN_NOW'])]])['action'];
        if ($action === 'RUN_NOW') {
            $factory->create(['source_server_id' => $schedule->source_server_id, 'destination_server_id' => $schedule->destination_server_id, 'schedule_id' => $schedule->id, 'source_path' => $schedule->source_path, 'destination_path' => $calculator->destination($schedule), 'existing_file_policy' => $schedule->existing_file_policy, 'checksum_verification' => $schedule->checksum_verification, 'compression_enabled' => $schedule->compression_enabled, 'compression_format' => $schedule->compression_format, 'delete_source_after_success' => $schedule->delete_source_after_success], $request->user(), 'SCHEDULE');
        } else {
            $schedule->enabled = $action === 'ENABLE';
            $schedule->next_run_at = $schedule->enabled ? $calculator->next($schedule) : null;
            $schedule->save();
        }

        return response()->json(['ok' => true, 'message' => "Schedule {$action} accepted."]);
    }
}
