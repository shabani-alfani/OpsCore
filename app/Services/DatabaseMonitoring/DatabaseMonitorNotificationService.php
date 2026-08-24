<?php

namespace App\Services\DatabaseMonitoring;

use App\Models\DatabaseAlertEvent;
use App\Models\DatabaseIncident;
use App\Models\MonitoredDatabaseServer;
use App\Services\CustomSmsGatewayService;
use Illuminate\Support\Facades\Mail;
use Throwable;

class DatabaseMonitorNotificationService
{
    public function sendManual(MonitoredDatabaseServer $server, string $channel, string $recipient): DatabaseAlertEvent
    {
        $timestamp = now(config('app.timezone'))->format('Y-m-d H:i:s');
        $message = "OpsCore database monitor test notification\nDatabase server: {$server->name}\nEngine: {$server->engine}\nTarget: {$server->host}:{$server->port}\nChannel: {$channel}\nTimestamp: {$timestamp}\nThis verifies the database monitor notification configuration.";

        return $this->deliver($server, null, 'TEST', $channel, $recipient, $message);
    }

    public function send(MonitoredDatabaseServer $server, DatabaseIncident $incident, string $type, string $channel, string $recipient): DatabaseAlertEvent
    {
        $message = "OpsCore database incident\nDatabase server: {$server->name}\nEngine: {$server->engine}\nTarget: {$server->host}:{$server->port}\nIssue: {$incident->title}\nSeverity: {$incident->severity}\nStatus: {$type}\nDetected: ".now(config('app.timezone'))->format('Y-m-d H:i:s')."\n{$incident->summary}";

        return $this->deliver($server, $incident, $type, $channel, $recipient, $message);
    }

    private function deliver(MonitoredDatabaseServer $server, ?DatabaseIncident $incident, string $type, string $channel, string $recipient, string $message): DatabaseAlertEvent
    {
        $event = DatabaseAlertEvent::create(['database_server_id' => $server->id, 'database_incident_id' => $incident?->id, 'type' => $type, 'channel' => $channel, 'recipient' => $recipient, 'message' => $message, 'delivery_status' => 'QUEUED']);
        if ($channel === 'SMS') {
            if (strtolower((string) config('sms.provider')) !== 'custom') {
                $event->update(['delivery_status' => 'SKIPPED', 'provider_response' => 'SMS provider is not configured.']);

                return $event->refresh();
            }
            try {
                $result = app(CustomSmsGatewayService::class)->send($recipient, $message);
                $event->update(['delivery_status' => 'SENT', 'sent_at' => now(), 'provider_response' => 'Accepted by SMS gateway.'.($result['message_id'] ? " Message ID: {$result['message_id']}." : '')]);
            } catch (Throwable $exception) {
                $event->update(['delivery_status' => 'FAILED', 'provider_response' => mb_substr($exception->getMessage(), 0, 5000)]);
            }

            return $event->refresh();
        }
        $mailer = (string) config('mail.default');
        if (in_array($mailer, ['array', 'log'], true)) {
            $event->update(['delivery_status' => 'SKIPPED', 'provider_response' => "Email was not sent externally: the {$mailer} mailer is configured."]);

            return $event->refresh();
        }
        $subject = $incident ? "[OpsCore] Database {$incident->severity}: {$server->name}" : "[OpsCore] Database notification test: {$server->name}";
        try {
            Mail::raw($message, fn ($mail) => $mail->to($recipient)->subject($subject));
            $event->update(['delivery_status' => 'SENT', 'sent_at' => now(), 'provider_response' => "Accepted by the {$mailer} mailer."]);
        } catch (Throwable $exception) {
            $event->update(['delivery_status' => 'FAILED', 'provider_response' => mb_substr($exception->getMessage(), 0, 5000)]);
        }

        return $event->refresh();
    }
}
