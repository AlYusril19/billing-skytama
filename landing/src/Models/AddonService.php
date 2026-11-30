<?php

namespace Landing\Models;

use Illuminate\Database\Eloquent\Model;
use Landing\Models\Concerns\LandingContent;

/**
 * Katalog layanan tambahan (CCTV, hosting, dedicated, dll.).
 * Hanya informasi — tidak terhubung ke billing/transaksi. Pengunjung
 * diarahkan ke WhatsApp Admin atau Sales.
 */
class AddonService extends Model
{
    use LandingContent;

    public const TARGETS = ['admin' => 'Admin', 'sales' => 'Sales'];

    /** Saran kategori (admin bebas mengetik kategori lain). */
    public const CATEGORY_SUGGESTIONS = ['Jaringan & Internet', 'Keamanan', 'Website & Hosting', 'Instalasi', 'Lainnya'];

    protected $table = 'landing_addon_services';

    protected $fillable = [
        'name', 'slug', 'category', 'summary', 'description', 'image',
        'contact_target', 'button_label', 'contact_message', 'sort_order', 'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function getRouteKeyName(): string
    {
        return 'id';
    }
}
