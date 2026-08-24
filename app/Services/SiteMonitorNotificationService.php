<?php

namespace App\Services;

use App\Models\SiteMonitor;
use App\Models\SiteMonitorNotificationLog;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SiteMonitorNotificationService
{
    public function sendManual(SiteMonitor $monitor, string $channel, string $recipient): SiteMonitorNotificationLog
    {
        $at = now(config('app.timezone'))->format('Y-m-d H:i:s');
        $message = "OpsCore site availability notification\nSite: {$monitor->name}\nTarget: {$monitor->normalized_url}\nStatus: {$monitor->current_status}\nHTTP status: ".($monitor->last_http_status ?? 'Not checked')."\nResponse: ".($monitor->last_response_time_ms === null ? 'Not checked' : $monitor->last_response_time_ms.' ms')."\nTimestamp: {$at}";
        $log = SiteMonitorNotificationLog::create(['site_monitor_id' => $monitor->id, 'channel' => $channel, 'recipient' => $recipient, 'message' => $message, 'delivery_status' => 'QUEUED']);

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
            Mail::raw($message, fn ($mail) => $mail->to($recipient)->subject("[OpsCore] Site {$monitor->name} {$monitor->current_status}"));
            $log->update(['delivery_status' => 'SENT', 'sent_at' => now(), 'provider_response' => "Accepted by the {$mailer} mailer."]);
        } catch (Throwable $exception) {
            $log->update(['delivery_status' => 'FAILED', 'provider_response' => mb_substr($exception->getMessage(), 0, 5000)]);
        }

        return $log->refresh();
    }

    public function sendAutomaticTransition(SiteMonitor $monitor, string $previousStatus): void
    {
        $isOutage = $monitor->current_status === 'DOWN' && $previousStatus !== 'DOWN';
        $isRecovery = $previousStatus === 'DOWN' && $monitor->current_status !== 'DOWN';
        if (! $isOutage && ! $isRecovery) {
            return;
        }

        foreach (['EMAIL' => $monitor->email, 'SMS' => $monitor->phone] as $channel => $recipient) {
            if (! $recipient) {
                continue;
            }
            try {
                $this->sendManual($monitor, $channel, $recipient);
            } catch (Throwable $exception) {
                report($exception);
            }
        }
    }
}
