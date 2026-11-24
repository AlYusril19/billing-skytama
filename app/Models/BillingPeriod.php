<?php

namespace App\Models;

use App\Models\Concerns\HasAuditUsers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class BillingPeriod extends Model
{
    use HasAuditUsers, SoftDeletes;

    protected $fillable = [
        'code',
        'month',
        'year',
        'start_date',
        'end_date',
        'billing_date',
        'status',
        'generated_at',
        'created_by',
        'updated_by',
    ];

    protected $casts = [

        'start_date' => 'date',

        'end_date' => 'date',

        'billing_date' => 'date',

        'generated_at' => 'datetime',

    ];
    
    public function billings()
    {
        return $this->hasMany(Billing::class);
    }

}
