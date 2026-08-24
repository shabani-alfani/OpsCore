<?php

namespace App\Services\FileManager;

use App\Models\FileManagerAuditEvent;
use App\Models\FileServer;
use App\Models\FileSyncJob;
use App\Models\FileTransfer;
use App\Models\FileTransferSchedule;
use App\Models\User;

class FileManagerAuditService
{
    public function record(string $event, ?User $user = null, ?FileServer $server = null, ?FileTransfer $transfer = null, ?FileSyncJob $sync = null, ?FileTransferSchedule $schedule = null, array $metadata = []): void
    {
        FileManagerAuditEvent::create(['user_id' => $user?->id, 'file_server_id' => $server?->id, 'file_transfer_id' => $transfer?->id, 'sync_job_id' => $sync?->id, 'schedule_id' => $schedule?->id, 'event_type' => $event, 'ip_address' => request()?->ip(), 'metadata' => $this->safe($metadata)]);
    }

    private function safe(array $metadata): array
    {
        foreach (['secret', 'password', 'passphrase', 'private_key', 'credential', 'token', 'contents'] as $key) {
            unset($metadata[$key]);
        }

        return collect($metadata)->map(fn ($value) => is_string($value) ? mb_substr($value, 0, 2048) : $value)->all();
    }
}
