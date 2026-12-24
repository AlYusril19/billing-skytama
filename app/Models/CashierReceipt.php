<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Kwitansi loket kasir: satu transaksi tunai di kantor (bisa beberapa tagihan + deposit).
 *
 * @property array<int, array{billing_id: int, invoice_number: string, period: string, amount: float, outstanding_after: float, paid_off: bool}> $items
 */
class CashierReceipt extends Model
{
    protected $fillable = [
        'receipt_number', 'client_uuid', 'customer_id', 'cashier_user_id', 'received_at',
        'total_paid', 'deposit_amount', 'cash_received', 'change_amount',
        'customer_deposit_id', 'items', 'notes', 'cancelled_at', 'cancelled_by', 'cancel_reason',
    ];

    protected $casts = [
        'received_at' => 'datetime',
        'total_paid' => 'decimal:2',
        'deposit_amount' => 'decimal:2',
        'cash_received' => 'decimal:2',
        'change_amount' => 'decimal:2',
        'items' => 'array',
        'cancelled_at' => 'datetime',
    ];

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cashier_user_id');
    }

    public function deposit(): BelongsTo
    {
        return $this->belongsTo(CustomerDeposit::class, 'customer_deposit_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** Uang tunai yang masuk laci: dibayar ke tagihan + dititipkan sebagai deposit. */
    public function cashKept(): float
    {
        return round((float) $this->total_paid + (float) $this->deposit_amount, 2);
    }

    /** Semua tagihan di kwitansi ini lunas setelah transaksi. */
    public function paidOff(): bool
    {
        return collect($this->items)->every(fn ($item) => $item['paid_off'] ?? false);
    }
}
