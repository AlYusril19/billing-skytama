<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasAuditUsers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\ServiceCatalog;

class ServicePackage extends Model
{
    use Auditable, HasAuditUsers, SoftDeletes;

    public const AUDIT_MODULE = 'catalog';
    protected $fillable = [
        'service_catalog_id',
        'package_code',
        'name',
        'download_speed',
        'upload_speed',
        'monthly_price',
        'installation_fee',
        'description',
        'is_active',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'monthly_price' => 'decimal:2',
        'installation_fee' => 'decimal:2',
    ];

    public function customerServices()
    {
        return $this->hasMany(CustomerService::class, 'service_package_id', 'id');
    }

    /** Query: tanpa paket sistem mitra reseller (dikelola di menu Mitra Reseller). */
    public function scopeWithoutMitra($query)
    {
        return $query->whereDoesntHave('catalog', fn ($q) => $q->where('service_type', ServiceCatalog::TYPE_MITRA));
    }

    public function isMitra(): bool
    {
        return (bool) $this->catalog?->isMitra();
    }

    public function catalog()
    {
        return $this->belongsTo(
            ServiceCatalog::class,
            'service_catalog_id',
            'id'
        );
    }
}
