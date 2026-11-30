<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Tindakan jaringan (suspend / restore) untuk satu layanan.
 *
 * Alur: pending_approval → approved → running → succeeded | failed,
 * atau cancelled. Status layanan baru berubah setelah tindakan sukses
 * DAN terverifikasi di router.
 */
class NetworkAction extends Model
{
    public const TYPE_SUSPEND = 'suspend';

    public const TYPE_RESTORE = 'restore';

    public const TYPES = [
        self::TYPE_SUSPEND => 'Suspend (isolir)',
        self::TYPE_RESTORE => 'Restore',
    ];

    public const METHOD_PROFILE = 'profile';

    public const METHOD_DISABLE = 'disable';

    public const STATUS_PENDING_APPROVAL = 'pending_approval';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_RUNNING = 'running';

    public const STATUS_SUCCEEDED = 'succeeded';

    public const STATUS_FAILED = 'failed';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [
        self::STATUS_PENDING_APPROVAL => 'Menunggu persetujuan',
        self::STATUS_APPROVED => 'Antri',
        self::STATUS_RUNNING => 'Berjalan',
        self::STATUS_SUCCEEDED => 'Berhasil',
        self::STATUS_FAILED => 'Gagal',
        self::STATUS_CANCELLED => 'Dibatalkan',
    ];

    /** Status yang masih "terbuka" (menahan tindakan lain untuk layanan yang sama). */
    public const OPEN_STATUSES = [self::STATUS_PENDING_APPROVAL, self::STATUS_APPROVED, self::STATUS_RUNNING];

    public const SOURCES = [
        'suspension_review' => 'Review Suspend',
        'restore_review' => 'Review Restore',
        'archive' => 'Arsip customer',
        'manual' => 'Manual',
        'retry' => 'Ulangi',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'billing_snapshot' => 'array',
            'before_state' => 'array',
            'after_state' => 'array',
            'attempts' => 'integer',
            'approved_at' => 'datetime',
            'next_attempt_at' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'verified_at' => 'datetime',
        ];
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(CustomerService::class, 'customer_service_id')->withTrashed();
    }

    public function router(): BelongsTo
    {
        return $this->belongsTo(NetworkRouter::class, 'network_router_id')->withTrashed();
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(NetworkActionLog::class)->orderBy('id');
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function sourceLabel(): string
    {
        return self::SOURCES[$this->source] ?? $this->source;
    }
}
