<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Kompensasi pelanggan (gangguan / diskon).
 *
 * pending → approved → applied (seluruh nominal sudah memotong tagihan),
 * atau cancelled. Hanya kompensasi approved/applied yang memotong tagihan
 * (lewat compensation_applications → billings.discount).
 */
class CustomerCompensation extends Model
{
    protected $table = 'customer_compensations';

    public const METHOD_DOWNTIME = 'downtime';

    public const METHOD_PERCENTAGE = 'percentage';

    public const METHODS = [
        self::METHOD_DOWNTIME => 'Berdasarkan downtime',
        self::METHOD_PERCENTAGE => 'Berdasarkan persentase',
    ];

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_APPLIED = 'applied';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [
        self::STATUS_PENDING => 'Menunggu persetujuan',
        self::STATUS_APPROVED => 'Disetujui',
        self::STATUS_APPLIED => 'Sudah memotong tagihan',
        self::STATUS_CANCELLED => 'Dibatalkan',
    ];

    /** Status yang dihitung untuk pencegahan kompensasi ganda. */
    public const ACTIVE_STATUSES = [self::STATUS_PENDING, self::STATUS_APPROVED, self::STATUS_APPLIED];

    protected $fillable = [
        'compensation_number', 'customer_id', 'customer_service_id', 'billing_period_id',
        'method', 'downtime_start', 'downtime_end', 'downtime_minutes',
        'cycle_start', 'cycle_end', 'cycle_minutes', 'percentage', 'base_price',
        'amount', 'applied_amount', 'status', 'reason', 'calculation', 'group_key',
        'created_by', 'approved_by', 'approved_at', 'cancelled_by', 'cancelled_at', 'cancel_reason',
    ];

    protected $casts = [
        'downtime_start' => 'datetime',
        'downtime_end' => 'datetime',
        'cycle_start' => 'date',
        'cycle_end' => 'date',
        'percentage' => 'decimal:2',
        'base_price' => 'decimal:2',
        'amount' => 'decimal:2',
        'applied_amount' => 'decimal:2',
        'calculation' => 'array',
        'approved_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(CustomerService::class, 'customer_service_id')->withTrashed();
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(BillingPeriod::class, 'billing_period_id')->withTrashed();
    }

    public function applications(): HasMany
    {
        return $this->hasMany(CompensationApplication::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function remainingAmount(): float
    {
        return max(0, round((float) $this->amount - (float) $this->applied_amount, 2));
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function methodLabel(): string
    {
        return self::METHODS[$this->method] ?? $this->method;
    }

    /** Durasi downtime yang mudah dibaca, mis. "2 hari 3 jam 15 menit". */
    public function downtimeLabel(): ?string
    {
        if ($this->downtime_minutes === null) {
            return null;
        }

        $minutes = (int) $this->downtime_minutes;
        $parts = array_filter([
            intdiv($minutes, 1440) ? intdiv($minutes, 1440).' hari' : null,
            intdiv($minutes % 1440, 60) ? intdiv($minutes % 1440, 60).' jam' : null,
            $minutes % 60 ? ($minutes % 60).' menit' : null,
        ]);

        return $parts ? implode(' ', $parts) : '0 menit';
    }
}
