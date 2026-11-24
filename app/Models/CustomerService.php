<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasAuditUsers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class CustomerService extends Model
{
    use Auditable, HasAuditUsers, SoftDeletes;

    public const AUDIT_MODULE = 'services';

    protected $fillable = [
        'customer_id',
        'service_package_id',
        'service_number',
        'activation_date',
        'billing_start_date',
        'billing_day',
        'monthly_price',
        'installation_fee',
        'status',
        'notes',
        'suspension_tolerance_until',
        'suspension_tolerance_note',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'activation_date'     => 'date',
        'billing_start_date'  => 'date',
        'billing_day'         => 'integer',
        'monthly_price'       => 'decimal:2',
        'installation_fee'    => 'decimal:2',
        'suspension_tolerance_until' => 'date',
    ];

    public const STATUS_PENDING    = 'pending';
    public const STATUS_ACTIVE     = 'active';
    public const STATUS_SUSPENDED  = 'suspended';
    public const STATUS_TERMINATED = 'terminated';

    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_ACTIVE,
        self::STATUS_SUSPENDED,
        self::STATUS_TERMINATED,
    ];

    public function customer()
    {
        return $this->belongsTo(Customer::class, 'customer_id', 'id');
    }

    public function package()
    {
        return $this->belongsTo(ServicePackage::class, 'service_package_id', 'id');
    }

    public function connection()
    {
        return $this->hasOne(ServiceConnection::class);
    }

    public function billings()
    {
        return $this->hasMany(Billing::class);
    }
}
