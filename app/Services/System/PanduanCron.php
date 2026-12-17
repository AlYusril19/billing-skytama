<?php

namespace App\Services\System;

/**
 * Panduan menjalankan `php artisan schedule:run` otomatis setiap menit, disesuaikan dengan server yang terdeteksi
 * (Linux/Debian: crontab user web; Windows: Task Scheduler). Hanya MENYUSUN teks perintah & skrip .sh;
 * web tidak pernah menjalankan perintah apa pun di server.
 */
class PanduanCron
{
    public const PENANDA = 'schedule:run'; // baris crontab lama yang memuat ini diganti, bukan diduplikasi

    /** @return array{os:string, distro:?string, linux:bool, windows:bool, user:?string, php:string, folder:string, baris:string, perintah:array<int, array{judul:string, kode:string}>} */
    public static function untukServer(): array
    {
        $windows = PHP_OS_FAMILY === 'Windows';
        $linux = PHP_OS_FAMILY === 'Linux';
        $folder = base_path();
        $php = self::phpCli();
        $user = $windows ? null : self::userWeb();

        $baris = '* * * * * cd ' . self::kutip($folder) . ' && ' . self::kutip($php) . ' artisan schedule:run >> /dev/null 2>&1';
        $u = $user ?: 'www-data';

        $perintah = $windows ? [
            ['judul' => 'Buat tugas terjadwal setiap menit (PowerShell/CMD sebagai Administrator)',
                'kode' => 'schtasks /create /sc minute /mo 1 /tn "Laravel Scheduler ' . basename($folder) . '" /tr "\"' . $php . '\" \"' . $folder . '\\artisan\" schedule:run" /f'],
            ['judul' => 'Cek tugasnya', 'kode' => 'schtasks /query /tn "Laravel Scheduler ' . basename($folder) . '"'],
        ] : [
            ['judul' => 'Pastikan layanan cron terpasang & menyala', 'kode' => "sudo apt-get install -y cron\nsudo systemctl enable --now cron"],
            ['judul' => 'Pasang baris crontab untuk user web (' . $u . '), baris lama diganti', 'kode' => '(sudo crontab -u ' . $u . ' -l 2>/dev/null | grep -v ' . self::sh(self::PENANDA) . '; echo ' . self::sh($baris) . ') | sudo crontab -u ' . $u . ' -'],
            ['judul' => 'Cek hasilnya', 'kode' => 'sudo crontab -u ' . $u . ' -l'],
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
            'perintah' => $perintah,
        ];
    }

    /** Skrip bash pemasang (Debian/Ubuntu): idempoten, dijalankan admin sendiri dengan sudo. */
    public static function skrip(): string
    {
        $p = self::untukServer();
        $user = $p['user'] ?: 'www-data';

        return '#!/usr/bin/env bash' . "\n"
            . '# Pemasang scheduler Laravel (schedule:run tiap menit) untuk ' . config('app.name') . "\n"
            . '# Dibuat dari halaman Kesehatan Server pada ' . now()->format('Y-m-d H:i') . '. Jalankan: sudo bash pasang-scheduler.sh' . "\n"
            . 'set -euo pipefail' . "\n\n"
            . 'USER_WEB=' . self::sh($user) . "\n"
            . 'FOLDER=' . self::sh($p['folder']) . "\n"
            . 'PHP_CLI=' . self::sh($p['php']) . "\n"
            . 'BARIS=' . self::sh($p['baris']) . "\n\n"
            . <<<'SH'
if [ "$(id -u)" -ne 0 ]; then echo "Jalankan dengan sudo: sudo bash $0"; exit 1; fi
if [ ! -f "$FOLDER/artisan" ]; then echo "Folder web tidak ditemukan: $FOLDER"; exit 1; fi
if [ ! -x "$PHP_CLI" ]; then PHP_CLI="$(command -v php || true)"; fi
if [ -z "$PHP_CLI" ]; then echo "PHP CLI tidak ditemukan. Pasang dulu: apt-get install -y php-cli"; exit 1; fi
if ! id "$USER_WEB" >/dev/null 2>&1; then echo "User $USER_WEB tidak ada. Ubah USER_WEB di skrip ini."; exit 1; fi

if ! command -v crontab >/dev/null 2>&1; then
  echo "> Memasang cron..."
  apt-get update -qq && apt-get install -y cron
fi
systemctl enable --now cron >/dev/null 2>&1 || service cron start || true

echo "> Memasang baris crontab untuk user $USER_WEB (baris schedule:run lama diganti)..."
( crontab -u "$USER_WEB" -l 2>/dev/null | grep -v 'schedule:run' || true; echo "$BARIS" ) | crontab -u "$USER_WEB" -

echo "> Uji sekali sebagai $USER_WEB..."
cd "$FOLDER" && sudo -u "$USER_WEB" "$PHP_CLI" artisan schedule:run || echo "  (uji gagal: periksa izin folder storage & bootstrap/cache untuk $USER_WEB)"

echo
echo "Selesai. Crontab $USER_WEB sekarang:"
crontab -u "$USER_WEB" -l
echo "Dalam 1-2 menit, buka lagi halaman Kesehatan Server: Scheduler harus OK."
SH;
    }

    /** PHP CLI yang versinya sama dengan PHP web (di PHP-FPM, PHP_BINARY adalah php-fpm, bukan CLI). */
    private static function phpCli(): string
    {
        if (PHP_OS_FAMILY === 'Windows') {
            return PHP_SAPI === 'cli' ? PHP_BINARY : PHP_BINDIR . '\\php.exe';
        }
        foreach ([PHP_BINDIR . '/php' . PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION, PHP_BINDIR . '/php', '/usr/bin/php'] as $calon) {
            if (@is_executable($calon)) {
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
        if (function_exists('posix_getpwuid') && ($pemilik = @fileowner(storage_path()))) {
            $u = posix_getpwuid($pemilik)['name'] ?? null;
            if ($u && $u !== 'root') {
                return $u;
            }
        }

        return null;
    }

    private static function distro(): ?string
    {
        $isi = @file_get_contents('/etc/os-release');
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
