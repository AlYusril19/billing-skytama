<?php

namespace Landing\Http;

use Landing\Models\AddonService;
use Landing\Models\Banner;
use Landing\Models\GalleryItem;
use Landing\Models\Post;
use Landing\Models\Promo;
use Landing\Support\RichText;

/**
 * Bentuk JSON konten landing (API publik & admin). Admin mendapat kolom
 * tambahan (status, urutan, jadwal) lewat parameter $admin.
 */
final class Present
{
    public static function banner(Banner $b, bool $admin = false): array
    {
        return [
            'id' => $b->id,
            'title' => $b->title,
            'subtitle' => $b->subtitle,
            'image_url' => $b->image_url,
            'button_label' => $b->button_label,
            'button_url' => $b->button_url,
        ] + ($admin ? [
            'sort_order' => $b->sort_order,
            'is_active' => $b->is_active,
            'starts_at' => $b->starts_at?->toIso8601String(),
            'ends_at' => $b->ends_at?->toIso8601String(),
            'schedule' => $b->scheduleLabel(),
        ] : []);
    }

    public static function service(AddonService $s, ?string $whatsappUrl = null, bool $admin = false): array
    {
        return [
            'id' => $s->id,
            'name' => $s->name,
            'slug' => $s->slug,
            'category' => $s->category,
            'summary' => $s->summary,
            'description' => $s->description,
            'description_html' => (string) RichText::render($s->description),
            'image_url' => $s->image_url,
            'contact_target' => $s->contact_target,
            'button_label' => $s->button_label ?: 'Hubungi '.(AddonService::TARGETS[$s->contact_target] ?? 'Admin'),
            'whatsapp_url' => $whatsappUrl,
        ] + ($admin ? ['contact_message' => $s->contact_message, 'sort_order' => $s->sort_order, 'is_active' => $s->is_active] : []);
    }

    public static function post(Post $p, bool $withBody = false, bool $admin = false): array
    {
        return [
            'id' => $p->id,
            'title' => $p->title,
            'slug' => $p->slug,
            'category' => $p->category,
            'category_label' => Post::CATEGORIES[$p->category] ?? $p->category,
            'excerpt' => $p->summary(),
            'image_url' => $p->image_url,
            'published_at' => $p->published_at?->toIso8601String(),
            'event_date' => $p->event_date?->toDateString(),
            'event_location' => $p->event_location,
        ] + ($withBody ? ['body' => $p->body, 'body_html' => $p->bodyHtml(), 'paragraphs' => $p->paragraphs()] : [])
          + ($admin ? ['status' => $p->status, 'raw_excerpt' => $p->excerpt] : []);
    }

    public static function gallery(GalleryItem $g, bool $admin = false): array
    {
        return [
            'id' => $g->id,
            'title' => $g->title,
            'description' => $g->description,
            'category' => $g->category,
            'image_url' => $g->image_url,
        ] + ($admin ? ['sort_order' => $g->sort_order, 'is_active' => $g->is_active, 'archived' => $g->trashed()] : []);
    }

    public static function promo(Promo $p, array $packages = [], bool $admin = false): array
    {
        return [
            'id' => $p->id,
            'title' => $p->title,
            'slug' => $p->slug,
            'description' => $p->description,
            'description_html' => (string) RichText::render($p->description),
            'image_url' => $p->image_url,
            'starts_at' => $p->starts_at?->toIso8601String(),
            'ends_at' => $p->ends_at?->toIso8601String(),
            'packages' => $packages,
        ] + ($admin ? ['status' => $p->status, 'period' => $p->periodLabel()] : []);
    }

    /** Paket untuk publik: buang sort_order internal. */
    public static function package(array $package): array
    {
        unset($package['sort_order']);

        return $package;
    }
}
