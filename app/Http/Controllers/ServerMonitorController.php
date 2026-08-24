<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreMonitoredServerRequest;
use App\Models\MonitoredServer;
use App\Models\ServerIncident;
use App\Services\ServerMonitorNotificationService;
use App\Services\ServerMonitorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ServerMonitorController extends Controller
{
    public function index(Request $request): View
    {
        $base = MonitoredServer::query()->where('created_by', $request->user()->id)->where('is_active', true);
        $summary = $this->summary($request->user()->id);
        $servers = $base->when($request->filled('search'), fn ($query) => $query->where(fn ($search) => $search->where('name', 'ilike', '%'.$request->string('search').'%')->orWhere('domain', 'ilike', '%'.$request->string('search').'%')->orWhere('ip_address', 'ilike', '%'.$request->string('search').'%')))
            ->when($request->filled('status'), fn ($query) => $query->where('current_status', $request->string('status')))
            ->when($request->filled('method'), fn ($query) => $query->where('check_method', $request->string('method')))
            ->latest('updated_at')->get();

        return view('server-monitor', compact('servers', 'summary'));
    }

    public function store(StoreMonitoredServerRequest $request): JsonResponse
    {
        Gate::authorize('create', MonitoredServer::class);
        $server = MonitoredServer::create(['created_by' => $request->user()->id, ...$this->attributes($request->validated())])->refresh();

        return response()->json(['message' => 'Server monitor registered. Run a check to establish its availability.', 'server' => $this->payload($server)], 201);
    }

    public function show(MonitoredServer $server): JsonResponse
    {
        Gate::authorize('view', $server);
        $server->load(['checkResults' => fn ($query) => $query->latest('checked_at')->limit(12), 'incidents' => fn ($query) => $query->latest('started_at')->limit(8), 'notificationLogs' => fn ($query) => $query->latest()->limit(8)]);

        return response()->json(['server' => $this->payload($server, true)]);
    }

    public function update(StoreMonitoredServerRequest $request, MonitoredServer $server): JsonResponse
    {
        Gate::authorize('update', $server);
        $server->update($this->attributes($request->validated()));

        return response()->json(['message' => 'Monitor configuration updated.', 'server' => $this->payload($server->refresh())]);
    }

    public function destroy(MonitoredServer $server): JsonResponse
    {
        Gate::authorize('delete', $server);
        $server->update(['is_active' => false, 'monitoring_status' => 'DISABLED']);
        $server->delete();

        return response()->json(['message' => 'Server monitor removed. Historical records were retained.']);
    }

    public function check(Request $request, MonitoredServer $server, ServerMonitorService $monitor): JsonResponse
    {
        Gate::authorize('update', $server);
        $result = $monitor->check($server, true);

        return response()->json(['message' => $result ? 'Server check completed.' : 'A check is already running.', 'server' => $this->payload($server->refresh()), 'result' => $result ? $this->resultPayload($result) : null, 'summary' => $this->summary($request->user()->id)]);
    }

    public function checkAll(Request $request, ServerMonitorService $monitor): JsonResponse
    {
        $checked = 0;
        MonitoredServer::query()->where('created_by', $request->user()->id)->where('is_active', true)->where('monitoring_status', 'ACTIVE')->each(function (MonitoredServer $server) use ($monitor, &$checked): void {
            if ($monitor->check($server, true)) {
                $checked++;
            }
        });

        return response()->json(['message' => "Completed checks for {$checked} server(s).", 'checked' => $checked, 'summary' => $this->summary($request->user()->id)]);
    }

    public function toggleMonitoring(Request $request, MonitoredServer $server): JsonResponse
    {
        Gate::authorize('update', $server);
        $status = $server->monitoring_status === 'ACTIVE' ? 'PAUSED' : 'ACTIVE';
        $server->update(['monitoring_status' => $status]);

        return response()->json(['message' => "Monitoring {$status}.", 'server' => $this->payload($server->refresh())]);
    }

    public function sendNotification(Request $request, MonitoredServer $server, ServerMonitorNotificationService $notifier): JsonResponse
    {
        Gate::authorize('update', $server);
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

        $log = $notifier->sendManual($server, $data['channel'], $data['recipient']);
        $message = match ($log->delivery_status) {
            'SENT' => "{$data['channel']} notification sent successfully to {$log->recipient}.",
            'SKIPPED' => $log->provider_response,
            default => "{$data['channel']} notification failed: ".($log->provider_response ?: 'Unknown provider error.'),
        };

        return response()->json(['message' => $message, 'notification' => ['id' => $log->id, 'channel' => $log->channel, 'recipient' => $log->recipient, 'delivery_status' => $log->delivery_status, 'provider_response' => $log->provider_response]]);
    }

    private function attributes(array $data): array
    {
        return collect($data)->only(['name', 'domain', 'ip_address', 'site', 'phone', 'email', 'description', 'check_method', 'expected_port', 'check_interval_minutes', 'timeout_seconds', 'failure_threshold', 'recovery_threshold', 'notifications_enabled', 'recovery_notification_enabled', 'maintenance_mode', 'maintenance_start_at', 'maintenance_end_at', 'monitoring_status'])->map(fn ($value) => $value === '' ? null : $value)->all() + ['site' => 'OpsCore'];
    }

    private function payload(MonitoredServer $server, bool $details = false): array
    {
        $value = [
            'id' => $server->id, 'name' => $server->name, 'domain' => $server->domain, 'ip_address' => $server->ip_address, 'target' => $server->target(), 'site' => $server->site,
            'phone' => $server->phone, 'email' => $server->email, 'description' => $server->description, 'check_method' => $server->check_method, 'expected_port' => $server->expected_port,
            'check_interval_minutes' => $server->check_interval_minutes, 'timeout_seconds' => $server->timeout_seconds, 'failure_threshold' => $server->failure_threshold, 'recovery_threshold' => $server->recovery_threshold,
            'notifications_enabled' => $server->notifications_enabled, 'recovery_notification_enabled' => $server->recovery_notification_enabled, 'maintenance_mode' => $server->maintenance_mode,
            'maintenance_start_at' => $server->maintenance_start_at?->format('Y-m-d\\TH:i'), 'maintenance_end_at' => $server->maintenance_end_at?->format('Y-m-d\\TH:i'), 'current_status' => $server->current_status,
            'monitoring_status' => $server->monitoring_status, 'last_checked_at' => $server->last_checked_at?->timezone(config('app.timezone'))->format('Y-m-d H:i:s'), 'last_response_time_ms' => $server->last_response_time_ms,
            'consecutive_failures' => $server->consecutive_failures, 'consecutive_successes' => $server->consecutive_successes,
        ];
        if ($details) {
            $value['check_results'] = $server->checkResults->map(fn ($result) => $this->resultPayload($result));
            $value['incidents'] = $server->incidents->map(fn ($incident) => ['type' => $incident->incident_type, 'started_at' => $incident->started_at->format('Y-m-d H:i:s'), 'ended_at' => $incident->ended_at?->format('Y-m-d H:i:s'), 'summary' => $incident->root_summary]);
            $value['notifications'] = $server->notificationLogs->map(fn ($log) => ['type' => $log->type, 'channel' => $log->channel, 'recipient' => $log->recipient, 'delivery_status' => $log->delivery_status, 'created_at' => $log->created_at->format('Y-m-d H:i:s')]);
        }

        return $value;
    }

    private function resultPayload($result): array
    {
        return ['status' => $result->status, 'checked_at' => $result->checked_at->timezone(config('app.timezone'))->format('Y-m-d H:i:s'), 'response_time_ms' => $result->response_time_ms, 'http_status_code' => $result->http_status_code, 'error_message' => $result->error_message];
    }

    private function summary(int $userId): array
    {
        $base = MonitoredServer::query()->where('created_by', $userId)->where('is_active', true);

        return [
            'total' => (clone $base)->count(), 'up' => (clone $base)->where('current_status', 'UP')->count(),
            'down' => (clone $base)->where('current_status', 'DOWN')->count(), 'maintenance' => (clone $base)->where('current_status', 'MAINTENANCE')->count(),
            'incidents' => ServerIncident::query()->whereNull('ended_at')->whereHas('server', fn ($query) => $query->where('created_by', $userId)->where('is_active', true))->count(),
        ];
    }
}
