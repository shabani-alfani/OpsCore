<?php

namespace App\Console\Commands;

use App\Services\ManagedTunnelManager;
use Illuminate\Console\Command;

class ManageTunnels extends Command
{
    protected $signature = 'tunnels:manage {--once : Run one reconciliation pass and exit}';

    protected $description = 'Maintain centralized OpsCore SSH tunnels.';

    public function handle(ManagedTunnelManager $manager): int
    {
        do {
            $count = $manager->reconcile();
            $this->components->info("Reconciled {$count} managed tunnel(s).");
            if ($this->option('once')) {
                break;
            } sleep(max(1, (int) config('tunnels.manager_interval_seconds', 5)));
        } while (true);

        return self::SUCCESS;
    }
}
