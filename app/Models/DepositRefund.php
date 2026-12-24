<?php

namespace App\Models;

use App\Models\Concerns\HasMoneySource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Pengembalian saldo deposit ke pelanggan (uang keluar). Append-only; hanya pembatalan berpersetujuan yang memindahkannya ke cancelled_transactions. */
class DepositRefund extends Model
{
    use HasMoneySource;

    protected $table = 'deposit_refunds';

    public const UPDATED_AT = null;

    protected $fillable = ['customer_deposit_id', 'amount', 'refund_date', 'payment_method', 'reference_number', 'reason', 'created_by',
        'service_refund_id', 'source_account_id', 'source_cash_id', 'recipient_bank', 'recipient_account_number', 'recipient_account_name', 'proof_path'];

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

    /** Refund layanan yang mengambil saldo ini (null = refund deposit biasa). */
    public function serviceRefund(): BelongsTo
    {
        return $this->belongsTo(ServiceRefund::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
