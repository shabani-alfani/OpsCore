<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTaskRequest;
use App\Models\Task;
use App\Models\TaskNotificationLog;
use App\Services\TaskNotificationService;
use App\Services\TaskService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class TaskController extends Controller
{
    public function index(Request $request): View
    {
        $tasks = Task::query()
            ->where('created_by', $request->user()->id)
            ->with('notificationLogs')
            ->latest('scheduled_at')
            ->get();

        return view('core-tasks', [
            'tasks' => $tasks,
            'priorityCounts' => collect(Task::PRIORITIES)
                ->mapWithKeys(fn (string $priority): array => [$priority => $tasks->where('priority', $priority)->count()]),
        ]);
    }

    public function store(StoreTaskRequest $request, TaskService $taskService): JsonResponse
    {
        Gate::authorize('create', Task::class);

        $task = $taskService->create($request->validated(), $request->user());

        return response()->json([
            'message' => 'Task created successfully.',
            'task' => $this->taskPayload($task),
        ], 201);
    }

    public function show(Request $request, Task $task): JsonResponse
    {
        Gate::authorize('view', $task);

        return response()->json(['task' => $this->taskPayload($task->load('notificationLogs'))]);
    }

    public function update(StoreTaskRequest $request, Task $task, TaskService $taskService): JsonResponse
    {
        Gate::authorize('update', $task);

        $task = $taskService->update($task, $request->validated());

        return response()->json([
            'message' => 'Task updated successfully.',
            'task' => $this->taskPayload($task),
        ]);
    }

    public function destroy(Request $request, Task $task): JsonResponse
    {
        Gate::authorize('delete', $task);
        $task->delete();

        return response()->json(['message' => 'Task deleted successfully.']);
    }

    public function sendReminder(Request $request, Task $task, TaskNotificationService $notifier): JsonResponse
    {
        Gate::authorize('update', $task);
        $data = $request->validate([
            'channel' => ['required', 'in:EMAIL,SMS'],
            'recipient' => ['required', 'string', 'max:255'],
        ]);
        if ($data['channel'] === 'EMAIL') {
            validator($data, ['recipient' => ['email']])->validate();
        }
        if ($data['channel'] === 'SMS') {
            validator($data, ['recipient' => ['regex:/^\\+[1-9]\\d{7,29}$/']])->validate();
        }

        $notification = $notifier->sendManual($task, $data['channel'], $data['recipient']);
        $message = match ($notification->delivery_status) {
            'SENT' => "{$data['channel']} reminder sent successfully to {$notification->recipient}.",
            'SKIPPED' => $notification->provider_response,
            default => "{$data['channel']} reminder failed: ".($notification->provider_response ?: 'Unknown provider error.'),
        };

        return response()->json([
            'message' => $message,
            'notification' => ['id' => $notification->id, 'channel' => $notification->channel, 'recipient' => $notification->recipient, 'delivery_status' => $notification->delivery_status],
            'task' => $this->taskPayload($task->fresh()->load('notificationLogs')),
        ]);
    }

    private function taskPayload(Task $task): array
    {
        $timezone = config('tasks.timezone');
        $scheduledAt = $task->scheduled_at->timezone($timezone);
        $deadlineAt = $task->deadline_at->timezone($timezone);

        return [
            'id' => $task->id,
            'reference' => 'TSK-'.str_pad((string) $task->id, 6, '0', STR_PAD_LEFT),
            'title' => $task->title,
            'description' => $task->description,
            'category' => 'Uncategorized',
            'category_group' => 'General',
            'recipient_email' => $task->recipient_email,
            'recipient_phone' => $task->recipient_phone,
            'task_date' => $scheduledAt->format('Y-m-d'),
            'task_time' => $scheduledAt->format('H:i'),
            'deadline_date' => $deadlineAt->format('Y-m-d'),
            'deadline_time' => $deadlineAt->format('H:i'),
            'scheduled_at' => $scheduledAt->format('Y-m-d H:i'),
            'scheduled_timezone' => $timezone,
            'deadline_at' => $deadlineAt->format('Y-m-d H:i'),
            'deadline_state' => $task->status === 'pending' && $deadlineAt->isPast() ? 'Overdue' : 'On schedule',
            'priority' => strtoupper($task->priority),
            'priority_value' => $task->priority,
            'status' => strtoupper($task->status),
            'recurrence' => $task->recurrence,
            'repeat_interval' => $task->repeat_interval,
            'repeat_until' => $task->repeat_until?->timezone($timezone)->format('Y-m-d'),
            'email_enabled' => $task->email_enabled,
            'sms_enabled' => $task->sms_enabled,
            'reminder_status' => $task->reminderStatus(),
            'scheduled_reminder_sent_at' => $task->scheduled_reminder_sent_at?->timezone($timezone)->format('Y-m-d H:i'),
            'deadline_escalation_sent_at' => $task->deadline_escalation_sent_at?->timezone($timezone)->format('Y-m-d H:i'),
            'notifications' => $task->relationLoaded('notificationLogs') ? $task->notificationLogs->take(10)->map(fn (TaskNotificationLog $log) => ['type' => $log->type, 'channel' => $log->channel, 'recipient' => $log->recipient, 'delivery_status' => $log->delivery_status, 'created_at' => $log->created_at->timezone($timezone)->format('Y-m-d H:i')])->values() : [],
        ];
    }
}
