<?php

namespace App\Models;

use App\Models\Concerns\HasAuditUsers;
use Illuminate\Database\Eloquent\Builder;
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

    /*
    |--------------------------------------------------------------------------
    | Aturan tunggal piutang & overdue
    |--------------------------------------------------------------------------
    | - Status tersimpan: unpaid | paid | cancelled.
    | - "Overdue" TIDAK disimpan; dihitung otomatis: status unpaid dan hari
    |   ini sudah MELEWATI due_date (jatuh tempo hari ini belum overdue).
    | - Sisa tagihan hanya untuk status unpaid (cancelled/paid = 0).
    | Gunakan withSum('payments', 'amount') agar tidak terjadi N+1 query.
    */

    public const STATUS_UNPAID = 'unpaid';
    public const STATUS_PAID = 'paid';
    public const STATUS_CANCELLED = 'cancelled';

    public function scopeUnpaid(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_UNPAID);
    }

    public function scopeOverdue(Builder $query): Builder
    {
        return $query->unpaid()->whereDate('due_date', '<', today());
    }

    public function paidAmount(): float
    {
        if (array_key_exists('payments_sum_amount', $this->attributes)) {
            return (float) $this->attributes['payments_sum_amount'];
        }

        return (float) $this->payments()->sum('amount');
    }

    public function outstandingAmount(): float
    {
        if ($this->status !== self::STATUS_UNPAID) {
            return 0.0;
        }

        return max(0, round((float) $this->total_amount - $this->paidAmount(), 2));
    }

    public function isOverdue(): bool
    {
        return $this->status === self::STATUS_UNPAID
            && $this->due_date !== null
            && $this->due_date->copy()->startOfDay()->lt(today());
    }

    /** Jumlah hari lewat jatuh tempo; negatif = belum jatuh tempo. */
    public function daysPastDue(): int
    {
        return (int) $this->due_date->copy()->startOfDay()->diffInDays(today(), false);
    }
}
