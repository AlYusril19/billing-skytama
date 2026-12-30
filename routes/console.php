<?php

use App\Models\NetworkMonitorEvent;
use App\Models\NetworkSyncLog;
use App\Services\System\ServerHealthService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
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

// Penanda scheduler hidup (dibaca halaman Kesehatan Server superadmin).
Schedule::call(fn () => Cache::forever(ServerHealthService::HEARTBEAT_KEY, now()->toIso8601String()))
    ->everyMinute()
    ->name('system:heartbeat');

// Downgrade terjadwal berlaku di awal siklus berikutnya (sebelum generate).
Schedule::command('services:apply-package-changes')
    ->dailyAt('00:30')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping();

// Lokasi petugas kolektif: hapus titik berkala yang melewati masa simpan (UU PDP).
Schedule::command('collection:purge-locations')
    ->dailyAt('02:30')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping();

// Lonceng: notifikasi yang sudah selesai / usang pindah ke Riwayat (tidak dihapus).
Schedule::command('notifications:tidy')
    ->dailyAt('02:45')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping();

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

// Biaya admin Duitku untuk transaksi lunas (callback tidak membawa biaya). Menit ke-15 & 45
// supaya tidak bersamaan dengan payments:sync-online (batas frekuensi API cek status).
Schedule::command('payments:sync-gateway-fees')
    ->cron('15,45 * * * *')
    ->withoutOverlapping(10);

// Phase 12: rekonsiliasi harian (callback hilang / dibayar tanpa catatan pembayaran).
Schedule::command('payments:reconcile-online')
    ->dailyAt('03:15')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping(30);

/*
| Phase 11 — MikroTik / PPPoE.
| - network:monitor         : (bawaan, NETWORK_PERSISTENT_MONITOR=true) satu proses ±60 menit dengan
|                             koneksi API tetap: health tiap 2 menit + sync tiap 15 menit, sehingga
|                             router hanya mencatat ±1 login API per jam. Dimulai ulang tiap berhenti.
| - network:health / sync   : dipakai bila NETWORK_PERSISTENT_MONITOR=false (login setiap kali jalan)
| - network:process-actions : retry tindakan yang menunggu / macet (tiap menit)
| - Worker antrian "network": production Debian sebaiknya systemd/supervisor
|   (NETWORK_SCHEDULER_WORKER=false); XAMPP memakai worker dari scheduler.
*/
if (config('services.routeros.persistent_monitor')) {
    Schedule::command('network:monitor')->everyMinute()->withoutOverlapping(70)->runInBackground();
} else {
    Schedule::command('network:health')->everyTwoMinutes()->withoutOverlapping(5);
    Schedule::command('network:sync')->everyFifteenMinutes()->withoutOverlapping(20);
}
Schedule::command('network:process-actions')->everyMinute()->withoutOverlapping(5);
// Layanan dedicated (tanpa PPPoE): ping ICMP / TCP connect ke IP client dari server, tiap menit.
Schedule::command('network:ping-dedicated')->everyMinute()->withoutOverlapping(5);

if (config('services.routeros.scheduler_worker')) {
    Schedule::command('queue:work --queue='.config('services.routeros.queue', 'network').' --stop-when-empty --max-time=50 --tries=1')
        ->everyMinute()
        ->withoutOverlapping(5)
        ->runInBackground();
}

// Rating pelanggan semu 1–10 (prioritas gangguan & kandidat undian), setelah generate tagihan.
Schedule::command('customers:rate')
    ->dailyAt('04:00')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping(60);

Schedule::command('model:prune', ['--model' => [NetworkSyncLog::class, NetworkMonitorEvent::class]])->dailyAt('02:30');
