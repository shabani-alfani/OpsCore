<?php

namespace App\Console\Commands;

use App\Services\ServerMonitorService;
use Illuminate\Console\Command;

class MonitorServers extends Command
{
    protected $signature = 'servers:monitor';

    protected $description = 'Run all due active server health checks.';

    public function handle(ServerMonitorService $monitor): int
    {
        $count = $monitor->processDue();
        $this->info("Checked {$count} due server(s).");

        return self::SUCCESS;
    }
}
