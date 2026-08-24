<?php

namespace App\Services;

use App\Models\SslMonitor;
use App\Models\SslMonitorNotificationLog;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SslMonitorNotificationService
{
    public function sendManual(SslMonitor $monitor, string $channel, string $recipient): SslMonitorNotificationLog
    {
        $at = now(config('app.timezone'))->format('Y-m-d H:i:s');
        $expiry = $monitor->valid_to_at?->timezone(config('app.timezone'))->format('Y-m-d H:i') ?? 'Not checked';
        $message = "OpsCore SSL certificate notification\nCertificate: {$monitor->name}\nTarget: {$monitor->domain}:{$monitor->port}\nStatus: {$monitor->current_status}\nExpires: {$expiry}\nDays remaining: ".($monitor->days_remaining ?? 'Unknown')."\nTimestamp: {$at}";
        $log = SslMonitorNotificationLog::create(['ssl_monitor_id' => $monitor->id, 'channel' => $channel, 'recipient' => $recipient, 'message' => $message, 'delivery_status' => 'QUEUED']);

        if ($channel === 'SMS') {
            if (strtolower((string) config('sms.provider')) !== 'custom') {
                $log->update(['delivery_status' => 'SKIPPED', 'provider_response' => 'SMS was not sent: no supported SMS provider is configured.']);

                return $log->refresh();
            }
            try {
                $result = app(CustomSmsGatewayService::class)->send($recipient, $message);
                $log->update(['delivery_status' => 'SENT', 'sent_at' => now(), 'provider_response' => 'Accepted by SMS gateway.'.($result['message_id'] ? " Message ID: {$result['message_id']}." : '').' '.$result['response']]);
            } catch (Throwable $exception) {
                $log->update(['delivery_status' => 'FAILED', 'provider_response' => mb_substr($exception->getMessage(), 0, 5000)]);
            }

            return $log->refresh();
        }

        $mailer = (string) config('mail.default');
        if (in_array($mailer, ['array', 'log'], true)) {
            $log->update(['delivery_status' => 'SKIPPED', 'provider_response' => "Email was not sent externally: the {$mailer} mailer is configured."]);

            return $log->refresh();
        }
        try {
            Mail::raw($message, fn ($mail) => $mail->to($recipient)->subject("[OpsCore] SSL {$monitor->name} {$monitor->current_status}"));
            $log->update(['delivery_status' => 'SENT', 'sent_at' => now(), 'provider_response' => "Accepted by the {$mailer} mailer."]);
        } catch (Throwable $exception) {
            $log->update(['delivery_status' => 'FAILED', 'provider_response' => mb_substr($exception->getMessage(), 0, 5000)]);
        }

        return $log->refresh();
    }
}
