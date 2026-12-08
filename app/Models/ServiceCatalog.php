<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasAuditUsers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\ServicePackage;

class ServiceCatalog extends Model
{
    use Auditable, HasAuditUsers, SoftDeletes;

    public const AUDIT_MODULE = 'catalog';
    protected $fillable = [
        'code',
        'name',
        'service_type',
        'description',
        'is_active',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    /** Internet rumahan PPPoE: harga mengikuti paket. */
    public const TYPE_BROADBAND = 'broadband';

    /** Dedicated internet: harga kesepakatan per pelanggan, tanpa PPPoE, monitoring IP. */
    public const TYPE_DEDICATED = 'dedicated';

    /**
     * Mitra reseller: katalog sistem tunggal (dibuat otomatis, tidak tampil di halaman
     * katalog / paket). Tagihan dihitung per mitra tiap bulan dari menu Mitra Reseller.
     */
    public const TYPE_MITRA = 'mitra';

    /** Kode katalog & paket sistem mitra reseller. */
    public const MITRA_CODE = 'MITRA';

    /** Jenis yang bisa dipilih di form katalog. */
    public const TYPES = [
        self::TYPE_BROADBAND => 'Broadband (PPPoE)',
        self::TYPE_DEDICATED => 'Dedicated (harga kesepakatan)',
    ];

    /** Jenis yang memakai harga kesepakatan, tanpa PPPoE, dan monitoring IP. */
    public const DEDICATED_TYPES = [self::TYPE_DEDICATED, self::TYPE_MITRA];

    public function isMitra(): bool
    {
        return $this->service_type === self::TYPE_MITRA;
    }

    protected $attributes = [
        'service_type' => self::TYPE_BROADBAND,
    ];

    public function isDedicated(): bool
    {
        return in_array($this->service_type, self::DEDICATED_TYPES, true);
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->service_type] ?? ($this->isMitra() ? 'Mitra Reseller' : (string) $this->service_type);
    }

    /** Query: tanpa katalog sistem mitra (halaman katalog, paket, form layanan, landing). */
    public function scopeWithoutMitra($query)
    {
        return $query->where('service_type', '!=', self::TYPE_MITRA);
    }

    public function packages()
    {
        return $this->hasMany(
            ServicePackage::class,
            'service_catalog_id',
            'id'
        );
    }
}
