<?php

namespace App\Console\Commands;

use App\Services\NotificationCenter\InboxService;
use Illuminate\Console\Command;

class TidyNotifications extends Command
{
    protected $signature = 'notifications:tidy';

    protected $description = 'Pindahkan notifikasi lonceng yang sudah selesai / usang ke Riwayat (tidak dihapus)';

    public function handle(InboxService $inbox): int
    {
        $this->info($inbox->tidy().' notifikasi dipindahkan ke Riwayat.');

        return self::SUCCESS;
    }
}
