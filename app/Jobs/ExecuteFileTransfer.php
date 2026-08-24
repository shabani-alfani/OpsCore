<?php

namespace App\Jobs;

use App\Models\FileTransfer;
use App\Services\FileManager\FileTransferManager;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ExecuteFileTransfer implements ShouldQueue
{
    use Queueable;

    public int $timeout = 7200;

    public int $tries = 3;

    public array $backoff = [30, 120, 300];

    public function __construct(public int $transferId)
    {
        $this->onQueue((string) config('file_manager.queue', 'file-manager'));
    }

    public function handle(FileTransferManager $manager): void
    {
        if ($transfer = FileTransfer::find($this->transferId)) {
            $manager->execute($transfer);
        }
    }
}
