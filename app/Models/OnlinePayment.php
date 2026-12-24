<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Satu invoice pembayaran online di payment gateway (Duitku).
 */
class OnlinePayment extends Model
{
    /** billing = bayar tagihan; deposit = isi saldo pelanggan tanpa tagihan. */
    public const PURPOSE_BILLING = 'billing';

    public const PURPOSE_DEPOSIT = 'deposit';

    /** Asal transaksi: link/tombol admin, halaman bayar publik, portal pelanggan. */
    public const SOURCE_ADMIN = 'admin';

    public const SOURCE_PUBLIC = 'public';

    public const SOURCE_PORTAL = 'portal';

    public const STATUS_PENDING = 'pending';

    public const STATUS_PAID = 'paid';

    public const STATUS_FAILED = 'failed';

    public const STATUS_EXPIRED = 'expired';

    public const STATUSES = [
        self::STATUS_PENDING => 'Menunggu pembayaran',
        self::STATUS_PAID => 'Dibayar',
        self::STATUS_FAILED => 'Gagal',
        self::STATUS_EXPIRED => 'Kedaluwarsa',
    ];

    /** Kode metode Duitku yang umum (lengkapnya di dokumentasi Duitku). */
    public const PAYMENT_CODES = [
        'VC' => 'Kartu Kredit', 'BC' => 'BCA VA', 'M2' => 'Mandiri VA', 'VA' => 'Maybank VA',
        'I1' => 'BNI VA', 'B1' => 'CIMB Niaga VA', 'BT' => 'Permata VA', 'A1' => 'ATM Bersama',
        'AG' => 'Artha Graha VA', 'NC' => 'BNC VA', 'BR' => 'BRIVA', 'S1' => 'Sahabat Sampoerna VA',
        'DM' => 'Danamon VA', 'BV' => 'BSI VA', 'FT' => 'Pegadaian/Alfa/Pos', 'IR' => 'Indomaret',
        'OV' => 'OVO', 'SA' => 'ShopeePay', 'LF' => 'LinkAja', 'LA' => 'LinkAja', 'DA' => 'DANA',
        'SP' => 'QRIS ShopeePay', 'NQ' => 'QRIS Nobu', 'SQ' => 'QRIS Nusapay', 'DN' => 'Indodana',
        'AT' => 'Atome', 'JP' => 'Jenius Pay',
    ];

    /** Asal biaya admin gateway. */
    public const FEE_SOURCE_GATEWAY = 'gateway';

    public const FEE_SOURCE_MANUAL = 'manual';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'fee' => 'decimal:2',
            'net_amount' => 'decimal:2',
            'fee_checked_at' => 'datetime',
            'settlement_date' => 'date',
            'expires_at' => 'datetime',
            'paid_at' => 'datetime',
            'last_checked_at' => 'datetime',
            'needs_review' => 'boolean',
            'is_sandbox' => 'boolean',
            'callback_payload' => 'array',
        ];
    }

    public function billing(): BelongsTo
    {
        return $this->belongsTo(Billing::class)->withTrashed();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(CustomerService::class, 'customer_service_id')->withTrashed();
    }

    /** Deposit yang dibuat dari transaksi ini (top-up atau kelebihan bayar). */
    public function deposit(): HasOne
    {
        return $this->hasOne(CustomerDeposit::class);
    }

    /** Semua pembayaran tagihan dari transaksi ini (satu transaksi bisa melunasi beberapa tagihan). */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function isDepositTopup(): bool
    {
        return $this->purpose === self::PURPOSE_DEPOSIT;
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Masih bisa dibayar (pending dan belum lewat masa berlaku). */
    public function isUsable(): bool
    {
        return $this->status === self::STATUS_PENDING
            && $this->payment_url
            && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    public function statusLabel(): string
    {
        if ($this->status === self::STATUS_PENDING && $this->expires_at?->isPast()) {
            return self::STATUSES[self::STATUS_EXPIRED];
        }

        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function paymentCodeLabel(): string
    {
        return $this->payment_code ? (self::PAYMENT_CODES[$this->payment_code] ?? $this->payment_code) : '-';
    }
}
