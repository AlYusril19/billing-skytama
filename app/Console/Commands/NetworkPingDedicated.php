<?php

namespace App\Console\Commands;

use App\Services\Network\DedicatedMonitoringService;
use Illuminate\Console\Command;

/** Ping / TCP connect ke IP client layanan dedicated (monitoring tanpa PPPoE). */
class NetworkPingDedicated extends Command
{
    protected $signature = 'network:ping-dedicated';

    protected $description = 'Cek keterjangkauan IP client layanan dedicated (ICMP / TCP)';

    public function handle(DedicatedMonitoringService $monitoring): int
    {
        $result = $monitoring->checkAll();
        $this->line("Dicek {$result['checked']} IP: {$result['online']} online, {$result['offline']} tidak merespons, {$result['excluded']} tidak dipantau.");

        return self::SUCCESS;
    }
}
