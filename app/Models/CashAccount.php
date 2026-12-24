<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/** Kas tunai perusahaan (Cash Finance, Kas Brankas): penerima uang tunai & sumber uang keluar tunai. */
class CashAccount extends Model
{
    protected $fillable = ['name', 'is_active', 'is_default', 'sort_order'];

    protected $casts = ['is_active' => 'boolean', 'is_default' => 'boolean', 'sort_order' => 'integer'];

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** @return Collection<int, self> kas aktif + (opsional) kas yang sedang dipakai */
    public static function options(?int $keepId = null): Collection
    {
        return static::query()
            ->where(fn ($q) => $q->where('is_active', true)->when($keepId, fn ($q) => $q->orWhere('id', $keepId)))
            ->orderBy('sort_order')->orderBy('id')->get();
    }

    /** Kas bawaan untuk tunai yang tidak memilih kas (kasir loket, APK, API lama). */
    public static function defaultId(): ?int
    {
        return static::query()->active()->orderByDesc('is_default')->orderBy('sort_order')->orderBy('id')->value('id');
    }
}
