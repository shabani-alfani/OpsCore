<?php

namespace Tests\Feature;

use App\Models\Task;
use App\Models\User;
use App\Services\TaskReminderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class TaskCreationTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_can_create_a_task(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson(route('tasks.store'), [
            'title' => 'Prepare monthly report',
            'description' => 'Prepare the August report.',
            'recipient_email' => 'recipient@example.com',
            'recipient_phone' => '+255712345678',
            'task_date' => '2026-08-25',
            'task_time' => '09:00',
            'deadline_date' => '2026-08-25',
            'deadline_time' => '11:00',
            'priority' => 'medium',
            'recurrence' => 'weekly',
            'repeat_interval' => 2,
            'repeat_until' => '2026-09-30',
            'email_enabled' => true,
            'sms_enabled' => true,
        ]);

        $response->assertCreated()
            ->assertJsonPath('message', 'Task created successfully.')
            ->assertJsonPath('task.title', 'Prepare monthly report');

        $this->assertDatabaseHas('tasks', [
            'created_by' => $user->id,
            'title' => 'Prepare monthly report',
            'priority' => 'medium',
            'status' => 'pending',
            'recurrence' => 'weekly',
            'repeat_interval' => 2,
            'email_enabled' => true,
            'sms_enabled' => true,
        ]);
    }

    public function test_deadline_must_be_later_than_the_scheduled_time(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson(route('tasks.store'), [
            'title' => 'Prepare monthly report',
            'task_date' => '2026-08-25',
            'task_time' => '10:00',
            'deadline_date' => '2026-08-25',
            'deadline_time' => '09:00',
            'priority' => 'medium',
            'recurrence' => 'none',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors('deadline_date');

        $this->assertDatabaseCount('tasks', 0);
    }

    public function test_enabled_notification_channels_require_valid_recipients(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson(route('tasks.store'), [
            'title' => 'Prepare monthly report',
            'task_date' => '2026-08-25',
            'task_time' => '09:00',
            'deadline_date' => '2026-08-25',
            'deadline_time' => '11:00',
            'priority' => 'medium',
            'recurrence' => 'none',
            'email_enabled' => true,
            'sms_enabled' => true,
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['recipient_email', 'recipient_phone']);
    }

    public function test_task_owner_can_view_update_and_delete_a_task(): void
    {
        $user = User::factory()->create();
        $task = Task::create([
            'created_by' => $user->id,
            'title' => 'Original task title',
            'scheduled_at' => '2026-08-25 09:00:00+00',
            'deadline_at' => '2026-08-25 11:00:00+00',
            'priority' => 'medium',
            'status' => 'pending',
            'recurrence' => 'none',
            'email_enabled' => false,
            'sms_enabled' => false,
        ]);

        $this->actingAs($user)->getJson(route('tasks.show', $task))
            ->assertOk()
            ->assertJsonPath('task.title', 'Original task title');

        $this->actingAs($user)->putJson(route('tasks.update', $task), [
            'title' => 'Updated task title',
            'task_date' => '2026-08-26',
            'task_time' => '10:00',
            'deadline_date' => '2026-08-26',
            'deadline_time' => '12:00',
            'priority' => 'high',
            'recurrence' => 'none',
        ])->assertOk()
            ->assertJsonPath('message', 'Task updated successfully.')
            ->assertJsonPath('task.title', 'Updated task title');

        $this->assertDatabaseHas('tasks', ['id' => $task->id, 'title' => 'Updated task title', 'priority' => 'high']);

        $this->actingAs($user)->deleteJson(route('tasks.destroy', $task))
            ->assertOk()
            ->assertJsonPath('message', 'Task deleted successfully.');

        $this->assertDatabaseMissing('tasks', ['id' => $task->id]);
    }

    public function test_due_task_reminder_and_deadline_escalation_are_sent_automatically_once(): void
    {
        Mail::fake();
        Http::fake(['https://sms.test/send' => Http::response(['success' => true, 'messageId' => 'message-123'])]);
        config(['mail.default' => 'smtp', 'sms.provider' => 'custom', 'sms.api_key' => 'test-key', 'sms.system_id' => 'system-id', 'sms.gateway_url' => 'https://sms.test/send']);
        $user = User::factory()->create();
        $task = Task::create([
            'created_by' => $user->id,
            'title' => 'Confirm system backup',
            'recipient_email' => 'ops@example.com',
            'recipient_phone' => '+255712345678',
            'scheduled_at' => now()->subMinutes(2),
            'deadline_at' => now()->addMinute(),
            'priority' => 'high',
            'status' => 'pending',
            'recurrence' => 'none',
            'email_enabled' => true,
            'sms_enabled' => true,
        ]);

        $reminders = app(TaskReminderService::class);
        $this->assertSame(1, $reminders->processDue());
        $this->assertNotNull($task->fresh()->scheduled_reminder_sent_at);
        $this->assertDatabaseCount('task_notification_logs', 2);
        $this->assertDatabaseHas('task_notification_logs', ['task_id' => $task->id, 'type' => 'REMINDER', 'channel' => 'EMAIL', 'delivery_status' => 'SENT']);
        $this->assertSame(0, $reminders->processDue());

        $task->update(['deadline_at' => now()->subMinute()]);
        $this->assertSame(1, $reminders->processDue());
        $this->assertDatabaseHas('task_notification_logs', ['task_id' => $task->id, 'type' => 'ESCALATION', 'channel' => 'SMS', 'delivery_status' => 'SENT']);
        $this->assertSame(0, $reminders->processDue());
    }

    public function test_task_owner_can_manually_send_a_reminder_to_a_selected_channel(): void
    {
        Mail::fake();
        config(['mail.default' => 'smtp']);
        $user = User::factory()->create();
        $task = Task::create([
            'created_by' => $user->id,
            'title' => 'Confirm system backup',
            'scheduled_at' => now()->addHour(),
            'deadline_at' => now()->addHours(2),
            'priority' => 'high',
            'status' => 'pending',
            'recurrence' => 'none',
            'email_enabled' => true,
            'sms_enabled' => false,
        ]);

        $this->actingAs($user)->postJson(route('tasks.reminders.send', $task), ['channel' => 'EMAIL', 'recipient' => 'ops@example.com'])
            ->assertOk()
            ->assertJsonPath('notification.delivery_status', 'SENT')
            ->assertJsonPath('notification.channel', 'EMAIL');

        $this->assertDatabaseHas('task_notification_logs', ['task_id' => $task->id, 'type' => 'MANUAL', 'recipient' => 'ops@example.com', 'delivery_status' => 'SENT']);
    }
}
