<?php

namespace App\Console\Commands;

use App\Services\Notification\BillingNotifier;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Mengantrikan pengingat WhatsApp: H-n sebelum jatuh tempo dan n hari
 * setelah jatuh tempo (sesuai Konfigurasi → Notifikasi). Aman dijalankan
 * berulang: pesan yang sama tidak diantrikan dua kali.
 */
class SendBillingReminders extends Command
{
    protected $signature = 'notifications:send-reminders
                            {--date= : Anggap hari ini tanggal ini (Y-m-d), untuk uji}';

    protected $description = 'Antrikan pengingat WhatsApp tagihan jatuh tempo & lewat jatuh tempo';

    public function handle(BillingNotifier $notifier): int
    {
        $today = $this->option('date') ? Carbon::parse($this->option('date')) : today();

        $result = $notifier->scheduledReminders($today);

        $message = "Pengingat diantrikan: {$result['due']} jatuh tempo, {$result['overdue']} lewat jatuh tempo.";
        $this->info($message);

        if ($result['due'] + $result['overdue'] > 0) {
            Log::info('[notifications:send-reminders] '.$message);
        }

        return self::SUCCESS;
    }
}
