<?php

namespace App\Services\FileManager;

use App\Models\FileManagerNotificationEvent;
use App\Models\FileTransfer;
use App\Services\CustomSmsGatewayService;
use Illuminate\Support\Facades\Mail;
use Throwable;

class FileManagerNotificationService
{
    public function send(FileTransfer $transfer, string $event): void
    {
        $transfer->loadMissing(['sourceServer.creator', 'destinationServer', 'schedule']);
        if ($transfer->schedule && ! $this->scheduleAllows($transfer->schedule->notification_policy, $event)) {
            return;
        }
        $user = $transfer->sourceServer->creator;
        $message = "OpsCore {$event}\nTransfer: {$transfer->transfer_number}\nSource: {$transfer->sourceServer->name}\nDestination: {$transfer->destinationServer->name}\nStatus: {$transfer->status}\nTransferred: {$transfer->bytes_transferred} / ".($transfer->bytes_total ?? 'unknown')." bytes\nReason: ".($transfer->error_message ?: 'None')."\nTimestamp: ".now()->format('Y-m-d H:i:s');
        $email = $transfer->sourceServer->notification_email ?: $user?->email;
        if ($email) {
            $this->deliver($transfer, $event, 'EMAIL', $email, $message);
        }
        if ($transfer->sourceServer->notification_phone) {
            $this->deliver($transfer, $event, 'SMS', $transfer->sourceServer->notification_phone, $message);
        }
    }

    private function scheduleAllows(string $policy, string $event): bool
    {
        if ($policy === 'NONE') {
            return false;
        }
        if ($policy === 'ALWAYS') {
            return true;
        }

        return ($policy === 'ON_FAILURE' && str_contains($event, 'FAILED'))
            || ($policy === 'ON_SUCCESS' && str_contains($event, 'SUCCESS'));
    }

    private function deliver(FileTransfer $transfer, string $event, string $channel, string $recipient, string $message): void
    {
        $log = FileManagerNotificationEvent::create(['file_transfer_id' => $transfer->id, 'event_type' => $event, 'channel' => $channel, 'recipient' => $recipient, 'delivery_status' => 'QUEUED']);
        try {
            if ($channel === 'SMS') {
                app(CustomSmsGatewayService::class)->send($recipient, $message);
            } else {
                Mail::raw($message, fn ($mail) => $mail->to($recipient)->subject("[OpsCore] {$event} {$transfer->transfer_number}"));
            }
            $log->update(['delivery_status' => 'SENT', 'provider_response' => 'Accepted by configured provider.', 'sent_at' => now()]);
        } catch (Throwable $exception) {
            $log->update(['delivery_status' => 'FAILED', 'provider_response' => mb_substr($exception->getMessage(), 0, 1000)]);
        }
    }
}
