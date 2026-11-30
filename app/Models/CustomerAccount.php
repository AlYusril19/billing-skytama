<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * Akun login portal pelanggan (guard `customer`). Bukan User admin: tidak punya
 * role/permission dan hanya bisa membaca data customer miliknya sendiri.
 */
class CustomerAccount extends Authenticatable
{
    public const STATUS_REQUESTED = 'requested';

    public const STATUS_INVITED = 'invited';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_DISABLED = 'disabled';

    public const STATUSES = [
        self::STATUS_REQUESTED => 'Menunggu persetujuan',
        self::STATUS_INVITED => 'Diundang (belum aktivasi)',
        self::STATUS_ACTIVE => 'Aktif',
        self::STATUS_DISABLED => 'Nonaktif',
    ];

    protected $guarded = ['id'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'requested_at' => 'datetime',
            'approved_at' => 'datetime',
            'invited_at' => 'datetime',
            'activated_at' => 'datetime',
            'password_changed_at' => 'datetime',
            'last_login_at' => 'datetime',
            'disabled_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function tokens(): HasMany
    {
        return $this->hasMany(CustomerAccountToken::class);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    /** Boleh login: akun aktif, sudah punya password, customer tidak diarsipkan. */
    public function canLogin(): bool
    {
        return $this->isActive()
            && filled($this->password)
            && $this->customer !== null
            && ! $this->customer->trashed();
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    /** Nama untuk audit trail & tampilan. */
    public function displayName(): string
    {
        return trim(($this->customer?->customer_code ?? '').' · '.($this->customer?->name ?? ''), ' ·');
    }
}
