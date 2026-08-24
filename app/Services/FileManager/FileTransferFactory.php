<?php

namespace App\Services\FileManager;

use App\Jobs\ExecuteFileTransfer;
use App\Models\FileTransfer;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Str;

class FileTransferFactory
{
    public function create(array $data, ?Authenticatable $user, string $trigger = 'MANUAL', bool $dispatch = true): FileTransfer
    {
        $transfer = FileTransfer::create([
            ...$data,
            'transfer_number' => 'FT-'.now()->format('Ymd').'-'.Str::upper(Str::random(10)),
            'requested_by' => $user?->getAuthIdentifier(),
            'trigger_type' => $trigger,
            'status' => $dispatch ? 'QUEUED' : 'PENDING',
            'transfer_method' => 'STAGED_SFTP',
        ]);
        if ($dispatch) {
            ExecuteFileTransfer::dispatch($transfer->id);
        }

        return $transfer;
    }
}
