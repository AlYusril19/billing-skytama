<?php

namespace App\Console\Commands;

use App\Services\Network\NetworkActionService;
use Illuminate\Console\Command;

/**
 * Masukkan ulang tindakan jaringan yang menunggu retry / kehilangan job,
 * dan gagalkan tindakan yang macet berjalan > 15 menit.
 */
class ProcessNetworkActions extends Command
{
    protected $signature = 'network:process-actions';

    protected $description = 'Antrikan ulang tindakan suspend/restore yang menunggu retry';

    public function handle(NetworkActionService $actions): int
    {
        $result = $actions->recover();
        $this->info("Diantrikan: {$result['dispatched']}, macet digagalkan: {$result['stalled']}.");

        return self::SUCCESS;
    }
}
