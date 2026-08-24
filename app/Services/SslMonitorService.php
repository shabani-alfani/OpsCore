<?php

namespace App\Services;

use App\Models\SslMonitor;
use App\Models\SslMonitorCheckResult;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Throwable;

class SslMonitorService
{
    public function check(SslMonitor $monitor, bool $force = false): ?SslMonitorCheckResult
    {
        if (! $force && (! $monitor->is_active || $monitor->monitoring_status !== 'ACTIVE')) {
            return null;
        }
        $lock = Cache::lock("ssl-monitor:{$monitor->id}", max(65, $monitor->timeout_seconds + 5));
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

    /** @return array{status:string,issuer:?string,valid_from_at:?Carbon,valid_to_at:?Carbon,days_remaining:?int,error_message:?string} */
    public function performCheck(SslMonitor $monitor): array
    {
        try {
            $client = new Process(['openssl', 's_client', '-connect', "{$monitor->domain}:{$monitor->port}", '-servername', $monitor->domain, '-showcerts']);
            $client->setInput('');
            $client->setTimeout($monitor->timeout_seconds + 2);
            $client->run();
            $output = $client->getOutput()."\n".$client->getErrorOutput();
            if (! preg_match('/-----BEGIN CERTIFICATE-----.+?-----END CERTIFICATE-----/s', $output, $certificate)) {
                throw new \RuntimeException(trim($output) ?: 'No SSL certificate was returned by the target.');
            }
            $details = new Process(['openssl', 'x509', '-noout', '-issuer', '-dates']);
            $details->setInput($certificate[0]);
            $details->setTimeout(10);
            $details->run();
            if (! $details->isSuccessful()) {
                throw new \RuntimeException(trim($details->getErrorOutput()) ?: 'Unable to read the SSL certificate.');
            }
            $values = $details->getOutput();
            preg_match('/issuer=(.+)/', $values, $issuer);
            preg_match('/notBefore=(.+)/', $values, $from);
            preg_match('/notAfter=(.+)/', $values, $to);
            if (empty($to[1])) {
                throw new \RuntimeException('SSL certificate expiry date was not found.');
            }
            $validFrom = isset($from[1]) ? Carbon::parse(trim($from[1])) : null;
            $validTo = Carbon::parse(trim($to[1]));
            $days = (int) floor(now()->diffInSeconds($validTo, false) / 86400);
            $status = $days < 0 ? 'EXPIRED' : ($days <= $monitor->expiry_warning_days ? 'EXPIRING' : 'VALID');

            return ['status' => $status, 'issuer' => trim($issuer[1] ?? 'Unknown issuer'), 'valid_from_at' => $validFrom, 'valid_to_at' => $validTo, 'days_remaining' => $days, 'error_message' => null];
        } catch (Throwable $exception) {
            return ['status' => 'ERROR', 'issuer' => null, 'valid_from_at' => null, 'valid_to_at' => null, 'days_remaining' => null, 'error_message' => mb_substr($exception->getMessage(), 0, 5000)];
        }
    }

    public function processDue(): int
    {
        $checked = 0;
        SslMonitor::query()->where('is_active', true)->where('monitoring_status', 'ACTIVE')->orderBy('id')->each(function (SslMonitor $monitor) use (&$checked): void {
            if ($monitor->last_checked_at && $monitor->last_checked_at->gt(now()->subMinutes($monitor->check_interval_minutes))) {
                return;
            } if ($this->check($monitor)) {
                $checked++;
            }
        });

        return $checked;
    }

    private function record(SslMonitor $monitor, array $result): SslMonitorCheckResult
    {
        return DB::transaction(function () use ($monitor, $result): SslMonitorCheckResult {
            $now = now();
            $check = $monitor->checkResults()->create(['checked_at' => $now, ...$result]);
            $monitor->update(['current_status' => $result['status'], 'issuer' => $result['issuer'], 'valid_from_at' => $result['valid_from_at'], 'valid_to_at' => $result['valid_to_at'], 'days_remaining' => $result['days_remaining'], 'last_checked_at' => $now, 'last_error' => $result['error_message']]);

            return $check;
        });
    }
}
