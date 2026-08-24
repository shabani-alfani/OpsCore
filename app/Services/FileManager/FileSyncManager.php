<?php

namespace App\Services\FileManager;

use App\Models\FileSyncJob;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class FileSyncManager
{
    public function __construct(private SftpRemoteFileService $files, private FileTransferFactory $transfers, private FileManagerAuditService $audit) {}

    public function preview(FileSyncJob $job): array
    {
        $job->loadMissing(['sourceServer.roots', 'destinationServer.roots']);
        $source = $this->relativeMap($this->files->listRecursive($job->sourceServer, $job->source_path), $job->source_path);
        $destination = $this->relativeMap($this->files->listRecursive($job->destinationServer, $job->destination_path), $job->destination_path);
        $copy = [];
        foreach ($source as $relative => $entry) {
            if (! $this->matches($relative, $job->include_patterns, $job->exclude_patterns)) {
                continue;
            }
            $target = $destination[$relative] ?? null;
            if (! $target || $job->conflict_policy === 'SOURCE_WINS' || ($job->conflict_policy === 'NEWER_WINS' && ($entry['modified'] ?? '') > ($target['modified'] ?? ''))) {
                $copy[] = $relative;
            } elseif ($job->conflict_policy === 'FAIL_ON_CONFLICT' && $target && (int) $entry['size'] !== (int) $target['size']) {
                throw new RuntimeException("Conflict detected for {$relative}.");
            }
        }
        $delete = $job->delete_destination_extras ? array_values(array_diff(array_keys($destination), array_keys($source))) : [];

        return ['copy' => $copy, 'delete' => $delete, 'source_count' => count($source), 'destination_count' => count($destination)];
    }

    public function execute(FileSyncJob $job): void
    {
        if ($job->desired_state !== 'RUNNING' && $job->sync_type !== 'ONE_TIME') {
            return;
        }
        $job->update(['runtime_state' => 'SCANNING', 'last_run_at' => now(), 'last_error_message' => null]);
        try {
            $preview = $this->preview($job);
            foreach ($preview['copy'] as $relative) {
                $this->transfers->create([
                    'source_server_id' => $job->source_server_id,
                    'destination_server_id' => $job->destination_server_id,
                    'sync_job_id' => $job->id,
                    'source_path' => rtrim($job->source_path, '/').'/'.$relative,
                    'destination_path' => rtrim($job->destination_path, '/').'/'.$relative,
                    'existing_file_policy' => $job->conflict_policy === 'SKIP_EXISTING' ? 'SKIP' : 'OVERWRITE',
                    'checksum_verification' => $job->checksum_verification,
                    'compression_enabled' => false,
                    'delete_source_after_success' => false,
                ], $job->creator, 'SYNC');
            }
            foreach ($preview['delete'] as $relative) {
                $remote = rtrim($job->destination_path, '/').'/'.$relative;
                $this->files->delete($job->destinationServer, $remote, false);
            }
            $job->update(['runtime_state' => $preview['copy'] ? 'TRANSFERRING' : 'IDLE', 'last_success_at' => now(), 'next_run_at' => $job->sync_type === 'CONTINUOUS' ? now()->addSeconds($job->interval_seconds) : null]);
            $this->audit->record('FILE_SYNC_DISPATCHED', $job->creator, sync: $job, metadata: ['copy_count' => count($preview['copy']), 'delete_count' => count($preview['delete'])]);
        } catch (Throwable $exception) {
            $job->update(['runtime_state' => 'FAILED', 'last_failure_at' => now(), 'last_error_message' => mb_substr($exception->getMessage(), 0, 2000), 'next_run_at' => now()->addSeconds($job->interval_seconds)]);
            throw $exception;
        }
    }

    private function relativeMap(array $files, string $root): array
    {
        $base = rtrim($root, '/').'/';
        $map = [];
        foreach ($files as $file) {
            if (str_starts_with($file['path'], $base)) {
                $map[substr($file['path'], strlen($base))] = $file;
            }
        }

        return $map;
    }

    private function matches(string $path, ?array $include, ?array $exclude): bool
    {
        if ($include && ! collect($include)->contains(fn ($pattern) => Str::is($pattern, $path))) {
            return false;
        }

        return ! ($exclude && collect($exclude)->contains(fn ($pattern) => Str::is($pattern, $path)));
    }
}
