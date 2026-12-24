<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Pemakaian saldo deposit untuk satu tagihan. Setiap alokasi membuat satu baris
 * payments (metode "deposit") agar status lunas & sisa tagihan tetap dihitung
 * dari tabel payments seperti sebelumnya. Append-only; hanya pembatalan
 * berpersetujuan yang memindahkannya ke cancelled_transactions.
 */
class DepositAllocation extends Model
{
    protected $table = 'deposit_allocations';

    public const UPDATED_AT = null;

    protected $fillable = ['customer_deposit_id', 'billing_id', 'payment_id', 'amount', 'automatic', 'created_by'];

    protected $casts = [
        'amount' => 'decimal:2',
        'automatic' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Alokasi deposit tidak dapat diubah.'));
        static::deleting(fn () => throw new LogicException('Alokasi deposit tidak dapat dihapus.'));
    }

    public function deposit(): BelongsTo
    {
        return $this->belongsTo(CustomerDeposit::class, 'customer_deposit_id');
    }

    public function billing(): BelongsTo
    {
        return $this->belongsTo(Billing::class)->withTrashed();
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
