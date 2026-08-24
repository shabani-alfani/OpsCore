<?php

namespace App\Console\Commands;

use App\Jobs\ExecuteFileSync;
use App\Models\FileSyncJob;
use App\Models\FileTransferSchedule;
use App\Services\FileManager\FileScheduleCalculator;
use App\Services\FileManager\FileTransferFactory;
use Illuminate\Console\Command;

class DispatchFileManagerWork extends Command
{
    protected $signature = 'files:dispatch';

    protected $description = 'Dispatch due file sync and scheduled transfer work.';

    public function handle(FileTransferFactory $transfers, FileScheduleCalculator $calculator): int
    {
        FileSyncJob::query()->where('desired_state', 'RUNNING')->where(fn ($q) => $q->whereNull('next_run_at')->orWhere('next_run_at', '<=', now()))->each(function (FileSyncJob $job): void {
            $job->update(['runtime_state' => 'QUEUED', 'next_run_at' => now()->addSeconds($job->interval_seconds)]);
            ExecuteFileSync::dispatch($job->id);
        });
        FileTransferSchedule::query()->where('enabled', true)->where(fn ($q) => $q->whereNull('next_run_at')->orWhere('next_run_at', '<=', now()))->each(function (FileTransferSchedule $schedule) use ($transfers, $calculator): void {
            $transfers->create([
                'source_server_id' => $schedule->source_server_id, 'destination_server_id' => $schedule->destination_server_id, 'schedule_id' => $schedule->id,
                'source_path' => $schedule->source_path, 'destination_path' => $calculator->destination($schedule), 'existing_file_policy' => $schedule->existing_file_policy,
                'checksum_verification' => $schedule->checksum_verification, 'compression_enabled' => $schedule->compression_enabled, 'compression_format' => $schedule->compression_format,
                'delete_source_after_success' => $schedule->delete_source_after_success,
            ], $schedule->creator, 'SCHEDULE');
            $schedule->update(['last_run_at' => now(), 'next_run_at' => $schedule->schedule_type === 'ONE_TIME' ? null : $calculator->next($schedule), 'enabled' => $schedule->schedule_type === 'ONE_TIME' ? false : $schedule->enabled, 'total_runs' => $schedule->total_runs + 1]);
        });

        return self::SUCCESS;
    }
}
