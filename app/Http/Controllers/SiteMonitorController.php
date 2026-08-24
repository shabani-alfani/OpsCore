<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreSiteMonitorRequest;
use App\Models\SiteMonitor;
use App\Services\SiteMonitorNotificationService;
use App\Services\SiteMonitorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class SiteMonitorController extends Controller
{
    public function index(Request $request): View
    {
        $base = SiteMonitor::query()->where('created_by', $request->user()->id)->where('is_active', true);
        $monitors = (clone $base)
            ->when($request->filled('search'), fn ($query) => $query->where(fn ($search) => $search
                ->where('name', 'ilike', '%'.$request->string('search').'%')
                ->orWhere('target', 'ilike', '%'.$request->string('search').'%')))
            ->when($request->filled('status'), fn ($query) => $query->where('current_status', $request->string('status')))
            ->latest('updated_at')->get();

        return view('site-monitor', ['monitors' => $monitors, 'summary' => $this->summary($request->user()->id)]);
    }

    public function store(StoreSiteMonitorRequest $request): JsonResponse
    {
        Gate::authorize('create', SiteMonitor::class);
        $monitor = SiteMonitor::create(['created_by' => $request->user()->id, ...$request->validated()])->refresh();

        return response()->json(['message' => 'Site monitor registered. Run a check to load availability.', 'monitor' => $this->payload($monitor)], 201);
    }

    public function show(SiteMonitor $siteMonitor): JsonResponse
    {
        Gate::authorize('view', $siteMonitor);
        $siteMonitor->load(['checkResults' => fn ($query) => $query->latest('checked_at')->limit(12), 'notificationLogs' => fn ($query) => $query->latest()->limit(8)]);

        return response()->json(['monitor' => $this->payload($siteMonitor, true)]);
    }

    public function update(StoreSiteMonitorRequest $request, SiteMonitor $siteMonitor): JsonResponse
    {
        Gate::authorize('update', $siteMonitor);
        $siteMonitor->update($request->validated());

        return response()->json(['message' => 'Site monitor updated.', 'monitor' => $this->payload($siteMonitor->refresh())]);
    }

    public function destroy(SiteMonitor $siteMonitor): JsonResponse
    {
        Gate::authorize('delete', $siteMonitor);
        $siteMonitor->update(['is_active' => false, 'monitoring_status' => 'DISABLED']);
        $siteMonitor->delete();

        return response()->json(['message' => 'Site monitor removed. Check history was retained.']);
    }

    public function check(Request $request, SiteMonitor $siteMonitor, SiteMonitorService $monitor): JsonResponse
    {
        Gate::authorize('update', $siteMonitor);
        $result = $monitor->check($siteMonitor, true);

        return response()->json([
            'message' => $result ? 'Site availability check completed.' : 'A site check is already running.',
            'monitor' => $this->payload($siteMonitor->refresh()),
            'summary' => $this->summary($request->user()->id),
        ]);
    }

    public function checkAll(Request $request, SiteMonitorService $monitor): JsonResponse
    {
        $checked = 0;
        SiteMonitor::query()->where('created_by', $request->user()->id)->where('is_active', true)->where('monitoring_status', 'ACTIVE')
            ->each(function (SiteMonitor $siteMonitor) use ($monitor, &$checked): void {
                if ($monitor->check($siteMonitor, true)) {
                    $checked++;
                }
            });

        return response()->json(['message' => "Completed availability checks for {$checked} site(s).", 'summary' => $this->summary($request->user()->id)]);
    }

    public function toggle(SiteMonitor $siteMonitor): JsonResponse
    {
        Gate::authorize('update', $siteMonitor);
        $status = $siteMonitor->monitoring_status === 'ACTIVE' ? 'PAUSED' : 'ACTIVE';
        $siteMonitor->update(['monitoring_status' => $status]);

        return response()->json(['message' => "Site monitoring {$status}.", 'monitor' => $this->payload($siteMonitor->refresh())]);
    }

    public function sendNotification(Request $request, SiteMonitor $siteMonitor, SiteMonitorNotificationService $notifier): JsonResponse
    {
        Gate::authorize('update', $siteMonitor);
        $data = $request->validate(['channel' => ['required', 'in:EMAIL,SMS'], 'recipient' => ['required', 'string', 'max:255']]);
        if ($data['channel'] === 'EMAIL') {
            validator($data, ['recipient' => ['email']])->validate();
        }
        if ($data['channel'] === 'SMS') {
            validator($data, ['recipient' => ['regex:/^\\+[1-9]\\d{7,29}$/']])->validate();
        }
        $notification = $notifier->sendManual($siteMonitor, $data['channel'], $data['recipient']);
        $message = match ($notification->delivery_status) {
            'SENT' => "{$data['channel']} notification sent successfully to {$notification->recipient}.",
            'SKIPPED' => $notification->provider_response,
            default => "{$data['channel']} notification failed: ".($notification->provider_response ?: 'Unknown provider error.'),
        };

        return response()->json(['message' => $message, 'notification' => ['channel' => $notification->channel, 'recipient' => $notification->recipient, 'delivery_status' => $notification->delivery_status], 'monitor' => $this->payload($siteMonitor->fresh()->load('notificationLogs'))]);
    }

    private function payload(SiteMonitor $monitor, bool $details = false): array
    {
        $timezone = config('app.timezone');
        $payload = [
            'id' => $monitor->id, 'name' => $monitor->name, 'target' => $monitor->target,
            'normalized_url' => $monitor->normalized_url, 'host' => $monitor->host, 'port' => $monitor->port,
            'scheme' => $monitor->scheme, 'check_interval_minutes' => $monitor->check_interval_minutes,
            'timeout_seconds' => $monitor->timeout_seconds, 'monitoring_status' => $monitor->monitoring_status,
            'email' => $monitor->email, 'phone' => $monitor->phone,
            'current_status' => $monitor->current_status, 'last_http_status' => $monitor->last_http_status,
            'last_response_time_ms' => $monitor->last_response_time_ms,
            'last_checked_at' => $monitor->last_checked_at?->timezone($timezone)->format('Y-m-d H:i:s'),
            'last_error' => $monitor->last_error,
        ];
        if ($details) {
            $payload['checks'] = $monitor->checkResults->map(fn ($check) => [
                'status' => $check->status, 'http_status' => $check->http_status,
                'response_time_ms' => $check->response_time_ms,
                'final_url' => $check->final_url,
                'checked_at' => $check->checked_at->timezone($timezone)->format('Y-m-d H:i:s'),
                'error_message' => $check->error_message,
            ]);
            $payload['notifications'] = $monitor->notificationLogs->map(fn ($log) => ['channel' => $log->channel, 'recipient' => $log->recipient, 'delivery_status' => $log->delivery_status, 'created_at' => $log->created_at->timezone($timezone)->format('Y-m-d H:i:s')]);
        }

        return $payload;
    }

    private function summary(int $userId): array
    {
        $base = SiteMonitor::query()->where('created_by', $userId)->where('is_active', true);

        return [
            'total' => (clone $base)->count(),
            'up' => (clone $base)->where('current_status', 'UP')->count(),
            'down' => (clone $base)->where('current_status', 'DOWN')->count(),
            'degraded' => (clone $base)->where('current_status', 'DEGRADED')->count(),
            'unknown' => (clone $base)->where('current_status', 'UNKNOWN')->count(),
        ];
    }
}
