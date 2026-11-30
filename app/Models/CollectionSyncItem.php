<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu transaksi yang dikirim PWA petugas (offline-first), kunci idempotency = client_uuid.
 *
 * accepted → sudah menjadi kunjungan (+ setoran pending) lewat FieldService.
 * conflict → TIDAK membuat kunjungan/setoran apa pun; menunggu pemeriksaan admin/finance.
 * Audit dicatat eksplisit oleh OfflineSyncService (collection.sync_*).
 */
class CollectionSyncItem extends Model
{
    public const STATUS_ACCEPTED = 'accepted';

    public const STATUS_CONFLICT = 'conflict';

    public const CONFLICTS = [
        'collector_inactive' => 'Petugas sudah tidak aktif',
        'assignment_missing' => 'Penugasan tidak ditemukan',
        'assignment_moved' => 'Pelanggan sudah dipindah ke petugas lain',
        'assignment_ended' => 'Penugasan sudah ditutup',
        'billing_settled' => 'Tagihan sudah lunas / dibatalkan',
        'amount_exceeds_outstanding' => 'Nominal melebihi sisa tagihan terbaru',
        'not_permitted' => 'Petugas tidak punya izin untuk transaksi ini',
        'invalid' => 'Data tidak valid menurut server',
    ];

    public const RESOLUTIONS = [
        'handled' => 'Sudah ditangani',
        'dismissed' => 'Diabaikan / tidak perlu tindakan',
    ];

    protected $fillable = [
        'client_uuid', 'user_id', 'assignment_id', 'outcome', 'amount', 'payload', 'proof_path', 'device_recorded_at', 'received_at',
        'status', 'conflict_code', 'message', 'visit_id', 'app_version', 'resolution', 'resolution_note', 'resolved_by', 'resolved_at',
    ];

    protected $casts = [
        'payload' => 'array',
        'amount' => 'decimal:2',
        'device_recorded_at' => 'datetime',
        'received_at' => 'datetime',
        'resolved_at' => 'datetime',
    ];

    protected $hidden = ['proof_path'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(CollectionAssignment::class, 'assignment_id');
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(CollectionVisit::class, 'visit_id');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    /** Konflik yang belum diperiksa. */
    public function scopeOpenConflicts(Builder $q): Builder
    {
        return $q->where('status', self::STATUS_CONFLICT)->whereNull('resolved_at');
    }

    public function conflictLabel(): ?string
    {
        return $this->conflict_code ? (self::CONFLICTS[$this->conflict_code] ?? $this->conflict_code) : null;
    }

    /** Hasil untuk perangkat (tanpa data sensitif). */
    public function toDeviceResult(bool $duplicate = false): array
    {
        return [
            'client_uuid' => $this->client_uuid,
            'status' => $this->status,
            'duplicate' => $duplicate,
            'conflict_code' => $this->conflict_code,
            'conflict_label' => $this->conflictLabel(),
            'message' => $this->message,
            'visit_id' => $this->visit_id,
            'receipt_number' => $this->visit?->receipt_number,
            'client_receipt_code' => $this->visit?->client_receipt_code ?? ($this->payload['client_receipt_code'] ?? null),
            'received_at' => $this->received_at?->toIso8601String(),
            'resolution' => $this->resolution,
            'resolution_label' => $this->resolution ? (self::RESOLUTIONS[$this->resolution] ?? $this->resolution) : null,
            'resolution_note' => $this->resolution_note,
            'resolved_at' => $this->resolved_at?->toIso8601String(),
        ];
    }
}
