<?php

namespace App\Jobs;

use App\Services\Network\NetworkActionService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Jalankan satu tindakan jaringan yang sudah disetujui.
 *
 * Retry dikelola NetworkActionService (status + next_attempt_at di tabel),
 * bukan oleh queue, agar riwayat percobaan tercatat dan klaim tetap atomik.
 */
class ExecuteNetworkAction implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 120;

    public function __construct(public int $actionId) {}

    public function handle(NetworkActionService $actions): void
    {
        $actions->execute($this->actionId);
    }
}
