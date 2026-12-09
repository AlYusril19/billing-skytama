<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Permintaan take down (batalkan) invoice mitra satu bulan yang belum dibayar.
 * Diajukan admin (mitras.manage), dijalankan saat disetujui pemegang mitras.invoices.takedown (superadmin / owner).
 */
class MitraInvoiceTakedown extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUSES = [
        self::STATUS_PENDING => 'Menunggu persetujuan',
        self::STATUS_APPROVED => 'Disetujui (invoice dibatalkan)',
        self::STATUS_REJECTED => 'Ditolak',
    ];

    protected $fillable = [
        'customer_service_id', 'billing_period_id', 'billing_ids', 'invoice_numbers', 'total_amount', 'reason',
        'status', 'requested_by', 'decided_by', 'decided_at', 'decision_note',
    ];

    protected $casts = [
        'billing_ids' => 'array',
        'total_amount' => 'decimal:2',
        'decided_at' => 'datetime',
    ];

    public function customerService(): BelongsTo
    {
        return $this->belongsTo(CustomerService::class);
    }

    public function billingPeriod(): BelongsTo
    {
        return $this->belongsTo(BillingPeriod::class);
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
}
