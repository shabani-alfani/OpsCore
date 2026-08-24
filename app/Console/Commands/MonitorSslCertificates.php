<?php

namespace App\Console\Commands;

use App\Services\SslMonitorService;
use Illuminate\Console\Command;

class MonitorSslCertificates extends Command
{
    protected $signature = 'ssl:monitor';

    protected $description = 'Run due SSL certificate checks.';

    public function handle(SslMonitorService $monitor): int
    {
        $count = $monitor->processDue();
        $this->info("Checked {$count} SSL certificate(s).");

        return self::SUCCESS;
    }
}
