<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Riwayat ubah paket layanan (upgrade / downgrade / ganti harga). */
class ServicePackageChange extends Model
{
    protected $table = 'service_package_changes';

    public const DIRECTION_UPGRADE = 'upgrade';

    public const DIRECTION_DOWNGRADE = 'downgrade';

    public const DIRECTION_CHANGE = 'change'; // harga sama, paket lain

    public const DIRECTIONS = [
        self::DIRECTION_UPGRADE => 'Upgrade',
        self::DIRECTION_DOWNGRADE => 'Downgrade',
        self::DIRECTION_CHANGE => 'Ganti paket',
    ];

    public const STATUS_SCHEDULED = 'scheduled';

    public const STATUS_APPLIED = 'applied';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [
        self::STATUS_SCHEDULED => 'Terjadwal',
        self::STATUS_APPLIED => 'Berlaku',
        self::STATUS_CANCELLED => 'Dibatalkan',
    ];

    protected $fillable = [
        'customer_service_id', 'customer_id', 'from_package_id', 'to_package_id',
        'from_package_name', 'to_package_name', 'from_speed', 'to_speed', 'from_price', 'to_price',
        'from_breakdown', 'to_breakdown', 'direction',
        'effective_date', 'status', 'applied_at', 'billing_adjustments', 'notes',
        'created_by', 'cancelled_by', 'cancelled_at',
    ];

    protected $casts = [
        'from_price' => 'decimal:2',
        'to_price' => 'decimal:2',
        'effective_date' => 'date',
        'applied_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'billing_adjustments' => 'array',
        'from_breakdown' => 'array',
        'to_breakdown' => 'array',
    ];

    public function service()
    {
        return $this->belongsTo(CustomerService::class, 'customer_service_id')->withTrashed();
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function fromPackage()
    {
        return $this->belongsTo(ServicePackage::class, 'from_package_id');
    }

    public function toPackage()
    {
        return $this->belongsTo(ServicePackage::class, 'to_package_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isScheduled(): bool
    {
        return $this->status === self::STATUS_SCHEDULED;
    }

    public function directionLabel(): string
    {
        return self::DIRECTIONS[$this->direction] ?? $this->direction;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }
}
