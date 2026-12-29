<?php

namespace App\Models;

use App\Models\Concerns\HeldCash;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Deposit / saldo pelanggan: uang yang diterima sebelum (atau melebihi) tagihan.
 *
 * Sisa saldo = amount − allocated_amount − refunded_amount. Kolom allocated /
 * refunded hanya diubah oleh DepositService di dalam transaksi yang mengunci
 * baris customer, sehingga saldo tidak bisa terpakai ganda.
 */
class CustomerDeposit extends Model
{
    use HeldCash;

    protected $table = 'customer_deposits';

    public const SOURCES = [
        'manual' => 'Setoran manual',
        'first_billing' => 'Pembayaran awal layanan baru',
        'online' => 'Pembayaran online (Duitku)',
        'overpayment' => 'Kelebihan pembayaran',
        'adjustment' => 'Penyesuaian tagihan (prorata)',
        'opening' => 'Saldo awal (migrasi dari pembukuan lama)',
        'revenue_share' => 'Revenue share mitra dijadikan saldo',
    ];

    protected $fillable = [
        'deposit_number', 'customer_id', 'customer_service_id',
        'amount', 'allocated_amount', 'refunded_amount',
        'source', 'is_cash', 'payment_method', 'reference_number', 'destination_account_id', 'received_date', 'notes',
        'payment_id', 'online_payment_id', 'billing_id', 'idempotency_key', 'created_by',
        'cash_account_id', 'cash_holder_id', 'receipt_group', 'proof_path',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'allocated_amount' => 'decimal:2',
        'refunded_amount' => 'decimal:2',
        'is_cash' => 'boolean',
        'received_date' => 'date',
        'cash_holder_id' => 'integer',
        'cash_received_date' => 'date',
        'verified_at' => 'datetime',
    ];

    /** Rekening perusahaan penerima transfer (null bila bukan transfer / data lama). */
    public function destinationAccount(): BelongsTo
    {
        return $this->belongsTo(CompanyBankAccount::class, 'destination_account_id');
    }

    /** Kas penerima uang tunai (null untuk non-tunai / data lama). */
    public function cashAccount(): BelongsTo
    {
        return $this->belongsTo(CashAccount::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(CustomerService::class, 'customer_service_id')->withTrashed();
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(DepositAllocation::class);
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(DepositRefund::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Tanggal uang masuk kas / rekening perusahaan untuk finance. */
    public function moneyDate(): CarbonInterface
    {
        return $this->cash_received_date ?? $this->received_date;
    }

    public function remainingAmount(): float
    {
        return max(0, round((float) $this->amount - (float) $this->allocated_amount - (float) $this->refunded_amount, 2));
    }

    /** Deposit yang masih punya sisa saldo. */
    public function scopeAvailable(Builder $query): Builder
    {
        return $query->whereRaw('amount - allocated_amount - refunded_amount > 0');
    }

    public function sourceLabel(): string
    {
        return self::SOURCES[$this->source] ?? $this->source;
    }

    public function methodLabel(): string
    {
        return Payment::labelFor($this->payment_method);
    }
}
