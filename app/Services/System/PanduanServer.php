<?php

namespace App\Services\System;

/**
 * Isi popup "Panduan server": membaca server yang sedang menjalankan web (OS, PHP, user, folder) lalu menyusun
 * letak direktori penting dan perintah Debian/Ubuntu yang sudah terisi path server ini. Hanya MENYUSUN teks;
 * web tidak pernah menjalankan perintah di server. Rahasia (.env, password) tidak pernah ikut ditampilkan.
 *
 * File ini sama di web gudang, teknisi, dan billing (hanya namespace yang beda); bagian khusus tiap web
 * dikirim lewat $opsi oleh controller.
 */
class PanduanServer
{
    /** Ekstensi PHP yang dipakai Laravel & web ini => paket Debian/Ubuntu (tanpa versi). */
    private const EKSTENSI = [
        'mbstring' => 'mbstring', 'xml' => 'xml', 'dom' => 'xml', 'curl' => 'curl', 'zip' => 'zip',
        'gd' => 'gd', 'intl' => 'intl', 'bcmath' => 'bcmath', 'pdo_mysql' => 'mysql', 'Zend OPcache' => 'opcache',
    ];

    /**
     * @param array{halaman?:string, tugas?:array<int,string>, antrean?:?string, perintah?:array<int,array{judul:string,kode:string}>} $opsi
     * @return array<string, mixed>
     */
    public static function untukServer(array $opsi = []): array
    {
        $cron = PanduanCron::untukServer();
        $versi = PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;
        $user = $cron['user'] ?: 'www-data';
        $folder = $cron['folder'];
        $q = fn (string $p) => self::kutip($p);
        $web = self::webServer();
        $db = config('database.connections.' . config('database.default'), []);

        $kurang = [];
        foreach (self::EKSTENSI as $ext => $paket) {
            if (! extension_loaded($ext)) {
                $kurang[$paket] = $ext;
            }
        }
        $paketPhp = array_map(fn ($p) => 'php' . $versi . '-' . $p,
            array_unique(array_merge(['cli', 'fpm', 'common'], array_values(self::EKSTENSI))));

        $ringkas = [
            ['Sistem operasi', $cron['distro'] ?? trim(PHP_OS_FAMILY . ' ' . self::aman('php_uname', 'r'))],
            ['Nama host', self::aman('gethostname') ?: 'tidak tersedia'],
            ['Web server', $web['nama']],
            ['PHP web', PHP_VERSION . ' (' . PHP_SAPI . ')'],
            ['PHP CLI untuk cron', $cron['php']],
            ['php.ini yang dipakai web', self::aman('php_ini_loaded_file') ?: 'tidak terbaca'],
            ['User yang menjalankan web', $cron['user'] ?? 'tidak terdeteksi (umumnya www-data)'],
            ['Folder aplikasi', $folder],
            ['Document root seharusnya', public_path()],
            ['Mode aplikasi', config('app.env') . (config('app.debug') ? ' · DEBUG MENYALA' : '')],
            ['Alamat web (APP_URL)', (string) config('app.url')],
            ['Database', ($db['driver'] ?? '-') . ' · ' . ($db['host'] ?? '-') . ':' . ($db['port'] ?? '-') . ' · ' . ($db['database'] ?? '-')],
            ['Zona waktu', config('app.timezone') . ' (jam server ' . now()->format('H:i') . ')'],
            ['Cache / sesi / antrean', config('cache.default') . ' / ' . config('session.driver') . ' / ' . config('queue.default')],
        ];

        $direktori = [
            ['Folder aplikasi', $folder, 'Hasil git clone. Semua perintah artisan dijalankan dari sini.'],
            ['Document root', public_path(), 'Arahkan Nginx/Apache ke folder ini, bukan ke folder aplikasi.'],
            ['File pengaturan', base_path('.env'), 'Isi rahasia (DB, APP_KEY). Jangan dibagikan; izin 640, pemilik ' . $user . '.'],
            ['Log aplikasi', storage_path('logs/laravel.log'), 'Lihat error web: tail -n 100 file ini.'],
            ['Folder tulis (storage)', storage_path(), 'Wajib bisa ditulis user ' . $user . '.'],
            ['Folder tulis (cache)', base_path('bootstrap/cache'), 'Wajib bisa ditulis user ' . $user . '.'],
            ['File unggahan', storage_path('app/public'), 'Tampil lewat link ' . public_path('storage') . ' (php artisan storage:link).'],
            ['Paket composer', base_path('vendor'), 'Isi ulang dengan composer install, jangan diubah manual.'],
            ['php.ini web', self::aman('php_ini_loaded_file') ?: '/etc/php/' . $versi . '/fpm/php.ini', 'memory_limit, upload_max_filesize, post_max_size.'],
            ['php.ini CLI (cron)', '/etc/php/' . $versi . '/cli/php.ini', 'Dipakai scheduler & artisan, terpisah dari php.ini web.'],
            ['Pool PHP-FPM', '/etc/php/' . $versi . '/fpm/pool.d/www.conf', 'User/grup PHP-FPM (user = ' . $user . ').'],
            ['Konfigurasi situs', $web['situs'], $web['ket']],
            ['Log web server', $web['log'], 'Error 502/504/403 dicatat di sini.'],
            ['Log PHP-FPM', '/var/log/php' . $versi . '-fpm.log', 'PHP-FPM mati / kehabisan worker.'],
            ['Crontab user web', '/var/spool/cron/crontabs/' . $user, 'Jangan diedit langsung; pakai crontab -u ' . $user . ' -e.'],
            ['Log cron', '/var/log/syslog', 'Cek cron jalan: grep CRON /var/log/syslog | tail.'],
        ];

        $langkah = [
            [
                'judul' => 'Paket yang dibutuhkan (Debian/Ubuntu)',
                'ket' => $kurang
                    ? 'Ekstensi yang BELUM aktif di PHP web ini: ' . implode(', ', array_values($kurang)) . '. Pasang paketnya lalu restart PHP-FPM.'
                    : 'Semua ekstensi yang dibutuhkan sudah aktif di PHP web ini. Daftar di bawah untuk server baru.',
                'kode' => "sudo apt-get update\nsudo apt-get install -y " . implode(' ', $paketPhp) . " cron git unzip curl\n"
                    . 'sudo systemctl restart php' . $versi . '-fpm',
            ],
            [
                'judul' => 'Pemilik & izin folder',
                'ket' => 'Web dan cron harus memakai user yang sama (' . $user . '). Jalankan ulang bila muncul "Permission denied" di log.',
                'kode' => 'sudo chown -R ' . $user . ':' . $user . ' ' . $q(storage_path()) . ' ' . $q(base_path('bootstrap/cache')) . "\n"
                    . 'sudo chmod -R ug+rwX ' . $q(storage_path()) . ' ' . $q(base_path('bootstrap/cache')) . "\n"
                    . 'sudo chown ' . $user . ':' . $user . ' ' . $q(base_path('.env')) . ' && sudo chmod 640 ' . $q(base_path('.env')),
            ],
            [
                'judul' => 'Web server mengarah ke folder public',
                'ket' => 'Contoh blok Nginx. Ganti server_name dengan domain Anda, lalu sudo nginx -t && sudo systemctl reload nginx.',
                'kode' => "server {\n    server_name contoh.domain.com;\n    root " . public_path() . ";\n    index index.php;\n"
                    . "    client_max_body_size 20M;\n    location / { try_files \$uri \$uri/ /index.php?\$query_string; }\n"
                    . "    location ~ \\.php\$ {\n        include snippets/fastcgi-php.conf;\n        fastcgi_pass unix:/run/php/php" . $versi . "-fpm.sock;\n    }\n"
                    . "    location ~ /\\.(?!well-known) { deny all; }\n}",
            ],
            [
                'judul' => 'Setiap update kode (deploy)',
                'ket' => 'Jalankan sebagai user web supaya file cache tidak dimiliki root.',
                'kode' => 'cd ' . $q($folder) . "\n"
                    . 'sudo -u ' . $user . " git pull\n"
                    . 'sudo -u ' . $user . " composer install --no-dev --optimize-autoloader\n"
                    . 'sudo -u ' . $user . ' ' . $cron['php'] . " artisan migrate --force\n"
                    . 'sudo -u ' . $user . ' ' . $cron['php'] . " artisan optimize:clear\n"
                    . 'sudo -u ' . $user . ' ' . $cron['php'] . " artisan config:cache && sudo -u " . $user . ' ' . $cron['php'] . " artisan route:cache && sudo -u " . $user . ' ' . $cron['php'] . " artisan view:cache\n"
                    . 'sudo systemctl reload php' . $versi . '-fpm',
            ],
            [
                'judul' => 'Cek layanan & log',
                'ket' => 'Semua layanan harus "active (running)".',
                'kode' => 'systemctl status ' . $web['layanan'] . ' php' . $versi . "-fpm cron mariadb --no-pager | grep -E '●|Active'\n"
                    . 'sudo crontab -u ' . $user . " -l\n"
                    . "grep CRON /var/log/syslog | tail -n 5\n"
                    . 'tail -n 50 ' . $q(storage_path('logs/laravel.log')),
            ],
        ];
        foreach ($opsi['perintah'] ?? [] as $p) {
            $langkah[] = ['judul' => $p['judul'], 'ket' => $p['ket'] ?? '', 'kode' => $p['kode']];
        }

        return [
            'cron' => $cron,
            'ringkas' => $ringkas,
            'direktori' => $direktori,
            'langkah' => $langkah,
            'tugas' => $opsi['tugas'] ?? [],
            'antrean' => $opsi['antrean'] ?? null,
        ];
    }

    /**
     * Panggil fungsi PHP yang di server produksi sering dimatikan lewat disable_functions (php_uname, gethostname,
     * php_ini_loaded_file, ...). Fungsi mati / gagal = null, supaya halaman tidak error 500.
     */
    public static function aman(string $fungsi, ...$argumen)
    {
        if (! function_exists($fungsi)) {
            return null;
        }
        try {
            return @$fungsi(...$argumen) ?: null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** Nginx atau Apache dari SERVER_SOFTWARE (kosong saat CLI). */
    private static function webServer(): array
    {
        $sw = (string) ($_SERVER['SERVER_SOFTWARE'] ?? '');
        if (stripos($sw, 'apache') !== false) {
            return ['nama' => $sw, 'layanan' => 'apache2', 'situs' => '/etc/apache2/sites-available/',
                'log' => '/var/log/apache2/error.log', 'ket' => 'DocumentRoot harus ' . public_path() . ' dan AllowOverride All (mod_rewrite aktif).'];
        }

        return ['nama' => $sw !== '' ? $sw : 'tidak terdeteksi (umumnya nginx)', 'layanan' => 'nginx', 'situs' => '/etc/nginx/sites-available/',
            'log' => '/var/log/nginx/error.log', 'ket' => 'Blok server: root ' . public_path() . '; aktifkan lewat sites-enabled.'];
    }

    private static function kutip(string $path): string
    {
        return preg_match('/^[\w\/.\-:\\\\]+$/', $path) ? $path : "'" . str_replace("'", "'\\''", $path) . "'";
    }
}
