<?php

namespace App\Services\System;

/**
 * Panduan menjalankan `php artisan schedule:run` otomatis setiap menit, disesuaikan dengan server yang terdeteksi
 * (Linux/Debian: crontab user web; Windows: Task Scheduler). Hanya MENYUSUN teks perintah & skrip .sh;
 * web tidak pernah menjalankan perintah apa pun di server.
 *
 * Web gudang, teknisi, dan billing biasanya berjalan di server & user (www-data) yang sama, jadi crontab-nya
 * dipakai bersama: setiap web hanya mengganti baris MILIKNYA (dikenali dari `cd <folder> && `), baris web lain
 * dibiarkan. File ini sama di ketiga web (hanya namespace yang beda).
 */
class PanduanCron
{
    /** @return array{os:string, distro:?string, linux:bool, windows:bool, user:?string, php:string, folder:string, baris:string, barisReboot:string, penanda:string, perintah:array<int, array{judul:string, kode:string}>} */
    public static function untukServer(): array
    {
        $windows = PHP_OS_FAMILY === 'Windows';
        $linux = PHP_OS_FAMILY === 'Linux';
        $folder = base_path();
        $php = self::phpCli();
        $user = $windows ? null : self::userWeb();

        // penanda baris milik web ini; " && " di ujung membedakan /var/www/gudang dari /var/www/gudang-baru
        $penanda = 'cd ' . self::kutip($folder) . ' && ';
        $baris = '* * * * * ' . $penanda . self::kutip($php) . ' artisan schedule:run >> /dev/null 2>&1';
        // setelah reboot di tengah tugas, kunci withoutOverlapping bisa tertinggal (hingga 24 jam) dan tugas
        // tidak jalan; bersihkan sekali saat boot (jeda 60 detik menunggu database siap)
        $barisReboot = '@reboot sleep 60 && ' . $penanda . self::kutip($php) . ' artisan schedule:clear-cache >> /dev/null 2>&1';
        $u = $user ?: 'www-data';
        $saring = 'awk -v f=' . self::sh($penanda) . " 'index(\$0, f) == 0 || \$0 !~ /schedule:(run|clear-cache)/'";

        $perintah = $windows ? [
            ['judul' => 'Buat tugas terjadwal setiap menit (PowerShell/CMD sebagai Administrator)',
                'kode' => 'schtasks /create /sc minute /mo 1 /tn "Laravel Scheduler ' . basename($folder) . '" /tr "\"' . $php . '\" \"' . $folder . '\\artisan\" schedule:run" /ru SYSTEM /f'],
            ['judul' => 'Cek tugasnya', 'kode' => 'schtasks /query /tn "Laravel Scheduler ' . basename($folder) . '"'],
        ] : [
            ['judul' => 'Pastikan layanan cron terpasang, menyala, dan ikut menyala saat server reboot', 'kode' => "sudo apt-get install -y cron\nsudo systemctl enable --now cron\nsystemctl is-enabled cron"],
            ['judul' => 'Pasang baris crontab web ini untuk user ' . $u . ' (baris web ini yang lama diganti; baris web lain tidak disentuh)',
                'kode' => '(sudo crontab -u ' . $u . ' -l 2>/dev/null | ' . $saring . '; echo ' . self::sh($baris) . '; echo ' . self::sh($barisReboot) . ') | sudo crontab -u ' . $u . ' -'],
            ['judul' => 'Cek hasilnya (satu baris tiap menit + satu baris @reboot untuk setiap web)', 'kode' => 'sudo crontab -u ' . $u . ' -l'],
        ];

        return [
            'os' => PHP_OS_FAMILY,
            'distro' => $linux ? self::distro() : null,
            'linux' => $linux,
            'windows' => $windows,
            'user' => $user,
            'php' => $php,
            'folder' => $folder,
            'baris' => $baris,
            'barisReboot' => $barisReboot,
            'penanda' => $penanda,
            'perintah' => $perintah,
        ];
    }

    /** Skrip bash pemasang (Debian/Ubuntu): idempoten, dijalankan admin sendiri dengan sudo. */
    public static function skrip(): string
    {
        $p = self::untukServer();
        $user = $p['user'] ?: 'www-data';

        return '#!/usr/bin/env bash' . "\n"
            . '# Pemasang scheduler Laravel (schedule:run tiap menit, tahan reboot) untuk ' . config('app.name') . "\n"
            . '# Folder web: ' . $p['folder'] . "\n"
            . '# Dibuat ' . now()->format('Y-m-d H:i') . '. Jalankan: sudo bash pasang-scheduler.sh' . "\n"
            . '# Aman untuk beberapa web di server yang sama: hanya baris web ini yang diganti.' . "\n"
            . 'set -euo pipefail' . "\n\n"
            . 'USER_WEB=' . self::sh($user) . "\n"
            . 'FOLDER=' . self::sh($p['folder']) . "\n"
            . 'PHP_CLI=' . self::sh($p['php']) . "\n"
            . 'PENANDA=' . self::sh($p['penanda']) . "\n"
            . 'BARIS=' . self::sh($p['baris']) . "\n"
            . 'BARIS_REBOOT=' . self::sh($p['barisReboot']) . "\n\n"
            . <<<'SH'
if [ "$(id -u)" -ne 0 ]; then echo "Jalankan dengan sudo: sudo bash $0"; exit 1; fi
if [ ! -f "$FOLDER/artisan" ]; then echo "Folder web tidak ditemukan: $FOLDER"; exit 1; fi
if [ ! -x "$PHP_CLI" ]; then
  ASLI="$PHP_CLI"; PHP_CLI="$(command -v php || true)"
  if [ -z "$PHP_CLI" ]; then echo "PHP CLI tidak ditemukan. Pasang dulu: apt-get install -y php-cli"; exit 1; fi
  BARIS="${BARIS//"$ASLI"/$PHP_CLI}"; BARIS_REBOOT="${BARIS_REBOOT//"$ASLI"/$PHP_CLI}"
fi
if ! id "$USER_WEB" >/dev/null 2>&1; then echo "User $USER_WEB tidak ada. Ubah USER_WEB di skrip ini."; exit 1; fi

if ! command -v crontab >/dev/null 2>&1; then
  echo "> Memasang cron..."
  apt-get update -qq && apt-get install -y cron
fi
echo "> Menyalakan cron dan mengaktifkannya saat boot (tahan reboot)..."
systemctl enable --now cron >/dev/null 2>&1 || { update-rc.d cron defaults >/dev/null 2>&1 || true; service cron start || true; }
echo "  cron saat boot: $(systemctl is-enabled cron 2>/dev/null || echo 'tidak diketahui')"

LAIN="$(crontab -u "$USER_WEB" -l 2>/dev/null | grep -E 'schedule:run' | grep -vF "$PENANDA" || true)"
if [ -n "$LAIN" ]; then
  echo "> Scheduler web lain di user $USER_WEB tetap dipertahankan:"
  echo "$LAIN" | sed 's/^/    /'
fi

echo "> Memasang baris crontab web ini untuk user $USER_WEB (baris lama web ini diganti)..."
( crontab -u "$USER_WEB" -l 2>/dev/null | awk -v f="$PENANDA" 'index($0, f) == 0 || $0 !~ /schedule:(run|clear-cache)/' || true
  echo "$BARIS"
  echo "$BARIS_REBOOT" ) | crontab -u "$USER_WEB" -

echo "> Uji sekali sebagai $USER_WEB..."
cd "$FOLDER" && sudo -u "$USER_WEB" "$PHP_CLI" artisan schedule:clear-cache >/dev/null 2>&1 || true
cd "$FOLDER" && sudo -u "$USER_WEB" "$PHP_CLI" artisan schedule:run || echo "  (uji gagal: periksa izin folder storage & bootstrap/cache untuk $USER_WEB)"

echo
echo "Selesai. Crontab $USER_WEB sekarang:"
crontab -u "$USER_WEB" -l
echo
echo "Dalam 1-2 menit, buka lagi halaman Kesehatan Server / Status Server: scheduler harus OK."
echo "Setelah reboot: cron menyala sendiri, schedule:run jalan tiap menit, dan kunci tugas lama dibersihkan."
SH;
    }

    /** PHP CLI yang versinya sama dengan PHP web (di PHP-FPM, PHP_BINARY adalah php-fpm, bukan CLI). */
    private static function phpCli(): string
    {
        if (PHP_OS_FAMILY === 'Windows') {
            return PHP_SAPI === 'cli' ? PHP_BINARY : PHP_BINDIR . '\\php.exe';
        }
        foreach ([PHP_BINDIR . '/php' . PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION, PHP_BINDIR . '/php', '/usr/bin/php'] as $calon) {
            if (function_exists('is_executable') && @is_executable($calon)) {
                return $calon;
            }
        }

        return PHP_SAPI === 'cli' ? PHP_BINARY : 'php';
    }

    /** User yang menjalankan web (cron harus memakai user yang sama agar file cache/log tidak berbeda pemilik). */
    private static function userWeb(): ?string
    {
        if (function_exists('posix_geteuid') && function_exists('posix_getpwuid') && PHP_SAPI !== 'cli') {
            $u = posix_getpwuid(posix_geteuid())['name'] ?? null;
            if ($u && $u !== 'root') {
                return $u;
            }
        }
        // dari CLI: pemilik folder storage (biasanya user web, mis. www-data)
        if (function_exists('posix_getpwuid') && function_exists('fileowner') && ($pemilik = @fileowner(storage_path()))) {
            $u = posix_getpwuid($pemilik)['name'] ?? null;
            if ($u && $u !== 'root') {
                return $u;
            }
        }

        return null;
    }

    private static function distro(): ?string
    {
        $isi = function_exists('file_get_contents') ? @file_get_contents('/etc/os-release') : false;
        if ($isi && preg_match('/^PRETTY_NAME="?([^"\n]+)"?/m', $isi, $m)) {
            return $m[1];
        }

        return null;
    }

    private static function kutip(string $path): string
    {
        return preg_match('/^[\w\/.\-:\\\\]+$/', $path) ? $path : self::sh($path);
    }

    /** Kutip tunggal ala bash (escapeshellarg memakai kutip ganda bila PHP berjalan di Windows). */
    private static function sh(string $s): string
    {
        return "'" . str_replace("'", "'\\''", $s) . "'";
    }
}
