<?php

namespace App\Models;

use App\Models\Concerns\HasAuditUsers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Billing extends Model
{
    use HasAuditUsers, SoftDeletes;

    protected $fillable = [
        'billing_period_id',
        'customer_id',
        'customer_service_id',

        'invoice_number',

        'customer_name',
        'service_number',
        'package_name',

        'monthly_price',
        'installation_fee',
        'discount',
        'tax',
        'total_amount',

        'due_date',

        'status',

        'paid_at',

        'notes',

        'created_by',
        'updated_by',
    ];

    protected $casts = [

        'monthly_price' => 'decimal:2',

        'installation_fee' => 'decimal:2',

        'discount' => 'decimal:2',

        'tax' => 'decimal:2',

        'total_amount' => 'decimal:2',

        'due_date' => 'date',

        'paid_at' => 'datetime',

    ];

    /*
    |--------------------------------------------------------------------------
    | Relations
    |--------------------------------------------------------------------------
    */

    public function billingPeriod()
    {
        return $this->belongsTo(BillingPeriod::class);
    }

    public function customer()
    {
        // Customer yang diarsipkan tetap harus bisa dibaca dari histori billing.
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function customerService()
    {
        return $this->belongsTo(CustomerService::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }
}
