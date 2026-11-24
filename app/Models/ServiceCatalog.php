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
        'description',
        'is_active',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function packages()
    {
        return $this->hasMany(
            ServicePackage::class,
            'service_catalog_id',
            'id'
        );
    }
}
