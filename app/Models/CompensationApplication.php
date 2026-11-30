<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Bagian kompensasi yang memotong satu tagihan (dijumlah ke billings.discount). */
class CompensationApplication extends Model
{
    protected $table = 'compensation_applications';

    public const UPDATED_AT = null;

    protected $fillable = ['customer_compensation_id', 'billing_id', 'amount'];

    protected $casts = ['amount' => 'decimal:2'];

    public function compensation(): BelongsTo
    {
        return $this->belongsTo(CustomerCompensation::class, 'customer_compensation_id');
    }

    public function billing(): BelongsTo
    {
        return $this->belongsTo(Billing::class)->withTrashed();
    }
}
