<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Rating pelanggan semu 1–10 (tabel turunan, ditulis hanya oleh
 * App\Services\Customer\CustomerRatingService). Lihat config/rating.php.
 */
class CustomerRating extends Model
{
    public const TIER_HIGH = 'high';

    public const TIER_MEDIUM = 'medium';

    public const TIER_LOW = 'low';

    public const TIERS = [
        self::TIER_HIGH => 'Prioritas tinggi',
        self::TIER_MEDIUM => 'Prioritas sedang',
        self::TIER_LOW => 'Prioritas rendah',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'score' => 'integer',
            'score_raw' => 'decimal:2',
            'raffle_eligible' => 'boolean',
            'tenure_months' => 'integer',
            'overdue_count' => 'integer',
            'overdue_amount' => 'decimal:2',
            'outstanding_amount' => 'decimal:2',
            'components' => 'array',
            'calculated_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(CustomerService::class, 'customer_service_id');
    }

    public function tierLabel(): string
    {
        return self::TIERS[$this->tier] ?? $this->tier;
    }
}
