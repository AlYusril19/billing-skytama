<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Penugasan penagihan satu customer pada satu periode.
 *
 * - Hanya satu penugasan aktif (ended_at kosong) per customer per periode.
 * - responsibility_amount = snapshot outstanding billing tercakup saat ditugaskan.
 * - Dipindah / PIC desa diganti: baris ini ditutup, baris baru dibuat (riwayat tetap).
 * - Status kunjungan (last_visit_status) terpisah dari status billing & layanan.
 */
class CollectionAssignment extends Model
{
    use Auditable;

    public const AUDIT_MODULE = 'collection';

    public const SOURCE_VILLAGE = 'village';

    public const SOURCE_INDIVIDUAL = 'individual';

    public const SOURCE_UNASSIGNED = 'unassigned';

    public const SOURCES = [
        self::SOURCE_VILLAGE => 'PIC desa',
        self::SOURCE_INDIVIDUAL => 'Darurat (periode ini saja)',
        self::SOURCE_UNASSIGNED => 'Belum ada petugas',
    ];

    public const END_REASONS = [
        'reassigned' => 'Dipindahkan ke petugas lain',
        'village_pic_changed' => 'PIC desa diganti',
        'excluded' => 'Dikeluarkan dari daftar',
        'next_period' => 'Masuk daftar periode berikutnya',
    ];

    /** Status tindak lanjut penagihan (BUKAN status billing). */
    public const VISIT_STATUSES = [
        'not_visited' => 'Belum dikunjungi',
        'visited' => 'Sudah dikunjungi',
        'collected' => 'Berhasil ditagih',
        'partial' => 'Membayar sebagian',
        'unable' => 'Belum bisa membayar',
        'not_home' => 'Tidak berada di tempat',
        'extension' => 'Meminta perpanjangan waktu',
        'admin_followup' => 'Perlu tindak lanjut admin',
    ];

    protected $fillable = [
        'billing_period_id', 'customer_id', 'customer_service_id', 'collector_user_id', 'team_id', 'source',
        'village_key', 'village_name', 'responsibility_amount', 'last_visit_status', 'last_visit_at',
        'assigned_at', 'ended_at', 'end_reason', 'notes', 'assigned_by', 'ended_by',
    ];

    protected $casts = [
        'responsibility_amount' => 'decimal:2',
        'assigned_at' => 'datetime',
        'ended_at' => 'datetime',
        'last_visit_at' => 'datetime',
    ];

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('ended_at');
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(BillingPeriod::class, 'billing_period_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(CustomerService::class, 'customer_service_id');
    }

    public function collector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'collector_user_id');
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(CollectionTeam::class, 'team_id');
    }

    public function assigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    public function billings(): BelongsToMany
    {
        return $this->belongsToMany(Billing::class, 'collection_assignment_billings', 'assignment_id', 'billing_id')
            ->withPivot('outstanding_snapshot');
    }

    public function visits(): HasMany
    {
        return $this->hasMany(CollectionVisit::class, 'assignment_id');
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(CollectionReceipt::class, 'assignment_id');
    }

    public function isActive(): bool
    {
        return $this->ended_at === null;
    }

    public function visitLabel(): string
    {
        return self::VISIT_STATUSES[$this->last_visit_status] ?? $this->last_visit_status;
    }
}
