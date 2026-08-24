<?php

namespace App\Services\Deployment;

use App\Models\Deployment;
use App\Models\DeploymentNotificationEvent;
use App\Services\CustomSmsGatewayService;
use Illuminate\Support\Facades\Mail;
use Throwable;

class DeploymentNotificationService
{
    public function send(Deployment $deployment, string $eventType): void
    {
        $project = $deployment->project;
        $message = "OpsCore deployment {$eventType}\nProject: {$project->name}\nEnvironment: {$project->environment}\nDeployment: {$deployment->deployment_number}\nStatus: {$deployment->status}\nCommit: ".($deployment->target_commit ?: 'not resolved')."\nTimestamp: ".now(config('app.timezone'))->format('Y-m-d H:i:s');
        if ($project->email_notifications_enabled && $project->notification_email) {
            $this->deliver($deployment, $eventType, 'EMAIL', $project->notification_email, $message);
        }
        if ($project->sms_notifications_enabled && $project->notification_phone) {
            $this->deliver($deployment, $eventType, 'SMS', $project->notification_phone, $message);
        }
    }

    private function deliver(Deployment $deployment, string $type, string $channel, string $recipient, string $message): void
    {
        $log = DeploymentNotificationEvent::create(['deployment_id' => $deployment->id, 'event_type' => $type, 'channel' => $channel, 'recipient' => $recipient, 'delivery_status' => 'QUEUED']);
        try {
            if ($channel === 'SMS') {
                $result = app(CustomSmsGatewayService::class)->send($recipient, $message);
                $response = 'Accepted by SMS gateway.'.($result['message_id'] ? ' Message ID: '.$result['message_id'] : '');
            } else {
                Mail::raw($message, fn ($mail) => $mail->to($recipient)->subject("[OpsCore] {$deployment->project->name} deployment {$type}"));
                $response = 'Accepted by the configured mailer.';
            }
            $log->update(['delivery_status' => 'SENT', 'provider_response' => $response, 'sent_at' => now()]);
        } catch (Throwable $exception) {
            $log->update(['delivery_status' => 'FAILED', 'provider_response' => mb_substr($exception->getMessage(), 0, 5000)]);
        }
    }
}
