<?php

namespace App\Models;

use App\Models\Concerns\HeldCash;
use App\Support\Banks;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    use HeldCash;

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

    /** Metode transfer bank: wajib bank asal (lihat App\Support\Banks). */
    public const METHOD_TRANSFER = 'transfer';

    /** Metode yang uangnya masuk ke rekening bank perusahaan (bukan kas tunai). */
    public const BANK_METHODS = [self::METHOD_TRANSFER, 'qris', 'other'];

    /** Pembayaran dari saldo deposit: bukan uang masuk baru & tidak dihitung target penagihan. */
    public const METHOD_DEPOSIT = 'deposit';

    public const SYSTEM_METHODS = [
        self::METHOD_DEPOSIT => 'Saldo deposit',
    ];

    public static function labelFor(?string $method): string
    {
        return self::METHODS[$method] ?? self::ONLINE_METHODS[$method] ?? self::SYSTEM_METHODS[$method] ?? ($method ?: '-');
    }

    public function methodLabel(): string
    {
        return self::labelFor($this->payment_method);
    }

    protected $fillable = [
        'billing_id',
        'cashier_receipt_id',
        'amount',
        'payment_date',
        'payment_method',
        'reference_number',
        'notes',
        'created_by',
        'sender_bank',
        'sender_bank_name',
        'sender_account_number',
        'sender_account_name',
        'transfer_date',
        'destination_account_id',
        'cash_account_id',
        'cash_holder_id',
        'online_payment_id',
        'book_date',
        'receipt_group',
        'proof_path',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'payment_date' => 'date',
        'transfer_date' => 'date',
        'verified_at' => 'datetime',
        'destination_account_id' => 'integer',
        'cash_account_id' => 'integer',
        'book_date' => 'date',
        'cash_holder_id' => 'integer',
        'cash_received_date' => 'date',
    ];

    /** Nama bank asal untuk tampilan (null bila bukan transfer / data lama). */
    public function bankLabel(): ?string
    {
        return Banks::label($this->sender_bank, $this->sender_bank_name);
    }

    /** Rekening perusahaan penerima transfer (null untuk non-transfer / data lama). */
    public function destinationAccount(): BelongsTo
    {
        return $this->belongsTo(CompanyBankAccount::class, 'destination_account_id');
    }

    /** Kas penerima uang tunai (null untuk non-tunai / data lama). */
    public function cashAccount(): BelongsTo
    {
        return $this->belongsTo(CashAccount::class);
    }

    /** Ringkas rekening tujuan, mis. "BCA 1234567890" (null bila tidak tercatat). */
    public function destinationLabel(): ?string
    {
        $acc = $this->destination_account_id ? $this->destinationAccount : null;

        return $acc ? $acc->bankLabel().' '.$acc->account_number : null;
    }

    /** Tanggal uang masuk kas / rekening perusahaan untuk finance. */
    public function moneyDate(): CarbonInterface
    {
        return $this->cash_received_date ?? $this->book_date ?? $this->payment_date;
    }

    public function billing()
    {
        return $this->belongsTo(Billing::class);
    }

    /** Kwitansi loket kasir (null bila dicatat lewat jalur lain). */
    public function cashierReceipt()
    {
        return $this->belongsTo(CashierReceipt::class);
    }

    public function depositAllocation()
    {
        return $this->hasOne(DepositAllocation::class);
    }

    /** Nomor kwitansi 58mm untuk pembayaran yang dicatat admin/petugas. */
    public function receiptNumber(): string
    {
        return 'KWP-'.$this->payment_date->format('ymd').'-'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);
    }

    public function isFromDeposit(): bool
    {
        return $this->payment_method === self::METHOD_DEPOSIT;
    }

    // Tabel payments hanya punya created_by (tanpa updated_by).
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
