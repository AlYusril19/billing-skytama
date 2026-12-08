<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasAuditUsers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
    use Auditable, HasAuditUsers, SoftDeletes;

    public const AUDIT_MODULE = 'customers';

    /** Status customer & label tampilannya. */
    public const STATUSES = [
        'prospect' => 'Prospek',
        'active' => 'Aktif',
        'inactive' => 'Nonaktif',
    ];

    protected $fillable = [

        'customer_code',

        'name',
        'alias',
        'company',
        'pic',

        'nik',
        'npwp',

        'email',
        'phone',

        'village',

        'address',

        'latitude',
        'longitude',

        'google_maps_url',

        'installation_location',

        'installation_date',

        'status',

        'is_mitra',
        'mitra_user_id',

        'notes',

        'created_by',
        'updated_by',
    ];

    /** Format API tetap 'Y-m-d' seperti sebelum cast ditambahkan. */
    protected $casts = [
        'installation_date' => 'date:Y-m-d',
        'is_mitra' => 'boolean',
    ];

    /**
     * Query: hanya pelanggan biasa (bukan mitra reseller). Mitra diisi di menu Mitra Reseller
     * dan tidak tampil di menu Pelanggan, pilihan layanan, rating, atau penugasan kolektif.
     */
    public function scopeRegular($query)
    {
        return $query->where('customers.is_mitra', false);
    }

    /** Akun Gudang (role "mitra") yang ditautkan ke mitra reseller ini. */
    public function mitraUser()
    {
        return $this->belongsTo(User::class, 'mitra_user_id');
    }

    public function files()
    {
        return $this->hasMany(CustomerFile::class);
    }

    public function services()
    {
        return $this->hasMany(CustomerService::class, 'customer_id', 'id');
    }

    /** Aturan ISP: satu customer satu layanan. */
    public function service()
    {
        return $this->hasOne(CustomerService::class, 'customer_id', 'id');
    }

    public function billings()
    {
        return $this->hasMany(Billing::class);
    }

    public function deposits()
    {
        return $this->hasMany(CustomerDeposit::class);
    }

    public function compensations()
    {
        return $this->hasMany(CustomerCompensation::class);
    }

    /** Rating semu 1–10 (tabel turunan, lihat CustomerRatingService). */
    public function rating()
    {
        return $this->hasOne(CustomerRating::class);
    }

    /** Akun login portal pelanggan (Phase 12). */
    public function portalAccount()
    {
        return $this->hasOne(CustomerAccount::class);
    }

    public function scopeSearch($query, $search)
    {
        return $query->when($search, function ($q) use ($search) {

            $q->where(function ($q) use ($search) {

                $q->where('customer_code', 'like', "%$search%")
                    ->orWhere('name', 'like', "%$search%")
                    ->orWhere('alias', 'like', "%$search%")
                    ->orWhere('phone', 'like', "%$search%");

            });

        });

    }

    /**
     * Nama KTP atau nama alias mengandung $term. Selalu dibungkus satu grup
     * (aman digabung dengan orWhere lain di dalam whereHas).
     */
    public function scopeNameLike($query, string $term)
    {
        return $query->where(fn ($q) => $q->where('name', 'like', "%{$term}%")->orWhere('alias', 'like', "%{$term}%"));
    }

    /** "Siti Aisyah (Ica)" bila ada alias; untuk dokumen resmi & daftar admin. */
    public function displayName(): string
    {
        return $this->alias ? "{$this->name} ({$this->alias})" : (string) $this->name;
    }

    /** Nama yang dikenal di lapangan: alias bila ada, selain itu nama KTP. */
    public function fieldName(): string
    {
        return $this->alias ?: (string) $this->name;
    }

    public function scopeStatus($query, $status)
    {
        return $query->when($status, function ($q) use ($status) {

            $q->where('status', $status);

        });
    }
}
