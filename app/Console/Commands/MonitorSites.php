<?php

namespace App\Console\Commands;

use App\Services\SiteMonitorService;
use Illuminate\Console\Command;

class MonitorSites extends Command
{
    protected $signature = 'sites:monitor';

    protected $description = 'Run due site availability checks.';

    public function handle(SiteMonitorService $monitor): int
    {
        $count = $monitor->processDue();
        $this->info("Checked {$count} site monitor(s).");

        return self::SUCCESS;
    }
}
