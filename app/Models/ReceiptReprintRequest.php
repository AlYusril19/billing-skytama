<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Permintaan cetak ulang kwitansi di luar batas (lebih dari 3x atau lewat hari transaksi).
 * Satu persetujuan = satu kali cetak ulang (status menjadi "used" setelah dipakai).
 */
class ReceiptReprintRequest extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_USED = 'used';

    public const STATUSES = [
        self::STATUS_PENDING => 'Menunggu',
        self::STATUS_APPROVED => 'Disetujui',
        self::STATUS_REJECTED => 'Ditolak',
        self::STATUS_USED => 'Sudah dicetak',
    ];

    protected $fillable = [
        'printable_type', 'printable_id', 'receipt_number', 'customer_name', 'requested_by', 'reason',
        'status', 'decided_by', 'decided_at', 'decision_note', 'used_at',
    ];

    protected $casts = [
        'decided_at' => 'datetime',
        'used_at' => 'datetime',
    ];

    public function printable(): MorphTo
    {
        return $this->morphTo();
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

    /** Jenis kwitansi untuk tampilan. */
    public function typeLabel(): string
    {
        return match ($this->printable_type) {
            CashierReceipt::class => 'Kasir loket',
            CollectionVisit::class => 'Kolektif',
            default => 'Pembayaran',
        };
    }
}
