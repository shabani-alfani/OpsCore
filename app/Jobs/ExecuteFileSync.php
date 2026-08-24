<?php

namespace App\Jobs;

use App\Models\FileSyncJob;
use App\Services\FileManager\FileSyncManager;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ExecuteFileSync implements ShouldQueue
{
    use Queueable;

    public int $timeout = 3600;

    public int $tries = 2;

    public array $backoff = [60, 300];

    public function __construct(public int $syncJobId)
    {
        $this->onQueue((string) config('file_manager.queue', 'file-manager'));
    }

    public function handle(FileSyncManager $manager): void
    {
        if ($job = FileSyncJob::find($this->syncJobId)) {
            $manager->execute($job);
        }
    }
}
