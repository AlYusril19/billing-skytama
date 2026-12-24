<?php

namespace App\Models;

use App\Support\Banks;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Konfirmasi pembayaran manual (transfer + bukti) yang dikirim mitra dari portalnya.
 * Disetujui admin → payments baris transfer biasa (payment_id); ditolak → catatan alasan.
 */
class MitraPaymentConfirmation extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_CANCELLED = 'cancelled';

    /** Sudah diterima, lalu pembayarannya dibatalkan admin karena salah catat. */
    public const STATUS_VOIDED = 'voided';

    public const STATUSES = [
        self::STATUS_PENDING => 'Menunggu dicek',
        self::STATUS_APPROVED => 'Diterima',
        self::STATUS_REJECTED => 'Ditolak',
        self::STATUS_CANCELLED => 'Dibatalkan mitra',
        self::STATUS_VOIDED => 'Dibatalkan admin',
    ];

    public const STATUS_COLORS = [
        self::STATUS_PENDING => 'warning',
        self::STATUS_APPROVED => 'success',
        self::STATUS_REJECTED => 'danger',
        self::STATUS_CANCELLED => 'secondary',
        self::STATUS_VOIDED => 'danger',
    ];

    protected $fillable = [
        'billing_id', 'customer_service_id', 'amount', 'transfer_date',
        'sender_bank', 'sender_bank_name', 'sender_account_number', 'sender_account_name',
        'destination_account_id', 'reference_number', 'notes', 'proof_path', 'status',
        'submitted_by', 'decided_by', 'decided_at', 'decision_note', 'payment_id',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'transfer_date' => 'date',
        'decided_at' => 'datetime',
    ];

    public function billing(): BelongsTo
    {
        return $this->belongsTo(Billing::class);
    }

    public function customerService(): BelongsTo
    {
        return $this->belongsTo(CustomerService::class);
    }

    public function destinationAccount(): BelongsTo
    {
        return $this->belongsTo(CompanyBankAccount::class, 'destination_account_id');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function statusColor(): string
    {
        return self::STATUS_COLORS[$this->status] ?? 'secondary';
    }

    /** "BCA · 123456 a.n. Budi" */
    public function senderLabel(): string
    {
        $bank = Banks::label($this->sender_bank, $this->sender_bank_name) ?? '-';
        $account = trim(($this->sender_account_number ?? '').($this->sender_account_name ? ' a.n. '.$this->sender_account_name : ''));

        return $account !== '' ? $bank.' · '.$account : $bank;
    }

    public function destinationLabel(): ?string
    {
        $a = $this->destinationAccount;

        return $a ? $a->bankLabel().' · '.$a->account_number.' a.n. '.$a->account_name : null;
    }

    /** Bukti berupa gambar (ditampilkan langsung) atau PDF (tautan unduh). */
    public function proofIsImage(): bool
    {
        return in_array(strtolower(pathinfo($this->proof_path, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'webp'], true);
    }
}
