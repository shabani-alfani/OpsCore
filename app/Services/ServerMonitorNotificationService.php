<?php

namespace App\Services;

use App\Models\MonitoredServer;
use App\Models\ServerIncident;
use App\Models\ServerNotificationLog;
use Illuminate\Support\Facades\Mail;
use Throwable;

class ServerMonitorNotificationService
{
    public function send(MonitoredServer $server, string $channel, string $recipient, string $type, string $message, ?ServerIncident $incident = null): ServerNotificationLog
    {
        $log = ServerNotificationLog::create([
            'server_id' => $server->id, 'incident_id' => $incident?->id, 'type' => $type,
            'channel' => $channel, 'recipient' => $recipient, 'message' => $message, 'delivery_status' => 'QUEUED',
        ]);

        if ($channel === 'SMS') {
            if (strtolower((string) config('sms.provider')) !== 'custom') {
                $log->update(['delivery_status' => 'SKIPPED', 'provider_response' => 'SMS was not sent: no supported SMS provider is configured.']);

                return $log->refresh();
            }
            try {
                $result = app(CustomSmsGatewayService::class)->send($recipient, $message);
                $response = $result['message_id'] ? "Accepted by SMS gateway. Message ID: {$result['message_id']}." : 'Accepted by SMS gateway.';
                $log->update(['delivery_status' => 'SENT', 'sent_at' => now(), 'provider_response' => $response.' '.$result['response']]);
            } catch (Throwable $exception) {
                $log->update(['delivery_status' => 'FAILED', 'provider_response' => mb_substr($exception->getMessage(), 0, 5000)]);
            }

            return $log->refresh();
        }

        $mailer = (string) config('mail.default');
        if (in_array($mailer, ['array', 'log'], true)) {
            $log->update(['delivery_status' => 'SKIPPED', 'provider_response' => "Email was not sent externally: the {$mailer} mailer is configured. Configure SMTP to deliver email."]);

            return $log->refresh();
        }

        try {
            Mail::raw($message, fn ($mail) => $mail->to($recipient)->subject("[OpsCore] {$server->name} {$type}"));
            $log->update(['delivery_status' => 'SENT', 'sent_at' => now(), 'provider_response' => "Accepted by the {$mailer} mailer."]);
        } catch (Throwable $exception) {
            $log->update(['delivery_status' => 'FAILED', 'provider_response' => mb_substr($exception->getMessage(), 0, 5000)]);
        }

        return $log->refresh();
    }

    public function sendManual(MonitoredServer $server, string $channel, string $recipient): ServerNotificationLog
    {
        $at = now(config('app.timezone'))->format('Y-m-d H:i:s');
        $message = "OpsCore test notification\nServer: {$server->name}\nTarget: {$server->target()}\nChannel: {$channel}\nTimestamp: {$at}\nThis verifies the monitor notification configuration.";

        return $this->send($server, $channel, $recipient, 'TEST', $message);
    }
}
