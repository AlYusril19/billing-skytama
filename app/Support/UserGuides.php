<?php

namespace App\Support;

use App\Models\Collector;
use App\Models\User;

/**
 * Daftar panduan pengguna (docs/user-guide/*.md) dan siapa yang melihatnya.
 * Halaman /panduan hanya menampilkan panduan yang sesuai hak akses user;
 * superadmin melihat semuanya.
 */
class UserGuides
{
    /**
     * key => [judul, untuk siapa, ikon, file, permission (salah satu; null = semua), khusus petugas kolektif aktif].
     *
     * @var array<string, array{title: string, audience: string, icon: string, file: string, can: ?list<string>, collector?: bool}>
     */
    public const GUIDES = [
        'mulai' => ['title' => 'Mulai di sini', 'audience' => 'Semua pengguna', 'icon' => 'bx-rocket',
            'file' => '01-mulai.md', 'can' => null],
        'kasir' => ['title' => 'Kasir & layanan pelanggan', 'audience' => 'Operator / kasir: pelanggan, layanan, terima pembayaran', 'icon' => 'bx-money',
            'file' => '02-kasir.md', 'can' => ['payments.create', 'customers.create']],
        'loket' => ['title' => 'Kasir loket (tunai)', 'audience' => 'Kasir: terima pembayaran tunai, cetak kwitansi 58mm, laporan kas harian', 'icon' => 'bx-store-alt',
            'file' => '11-loket-kasir.md', 'can' => ['cashier.operate', 'cashier.report']],
        'admin' => ['title' => 'Admin penagihan', 'audience' => 'Admin: generate tagihan, suspend, kompensasi, deposit, laporan', 'icon' => 'bx-receipt',
            'file' => '03-admin.md', 'can' => ['billing-periods.manage', 'billings.suspension', 'compensations.approve']],
        'keuangan' => ['title' => 'Keuangan: verifikasi & rekonsiliasi', 'audience' => 'Finance: cocokkan pembayaran dengan mutasi bank', 'icon' => 'bx-check-shield',
            'file' => '04-keuangan.md', 'can' => ['payments.verify', 'payments.reconcile', 'payments.view']],
        'petugas' => ['title' => 'Petugas kolektif (lapangan)', 'audience' => 'Petugas penagihan: tugas harian, kwitansi, app offline', 'icon' => 'bx-walk',
            'file' => '05-petugas-kolektif.md', 'can' => ['collection.tasks'], 'collector' => true],
        'koordinator' => ['title' => 'Koordinator penagihan kolektif', 'audience' => 'Mengatur petugas, PIC desa, penugasan, pengesahan setoran', 'icon' => 'bx-group',
            'file' => '06-koordinator-kolektif.md', 'can' => ['collection.assign', 'collection.collectors', 'collection.approve-payment', 'collection.report']],
        'jaringan' => ['title' => 'Jaringan & teknisi', 'audience' => 'Pantau router MikroTik, PPPoE, suspend & restore', 'icon' => 'bx-network-chart',
            'file' => '07-jaringan.md', 'can' => ['network.view']],
        'website' => ['title' => 'Mengelola website (landing page)', 'audience' => 'Pengelola konten website publik', 'icon' => 'bx-globe',
            'file' => '08-website.md', 'can' => ['landing.view']],
        'superadmin' => ['title' => 'Superadmin: akses & pengaturan', 'audience' => 'Mengatur role, akses user, konfigurasi, audit, migrasi saldo awal', 'icon' => 'bx-shield-quarter',
            'file' => '09-superadmin.md', 'can' => ['access.roles', 'access.users']],
        'notifikasi' => ['title' => 'Notifikasi, diskusi & pesan', 'audience' => 'Semua pengguna: lonceng, Pusat Notifikasi, approval, komentar @mention, chat privat', 'icon' => 'bx-bell',
            'file' => '12-notifikasi.md', 'can' => null],
        'masalah' => ['title' => 'Kalau ada kendala', 'audience' => 'Semua pengguna: pertanyaan yang sering muncul', 'icon' => 'bx-help-circle',
            'file' => '10-kendala.md', 'can' => null],
    ];

    public static function path(string $file): string
    {
        return base_path('docs/user-guide/'.$file);
    }

    public static function allows(?User $user, array $guide): bool
    {
        if (! $user) {
            return false;
        }
        if ($user->isSuperAdmin() || $guide['can'] === null) {
            return true;
        }
        if (! empty($guide['collector']) && ! Collector::where('user_id', $user->id)->where('is_active', true)->exists()) {
            return false;
        }

        return $user->canAny($guide['can']);
    }

    /** @return array<string, array> panduan yang boleh dibaca user, urut sesuai daftar */
    public static function for(?User $user): array
    {
        return array_filter(self::GUIDES, fn (array $guide) => self::allows($user, $guide));
    }
}
