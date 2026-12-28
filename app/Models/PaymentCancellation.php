<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Permintaan pembatalan transaksi yang salah catat (uang masuk maupun keluar).
 * Pelanggan biasa langsung dijalankan admin (payments.manage); transaksi mitra menunggu payments.cancel-approve (superadmin / owner).
 * payment_snapshot = salinan transaksi utamanya; semua baris yang dihapus ada di cancelled_transactions.
 * invoice_number = nomor rujukan (tagihan, kwitansi, deposit, refund, atau revenue share).
 */
class PaymentCancellation extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUSES = [
        self::STATUS_PENDING => 'Menunggu persetujuan',
        self::STATUS_APPROVED => 'Disetujui (transaksi dibatalkan)',
        self::STATUS_REJECTED => 'Ditolak',
    ];

    public const KIND_PAYMENT = 'payment';

    public const KIND_CASHIER = 'cashier';

    public const KIND_DEPOSIT = 'deposit';

    public const KIND_REFUND = 'refund';

    public const KIND_SERVICE_REFUND = 'service_refund';

    public const KIND_REVENUE_SHARE = 'revenue_share';

    public const KINDS = [
        self::KIND_PAYMENT => 'Pembayaran',
        self::KIND_CASHIER => 'Kwitansi kasir',
        self::KIND_DEPOSIT => 'Deposit',
        self::KIND_REFUND => 'Refund deposit',
        self::KIND_SERVICE_REFUND => 'Refund layanan',
        self::KIND_REVENUE_SHARE => 'Revenue share',
    ];

    /** Model transaksi per jenis; subject_id menunjuk ke tabelnya. */
    public const SUBJECTS = [
        self::KIND_PAYMENT => Payment::class,
        self::KIND_CASHIER => CashierReceipt::class,
        self::KIND_DEPOSIT => CustomerDeposit::class,
        self::KIND_REFUND => DepositRefund::class,
        self::KIND_SERVICE_REFUND => ServiceRefund::class,
        self::KIND_REVENUE_SHARE => RevenueShare::class,
    ];

    protected $fillable = [
        'kind', 'subject_id', 'payment_id', 'billing_id', 'customer_id', 'invoice_number', 'amount', 'payment_date', 'payment_method',
        'payment_snapshot', 'reason', 'status', 'requested_by', 'decided_by', 'decided_at', 'decision_note',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'payment_date' => 'date',
        'payment_snapshot' => 'array',
        'decided_at' => 'datetime',
    ];

    public function billing(): BelongsTo
    {
        return $this->belongsTo(Billing::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** Transaksi yang dibatalkan (null bila barisnya sudah dihapus). */
    public function subject(): ?Model
    {
        return self::SUBJECTS[$this->kind]::query()->find($this->subject_id);
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? $this->kind;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function statusColor(): string
    {
        return ['pending' => 'warning', 'approved' => 'success', 'rejected' => 'danger'][$this->status] ?? 'secondary';
    }

    public function methodLabel(): string
    {
        return $this->kind === self::KIND_REVENUE_SHARE
            ? (RevenueShare::PAYOUT_METHODS[$this->payment_method] ?? '-')
            : Payment::labelFor($this->payment_method);
    }
}
