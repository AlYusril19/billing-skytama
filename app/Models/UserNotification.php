<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Satu notifikasi in-app milik satu user (Notification Center).
 * Status baca / arsip hanya milik penerima; status approval disinkronkan dari objek sumber.
 */
class UserNotification extends Model
{
    public const CATEGORY_APPROVAL = 'approval';

    public const CATEGORY_COMMENT = 'comment';

    public const CATEGORY_MENTION = 'mention';

    public const CATEGORY_ACTIVITY = 'activity';

    public const CATEGORY_SYSTEM = 'system';

    /** kategori => [label, ikon boxicons, warna]. */
    public const CATEGORIES = [
        self::CATEGORY_APPROVAL => ['Approval', 'bx-check-shield', 'warning'],
        self::CATEGORY_COMMENT => ['Diskusi', 'bx-message-rounded-dots', 'info'],
        self::CATEGORY_MENTION => ['Mention', 'bx-at', 'primary'],
        self::CATEGORY_ACTIVITY => ['Aktivitas', 'bx-pulse', 'success'],
        self::CATEGORY_SYSTEM => ['Sistem', 'bx-error-circle', 'danger'],
    ];

    public const MODULES = [
        'collection' => 'Penagihan Kolektif',
        'payments' => 'Pembayaran & Kwitansi',
        'network' => 'Jaringan',
        'compensations' => 'Kompensasi',
        'portal' => 'Portal Pelanggan',
        'billing' => 'Billing',
        'system' => 'Sistem',
    ];

    public const PRIORITIES = ['high' => 'Tinggi', 'normal' => 'Normal', 'low' => 'Rendah'];

    public const APPROVAL_PENDING = 'pending';

    public const APPROVAL_STATUSES = [
        'pending' => ['Menunggu', 'warning'],
        'approved' => ['Disetujui', 'success'],
        'rejected' => ['Ditolak', 'danger'],
        'cancelled' => ['Dibatalkan', 'secondary'],
        'resolved' => ['Selesai', 'success'],
    ];

    protected $fillable = [
        'user_id', 'category', 'type', 'module', 'priority', 'title', 'body', 'reference', 'url',
        'subject_type', 'subject_id', 'approval_status', 'action_permission', 'actor_id', 'actor_name',
        'dedupe_key', 'read_at', 'archived_at',
    ];

    protected $casts = [
        'read_at' => 'datetime',
        'archived_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function scopeUnread(Builder $q): Builder
    {
        return $q->whereNull('read_at');
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->whereNull('archived_at');
    }

    public function isUnread(): bool
    {
        return $this->read_at === null;
    }

    public function isApprovalPending(): bool
    {
        return $this->approval_status === self::APPROVAL_PENDING;
    }

    /** Approval yang masih menunggu tidak boleh diarsipkan (supaya tidak "hilang" dari kotak masuk). */
    public function canArchive(): bool
    {
        return $this->archived_at === null && ! $this->isApprovalPending();
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category][0] ?? ucfirst($this->category);
    }

    public function icon(): string
    {
        return self::CATEGORIES[$this->category][1] ?? 'bx-bell';
    }

    public function color(): string
    {
        return $this->priority === 'high' ? 'danger' : (self::CATEGORIES[$this->category][2] ?? 'secondary');
    }

    public function moduleLabel(): string
    {
        return self::MODULES[$this->module] ?? ucfirst($this->module);
    }

    /** @return array{0: string, 1: string}|null [label, warna] */
    public function approvalBadge(): ?array
    {
        return $this->approval_status ? (self::APPROVAL_STATUSES[$this->approval_status] ?? [$this->approval_status, 'secondary']) : null;
    }
}
