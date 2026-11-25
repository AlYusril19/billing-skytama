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
        'configurations' => 'Konfigurasi',
    ];

    /** Label event yang umum; event lain ditampilkan apa adanya. */
    public const EVENTS = [
        'auth.login' => 'Login berhasil',
        'auth.failed' => 'Login gagal',
        'auth.logout' => 'Logout',
        'auth.forced_logout' => 'Sesi diakhiri sistem',
        'auth.password_changed' => 'Ganti password',
        'created' => 'Dibuat',
        'updated' => 'Diubah',
        'deleted' => 'Dihapus',
        'restored' => 'Dipulihkan',
        'billing.generated' => 'Generate billing',
        'billing.suspension' => 'Proses suspend / toleransi',
        'payment.recorded' => 'Pembayaran dicatat',
        'payment.link_created' => 'Invoice online dibuat',
        'payment.online_paid' => 'Pembayaran online diterima',
        'notification.reminder' => 'Kirim pengingat',
        'notification.resend' => 'Kirim ulang notifikasi',
        'notification.test' => 'Kirim pesan uji',
        'notification.dispatch' => 'Kirim antrian notifikasi',
        'configuration.updated' => 'Konfigurasi diubah',
        'role.created' => 'Role dibuat',
        'role.updated' => 'Role diubah',
        'role.deleted' => 'Role dihapus',
        'user.roles_updated' => 'Role user diubah',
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
            self::ACTOR_API_KEY => 'API Key',
            self::ACTOR_SYSTEM => 'Sistem',
            self::ACTOR_GUEST => $this->meta['email'] ?? 'Tamu',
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
