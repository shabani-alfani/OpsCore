<?php

namespace App\Services\FileManager;

use App\Models\FileTransfer;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Throwable;

class FileTransferManager
{
    public function __construct(private SftpRemoteFileService $files, private LocalArchiveService $archives, private ProtectedStagingService $staging, private FileManagerAuditService $audit, private FileManagerNotificationService $notifications) {}

    public function execute(FileTransfer $transfer): void
    {
        $transfer->loadMissing(['sourceServer.roots', 'destinationServer.roots', 'requester', 'schedule']);
        if ($transfer->status === 'CANCEL_REQUESTED') {
            $transfer->update(['status' => 'CANCELLED', 'finished_at' => now()]);

            return;
        }
        $active = FileTransfer::query()->whereIn('status', ['PREPARING', 'TRANSFERRING', 'VERIFYING'])->where('id', '!=', $transfer->id)->count();
        if ($active >= (int) config('file_manager.max_active_transfers', 3)) {
            throw new RuntimeException('The configured active-transfer concurrency limit has been reached.');
        }
        $serverActive = FileTransfer::query()->whereIn('status', ['PREPARING', 'TRANSFERRING', 'VERIFYING'])->where('id', '!=', $transfer->id)->where(fn ($query) => $query->whereIn('source_server_id', [$transfer->source_server_id, $transfer->destination_server_id])->orWhereIn('destination_server_id', [$transfer->source_server_id, $transfer->destination_server_id]))->count();
        if ($serverActive >= (int) config('file_manager.max_active_transfers_per_server', 2)) {
            throw new RuntimeException('A source or destination server reached its transfer concurrency limit.');
        }

        $lockKey = 'file-transfer-destination:'.hash('sha256', $transfer->destination_server_id.'|'.$transfer->destination_path);
        Cache::lock($lockKey, 7200)->block(10, function () use ($transfer): void {
            $this->perform($transfer);
        });
    }

    private function perform(FileTransfer $transfer): void
    {
        $workspace = $this->staging->directory('transfer-'.$transfer->id);
        $transfer->update(['status' => 'PREPARING', 'started_at' => now(), 'attempt' => $transfer->attempt + 1, 'error_code' => null, 'error_message' => null]);
        $this->audit->record('FILE_TRANSFER_STARTED', $transfer->requester, transfer: $transfer, metadata: ['source_path' => $transfer->source_path, 'destination_path' => $transfer->destination_path]);
        $this->notifications->send($transfer->fresh(), 'FILE_TRANSFER_STARTED');
        try {
            $source = $this->files->stat($transfer->sourceServer, $transfer->source_path);
            $isDirectory = $source['type'] === 'DIRECTORY';
            if ($source['type'] === 'SYMLINK' || $source['type'] === 'SPECIAL') {
                throw new RuntimeException('Symbolic links and special files cannot be transferred.');
            }
            $this->staging->ensureCapacity(max(1, (int) ($source['size'] ?? 0)));
            $transfer->update(['bytes_total' => (int) ($source['size'] ?? 0), 'status' => 'TRANSFERRING']);

            if ($isDirectory) {
                $download = $this->files->downloadDirectoryToLocal($transfer->sourceServer, $transfer->source_path, $workspace.'/source');
                $localSource = $download['local_path'];
                $transfer->update(['bytes_total' => $download['size']]);
            } else {
                $localSource = $workspace.'/'.basename($source['path']);
                $download = $this->files->downloadToLocal($transfer->sourceServer, $transfer->source_path, $localSource);
            }
            $sourceChecksum = $this->hashPath($localSource);
            $transfer->update(['bytes_transferred' => (int) $download['size'], 'source_checksum' => $sourceChecksum]);
            if ($transfer->fresh()->status === 'CANCEL_REQUESTED') {
                $transfer->update(['status' => 'CANCELLED', 'finished_at' => now()]);

                return;
            }

            $destination = $transfer->destination_path;
            if ($transfer->compression_enabled) {
                $extension = match ($transfer->compression_format) {
                    'ZIP' => '.zip', 'TAR' => '.tar', default => '.tar.gz'
                };
                if (! str_ends_with(strtolower($destination), $extension)) {
                    $destination .= $extension;
                }
                $archive = $workspace.'/payload'.$extension;
                $localSource = $this->archives->create($localSource, $archive, $transfer->compression_format ?: 'TAR_GZ');
                $isDirectory = false;
                $sourceChecksum = hash_file('sha256', $localSource);
                $transfer->update(['bytes_total' => filesize($localSource) ?: 0, 'bytes_transferred' => filesize($localSource) ?: 0, 'source_checksum' => $sourceChecksum, 'destination_path' => $destination]);
            }
            $partial = $destination.'.opscore-partial-'.$transfer->id;
            try {
                $existing = $this->files->stat($transfer->destinationServer, $destination, 'write');
            } catch (Throwable) {
                $existing = null;
            }
            if ($existing) {
                if ($transfer->existing_file_policy === 'SKIP') {
                    $transfer->update(['status' => 'SUCCESS', 'files_skipped' => 1, 'finished_at' => now()]);
                    $this->audit->record('FILE_TRANSFER_SKIPPED', $transfer->requester, transfer: $transfer);
                    $this->markSchedule($transfer, true);
                    $this->notifications->send($transfer->fresh(), 'FILE_TRANSFER_SUCCESS');

                    return;
                }
                if ($transfer->existing_file_policy === 'FAIL') {
                    throw new RuntimeException('The destination already exists and policy is FAIL.');
                }
                if ($transfer->existing_file_policy === 'RENAME') {
                    $destination .= '.'.now()->format('YmdHis');
                }
                if ($transfer->existing_file_policy === 'OVERWRITE') {
                    $this->files->delete($transfer->destinationServer, $destination, $existing['type'] === 'DIRECTORY');
                }
            }
            if ($isDirectory) {
                $this->files->uploadDirectoryFromLocal($transfer->destinationServer, $localSource, $partial);
            } else {
                $this->files->uploadFromLocal($transfer->destinationServer, $localSource, $partial);
            }
            $transfer->update(['status' => 'VERIFYING']);

            $destinationChecksum = null;
            if ($transfer->checksum_verification) {
                if ($isDirectory) {
                    $verificationRoot = $workspace.'/verification';
                    $verification = $this->files->downloadDirectoryToLocal($transfer->destinationServer, $partial, $verificationRoot);
                    $destinationChecksum = $this->hashPath($verification['local_path']);
                } else {
                    $destinationChecksum = $this->files->checksum($transfer->destinationServer, $partial);
                }
                if (! hash_equals($sourceChecksum, $destinationChecksum)) {
                    throw new RuntimeException('CHECKSUM_MISMATCH: source and destination SHA-256 values differ.');
                }
            }
            $this->files->rename($transfer->destinationServer, $partial, $destination);
            if ($transfer->delete_source_after_success) {
                $this->files->delete($transfer->sourceServer, $transfer->source_path, $source['type'] === 'DIRECTORY');
            }
            $transfer->update(['destination_path' => $destination, 'status' => 'SUCCESS', 'destination_checksum' => $destinationChecksum, 'files_completed' => 1, 'finished_at' => now()]);
            $this->audit->record('FILE_TRANSFER_SUCCESS', $transfer->requester, transfer: $transfer);
            $this->markSchedule($transfer, true);
            $this->notifications->send($transfer->fresh(), 'FILE_TRANSFER_SUCCESS');
        } catch (Throwable $exception) {
            $code = str_contains($exception->getMessage(), 'CHECKSUM_MISMATCH') ? 'CHECKSUM_MISMATCH' : $this->failureCode($exception->getMessage());
            $transfer->update(['status' => $code === 'CHECKSUM_MISMATCH' ? 'FAILED_VERIFICATION' : 'FAILED', 'files_failed' => 1, 'finished_at' => now(), 'error_code' => $code, 'error_message' => mb_substr(preg_replace('/\s+/', ' ', $exception->getMessage()), 0, 2000)]);
            $this->audit->record('FILE_TRANSFER_FAILED', $transfer->requester, transfer: $transfer, metadata: ['error_code' => $code]);
            $this->markSchedule($transfer, false);
            $this->notifications->send($transfer->fresh(), 'FILE_TRANSFER_FAILED');
            throw $exception;
        } finally {
            $this->staging->remove($workspace);
        }
    }

    private function hashPath(string $path): string
    {
        if (is_file($path)) {
            return hash_file('sha256', $path);
        }
        $hash = hash_init('sha256');
        $base = rtrim(realpath($path) ?: $path, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;
        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->isFile() && ! $file->isLink()) {
                $files[] = $file->getPathname();
            }
        }
        sort($files, SORT_STRING);
        foreach ($files as $file) {
            hash_update($hash, substr($file, strlen($base))."\0");
            hash_update_file($hash, $file);
        }

        return hash_final($hash);
    }

    private function failureCode(string $message): string
    {
        $lower = strtolower($message);
        if (str_contains($lower, 'source') && str_contains($lower, 'not found')) {
            return 'SOURCE_PATH_NOT_FOUND';
        }
        if (str_contains($lower, 'disk') || str_contains($lower, 'space')) {
            return 'DESTINATION_NO_SPACE';
        }
        if (str_contains($lower, 'tunnel')) {
            return 'DESTINATION_TUNNEL_FAILED';
        }
        if (str_contains($lower, 'authentication') || str_contains($lower, 'ssh')) {
            return 'DESTINATION_SSH_FAILED';
        }

        return 'TRANSFER_INTERRUPTED';
    }

    private function markSchedule(FileTransfer $transfer, bool $success): void
    {
        if (! $transfer->schedule) {
            return;
        }
        $transfer->schedule->update($success
            ? ['last_success_at' => now(), 'successful_runs' => $transfer->schedule->successful_runs + 1]
            : ['last_failure_at' => now()]);
    }
}
