<?php

namespace Landing\Models;

use Illuminate\Database\Eloquent\Model;
use Landing\Models\Concerns\LandingContent;

/** Slider / banner hero landing page. */
class Banner extends Model
{
    use LandingContent;

    protected $table = 'landing_banners';

    protected $fillable = [
        'title', 'subtitle', 'image', 'button_label', 'button_url',
        'sort_order', 'is_active', 'starts_at', 'ends_at',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'sort_order' => 'integer',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
    ];

    /** Tampil sekarang: aktif & dalam periode tayang (bila diisi). */
    public function isLive(?\DateTimeInterface $now = null): bool
    {
        $now ??= now();

        return $this->is_active
            && ($this->starts_at === null || $this->starts_at <= $now)
            && ($this->ends_at === null || $this->ends_at >= $now);
    }

    public function scheduleLabel(): string
    {
        if (! $this->is_active) {
            return 'Nonaktif';
        }
        if ($this->starts_at && $this->starts_at->isFuture()) {
            return 'Terjadwal';
        }
        if ($this->ends_at && $this->ends_at->isPast()) {
            return 'Selesai';
        }

        return 'Tayang';
    }
}
