<?php

namespace Landing\Models\Concerns;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasAuditUsers;
use Illuminate\Support\Facades\Storage;
use Landing\Services\SiteContent;

/**
 * Perilaku bersama konten landing:
 * - audit trail modul "landing" (trait Billing yang sudah ada),
 * - created_by / updated_by otomatis dari user yang login,
 * - cache konten publik dibuang setiap ada perubahan,
 * - URL publik gambar.
 */
trait LandingContent
{
    use Auditable, HasAuditUsers;

    public const AUDIT_MODULE = 'landing';

    public static function bootLandingContent(): void
    {
        static::creating(function ($model) {
            if ($model->tracksAuditUsers()) {
                $model->created_by ??= auth()->id();
            }
        });
        static::saving(function ($model) {
            if ($model->tracksAuditUsers() && auth()->check()) {
                $model->updated_by = auth()->id();
            }
        });

        foreach (['saved', 'deleted'] as $event) {
            static::$event(fn () => SiteContent::flush());
        }
        if (method_exists(static::class, 'restored')) {
            static::restored(fn () => SiteContent::flush());
        }
    }

    /** Tabel punya kolom created_by / updated_by. */
    public function tracksAuditUsers(): bool
    {
        return true;
    }

    public function getImageUrlAttribute(): ?string
    {
        return self::publicUrl($this->image ?? null);
    }

    public static function publicUrl(?string $path): ?string
    {
        if (blank($path)) {
            return null;
        }

        if (str_starts_with($path, 'http') || str_starts_with($path, 'data:image/')) {
            return $path;
        }

        // Disk public: URL mengikuti host yang sedang dibuka (domain billing atau LANDING_DOMAIN,
        // keduanya melayani folder public/ yang sama), bukan APP_URL.
        return config('landing.upload.disk') === 'public'
            ? asset('storage/'.ltrim($path, '/'))
            : Storage::disk(config('landing.upload.disk'))->url($path);
    }
}
