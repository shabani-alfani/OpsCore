<?php

namespace App\Console\Commands;

use App\Services\DatabaseMonitoring\DatabaseMonitorService;
use Illuminate\Console\Command;

class MonitorDatabaseServers extends Command
{
    protected $signature = 'databases:monitor {tier=FAST : FAST, PERFORMANCE, or MAINTENANCE}';

    protected $description = 'Run due monitored database server collectors.';

    public function handle(DatabaseMonitorService $monitor): int
    {
        $tier = strtoupper((string) $this->argument('tier'));
        if (! in_array($tier, ['FAST', 'PERFORMANCE', 'MAINTENANCE'], true)) {
            $this->error('Tier must be FAST, PERFORMANCE, or MAINTENANCE.');

            return self::FAILURE;
        }
        $count = $monitor->processDue($tier);
        $this->info("Collected {$tier} metrics for {$count} database server(s).");

        return self::SUCCESS;
    }
}
