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
    /**
     * Role Gudang (kolom users.role) untuk akun mitra reseller. Akun ini tidak diberi role
     * Billing; ditautkan ke mitra di menu Mitra Reseller dan hanya membuka halaman mitranya.
     */
    public const GUDANG_MITRA = 'mitra';

    public const SUPERADMIN = 'superadmin';

    public const ADMIN = 'admin';

    public const OPERATOR = 'operator';

    /** Petugas penagihan kolektif (bisa user Gudang mana pun yang ditunjuk). */
    public const COLLECTOR = 'kolektif';

    /** Kasir loket kantor: hanya menerima pembayaran tunai & melihat laporan kas sendiri hari itu. */
    public const CASHIER = 'kasir';

    /** Kasir magang: hanya lewat APK di area kantor; web ditolak (lihat User::isMobileOnly). */
    public const CASHIER_INTERN = 'kasir-magang';

    /** Role bawaan yang tidak boleh dihapus / diganti nama. */
    public const SYSTEM_ROLES = [self::SUPERADMIN, self::ADMIN, self::OPERATOR, self::COLLECTOR, self::CASHIER, self::CASHIER_INTERN];

    /** @var array<string, array{label: string, permissions: array<string, string>}> */
    public const GROUPS = [
        'customers' => ['label' => 'Customer', 'permissions' => [
            'customers.view' => 'Lihat customer & riwayat tagihannya',
            'customers.create' => 'Tambah customer',
            'customers.update' => 'Ubah customer',
            'customers.archive' => 'Arsipkan & pulihkan customer',
        ]],
        'customer_ratings' => ['label' => 'Rating Pelanggan', 'permissions' => [
            'customer-ratings.view' => 'Lihat rating pelanggan semu (prioritas gangguan & kandidat undian)',
        ]],
        'services' => ['label' => 'Layanan Pelanggan', 'permissions' => [
            'services.view' => 'Lihat layanan pelanggan',
            'services.create' => 'Tambah layanan',
            'services.update' => 'Ubah layanan',
            'services.delete' => 'Hapus layanan',
            'services.first-billing' => 'Pilih kebijakan tagihan awal (prorata / bulan berikutnya)',
            'services.change-package' => 'Ubah paket layanan (upgrade / downgrade)',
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
            'billings.takedown' => 'Take down & koreksi tagihan pelanggan biasa yang salah input (tanpa persetujuan), dan setujui pengajuan operator',
            'billings.takedown-request' => 'Ajukan take down & koreksi tagihan pelanggan biasa (menunggu persetujuan admin)',
            'billings.manual-request' => 'Ajukan tagihan manual masa migrasi (menunggu persetujuan superadmin / owner)',
            'billings.manual-approve' => 'Setujui / simpan langsung tagihan manual masa migrasi dan atur batas waktunya (untuk superadmin / owner)',
            'billing.prorate' => 'Atur konfigurasi prorata',
            'billing.opening-balance' => 'Impor & batalkan saldo awal (migrasi piutang dari pembukuan lama)',
        ]],
        'payments' => ['label' => 'Pembayaran & Pengesahan', 'permissions' => [
            'payments.view' => 'Lihat daftar & laporan seluruh pembayaran',
            'payments.create' => 'Catat pembayaran langsung (tanpa persetujuan)',
            'payments.online' => 'Buat link & pantau pembayaran online (Duitku)',
            'collection.approve-payment' => 'Sahkan / tolak setoran petugas kolektif menjadi pembayaran',
            'payments.verify' => 'Verifikasi pembayaran (tandai cocok dengan mutasi / bukti bank)',
            'payments.manage' => 'Ubah info pembayaran (bank asal, referensi, catatan) & batalkan transaksi salah catat (transaksi mitra menunggu persetujuan)',
            'payments.cancel-approve' => 'Setujui / tolak pembatalan transaksi mitra yang salah catat, termasuk revenue share (untuk superadmin / owner)',
            'payments.reconcile' => 'Rekonsiliasi bank (rekap per bank & verifikasi massal)',
            'bank-accounts.manage' => 'Kelola rekening perusahaan (rekening tujuan transfer)',
        ]],
        'cashier' => ['label' => 'Kasir (loket tunai kantor)', 'permissions' => [
            'cashier.operate' => 'Layani pembayaran tunai di loket, cetak kwitansi 58mm & lihat laporan kas sendiri hari ini',
            'cashier.report' => 'Lihat laporan kas semua kasir (semua tanggal)',
        ]],
        'receipts' => ['label' => 'Kwitansi', 'permissions' => [
            'receipts.reprint' => 'Cetak ulang kwitansi tanpa batas & setujui permintaan cetak ulang (kasir, kolektif, petugas)',
        ]],
        'deposits' => ['label' => 'Deposit / Saldo Pelanggan', 'permissions' => [
            'deposits.view' => 'Lihat saldo, riwayat deposit & alokasi',
            'deposits.create' => 'Catat deposit pelanggan',
            'deposits.allocate' => 'Alokasikan saldo ke tagihan',
            'deposits.refund' => 'Refund saldo pelanggan',
        ]],
        'compensations' => ['label' => 'Kompensasi', 'permissions' => [
            'compensations.view' => 'Lihat kompensasi & laporannya',
            'compensations.create' => 'Ajukan kompensasi',
            'compensations.approve' => 'Setujui & batalkan kompensasi',
            'compensations.cancel-paid' => 'Batalkan kompensasi yang sudah memotong tagihan lunas (untuk superadmin)',
        ]],
        'collection' => ['label' => 'Target Penagihan', 'permissions' => [
            'collection-target.view' => 'Lihat target & realisasi penagihan',
            'collection-target.manage' => 'Atur Target 1 & Target 2',
        ]],
        // Sengaja tidak berakhiran .view: izin .view otomatis diberikan ke klien API baru & key lama.
        'finance' => ['label' => 'Web Finance (API)', 'permissions' => [
            'finance.read' => 'Tarik semua uang masuk & keluar lewat API finance (hanya baca, untuk klien API Web Finance)',
        ]],
        'reports' => ['label' => 'Laporan', 'permissions' => [
            'reports.view' => 'Lihat laporan, piutang & umur piutang',
        ]],
        'notifications' => ['label' => 'Notifikasi', 'permissions' => [
            'notifications.view' => 'Lihat riwayat notifikasi',
            'notifications.remind' => 'Kirim pengingat tagihan',
            'notifications.manage' => 'Kirim ulang, kirim antrian & pesan uji',
        ]],
        'network' => ['label' => 'Jaringan (MikroTik)', 'permissions' => [
            'network.view' => 'Lihat dashboard jaringan, router, status PPPoE & riwayat tindakan',
            'network.monitoring.view' => 'Lihat monitoring client & router (halaman dan API, mis. web monitoring Telegram)',
            'network.routers.manage' => 'Kelola router MikroTik (tambah, ubah, tes koneksi)',
            'network.mapping' => 'Petakan layanan ke PPPoE secret & jalankan sinkronisasi',
            'network.actions.request' => 'Ajukan suspend / restore jaringan',
            'network.actions.approve' => 'Setujui & jalankan suspend / restore jaringan',
        ]],
        'mitras' => ['label' => 'Mitra Reseller', 'permissions' => [
            'mitras.view' => 'Lihat daftar mitra reseller, rincian tarif, dan invoice mitra',
            'mitras.manage' => 'Daftarkan / ubah mitra (bandwidth, tarif admin & BHP USO, cashback), buat / ubah invoice bulanan mitra, dan ajukan take down invoice',
            'mitras.invoices.takedown' => 'Setujui / tolak take down invoice mitra yang belum dibayar (untuk superadmin / owner)',
        ]],
        'revenue_shares' => ['label' => 'Revenue Share Mitra', 'permissions' => [
            'revenue-shares.view' => 'Lihat cashback / revenue share pelanggan mitra (reseller)',
            'revenue-shares.manage' => 'Ubah nominal & tanggal cair, cairkan, dan batalkan revenue share mitra',
        ]],
        'configurations' => ['label' => 'Konfigurasi', 'permissions' => [
            'configurations.manage' => 'Lihat & ubah konfigurasi',
        ]],
        'access' => ['label' => 'Hak Akses', 'permissions' => [
            'access.roles' => 'Kelola role & permission',
            'access.users' => 'Atur role user',
        ]],
        'portal' => ['label' => 'Portal Pelanggan', 'permissions' => [
            'portal.view' => 'Lihat akun portal & permintaan pelanggan',
            'portal.manage' => 'Undang, setujui, nonaktifkan akun portal & proses permintaan ubah data',
        ]],
        'audit' => ['label' => 'Audit', 'permissions' => [
            'audit.view' => 'Lihat riwayat aktivitas & login',
        ]],
        // Penagihan kolektif: penugasan pelanggan ke petugas, kunjungan, setoran.
        'collection_field' => ['label' => 'Petugas Kolektif (tugas sendiri)', 'permissions' => [
            'collection.tasks' => 'Buka Tugas Saya: daftar tugas, riwayat & pencapaian sendiri',
            'collection.visit' => 'Catat hasil kunjungan & janji bayar',
            'collection.receive-payment' => 'Catat setoran dari pelanggan (menunggu pengesahan)',
        ]],
        'collection_admin' => ['label' => 'Administrasi Penagihan Kolektif', 'permissions' => [
            'collection.view' => 'Lihat semua penugasan & monitoring penagihan kolektif',
            'collection.assign' => 'Buat daftar penagihan periode, tugaskan pelanggan & atur PIC desa',
            'collection.reassign' => 'Pindahkan pelanggan antarpetugas',
            'collection.collectors' => 'Tunjuk petugas kolektif & kelola tim',
            'collection.report' => 'Lihat laporan & target penagihan kolektif',
            'collection.target-manage' => 'Atur target petugas & tim kolektif',
            'collection.location' => 'Lihat Peta Petugas: lokasi saat bertugas & geotag kunjungan (data pribadi, diaudit)',
        ]],
        // Phase 13: Konfigurasi Landing Page (modul landing/).
        'landing' => ['label' => 'Landing Page', 'permissions' => [
            'landing.view' => 'Lihat konfigurasi landing page',
            'landing.settings' => 'Ubah pengaturan landing page (WA admin/sales, profil, SEO, area jangkauan)',
            'landing.banners' => 'Kelola slider / banner',
            'landing.services' => 'Kelola layanan tambahan',
            'landing.posts' => 'Kelola berita & acara',
            'landing.gallery' => 'Kelola galeri dokumentasi',
            'landing.promos' => 'Kelola promo paket internet',
            'landing.packages' => 'Kelola tampilan & status publikasi paket di landing page',
        ]],
    ];

    /** Permission bawaan untuk role sistem saat pertama kali dibuat. */
    public const DEFAULTS = [
        self::ADMIN => [
            'customers.view', 'customers.create', 'customers.update', 'customers.archive',
            'customer-ratings.view',
            'services.view', 'services.create', 'services.update', 'services.delete',
            'catalog.view', 'catalog.manage',
            'billings.view', 'billing-periods.view', 'billing-periods.manage', 'billings.suspension', 'billings.takedown', 'billings.manual-request',
            'payments.create', 'payments.online', 'reports.view',
            'notifications.view', 'notifications.remind', 'notifications.manage',
            'configurations.manage', 'audit.view',
            'network.view', 'network.monitoring.view', 'network.routers.manage', 'network.mapping',
            'network.actions.request', 'network.actions.approve',
            'services.first-billing', 'billing.prorate', 'billing.opening-balance', 'services.change-package',
            'deposits.view', 'deposits.create', 'deposits.allocate', 'deposits.refund',
            'compensations.view', 'compensations.create', 'compensations.approve',
            'collection-target.view', 'collection-target.manage',
            'portal.view', 'portal.manage',
            'landing.view', 'landing.settings', 'landing.banners', 'landing.services',
            'landing.posts', 'landing.gallery', 'landing.promos', 'landing.packages',
            'collection.view', 'collection.assign', 'collection.reassign', 'collection.collectors',
            'collection.approve-payment', 'collection.target-manage', 'collection.report', 'collection.location',
            'payments.view', 'payments.verify', 'payments.manage', 'payments.reconcile', 'bank-accounts.manage',
            'cashier.operate', 'cashier.report', 'receipts.reprint',
            'mitras.view', 'mitras.manage',
            'revenue-shares.view', 'revenue-shares.manage',
        ],
        // Loket kantor: tanpa akses customer, billing, atau laporan lain.
        self::CASHIER => [
            'cashier.operate',
        ],
        self::CASHIER_INTERN => [
            'cashier.operate',
        ],
        // Hanya tugas sendiri: tidak mendapat akses customer, billing, atau modul lain.
        self::COLLECTOR => [
            'collection.tasks', 'collection.visit', 'collection.receive-payment',
        ],
        self::OPERATOR => [
            'customers.view', 'customers.create', 'customers.update', 'customer-ratings.view',
            'services.view', 'services.create', 'services.update',
            'billings.view', 'billing-periods.view', 'billings.takedown-request',
            'payments.create', 'payments.online', 'reports.view', 'notifications.remind',
            'network.view', 'network.monitoring.view', 'network.actions.request',
            'services.first-billing', 'services.change-package', 'deposits.view', 'deposits.create',
            'compensations.view', 'compensations.create',
            'portal.view', 'portal.manage',
            // Setoran petugas kolektif disahkan admin ATAU operator.
            'collection.approve-payment', 'payments.view',
            'cashier.operate',
        ],
    ];

    /**
     * Ketergantungan: permission kiri hanya bermakna bila permission kanan juga dimiliki.
     * Dipakai otomatis di form role (dicentangkan) dan divalidasi di server.
     *
     * @var array<string, list<string>>
     */
    public const REQUIRES = [
        'collection.visit' => ['collection.tasks'],
        'collection.receive-payment' => ['collection.tasks'],
        'collection.assign' => ['collection.view'],
        'collection.reassign' => ['collection.view'],
        'collection.collectors' => ['collection.view'],
        'collection.target-manage' => ['collection.report'],
        'billings.takedown' => ['billings.view'],
        'billings.takedown-request' => ['billings.view'],
        'billings.manual-request' => ['billings.view'],
        'billings.manual-approve' => ['billings.view'],
        'compensations.cancel-paid' => ['compensations.view', 'compensations.approve'],
        'payments.verify' => ['payments.view'],
        'payments.manage' => ['payments.view'],
        'payments.cancel-approve' => ['payments.view'],
        'payments.reconcile' => ['payments.view', 'payments.verify'],
        'bank-accounts.manage' => ['payments.view'],
        'collection.approve-payment' => ['payments.view'],
    ];

    /**
     * Petugas kolektif (lapangan) TIDAK boleh sekaligus memegang hak pembayaran langsung
     * atau pengesahan: setoran petugas wajib disahkan orang lain. Berlaku per role dan
     * untuk gabungan role milik satu user.
     */
    public const FIELD_COLLECTOR = ['collection.tasks', 'collection.visit', 'collection.receive-payment'];

    public const PAYMENT_AUTHORITY = ['payments.create', 'collection.approve-payment', 'payments.verify', 'payments.manage', 'payments.cancel-approve', 'payments.reconcile', 'cashier.operate'];

    /**
     * Paket permission siap pakai di form role. Bisa digabung, lalu disesuaikan manual
     * (mode lanjutan) dengan tetap mengikuti REQUIRES & larangan kombinasi.
     *
     * @var array<string, array{label: string, description: string, permissions: list<string>}>
     */
    public const PACKAGES = [
        'field_collector' => [
            'label' => 'Petugas Kolektif',
            'description' => 'Hanya tugas penagihan sendiri: kunjungan & setoran (menunggu pengesahan).',
            'permissions' => ['collection.tasks', 'collection.visit', 'collection.receive-payment'],
        ],
        'collection_admin' => [
            'label' => 'Admin Penagihan',
            'description' => 'Kelola petugas, PIC desa, penugasan & target; pantau laporan kolektif. Tanpa hak pembayaran.',
            'permissions' => ['collection.view', 'collection.assign', 'collection.reassign', 'collection.collectors', 'collection.report', 'collection.target-manage'],
        ],
        'cashier' => [
            'label' => 'Kasir Loket (tunai)',
            'description' => 'Layani pembayaran tunai di loket, cetak kwitansi 58mm, laporan kas sendiri hari ini.',
            'permissions' => ['cashier.operate'],
        ],
        'office_payment' => [
            'label' => 'Pencatat Pembayaran (semua metode)',
            'description' => 'Catat pembayaran pelanggan langsung dari halaman tagihan (tunai / transfer).',
            'permissions' => ['customers.view', 'billings.view', 'payments.create', 'payments.view'],
        ],
        'finance' => [
            'label' => 'Finance (Verifikasi & Rekonsiliasi)',
            'description' => 'Cek pembayaran dengan mutasi bank, ubah info bank/referensi, rekonsiliasi, sahkan setoran kolektif.',
            'permissions' => ['payments.view', 'payments.verify', 'payments.manage', 'payments.reconcile', 'collection.approve-payment', 'reports.view'],
        ],
        'receipt_approver' => [
            'label' => 'Pengesah Setoran Kolektif',
            'description' => 'Hanya mengesahkan / menolak setoran petugas kolektif.',
            'permissions' => ['payments.view', 'collection.approve-payment'],
        ],
    ];

    /**
     * Lengkapi daftar dengan ketergantungannya (rekursif).
     *
     * @param  list<string>  $permissions
     * @return list<string>
     */
    public static function withRequirements(array $permissions): array
    {
        $result = array_values(array_unique($permissions));
        for ($i = 0; $i < count($result); $i++) {
            foreach (self::REQUIRES[$result[$i]] ?? [] as $needed) {
                if (! in_array($needed, $result, true)) {
                    $result[] = $needed;
                }
            }
        }

        return array_values(array_intersect(self::all(), $result));
    }

    /**
     * Pelanggaran aturan relasi (kosong = valid).
     *
     * @param  list<string>  $permissions
     * @return list<string>
     */
    public static function violations(array $permissions): array
    {
        $errors = [];
        foreach ($permissions as $permission) {
            $missing = array_diff(self::REQUIRES[$permission] ?? [], $permissions);
            if ($missing !== []) {
                $errors[] = '"'.self::label($permission).'" membutuhkan: '.implode(', ', array_map(fn ($p) => '"'.self::label($p).'"', $missing)).'.';
            }
        }

        $field = array_intersect(self::FIELD_COLLECTOR, $permissions);
        $authority = array_intersect(self::PAYMENT_AUTHORITY, $permissions);
        if ($field !== [] && $authority !== []) {
            $errors[] = 'Permission petugas kolektif tidak boleh digabung dengan hak pembayaran langsung / pengesahan ('
                .implode(', ', array_map(fn ($p) => '"'.self::label($p).'"', $authority)).'). Setoran petugas harus disahkan orang lain.';
        }

        return $errors;
    }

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
