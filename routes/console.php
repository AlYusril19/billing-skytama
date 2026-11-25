<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Scheduler (Phase 7 — Billing Automation)
|--------------------------------------------------------------------------
| Server wajib menjalankan setiap menit:  php artisan schedule:run
| (cron Linux, atau Task Scheduler di Windows/XAMPP). Lihat docs/OPERATIONS.md.
*/

Schedule::command('billing:generate-monthly')
    ->dailyAt('01:00')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping();

/*
| Phase 8 — Notifikasi. Pesan hanya dikirim pada jam wajar (07:00–21:00 WIB);
| pesan yang dibuat di luar jam itu (mis. dari generate 01:00) menunggu pagi.
*/
Schedule::command('notifications:send-reminders')
    ->dailyAt('08:00')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping();

Schedule::command('notifications:dispatch')
    ->everyMinute()
    ->timezone('Asia/Jakarta')
    ->between('07:00', '21:00')
    ->withoutOverlapping(10);

/*
| Pembayaran online (Duitku). Callback adalah jalur utama; perintah ini hanya
| cadangan untuk transaksi pending yang callback-nya tidak sampai. Dibatasi
| 20 transaksi per jalan karena Duitku membatasi frekuensi API cek status.
*/
Schedule::command('payments:sync-online')
    ->everyThirtyMinutes()
    ->withoutOverlapping(10);
