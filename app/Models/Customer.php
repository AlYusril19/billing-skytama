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

        'notes',

        'created_by',
        'updated_by',
    ];

    public function files()
    {
        return $this->hasMany(CustomerFile::class);
    }

    public function services()
    {
        return $this->hasMany(CustomerService::class, 'customer_id', 'id');
    }

    public function billings()
    {
        return $this->hasMany(Billing::class);
    }

    public function scopeSearch($query, $search)
    {
        return $query->when($search, function ($q) use ($search) {

            $q->where(function ($q) use ($search) {

                $q->where('customer_code','like',"%$search%")
                ->orWhere('name','like',"%$search%")
                ->orWhere('phone','like',"%$search%");

            });

        });

    }

    public function scopeStatus($query,$status)
    {
        return $query->when($status,function($q) use($status){

            $q->where('status',$status);

        });
    }
}
