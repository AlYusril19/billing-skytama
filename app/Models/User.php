<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    /** Status akun dari Gudang. Hanya "aktif" yang boleh login dan menerima notifikasi. */
    public const STATUS_ACTIVE = 'aktif';

    protected $fillable = [
        'master_user_id',

        'name',
        'email',
        'password',

        'nohp',
        'id_telegram',

        'role',
        'status',

        'photo',

        'alamat',
        'tanggal_lahir',

        'last_sync_at',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    /**
     * Superadmin billing: role billing "superadmin", atau role Gudang
     * (kolom `role`, disinkronkan dari Gudang) "superadmin".
     */
    public function isActive(): bool
    {
        return strtolower(trim((string) $this->status)) === self::STATUS_ACTIVE;
    }

    /** User berstatus "aktif" (pembanding tidak peka huruf besar-kecil). */
    public function scopeActive(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->whereRaw('LOWER(TRIM(status)) = ?', [self::STATUS_ACTIVE]);
    }

    /**
     * Akun magang: hanya boleh memakai APK (web ditolak, wajib di area kantor). Tetap berlaku
     * walau punya role lain, agar pembatasan tidak hilang karena role tambahan.
     */
    public function isMobileOnly(): bool
    {
        return ! $this->isSuperAdmin() && $this->hasRole(\App\Support\Permissions::CASHIER_INTERN);
    }

    public function isSuperAdmin(): bool
    {
        return strtolower((string) $this->role) === \App\Support\Permissions::SUPERADMIN
            || $this->hasRole(\App\Support\Permissions::SUPERADMIN);
    }

    /**
     * Notifikasi in-app Notification Center (tabel user_notifications).
     * Bukan `notifications()` bawaan trait Notifiable (tabel Laravel yang tidak dipakai).
     */
    public function inboxNotifications(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(UserNotification::class);
    }

    /** Sudah diberi akses Billing (minimal satu role, atau superadmin Gudang). Akun mitra tidak pernah. */
    public function hasBillingAccess(): bool
    {
        if ($this->isMitraAccount()) {
            return false;
        }

        return $this->isSuperAdmin() || $this->roles->isNotEmpty();
    }

    /**
     * Akun Gudang ber-role "mitra": mitra reseller, bukan staf. Tidak diberi role Billing;
     * ditautkan ke mitra (customers.mitra_user_id) dan hanya membuka halaman mitranya sendiri.
     */
    public function isMitraAccount(): bool
    {
        return strtolower(trim((string) $this->role)) === \App\Support\Permissions::GUDANG_MITRA;
    }

    /** Data mitra yang ditautkan ke akun ini (null = belum ditautkan admin). */
    public function mitraProfile(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Customer::class, 'mitra_user_id')->where('is_mitra', true);
    }

    /** Query: akun Gudang ber-role mitra. */
    public function scopeMitraAccounts($query)
    {
        return $query->whereRaw("LOWER(TRIM(COALESCE(role, ''))) = ?", [\App\Support\Permissions::GUDANG_MITRA]);
    }

    /**
     * URL foto profil. Gudang mengirim `photo` sebagai path di disk public Gudang
     * (mis. "photos/abc.jpg") → {Gudang}/storage/photos/abc.jpg. URL absolut dipakai apa adanya.
     */
    public function photoUrl(): ?string
    {
        $photo = trim((string) $this->photo);

        if ($photo === '') {
            return null;
        }

        if (preg_match('#^(https?:)?//#i', $photo)) {
            return $photo;
        }

        $base = rtrim((string) (config('services.gudang.public_url') ?: config('services.gudang.url')), '/');

        if ($base === '') {
            return null;
        }

        if (! preg_match('#^https?://#i', $base)) {
            $base = 'http://'.$base;
        }

        $path = ltrim($photo, '/');

        return $base.'/'.(str_starts_with($path, 'storage/') ? $path : 'storage/'.$path);
    }

    /** Inisial nama untuk avatar tanpa foto (mis. "MA"). */
    public function initials(): string
    {
        $words = preg_split('/\s+/', trim(preg_replace('/[^\pL\s]/u', ' ', (string) $this->name))) ?: [];
        $words = array_values(array_filter($words));

        if ($words === []) {
            return '?';
        }

        $letters = mb_substr($words[0], 0, 1).(count($words) > 1 ? mb_substr($words[count($words) - 1], 0, 1) : '');

        return mb_strtoupper($letters);
    }

    /** Nama role billing untuk tampilan (fallback: superadmin dari Gudang). */
    public function billingRoleNames(): array
    {
        $names = $this->getRoleNames()->all();

        if ($names === [] && $this->isSuperAdmin()) {
            $names = [\App\Support\Permissions::SUPERADMIN.' (Gudang)'];
        }

        return $names;
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
