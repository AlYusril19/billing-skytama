<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Catatan audit (append-only). Hanya dapat dibuat lewat AuditLogger;
 * update & delete ditolak di model maupun di database (trigger).
 */
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    public const ACTOR_USER = 'user';

    public const ACTOR_API_KEY = 'api_key';

    public const ACTOR_SYSTEM = 'system';

    public const ACTOR_GUEST = 'guest';

    /** Pelanggan dari portal (Phase 12). */
    public const ACTOR_CUSTOMER = 'customer';

    /** Label modul untuk filter & tampilan. */
    public const MODULES = [
        'auth' => 'Login & Sesi',
        'access' => 'Hak Akses',
        'customers' => 'Customer',
        'services' => 'Layanan Pelanggan',
        'catalog' => 'Paket & Katalog',
        'billing' => 'Billing',
        'payments' => 'Pembayaran',
        'notifications' => 'Notifikasi',
        'network' => 'Jaringan',
        'configurations' => 'Konfigurasi',
        'deposits' => 'Deposit / Saldo',
        'compensations' => 'Kompensasi',
        'collection' => 'Target Penagihan',
        'portal' => 'Portal Pelanggan',
        'landing' => 'Landing Page',
        'collection' => 'Penagihan Kolektif',
        'integrations' => 'Koneksi API',
        'api_clients' => 'Klien API',
    ];

    /** Label event yang umum; event lain ditampilkan apa adanya. */
    public const EVENTS = [
        'auth.login' => 'Login berhasil',
        'auth.failed' => 'Login gagal',
        'auth.logout' => 'Logout',
        'auth.forced_logout' => 'Sesi diakhiri sistem',
        'auth.idle_logout' => 'Logout otomatis (tidak aktif)',
        'auth.password_changed' => 'Ganti password',
        'integration.updated' => 'Koneksi API diubah',
        'integration.reset' => 'Koneksi API dikembalikan ke .env',
        'api_client.created' => 'Klien API dibuat',
        'api_client.updated' => 'Klien API diubah',
        'api_client.key_rotated' => 'API key project diganti',
        'api_client.enabled' => 'Klien API diaktifkan',
        'api_client.disabled' => 'Klien API dinonaktifkan',
        'api_client.deleted' => 'Klien API dihapus',
        'created' => 'Dibuat',
        'customer.imported' => 'Import customer',
        'opening_balance.posted' => 'Saldo awal diimpor',
        'opening_balance.reverted' => 'Batch saldo awal dibatalkan',
        'updated' => 'Diubah',
        'deleted' => 'Dihapus',
        'restored' => 'Dipulihkan',
        'billing.generated' => 'Generate billing',
        'billing.suspension' => 'Proses suspend / toleransi',
        'payment.recorded' => 'Pembayaran dicatat',
        'payment.cancellation_requested' => 'Ajukan pembatalan pembayaran',
        'payment.cancelled' => 'Pembayaran dibatalkan (salah input)',
        'payment.cancellation_rejected' => 'Pembatalan pembayaran ditolak',
        'payment.link_created' => 'Invoice online dibuat',
        'payment.online_paid' => 'Pembayaran online diterima',
        'payment.online_failed' => 'Pembayaran online gagal / kedaluwarsa',
        'payment.callback_received' => 'Callback gateway diterima',
        'payment.callback_rejected' => 'Callback gateway ditolak',
        'payment.reconcile_flagged' => 'Rekonsiliasi: perlu dicek',
        'cashier.payment' => 'Pembayaran tunai di loket kasir',
        'cashier.receipt_reprinted' => 'Cetak ulang kwitansi kasir',
        'cashier.location_verified' => 'Lokasi kasir saat transaksi (di area kantor)',
        'cashier.location_rejected' => 'Pembayaran kasir ditolak: di luar area kantor',
        'payment.receipt_reprinted' => 'Cetak ulang kwitansi pembayaran',
        'collection.kwitansi_reprinted' => 'Cetak ulang kwitansi kolektif',
        'receipt.reprint_requested' => 'Minta persetujuan cetak ulang kwitansi',
        'receipt.reprint_approved' => 'Cetak ulang kwitansi disetujui',
        'receipt.reprint_rejected' => 'Cetak ulang kwitansi ditolak',
        'portal.login' => 'Login portal pelanggan',
        'portal.login_failed' => 'Login portal gagal',
        'portal.logout' => 'Logout portal pelanggan',
        'portal.invited' => 'Undangan portal dikirim',
        'portal.activation_requested' => 'Permintaan aktivasi portal',
        'portal.activation_rejected' => 'Aktivasi portal ditolak',
        'portal.activated' => 'Akun portal diaktifkan pelanggan',
        'portal.password_reset_requested' => 'Minta reset password portal',
        'portal.password_reset' => 'Reset password portal',
        'portal.password_changed' => 'Ganti password portal',
        'portal.disabled' => 'Akun portal dinonaktifkan',
        'portal.enabled' => 'Akun portal diaktifkan kembali',
        'portal.email_changed' => 'Email diubah dari portal',
        'portal.change_requested' => 'Permintaan ubah data',
        'portal.change_approved' => 'Permintaan ubah data disetujui',
        'portal.change_rejected' => 'Permintaan ubah data ditolak',
        'portal.change_cancelled' => 'Permintaan ubah data dibatalkan',
        'portal.payment_started' => 'Pelanggan memulai pembayaran online',
        'portal.topup_started' => 'Pelanggan memulai isi saldo online',
        'notification.reminder' => 'Kirim pengingat',
        'notification.resend' => 'Kirim ulang notifikasi',
        'notification.test' => 'Kirim pesan uji',
        'notification.dispatch' => 'Kirim antrian notifikasi',
        'configuration.updated' => 'Konfigurasi diubah',
        'cashier_office.created' => 'Kantor kasir ditambah',
        'cashier_office.updated' => 'Kantor kasir diubah',
        'cashier_office.deleted' => 'Kantor kasir dihapus',
        'role.created' => 'Role dibuat',
        'role.updated' => 'Role diubah',
        'role.deleted' => 'Role dihapus',
        'user.roles_updated' => 'Role user diubah',
        'network.mapped' => 'Pemetaan PPPoE diubah',
        'network.unmapped' => 'Pemetaan PPPoE dihapus',
        'network.action_requested' => 'Tindakan jaringan diajukan',
        'network.action_approved' => 'Tindakan jaringan disetujui',
        'network.action_cancelled' => 'Tindakan jaringan dibatalkan',
        'network.action_succeeded' => 'Tindakan jaringan berhasil',
        'network.action_failed' => 'Tindakan jaringan gagal',
        'network.restore_direct' => 'Restore tanpa tindakan router',
        'deposit.recorded' => 'Deposit dicatat',
        'deposit.allocated' => 'Saldo dialokasikan ke tagihan',
        'deposit.refunded' => 'Refund saldo',
        'billing.prorated' => 'Tagihan prorata dibuat',
        'billing.adjusted' => 'Nominal tagihan disesuaikan',
        'billing.taken_down' => 'Tagihan di-take down',
        'billing.corrected' => 'Layanan & tagihan dikoreksi',
        'service.package_changed' => 'Paket layanan diubah',
        'service.package_change_scheduled' => 'Ubah paket dijadwalkan',
        'service.package_change_cancelled' => 'Jadwal ubah paket dibatalkan',
        'refund.requested' => 'Refund pelanggan diajukan',
        'refund.paid' => 'Refund pelanggan dibayar',
        'refund.cancelled' => 'Refund pelanggan dibatalkan',
        'service.first_billing' => 'Kebijakan tagihan awal',
        'compensation.created' => 'Kompensasi diajukan',
        'compensation.approved' => 'Kompensasi disetujui',
        'compensation.applied' => 'Kompensasi memotong tagihan',
        'compensation.cancelled' => 'Kompensasi dibatalkan',
        'collection_target.updated' => 'Target penagihan diubah',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'old_values' => 'array',
            'new_values' => 'array',
            'meta' => 'array',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Catatan audit tidak dapat diubah.'));
        static::deleting(fn () => throw new LogicException('Catatan audit tidak dapat dihapus.'));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeLogins(Builder $query): Builder
    {
        return $query->where('module', 'auth');
    }

    public function eventLabel(): string
    {
        return self::EVENTS[$this->event] ?? $this->event;
    }

    public function moduleLabel(): string
    {
        return self::MODULES[$this->module] ?? $this->module;
    }

    public function actorLabel(): string
    {
        return match ($this->actor_type) {
            self::ACTOR_API_KEY => $this->user_name ?? 'API Key',
            self::ACTOR_SYSTEM => 'Sistem',
            self::ACTOR_GUEST => $this->meta['email'] ?? 'Tamu',
            self::ACTOR_CUSTOMER => $this->user_name ?? 'Pelanggan',
            default => $this->user_name ?? 'User #'.$this->user_id,
        };
    }

    /** Daftar perubahan [field, lama, baru] untuk tampilan detail. */
    public function changes(): array
    {
        $old = $this->old_values ?? [];
        $new = $this->new_values ?? [];
        $rows = [];

        foreach (array_unique(array_merge(array_keys($old), array_keys($new))) as $field) {
            $rows[] = [
                'field' => $field,
                'old' => $old[$field] ?? null,
                'new' => $new[$field] ?? null,
            ];
        }

        return $rows;
    }
}
