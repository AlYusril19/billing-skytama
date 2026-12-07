<?php

namespace Landing\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Landing\Models\Concerns\LandingContent;
use Landing\Support\RichText;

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
        return $this->excerpt ?: Str::limit((string) preg_replace('/\s+/', ' ', RichText::plainText($this->body)), $limit);
    }

    /** Paragraf isi berita dalam teks polos (untuk API / klien non-HTML). */
    public function paragraphs(): array
    {
        return RichText::paragraphs($this->body);
    }

    /** Isi berita sebagai HTML aman (konten editor disanitasi; teks lama jadi paragraf). */
    public function bodyHtml(): string
    {
        return (string) RichText::render($this->body);
    }
}
