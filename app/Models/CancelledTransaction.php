<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Salinan baris uang yang dihapus karena pembatalan disetujui. Dibaca API finance supaya id-nya tetap terkirim
 * dengan status "dibatalkan". Tidak pernah diubah atau dihapus.
 */
class CancelledTransaction extends Model
{
    public const PAYMENT = 'bayar';

    public const DEPOSIT = 'deposit';

    public const REFUND = 'refund';

    /** Bukan uang masuk / keluar sendiri, tidak dikirim ke finance: pemakaian saldo, saldo nontunai, rincian refund layanan. */
    public const ALLOCATION = 'alokasi';

    public const BALANCE = 'saldo';

    public const REFUND_PART = 'refund-rincian';

    public $timestamps = false;

    protected $fillable = ['payment_cancellation_id', 'source', 'original_id', 'customer_id', 'number', 'transaction_date', 'amount', 'snapshot', 'cancelled_at'];

    protected $casts = [
        'transaction_date' => 'date',
        'amount' => 'decimal:2',
        'snapshot' => 'array',
        'cancelled_at' => 'datetime',
    ];

    public function cancellation(): BelongsTo
    {
        return $this->belongsTo(PaymentCancellation::class, 'payment_cancellation_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }
}
