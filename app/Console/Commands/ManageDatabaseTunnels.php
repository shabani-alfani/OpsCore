<?php

namespace App\Console\Commands;

use App\Services\DatabaseMonitoring\SshTunnelManager;
use Illuminate\Console\Command;

class ManageDatabaseTunnels extends Command
{
    protected $signature = 'database:tunnels:manage {--once : Run one health-management pass and exit}';

    protected $description = 'Maintain backend-managed SSH tunnels for private database monitoring.';

    public function handle(SshTunnelManager $manager): int
    {
        do {
            $manager->stopDisabled();
            $count = $manager->maintainOnce();
            $this->components->info("Managed {$count} requested SSH tunnel(s).");
            if ($this->option('once')) {
                break;
            }
            sleep(max(1, (int) config('database_monitor.tunnel_manager_interval_seconds', 5)));
        } while (true);

        return self::SUCCESS;
    }
}
