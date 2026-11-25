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

    /** Metode yang dicatat otomatis oleh sistem (tidak dipilih di form pembayaran manual). */
    public const ONLINE_METHODS = [
        'duitku' => 'Duitku (online)',
    ];

    public static function labelFor(?string $method): string
    {
        return self::METHODS[$method] ?? self::ONLINE_METHODS[$method] ?? ($method ?: '-');
    }

    public function methodLabel(): string
    {
        return self::labelFor($this->payment_method);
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
