<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreSslMonitorRequest;
use App\Models\SslMonitor;
use App\Services\SslMonitorNotificationService;
use App\Services\SslMonitorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class SslMonitorController extends Controller
{
    public function index(Request $request): Response
    {
        $base = SslMonitor::query()->where('created_by', $request->user()->id)->where('is_active', true);
        $monitors = (clone $base)->when($request->filled('search'), fn ($query) => $query->where(fn ($search) => $search->where('name', 'ilike', '%'.$request->string('search').'%')->orWhere('domain', 'ilike', '%'.$request->string('search').'%')))->when($request->filled('status'), fn ($query) => $query->where('current_status', $request->string('status')))->latest('updated_at')->get();

        $page = view('ssl-monitor', ['monitors' => $monitors, 'summary' => $this->summary($request->user()->id)])->render();
        $enhancement = view('ssl-monitor-enhancements')->render();

        return response(str_replace('</body>', $enhancement.'</body>', $page));
    }

    public function store(StoreSslMonitorRequest $request): JsonResponse
    {
        Gate::authorize('create', SslMonitor::class);
        $monitor = SslMonitor::create(['created_by' => $request->user()->id, ...$request->validated()])->refresh();

        return response()->json(['message' => 'SSL monitor registered. Run a check to load certificate details.', 'monitor' => $this->payload($monitor)], 201);
    }

    public function show(SslMonitor $sslMonitor): JsonResponse
    {
        Gate::authorize('view', $sslMonitor);
        $sslMonitor->load(['checkResults' => fn ($query) => $query->latest('checked_at')->limit(12), 'notificationLogs' => fn ($query) => $query->latest()->limit(8)]);

        return response()->json(['monitor' => $this->payload($sslMonitor, true)]);
    }

    public function update(StoreSslMonitorRequest $request, SslMonitor $sslMonitor): JsonResponse
    {
        Gate::authorize('update', $sslMonitor);
        $sslMonitor->update($request->validated());

        return response()->json(['message' => 'SSL monitor updated.', 'monitor' => $this->payload($sslMonitor->refresh())]);
    }

    public function destroy(SslMonitor $sslMonitor): JsonResponse
    {
        Gate::authorize('delete', $sslMonitor);
        $sslMonitor->update(['is_active' => false, 'monitoring_status' => 'DISABLED']);
        $sslMonitor->delete();

        return response()->json(['message' => 'SSL monitor removed. Certificate history was retained.']);
    }

    public function check(Request $request, SslMonitor $sslMonitor, SslMonitorService $monitor): JsonResponse
    {
        Gate::authorize('update', $sslMonitor);
        $result = $monitor->check($sslMonitor, true);

        return response()->json(['message' => $result ? 'SSL certificate check completed.' : 'A certificate check is already running.', 'monitor' => $this->payload($sslMonitor->refresh()), 'summary' => $this->summary($request->user()->id)]);
    }

    public function checkAll(Request $request, SslMonitorService $monitor): JsonResponse
    {
        $checked = 0;
        SslMonitor::query()->where('created_by', $request->user()->id)->where('is_active', true)->where('monitoring_status', 'ACTIVE')->each(function (SslMonitor $sslMonitor) use ($monitor, &$checked): void {
            if ($monitor->check($sslMonitor, true)) {
                $checked++;
            }
        });

        return response()->json(['message' => "Completed certificate checks for {$checked} monitor(s).", 'summary' => $this->summary($request->user()->id)]);
    }

    public function toggle(Request $request, SslMonitor $sslMonitor): JsonResponse
    {
        Gate::authorize('update', $sslMonitor);
        $status = $sslMonitor->monitoring_status === 'ACTIVE' ? 'PAUSED' : 'ACTIVE';
        $sslMonitor->update(['monitoring_status' => $status]);

        return response()->json(['message' => "SSL monitoring {$status}.", 'monitor' => $this->payload($sslMonitor->refresh())]);
    }

    public function sendNotification(Request $request, SslMonitor $sslMonitor, SslMonitorNotificationService $notifier): JsonResponse
    {
        Gate::authorize('update', $sslMonitor);
        $data = $request->validate(['channel' => ['required', 'in:EMAIL,SMS'], 'recipient' => ['required', 'string', 'max:255']]);
        if ($data['channel'] === 'EMAIL') {
            validator($data, ['recipient' => ['email']])->validate();
        }
        if ($data['channel'] === 'SMS') {
            validator($data, ['recipient' => ['regex:/^\\+[1-9]\\d{7,29}$/']])->validate();
        }
        $notification = $notifier->sendManual($sslMonitor, $data['channel'], $data['recipient']);
        $message = match ($notification->delivery_status) {
            'SENT' => "{$data['channel']} notification sent successfully to {$notification->recipient}.", 'SKIPPED' => $notification->provider_response, default => "{$data['channel']} notification failed: ".($notification->provider_response ?: 'Unknown provider error.')
        };

        return response()->json(['message' => $message, 'notification' => ['channel' => $notification->channel, 'recipient' => $notification->recipient, 'delivery_status' => $notification->delivery_status], 'monitor' => $this->payload($sslMonitor->fresh()->load('notificationLogs'))]);
    }

    private function payload(SslMonitor $monitor, bool $details = false): array
    {
        $timezone = config('app.timezone');
        $payload = ['id' => $monitor->id, 'name' => $monitor->name, 'domain' => $monitor->domain, 'port' => $monitor->port, 'check_interval_minutes' => $monitor->check_interval_minutes, 'timeout_seconds' => $monitor->timeout_seconds, 'expiry_warning_days' => $monitor->expiry_warning_days, 'email' => $monitor->email, 'phone' => $monitor->phone, 'monitoring_status' => $monitor->monitoring_status, 'current_status' => $monitor->current_status, 'issuer' => $monitor->issuer, 'valid_from_at' => $monitor->valid_from_at?->timezone($timezone)->format('Y-m-d H:i'), 'valid_to_at' => $monitor->valid_to_at?->timezone($timezone)->format('Y-m-d H:i'), 'days_remaining' => $monitor->days_remaining, 'last_checked_at' => $monitor->last_checked_at?->timezone($timezone)->format('Y-m-d H:i:s'), 'last_error' => $monitor->last_error];
        if ($details) {
            $payload['checks'] = $monitor->checkResults->map(fn ($check) => ['status' => $check->status, 'checked_at' => $check->checked_at->timezone($timezone)->format('Y-m-d H:i:s'), 'issuer' => $check->issuer, 'valid_to_at' => $check->valid_to_at?->timezone($timezone)->format('Y-m-d H:i'), 'days_remaining' => $check->days_remaining, 'error_message' => $check->error_message]);
        }
        if ($details) {
            $payload['notifications'] = $monitor->notificationLogs->map(fn ($log) => ['channel' => $log->channel, 'recipient' => $log->recipient, 'delivery_status' => $log->delivery_status, 'created_at' => $log->created_at->timezone($timezone)->format('Y-m-d H:i:s')]);
        }

        return $payload;
    }

    private function summary(int $userId): array
    {
        $base = SslMonitor::query()->where('created_by', $userId)->where('is_active', true);

        return ['total' => (clone $base)->count(), 'valid' => (clone $base)->where('current_status', 'VALID')->count(), 'expiring' => (clone $base)->where('current_status', 'EXPIRING')->count(), 'expired' => (clone $base)->where('current_status', 'EXPIRED')->count(), 'errors' => (clone $base)->where('current_status', 'ERROR')->count()];
    }
}
