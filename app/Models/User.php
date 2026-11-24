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
    public function isSuperAdmin(): bool
    {
        return strtolower((string) $this->role) === \App\Support\Permissions::SUPERADMIN
            || $this->hasRole(\App\Support\Permissions::SUPERADMIN);
    }

    /** Sudah diberi akses Billing (minimal satu role, atau superadmin Gudang). */
    public function hasBillingAccess(): bool
    {
        return $this->isSuperAdmin() || $this->roles->isNotEmpty();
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
            'password' => 'hashed',
        ];
    }
}
