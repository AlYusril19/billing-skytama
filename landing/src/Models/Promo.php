<?php

namespace Landing\Models;

use App\Models\ServicePackage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Landing\Models\Concerns\LandingContent;

/**
 * Promo paket internet. Paket dirujuk dari Billing (service_packages);
 * promo TIDAK mengubah harga — harga tetap dari Billing.
 */
class Promo extends Model
{
    use LandingContent;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_ARCHIVED = 'archived';

    public const STATUSES = [
        self::STATUS_DRAFT => 'Draft',
        self::STATUS_ACTIVE => 'Aktif',
        self::STATUS_ARCHIVED => 'Arsip',
    ];

    protected $table = 'landing_promos';

    protected $fillable = ['title', 'slug', 'description', 'image', 'starts_at', 'ends_at', 'status'];

    protected $casts = [
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
    ];

    public function packages(): BelongsToMany
    {
        return $this->belongsToMany(ServicePackage::class, 'landing_promo_package', 'landing_promo_id', 'service_package_id');
    }

    /** Berjalan sekarang: status aktif & dalam periode. */
    public function isRunning(?\DateTimeInterface $now = null): bool
    {
        $now ??= now();

        return $this->status === self::STATUS_ACTIVE
            && $this->starts_at <= $now
            && ($this->ends_at === null || $this->ends_at >= $now);
    }

    public function periodLabel(): string
    {
        if ($this->status !== self::STATUS_ACTIVE) {
            return self::STATUSES[$this->status] ?? $this->status;
        }
        if ($this->starts_at->isFuture()) {
            return 'Terjadwal';
        }
        if ($this->ends_at && $this->ends_at->isPast()) {
            return 'Berakhir';
        }

        return 'Berjalan';
    }
}
