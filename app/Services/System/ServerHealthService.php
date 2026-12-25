<?php

namespace App\Services\System;

use App\Console\Commands\NetworkMonitor;
use App\Models\NetworkRouter;
use App\Services\Network\ClientMonitoringService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Pemeriksaan kesiapan server (khusus superadmin): ekstensi PHP, pengaturan php.ini,
 * konfigurasi Laravel, scheduler, antrian, dan integrasi. Tidak pernah menampilkan rahasia.
 *
 * Status: ok | warn (fitur tertentu terganggu / kurang optimal) | fail (fungsi utama tidak jalan).
 */
class ServerHealthService
{
    public const HEARTBEAT_KEY = 'system:scheduler_heartbeat';

    /** @return list<array{title: string, items: list<array{label: string, status: string, value: string, impact: ?string, fix: ?string}>}> */
    public function groups(): array
    {
        $groups = [
            ['title' => 'PHP & ekstensi wajib', 'items' => $this->requiredExtensions()],
            ['title' => 'Ekstensi untuk fitur tertentu', 'items' => $this->featureExtensions()],
            ['title' => 'Pengaturan php.ini', 'items' => $this->phpIni()],
            ['title' => 'Aplikasi Laravel', 'items' => $this->laravel()],
            ['title' => 'Tugas otomatis (scheduler & antrian)', 'items' => $this->automation()],
            ['title' => 'Integrasi', 'items' => $this->integrations()],
        ];

        // Yang bermasalah tampil paling atas di tiap grup.
        $rank = ['fail' => 0, 'warn' => 1, 'ok' => 2];
        foreach ($groups as &$group) {
            usort($group['items'], fn ($a, $b) => $rank[$a['status']] <=> $rank[$b['status']]);
        }

        return $groups;
    }

    /** @return array{ok: int, warn: int, fail: int} */
    public function summary(array $groups): array
    {
        $count = ['ok' => 0, 'warn' => 0, 'fail' => 0];
        foreach ($groups as $group) {
            foreach ($group['items'] as $item) {
                $count[$item['status']]++;
            }
        }

        return $count;
    }

    private function requiredExtensions(): array
    {
        $items = [$this->item(
            'Versi PHP',
            version_compare(PHP_VERSION, '8.2.0', '>=') ? 'ok' : 'fail',
            PHP_VERSION.' ('.PHP_SAPI.')',
            'Aplikasi membutuhkan PHP 8.2 atau lebih baru.',
            'Perbarui PHP ke 8.2+ (Debian: paket php8.2 / php8.3; Windows: XAMPP versi PHP 8.2+).',
        )];

        $driver = DB::connection()->getDriverName();
        $required = [
            'pdo_'.($driver === 'mariadb' ? 'mysql' : $driver) => 'Koneksi database',
            'mbstring' => 'Pengolahan teks (nama, alamat, impor Excel)',
            'openssl' => 'Enkripsi data (kredensial router, sesi) & koneksi HTTPS / API-SSL MikroTik',
            'tokenizer' => 'Inti Laravel',
            'ctype' => 'Inti Laravel (validasi)',
            'fileinfo' => 'Validasi file unggahan (bukti bayar, foto, impor)',
            'dom' => 'Inti Laravel',
            'xml' => 'Inti Laravel',
            'filter' => 'Validasi input',
            'session' => 'Login',
        ];

        foreach ($required as $ext => $impact) {
            $items[] = $this->extension($ext, 'fail', $impact);
        }

        return $items;
    }

    private function featureExtensions(): array
    {
        return [
            $this->extension('zip', 'warn', 'Impor & ekspor Excel (.xlsx): pelanggan, alias, saldo awal, rekap bayar tahunan'),
            $this->extension('xmlreader', 'warn', 'Impor Excel (.xlsx)'),
            $this->extension('curl', 'warn', 'WhatsApp (Fonnte), Telegram & pembayaran online Duitku lebih stabil dengan cURL'),
            $this->extension('gd', 'warn', 'Pengolahan gambar (foto profil, galeri landing, logo)'),
            $this->extension('intl', 'warn', 'Format angka & tanggal lokal yang lebih lengkap'),
            $this->extension('bcmath', 'warn', 'Perhitungan presisi tinggi (direkomendasikan Laravel)'),
            $this->item(
                'OPcache',
                $this->opcacheEnabled() ? 'ok' : 'warn',
                $this->opcacheEnabled() ? 'aktif' : 'tidak aktif',
                'Tanpa OPcache halaman lebih lambat 2–3x dan beban CPU server lebih tinggi.',
                $this->fixExtension('opcache', 'zend_extension=opcache lalu opcache.enable=1'),
            ),
        ];
    }

    private function phpIni(): array
    {
        $memory = $this->bytes(ini_get('memory_limit'));
        $upload = $this->bytes(ini_get('upload_max_filesize'));
        $post = $this->bytes(ini_get('post_max_size'));
        $exec = (int) ini_get('max_execution_time');

        return [
            $this->item('memory_limit', $memory === -1 || $memory >= 256 * 1024 ** 2 ? 'ok' : 'warn', (string) ini_get('memory_limit'),
                'Impor Excel besar & generate tagihan bulanan butuh memori. Disarankan minimal 256M.', 'Ubah php.ini: memory_limit = 256M, lalu restart web server.'),
            $this->item('upload_max_filesize', $upload >= 10 * 1024 ** 2 ? 'ok' : 'warn', (string) ini_get('upload_max_filesize'),
                'Foto bukti bayar & file impor bisa ditolak bila lebih besar dari batas ini. Disarankan 10M.', 'Ubah php.ini: upload_max_filesize = 10M.'),
            $this->item('post_max_size', $post >= max($upload, 10 * 1024 ** 2) ? 'ok' : 'warn', (string) ini_get('post_max_size'),
                'Harus ≥ upload_max_filesize, kalau tidak unggahan gagal tanpa pesan jelas.', 'Ubah php.ini: post_max_size = 12M.'),
            $this->item('max_execution_time', $exec === 0 || $exec >= 60 ? 'ok' : 'warn', $exec === 0 ? 'tanpa batas' : $exec.' detik',
                'Impor & ekspor Excel atau sinkronisasi router bisa terputus di tengah jalan. Disarankan 60–120 detik.', 'Ubah php.ini: max_execution_time = 120.'),
            $this->item('Zona waktu', config('app.timezone') === 'Asia/Jakarta' ? 'ok' : 'warn', (string) config('app.timezone'),
                'Jatuh tempo & laporan kas harian mengikuti zona waktu aplikasi.', 'Server baru yang masih kosong: set APP_TIMEZONE=Asia/Jakarta di .env, lalu php artisan config:cache. Server yang sudah berisi data: jangan langsung diganti, jam lama bergeser 7 jam (docs/OPERATIONS.md).'),
        ];
    }

    /** @return array{0: string, 1: string, 2: string, 3: string} */
    private function duitkuMode(): array
    {
        $online = app(\App\Services\PaymentGateway\OnlinePaymentService::class);

        if (! $online->enabled()) {
            return ['ok', 'nonaktif', 'Pelanggan membayar lewat transfer manual / kasir.', 'Aktifkan setelah akun Duitku produksi disetujui (lihat docs/OPERATIONS.md).'];
        }

        if ($online->testModeInProduction()) {
            return ['warn', 'sandbox di production',
                'Link bayar online disembunyikan dari pelanggan dan transaksi uji tidak melunasi tagihan.',
                'Setelah akun Duitku disetujui: DUITKU_SANDBOX=false, isi merchant code & API key produksi, DUITKU_VERIFY_CALLBACK_IP=true, lalu php artisan config:cache.'];
        }

        $ipCheck = (bool) config('services.duitku.verify_callback_ip');

        return [$ipCheck || ! app()->isProduction() ? 'ok' : 'warn', config('services.duitku.sandbox') ? 'sandbox' : 'live',
            'Callback Duitku selalu dicek tanda tangannya; pembatasan IP menambah lapisan pengaman.',
            'Set DUITKU_VERIFY_CALLBACK_IP=true di .env (server tanpa proxy/Cloudflare), lalu php artisan config:cache.'];
    }

    private function laravel(): array
    {
        $production = app()->environment('production');
        $items = [
            $this->item('APP_KEY', config('app.key') ? 'ok' : 'fail', config('app.key') ? 'terisi' : 'kosong',
                'Tanpa APP_KEY login & data terenkripsi (kredensial router) tidak bisa dipakai.', 'Jalankan: php artisan key:generate (sekali saja; jangan diganti setelah ada data).'),
            $this->item('Mode', $production ? 'ok' : 'warn', (string) config('app.env'),
                'Server yang dipakai pelanggan sebaiknya APP_ENV=production.', 'Set APP_ENV=production di .env.'),
            $this->item('APP_DEBUG', config('app.debug') && $production ? 'fail' : (config('app.debug') ? 'warn' : 'ok'), config('app.debug') ? 'aktif' : 'mati',
                'Debug aktif menampilkan detail error (termasuk konfigurasi) ke pengunjung.', 'Set APP_DEBUG=false di .env, lalu php artisan config:cache.'),
            $this->item('Cookie login hanya HTTPS', config('session.secure') ? 'ok' : ($production && str_starts_with((string) config('app.url'), 'https://') ? 'warn' : 'ok'),
                config('session.secure') ? 'aktif' : 'tidak aktif',
                'Tanpa ini cookie login bisa terkirim lewat koneksi HTTP biasa (tidak terenkripsi).', 'Tambahkan SESSION_SECURE_COOKIE=true di .env, lalu php artisan config:cache (semua pengguna login ulang sekali).'),
            $this->item('Pembayaran online Duitku', ...$this->duitkuMode()),
            $this->item('Database', ...$this->database()),
            $this->item('Folder storage bisa ditulis', is_writable(storage_path()) && is_writable(storage_path('logs')) ? 'ok' : 'fail',
                is_writable(storage_path()) ? 'ya' : 'tidak',
                'Log, cache, sesi & file unggahan disimpan di storage/.', 'Linux: chown -R www-data:www-data storage bootstrap/cache && chmod -R 775 storage bootstrap/cache'),
            $this->item('Folder bootstrap/cache bisa ditulis', is_writable(base_path('bootstrap/cache')) ? 'ok' : 'fail',
                is_writable(base_path('bootstrap/cache')) ? 'ya' : 'tidak', 'Dibutuhkan untuk config:cache & route:cache.', 'Beri izin tulis untuk user web server.'),
            $this->item('Link storage publik', is_link(public_path('storage')) || is_dir(public_path('storage')) ? 'ok' : 'warn',
                is_link(public_path('storage')) || is_dir(public_path('storage')) ? 'ada' : 'belum ada',
                'Logo perusahaan & gambar yang diunggah tidak tampil.', 'Jalankan: php artisan storage:link'),
            $this->item('Cache konfigurasi', app()->configurationIsCached() ? 'ok' : ($production ? 'warn' : 'ok'),
                app()->configurationIsCached() ? 'aktif' : 'tidak aktif',
                'Di production, cache konfigurasi & route mempercepat setiap halaman.', 'Setelah deploy: php artisan config:cache && php artisan route:cache && php artisan view:cache'),
            $this->item('Penyimpanan cache', config('cache.default') === 'array' ? 'warn' : 'ok', (string) config('cache.default'),
                'Driver "array" tidak menyimpan apa pun antar-request (pembatasan & penanda scheduler tidak jalan).', 'Set CACHE_STORE=database (atau redis) di .env.'),
            $this->item('Penyimpanan sesi', in_array(config('session.driver'), ['array'], true) ? 'fail' : 'ok', (string) config('session.driver'),
                'Login tidak bertahan bila driver sesi "array".', 'Set SESSION_DRIVER=database di .env.'),
        ];

        return $items;
    }

    /** @return array{0:bool,1:string} [jalan (detak ≤ 5 menit), keterangan] — dipakai popup Panduan server */
    public function schedulerStatus(): array
    {
        $beat = Cache::get(self::HEARTBEAT_KEY);
        $last = $beat ? Carbon::parse($beat) : null;

        return [$last !== null && (int) $last->diffInMinutes(now()) <= 5, $last ? 'terakhir '.$last->diffForHumans() : 'belum pernah berjalan'];
    }

    private function automation(): array
    {
        $beat = Cache::get(self::HEARTBEAT_KEY);
        $last = $beat ? Carbon::parse($beat) : null;
        $minutes = $last ? (int) $last->diffInMinutes(now()) : null;

        $items = [$this->item(
            'Scheduler (php artisan schedule:run tiap menit)',
            $last === null ? 'fail' : ($minutes > 5 ? 'fail' : 'ok'),
            $last === null ? 'belum pernah berjalan' : 'terakhir '.$last->diffForHumans(),
            'Tanpa scheduler: tagihan bulanan tidak dibuat otomatis, pengingat WhatsApp tidak terkirim, status Duitku tidak tersinkron, dan pemantauan & suspend router berhenti.',
            PHP_OS_FAMILY === 'Windows'
                ? 'Task Scheduler Windows: jalankan tiap 1 menit  php "'.base_path('artisan').'" schedule:run'
                : 'Tambahkan cron:  '.PanduanCron::untukServer()['baris'].'  (lihat tombol Panduan server)',
        )];

        $queue = (string) config('queue.default');
        $items[] = $this->item('Antrian (queue)', $queue === 'sync' ? 'warn' : 'ok', $queue,
            'Driver "sync" membuat tindakan jaringan (suspend/restore MikroTik) dijalankan saat itu juga dan bisa membuat halaman lambat.',
            'Set QUEUE_CONNECTION=database di .env.');

        if ($queue === 'database' && Schema::hasTable('jobs')) {
            $oldest = DB::table('jobs')->min('created_at');
            $waiting = DB::table('jobs')->count();
            $stale = $oldest && now()->timestamp - (int) $oldest > 600;
            $items[] = $this->item('Job menunggu', $stale ? 'warn' : 'ok',
                $waiting.' job'.($oldest ? ', tertua '.Carbon::createFromTimestamp((int) $oldest)->diffForHumans() : ''),
                'Job menumpuk berarti worker antrian tidak berjalan.',
                config('services.routeros.scheduler_worker')
                    ? 'Pastikan scheduler berjalan (worker ikut dijalankan scheduler).'
                    : 'Jalankan worker: php artisan queue:work --queue=network,default (pakai supervisor/systemd).');
        }

        array_push($items, ...$this->networkMonitor());

        if (Schema::hasTable('failed_jobs')) {
            $failed = DB::table('failed_jobs')->count();
            $items[] = $this->item('Job gagal', $failed > 0 ? 'warn' : 'ok', (string) $failed,
                'Ada tugas latar belakang yang gagal (mis. tindakan jaringan).', 'Periksa: php artisan queue:failed, lalu queue:retry all bila penyebabnya sudah diperbaiki.');
        }

        return $items;
    }

    /**
     * Pemantau router (network:monitor, koneksi API tetap) dan router yang tertinggal dicek.
     *
     * @return list<array{label: string, status: string, value: string, impact: ?string, fix: ?string}>
     */
    private function networkMonitor(): array
    {
        if (! Schema::hasTable('network_routers')) {
            return [];
        }

        $routers = NetworkRouter::query()->where('is_active', true)->get(['id', 'name', 'last_checked_at']);
        if ($routers->isEmpty()) {
            return [$this->item('Pemantau jaringan', 'ok', 'belum ada router aktif')];
        }

        $items = [];
        $windows = PHP_OS_FAMILY === 'Windows';

        if (config('services.routeros.persistent_monitor')) {
            $beat = Cache::get(NetworkMonitor::HEARTBEAT_KEY);
            $last = $beat ? Carbon::parse($beat) : null;
            $ok = $last !== null && (int) $last->diffInMinutes(now(), true) <= 5;

            $items[] = $this->item(
                'Pemantau jaringan (network:monitor)',
                $ok ? 'ok' : 'fail',
                ($last ? 'terakhir '.$last->diffForHumans() : 'tidak terdeteksi dalam 10 menit terakhir').' · koneksi API tetap (±1 login/jam per router)',
                'Status router & PPPoE, Monitoring Client, dan notifikasi router down / gangguan massal tidak diperbarui.',
                'Pastikan Scheduler di atas hijau. Bila Scheduler hijau tetapi ini merah, proses lama mungkin macet: '
                    .($windows
                        ? 'akhiri proses php "artisan network:monitor" di Task Manager'
                        : 'jalankan  pkill -f "artisan network:monitor"')
                    .', lalu  php artisan schedule:clear-cache  agar scheduler memulainya lagi menit berikutnya. Uji sekali jalan:  php artisan network:monitor --iterations=1',
            );
        } else {
            $items[] = $this->item(
                'Pemantau jaringan',
                'warn',
                'mode lama: network:health (2 menit) & network:sync (15 menit) login setiap kali jalan',
                'Log MikroTik terisi ±34 baris "logged in via api" per jam per router.',
                'Set NETWORK_PERSISTENT_MONITOR=true di .env (lalu php artisan config:cache bila memakai cache config).',
            );
        }

        $stale = $routers->filter(fn (NetworkRouter $r) => $r->last_checked_at === null
            || $r->last_checked_at->lt(now()->subMinutes(ClientMonitoringService::STALE_MINUTES)));

        $items[] = $this->item(
            'Router terakhir dicek',
            $stale->isEmpty() ? 'ok' : 'warn',
            $stale->isEmpty()
                ? 'semua '.$routers->count().' router aktif dicek dalam '.ClientMonitoringService::STALE_MINUTES.' menit terakhir'
                : $stale->count().' dari '.$routers->count().' router belum dicek > '.ClientMonitoringService::STALE_MINUTES.' menit: '
                    .$stale->take(5)->map(fn ($r) => $r->name.' ('.($r->last_checked_at?->diffForHumans() ?? 'belum pernah').')')->implode(', ')
                    .($stale->count() > 5 ? ', …' : ''),
            'Data router tersebut basi: status client bisa tidak sesuai kondisi sebenarnya.',
            'Periksa pemantau jaringan di atas, atau klik Cek sekarang di Dashboard Jaringan untuk router tersebut.',
        );

        return $items;
    }

    private function integrations(): array
    {
        $wa = (string) config('services.whatsapp.driver');
        $tg = (string) config('services.telegram.driver');
        $duitku = (bool) config('services.duitku.enabled');

        return [
            $this->item('WhatsApp', $wa === 'log' ? 'warn' : (config('services.whatsapp.fonnte_token') ? 'ok' : 'fail'),
                $wa === 'log' ? 'mode log (tidak terkirim)' : $wa.(config('services.whatsapp.fonnte_token') ? ', token terisi' : ', token kosong'),
                'Mode log: pengingat tagihan & notifikasi hanya dicatat ke laravel.log, tidak sampai ke pelanggan.',
                'Set WHATSAPP_DRIVER=fonnte dan FONNTE_TOKEN di .env.'),
            $this->item('Telegram', $tg === 'log' ? 'warn' : (config('services.telegram.bot_token') ? 'ok' : 'fail'),
                $tg === 'log' ? 'mode log (tidak terkirim)' : $tg.(config('services.telegram.bot_token') ? ', token terisi' : ', token kosong'),
                'Notifikasi internal admin lewat Telegram tidak terkirim.', 'Set TELEGRAM_DRIVER=telegram dan TELEGRAM_BOT_TOKEN di .env.'),
            $this->item('Pembayaran online (Duitku)', ! $duitku ? 'warn' : (config('services.duitku.merchant_code') && config('services.duitku.api_key') ? 'ok' : 'fail'),
                ! $duitku ? 'nonaktif' : (config('services.duitku.sandbox') ? 'aktif (sandbox)' : 'aktif (produksi)'),
                'Pelanggan tidak bisa membayar online dari portal.', 'Set DUITKU_ENABLED=true, DUITKU_MERCHANT_CODE, DUITKU_API_KEY, DUITKU_SANDBOX=false di .env.'),
        ];
    }

    private function database(): array
    {
        try {
            $pdo = DB::connection()->getPdo();
            $version = $pdo->getAttribute(\PDO::ATTR_SERVER_VERSION);

            return ['ok', DB::connection()->getDriverName().' '.$version, null, null];
        } catch (Throwable $e) {
            return ['fail', 'tidak terhubung', 'Aplikasi tidak bisa berjalan tanpa database.', 'Periksa DB_HOST, DB_DATABASE, DB_USERNAME, DB_PASSWORD di .env.'];
        }
    }

    private function extension(string $ext, string $missingStatus, string $impact): array
    {
        $loaded = extension_loaded($ext);

        return $this->item('ext-'.$ext, $loaded ? 'ok' : $missingStatus,
            $loaded ? 'terpasang'.(($v = phpversion($ext)) && $v !== PHP_VERSION ? ' ('.$v.')' : '') : 'tidak ada',
            $impact, $this->fixExtension($ext));
    }

    private function fixExtension(string $ext, ?string $ini = null): string
    {
        $ver = PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION;
        $pkg = ['pdo_mysql' => 'mysql', 'pdo_sqlite' => 'sqlite3', 'pdo_pgsql' => 'pgsql', 'xmlreader' => 'xml', 'dom' => 'xml'][$ext] ?? $ext;

        return 'Debian/Ubuntu: sudo apt install php'.$ver.'-'.$pkg.' lalu restart php-fpm/apache. '
            .'XAMPP/Windows: buka php.ini, aktifkan baris '.($ini ?? 'extension='.$ext).' (hapus tanda ;), lalu restart Apache.';
    }

    private function opcacheEnabled(): bool
    {
        return function_exists('opcache_get_status') && (bool) ini_get('opcache.enable');
    }

    private function bytes(string|false $value): int
    {
        $value = trim((string) $value);
        if ($value === '' || $value === '-1') {
            return -1;
        }
        $unit = strtolower(substr($value, -1));
        $num = (int) $value;

        return match ($unit) {
            'g' => $num * 1024 ** 3,
            'm' => $num * 1024 ** 2,
            'k' => $num * 1024,
            default => $num,
        };
    }

    private function item(string $label, string $status, string $value, ?string $impact = null, ?string $fix = null): array
    {
        return [
            'label' => $label,
            'status' => $status,
            'value' => $value,
            'impact' => $status === 'ok' ? null : $impact,
            'fix' => $status === 'ok' ? null : $fix,
        ];
    }
}
