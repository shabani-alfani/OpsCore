<?php

namespace App\Services;

use App\Models\MonitoredServer;
use App\Models\ServerCheckResult;
use App\Models\ServerIncident;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Process\Process;
use Throwable;

class ServerMonitorService
{
    public function check(MonitoredServer $server, bool $force = false): ?ServerCheckResult
    {
        if (! $force && (! $server->is_active || $server->monitoring_status !== 'ACTIVE')) {
            return null;
        }
        $lock = Cache::lock("server-monitor:{$server->id}", max(65, $server->timeout_seconds + 5));
        if (! $lock->get()) {
            return null;
        }
        try {
            $server->refresh();
            if (! $force && (! $server->is_active || $server->monitoring_status !== 'ACTIVE')) {
                return null;
            }
            $result = $this->performCheck($server);

            return $this->record($server, $result, $force);
        } finally {
            optional($lock)->release();
        }
    }

    /** @return array{status:string,response_time_ms:int,error_message:?string,http_status_code:?int,raw_output:?string,packet_loss:?float} */
    public function performCheck(MonitoredServer $server): array
    {
        return match ($server->check_method) {
            'HTTP', 'HTTPS' => $this->httpCheck($server),
            'TCP' => $this->tcpCheck($server),
            default => $this->pingCheck($server),
        };
    }

    public function processDue(): int
    {
        $checked = 0;
        MonitoredServer::query()->where('is_active', true)->where('monitoring_status', 'ACTIVE')->orderBy('id')->each(function (MonitoredServer $server) use (&$checked): void {
            if ($server->last_checked_at && $server->last_checked_at->gt(now()->subMinutes($server->check_interval_minutes))) {
                return;
            }
            try {
                if ($this->check($server)) {
                    $checked++;
                }
            } catch (Throwable $exception) {
                report($exception);
            }
        });

        return $checked;
    }

    private function pingCheck(MonitoredServer $server): array
    {
        $started = hrtime(true);
        $process = new Process(['ping', '-c', '1', '-W', (string) ($server->timeout_seconds * 1000), $this->host($server)]);
        $process->setTimeout($server->timeout_seconds + 1);
        $process->run();

        return ['status' => $process->isSuccessful() ? 'UP' : 'DOWN', 'response_time_ms' => $this->elapsed($started), 'error_message' => $process->isSuccessful() ? null : (trim($process->getErrorOutput() ?: $process->getOutput()) ?: 'Ping failed'), 'http_status_code' => null, 'raw_output' => $this->truncate($process->getOutput() ?: $process->getErrorOutput()), 'packet_loss' => null];
    }

    private function httpCheck(MonitoredServer $server): array
    {
        $started = hrtime(true);
        $url = $server->check_method === 'HTTPS' ? 'https://' : 'http://';
        $url .= $this->host($server);
        $port = $server->expected_port;
        if ($port && ! in_array($port, [80, 443], true)) {
            $url .= ':'.$port;
        }
        try {
            $response = Http::timeout($server->timeout_seconds)->connectTimeout($server->timeout_seconds)->withoutRedirecting()->accept('*/*')->get($url);
            $up = $response->status() < 500;

            return ['status' => $up ? 'UP' : 'DOWN', 'response_time_ms' => $this->elapsed($started), 'error_message' => $up ? null : "HTTP Error: {$response->status()}", 'http_status_code' => $response->status(), 'raw_output' => null, 'packet_loss' => null];
        } catch (Throwable $exception) {
            return ['status' => 'DOWN', 'response_time_ms' => $this->elapsed($started), 'error_message' => $this->truncate($exception->getMessage()), 'http_status_code' => null, 'raw_output' => null, 'packet_loss' => null];
        }
    }

    private function tcpCheck(MonitoredServer $server): array
    {
        $started = hrtime(true);
        $errno = 0;
        $error = '';
        $port = $server->expected_port ?: 80;
        $socket = @stream_socket_client('tcp://'.$this->host($server).':'.$port, $errno, $error, $server->timeout_seconds);
        if (is_resource($socket)) {
            fclose($socket);

            return ['status' => 'UP', 'response_time_ms' => $this->elapsed($started), 'error_message' => null, 'http_status_code' => null, 'raw_output' => null, 'packet_loss' => null];
        }

        return ['status' => 'DOWN', 'response_time_ms' => $this->elapsed($started), 'error_message' => $this->truncate($error ?: "TCP connection failed ({$errno})"), 'http_status_code' => null, 'raw_output' => null, 'packet_loss' => null];
    }

    private function record(MonitoredServer $server, array $result, bool $manual = false): ServerCheckResult
    {
        $now = now();
        $maintenance = $this->inMaintenance($server, $now);
        $transition = null;
        $check = DB::transaction(function () use ($server, $result, $now, $maintenance, $manual, &$transition): ServerCheckResult {
            $server->refresh();
            $old = $server->current_status;
            $failures = $server->consecutive_failures;
            $successes = $server->consecutive_successes;
            $new = $old;
            if ($result['status'] === 'UP') {
                $failures = 0;
                $successes++;
                if ($manual || $successes >= $server->recovery_threshold) {
                    $new = 'UP';
                }
            } else {
                $successes = 0;
                $failures++;
                if ($manual || $failures >= $server->failure_threshold) {
                    $new = 'DOWN';
                }
            }
            if ($maintenance) {
                $new = 'MAINTENANCE';
            }
            $check = $server->checkResults()->create(['checked_at' => $now, 'status' => $result['status'], 'response_time_ms' => $result['response_time_ms'], 'error_message' => $result['error_message'], 'http_status_code' => $result['http_status_code'], 'raw_output' => $result['raw_output'], 'packet_loss' => $result['packet_loss']]);
            $server->update(['current_status' => $new, 'last_checked_at' => $now, 'last_up_at' => $result['status'] === 'UP' ? $now : $server->last_up_at, 'last_down_at' => $result['status'] === 'DOWN' ? $now : $server->last_down_at, 'last_response_time_ms' => $result['response_time_ms'], 'consecutive_failures' => $failures, 'consecutive_successes' => $successes]);
            if ($new !== $old && ! $maintenance) {
                $transition = [$old, $new, $result['error_message']];
            }

            return $check;
        });
        if ($transition) {
            $this->handleTransition($server->fresh(), ...$transition);
        }

        return $check;
    }

    private function handleTransition(MonitoredServer $server, string $old, string $new, ?string $error): void
    {
        if ($new === 'DOWN') {
            $incident = $server->incidents()->create(['incident_type' => 'DOWN', 'started_at' => now(), 'root_summary' => "Server detected as DOWN after {$server->failure_threshold} failed checks.".($error ? " {$error}" : '')]);
            if ($server->notifications_enabled) {
                $this->notify($server, $incident, 'DOWN');
            }
        }
        if ($new === 'UP' && $old === 'DOWN') {
            $incident = $server->incidents()->where('incident_type', 'DOWN')->whereNull('ended_at')->latest('started_at')->first();
            if ($incident) {
                $ended = now();
                $incident->update(['incident_type' => 'RECOVERED', 'ended_at' => $ended, 'duration_seconds' => $ended->diffInSeconds($incident->started_at)]);
            }
            if ($server->notifications_enabled && $server->recovery_notification_enabled) {
                $this->notify($server, $incident, 'RECOVERY');
            }
        }
    }

    private function notify(MonitoredServer $server, ?ServerIncident $incident, string $type): void
    {
        $at = now(config('app.timezone'))->format('Y-m-d H:i:s');
        $message = $type === 'DOWN'
            ? "Server {$server->name} at {$server->target()} is DOWN. Detected: {$at}. Check: {$server->check_method}."
            : "Server {$server->name} at {$server->target()} is back online. Recovered: {$at}.";
        $notifier = app(ServerMonitorNotificationService::class);
        if ($server->email) {
            $notifier->send($server, 'EMAIL', $server->email, $type, $message, $incident);
        }
        if ($server->phone) {
            $notifier->send($server, 'SMS', $server->phone, $type, $message, $incident);
        }
    }

    private function host(MonitoredServer $server): string
    {
        return preg_replace('#^https?://#i', '', rtrim($server->target(), '/'));
    }

    private function elapsed(int $started): int
    {
        return (int) round((hrtime(true) - $started) / 1_000_000);
    }

    private function truncate(?string $value): ?string
    {
        return $value === null ? null : mb_substr($value, 0, 5000);
    }

    private function inMaintenance(MonitoredServer $server, Carbon $now): bool
    {
        return $server->maintenance_mode && $server->maintenance_start_at && $server->maintenance_end_at && $now->betweenIncluded($server->maintenance_start_at, $server->maintenance_end_at);
    }
}
