<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Permintaan pembatalan pembayaran yang salah input (hanya input manual).
 * Diajukan admin (payments.manage), dijalankan saat disetujui pemegang payments.cancel-approve (superadmin / owner).
 * Setelah disetujui baris payments dihapus; salinannya ada di payment_snapshot.
 */
class PaymentCancellation extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUSES = [
        self::STATUS_PENDING => 'Menunggu persetujuan',
        self::STATUS_APPROVED => 'Disetujui (pembayaran dibatalkan)',
        self::STATUS_REJECTED => 'Ditolak',
    ];

    protected $fillable = [
        'payment_id', 'billing_id', 'customer_id', 'invoice_number', 'amount', 'payment_date', 'payment_method',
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
        return Payment::labelFor($this->payment_method);
    }
}
