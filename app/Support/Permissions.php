<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Daftar permission Billing (sumber tunggal, Phase 10).
 *
 * Permission didefinisikan di kode karena setiap permission harus benar-benar
 * dicek di route/controller. Role (termasuk role kustom) diatur lewat UI dan
 * hanya dapat memilih permission dari daftar ini.
 */
final class Permissions
{
    public const SUPERADMIN = 'superadmin';

    public const ADMIN = 'admin';

    public const OPERATOR = 'operator';

    /** Role bawaan yang tidak boleh dihapus / diganti nama. */
    public const SYSTEM_ROLES = [self::SUPERADMIN, self::ADMIN, self::OPERATOR];

    /** @var array<string, array{label: string, permissions: array<string, string>}> */
    public const GROUPS = [
        'customers' => ['label' => 'Customer', 'permissions' => [
            'customers.view' => 'Lihat customer & riwayat tagihannya',
            'customers.create' => 'Tambah customer',
            'customers.update' => 'Ubah customer',
            'customers.archive' => 'Arsipkan & pulihkan customer',
        ]],
        'services' => ['label' => 'Layanan Pelanggan', 'permissions' => [
            'services.view' => 'Lihat layanan pelanggan',
            'services.create' => 'Tambah layanan',
            'services.update' => 'Ubah layanan',
            'services.delete' => 'Hapus layanan',
        ]],
        'catalog' => ['label' => 'Paket & Katalog', 'permissions' => [
            'catalog.view' => 'Lihat paket & katalog layanan',
            'catalog.manage' => 'Kelola paket & katalog layanan',
        ]],
        'billing' => ['label' => 'Billing', 'permissions' => [
            'billings.view' => 'Lihat tagihan & invoice',
            'billing-periods.view' => 'Lihat periode billing',
            'billing-periods.manage' => 'Buat periode & generate tagihan',
            'billings.suspension' => 'Proses suspend / toleransi',
        ]],
        'payments' => ['label' => 'Pembayaran', 'permissions' => [
            'payments.create' => 'Catat pembayaran',
            'payments.online' => 'Buat link & pantau pembayaran online (Duitku)',
        ]],
        'reports' => ['label' => 'Laporan', 'permissions' => [
            'reports.view' => 'Lihat laporan, piutang & umur piutang',
        ]],
        'notifications' => ['label' => 'Notifikasi', 'permissions' => [
            'notifications.view' => 'Lihat riwayat notifikasi',
            'notifications.remind' => 'Kirim pengingat tagihan',
            'notifications.manage' => 'Kirim ulang, kirim antrian & pesan uji',
        ]],
        'configurations' => ['label' => 'Konfigurasi', 'permissions' => [
            'configurations.manage' => 'Lihat & ubah konfigurasi',
        ]],
        'access' => ['label' => 'Hak Akses', 'permissions' => [
            'access.roles' => 'Kelola role & permission',
            'access.users' => 'Atur role user',
        ]],
        'audit' => ['label' => 'Audit', 'permissions' => [
            'audit.view' => 'Lihat riwayat aktivitas & login',
        ]],
    ];

    /** Permission bawaan untuk role sistem saat pertama kali dibuat. */
    public const DEFAULTS = [
        self::ADMIN => [
            'customers.view', 'customers.create', 'customers.update', 'customers.archive',
            'services.view', 'services.create', 'services.update', 'services.delete',
            'catalog.view', 'catalog.manage',
            'billings.view', 'billing-periods.view', 'billing-periods.manage', 'billings.suspension',
            'payments.create', 'payments.online', 'reports.view',
            'notifications.view', 'notifications.remind', 'notifications.manage',
            'configurations.manage', 'audit.view',
        ],
        self::OPERATOR => [
            'customers.view', 'customers.create', 'customers.update',
            'services.view', 'services.create', 'services.update',
            'billings.view', 'billing-periods.view',
            'payments.create', 'payments.online', 'reports.view', 'notifications.remind',
        ],
    ];

    /** @return list<string> */
    public static function all(): array
    {
        return array_merge(...array_map(
            fn (array $group) => array_keys($group['permissions']),
            array_values(self::GROUPS)
        ));
    }

    public static function label(string $permission): string
    {
        foreach (self::GROUPS as $group) {
            if (isset($group['permissions'][$permission])) {
                return $group['permissions'][$permission];
            }
        }

        return $permission;
    }

    /** @return list<string> */
    public static function defaultsFor(string $role): array
    {
        return $role === self::SUPERADMIN ? self::all() : (self::DEFAULTS[$role] ?? []);
    }

    /**
     * Permission untuk header X-API-Key. Default: hanya baca (*.view).
     *
     * @return list<string>
     */
    public static function apiKeyPermissions(): array
    {
        $configured = trim((string) config('services.billing_api.permissions'));

        if ($configured === '') {
            return array_values(array_filter(self::all(), fn ($p) => Str::endsWith($p, '.view') && $p !== 'audit.view'));
        }

        return array_values(array_intersect(
            self::all(),
            array_map('trim', explode(',', $configured))
        ));
    }
}
