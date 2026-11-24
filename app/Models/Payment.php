<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    /** Metode pembayaran & labelnya (form, filter, laporan). */
    public const METHODS = [
        'cash' => 'Tunai',
        'transfer' => 'Transfer Bank',
        'qris' => 'QRIS',
        'other' => 'Lainnya',
    ];

    public function methodLabel(): string
    {
        return self::METHODS[$this->payment_method] ?? ($this->payment_method ?: '-');
    }

    protected $fillable = [
        'billing_id',
        'amount',
        'payment_date',
        'payment_method',
        'reference_number',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'payment_date' => 'date',
    ];

    public function billing()
    {
        return $this->belongsTo(Billing::class);
    }

    // Tabel payments hanya punya created_by (tanpa updated_by).
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
