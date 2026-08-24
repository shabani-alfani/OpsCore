<?php

namespace App\Services;

use App\Models\Task;
use App\Models\TaskNotificationLog;
use Illuminate\Support\Facades\Mail;
use Throwable;

class TaskNotificationService
{
    public function send(Task $task, string $channel, string $recipient, string $type, string $message): TaskNotificationLog
    {
        $log = TaskNotificationLog::create([
            'task_id' => $task->id,
            'type' => $type,
            'channel' => $channel,
            'recipient' => $recipient,
            'message' => $message,
            'delivery_status' => 'QUEUED',
        ]);

        if ($channel === 'SMS') {
            if (strtolower((string) config('sms.provider')) !== 'custom') {
                $log->update(['delivery_status' => 'SKIPPED', 'provider_response' => 'SMS was not sent: no supported SMS provider is configured.']);

                return $log->refresh();
            }

            try {
                $result = app(CustomSmsGatewayService::class)->send($recipient, $message);
                $messageId = $result['message_id'] ? " Message ID: {$result['message_id']}." : '';
                $log->update(['delivery_status' => 'SENT', 'sent_at' => now(), 'provider_response' => 'Accepted by SMS gateway.'.$messageId.' '.$result['response']]);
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
            Mail::raw($message, fn ($mail) => $mail->to($recipient)->subject("[OpsCore] {$task->title} {$type}"));
            $log->update(['delivery_status' => 'SENT', 'sent_at' => now(), 'provider_response' => "Accepted by the {$mailer} mailer."]);
        } catch (Throwable $exception) {
            $log->update(['delivery_status' => 'FAILED', 'provider_response' => mb_substr($exception->getMessage(), 0, 5000)]);
        }

        return $log->refresh();
    }

    /** @return array<int, TaskNotificationLog> */
    public function sendAutomatic(Task $task, string $type): array
    {
        $at = now(config('tasks.timezone'))->format('Y-m-d H:i:s');
        $message = $type === 'ESCALATION'
            ? "OpsCore task escalation\nTask: {$task->title}\nDeadline: {$task->deadline_at->timezone(config('tasks.timezone'))->format('Y-m-d H:i')}\nStatus: PENDING\nTimestamp: {$at}\nThe deadline has been reached."
            : "OpsCore task reminder\nTask: {$task->title}\nScheduled: {$task->scheduled_at->timezone(config('tasks.timezone'))->format('Y-m-d H:i')}\nDeadline: {$task->deadline_at->timezone(config('tasks.timezone'))->format('Y-m-d H:i')}\nTimestamp: {$at}";
        $logs = [];

        if ($task->email_enabled && $task->recipient_email) {
            $logs[] = $this->send($task, 'EMAIL', $task->recipient_email, $type, $message);
        }
        if ($task->sms_enabled && $task->recipient_phone) {
            $logs[] = $this->send($task, 'SMS', $task->recipient_phone, $type, $message);
        }

        return $logs;
    }

    public function sendManual(Task $task, string $channel, string $recipient): TaskNotificationLog
    {
        $at = now(config('tasks.timezone'))->format('Y-m-d H:i:s');
        $message = "OpsCore task reminder\nTask: {$task->title}\nScheduled: {$task->scheduled_at->timezone(config('tasks.timezone'))->format('Y-m-d H:i')}\nDeadline: {$task->deadline_at->timezone(config('tasks.timezone'))->format('Y-m-d H:i')}\nTimestamp: {$at}";

        return $this->send($task, $channel, $recipient, 'MANUAL', $message);
    }
}
