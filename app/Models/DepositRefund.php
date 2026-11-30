<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Pengembalian saldo deposit ke pelanggan (uang keluar). Append-only. */
class DepositRefund extends Model
{
    protected $table = 'deposit_refunds';

    public const UPDATED_AT = null;

    protected $fillable = ['customer_deposit_id', 'amount', 'refund_date', 'payment_method', 'reference_number', 'reason', 'created_by'];

    protected $casts = [
        'amount' => 'decimal:2',
        'refund_date' => 'date',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Refund tidak dapat diubah.'));
        static::deleting(fn () => throw new LogicException('Refund tidak dapat dihapus.'));
    }

    public function deposit(): BelongsTo
    {
        return $this->belongsTo(CustomerDeposit::class, 'customer_deposit_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
