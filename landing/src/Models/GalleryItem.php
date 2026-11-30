<?php

namespace Landing\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Landing\Models\Concerns\LandingContent;

/** Foto dokumentasi. Soft delete = arsip (bisa dipulihkan). */
class GalleryItem extends Model
{
    use LandingContent, SoftDeletes;

    public const CATEGORY_SUGGESTIONS = [
        'Infrastruktur Jaringan',
        'Instalasi Pelanggan',
        'Tower dan Radio',
        'Kegiatan Perusahaan',
        'Dokumentasi Lainnya',
    ];

    protected $table = 'landing_gallery_items';

    protected $fillable = ['title', 'description', 'category', 'image', 'sort_order', 'is_active'];

    protected $casts = [
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];
}
