<?php

namespace App\Services;

use App\Models\SiteMonitor;
use App\Models\SiteMonitorCheckResult;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

class SiteMonitorService
{
    public function check(SiteMonitor $monitor, bool $force = false): ?SiteMonitorCheckResult
    {
        if (! $force && (! $monitor->is_active || $monitor->monitoring_status !== 'ACTIVE')) {
            return null;
        }

        $lock = Cache::lock("site-monitor:{$monitor->id}", max(65, $monitor->timeout_seconds + 5));
        if (! $lock->get()) {
            return null;
        }

        try {
            $monitor->refresh();
            if (! $force && (! $monitor->is_active || $monitor->monitoring_status !== 'ACTIVE')) {
                return null;
            }

            return $this->record($monitor, $this->performCheck($monitor));
        } finally {
            optional($lock)->release();
        }
    }

    /** @return array{status:string,http_status:?int,response_time_ms:?int,final_url:?string,error_message:?string} */
    public function performCheck(SiteMonitor $monitor): array
    {
        $startedAt = hrtime(true);

        try {
            $response = Http::accept('*/*')
                ->connectTimeout($monitor->timeout_seconds)
                ->timeout($monitor->timeout_seconds)
                ->get($monitor->normalized_url);
            $elapsed = max(1, (int) round((hrtime(true) - $startedAt) / 1_000_000));
            $httpStatus = $response->status();

            return [
                'status' => $httpStatus < 400 ? 'UP' : ($httpStatus < 500 ? 'DEGRADED' : 'DOWN'),
                'http_status' => $httpStatus,
                'response_time_ms' => $elapsed,
                'final_url' => $monitor->normalized_url,
                'error_message' => null,
            ];
        } catch (Throwable $exception) {
            return [
                'status' => 'DOWN',
                'http_status' => null,
                'response_time_ms' => max(1, (int) round((hrtime(true) - $startedAt) / 1_000_000)),
                'final_url' => $monitor->normalized_url,
                'error_message' => mb_substr($exception->getMessage(), 0, 5000),
            ];
        }
    }

    public function processDue(): int
    {
        $checked = 0;
        SiteMonitor::query()->where('is_active', true)->where('monitoring_status', 'ACTIVE')->orderBy('id')
            ->each(function (SiteMonitor $monitor) use (&$checked): void {
                if ($monitor->last_checked_at && $monitor->last_checked_at->gt(now()->subMinutes($monitor->check_interval_minutes))) {
                    return;
                }
                if ($this->check($monitor)) {
                    $checked++;
                }
            });

        return $checked;
    }

    private function record(SiteMonitor $monitor, array $result): SiteMonitorCheckResult
    {
        $previousStatus = $monitor->current_status;
        $check = DB::transaction(function () use ($monitor, $result): SiteMonitorCheckResult {
            $now = now();
            $check = $monitor->checkResults()->create(['checked_at' => $now, ...$result]);
            $monitor->update([
                'current_status' => $result['status'],
                'last_http_status' => $result['http_status'],
                'last_response_time_ms' => $result['response_time_ms'],
                'last_checked_at' => $now,
                'last_error' => $result['error_message'],
            ]);

            return $check;
        });

        app(SiteMonitorNotificationService::class)->sendAutomaticTransition($monitor->fresh(), $previousStatus);

        return $check;
    }
}
