<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pengajuan tagihan manual satu pelanggan selama masa migrasi (billings.manual-request).
 * items = daftar perubahan per layanan per bulan; dijalankan saat disetujui pemegang billings.manual-approve.
 */
class ManualBillingRequest extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUSES = [
        self::STATUS_PENDING => 'Menunggu persetujuan',
        self::STATUS_APPROVED => 'Disetujui',
        self::STATUS_REJECTED => 'Ditolak',
    ];

    protected $fillable = [
        'customer_id', 'items', 'excess_to_deposit', 'total_before', 'total_after', 'reason',
        'status', 'requested_by', 'decided_by', 'decided_at', 'decision_note',
    ];

    protected $casts = [
        'items' => 'array',
        'excess_to_deposit' => 'boolean',
        'total_before' => 'decimal:2',
        'total_after' => 'decimal:2',
        'decided_at' => 'datetime',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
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
}
