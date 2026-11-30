<?php

namespace Landing\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Landing\Models\Concerns\LandingContent;

/** Berita, acara, dan info karir perusahaan. */
class Post extends Model
{
    use LandingContent;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_ARCHIVED = 'archived';

    public const STATUSES = [
        self::STATUS_DRAFT => 'Draft',
        self::STATUS_PUBLISHED => 'Dipublikasikan',
        self::STATUS_ARCHIVED => 'Arsip',
    ];

    public const CATEGORIES = [
        'berita' => 'Berita',
        'acara' => 'Acara',
        'karir' => 'Karir',
        'info' => 'Informasi',
    ];

    protected $table = 'landing_posts';

    protected $fillable = [
        'title', 'slug', 'category', 'excerpt', 'body', 'image',
        'status', 'published_at', 'event_date', 'event_location',
    ];

    protected $casts = [
        'published_at' => 'datetime',
        'event_date' => 'date',
    ];

    /** Sudah dipublikasikan dan tanggal publikasinya sudah lewat. */
    public function scopeVisible(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PUBLISHED)
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now());
    }

    public function isVisible(): bool
    {
        return $this->status === self::STATUS_PUBLISHED
            && $this->published_at !== null
            && $this->published_at <= now();
    }

    public function summary(int $limit = 160): string
    {
        return $this->excerpt ?: Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags($this->body))), $limit);
    }

    /** Paragraf isi berita (teks biasa, dipisah baris kosong). Di-escape saat ditampilkan. */
    public function paragraphs(): array
    {
        return array_values(array_filter(array_map('trim', preg_split("/\R{2,}/", (string) $this->body))));
    }
}
