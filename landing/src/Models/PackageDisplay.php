<?php

namespace Landing\Models;

use App\Models\ServicePackage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Landing\Models\Concerns\LandingContent;

/**
 * Info pemasaran & status publikasi paket di landing page.
 *
 * Nama, kecepatan & harga TIDAK disimpan di sini — selalu dibaca dari
 * Billing (service_packages). Status di sini hanya untuk publikasi website
 * dan tidak pernah mengubah paket / layanan pelanggan di Billing.
 */
class PackageDisplay extends Model
{
    use LandingContent;

    /** Belum dipublikasikan (default untuk paket baru di Billing). */
    public const STATUS_HIDDEN = 'hidden';

    /** Tampil di katalog & bisa dipilih di form daftar. */
    public const STATUS_ACTIVE = 'active';

    /** Tidak ditawarkan ke calon pelanggan baru; pelanggan lama tetap jalan di Billing. */
    public const STATUS_ARCHIVED = 'archived';

    public const STATUSES = [
        self::STATUS_HIDDEN => 'Belum tampil',
        self::STATUS_ACTIVE => 'Aktif',
        self::STATUS_ARCHIVED => 'Arsip',
    ];

    protected $table = 'landing_package_displays';

    protected $fillable = [
        'service_package_id', 'status', 'slug', 'tagline', 'badge',
        'highlights', 'facilities', 'usage_note', 'extra_info', 'sort_order',
    ];

    protected $casts = [
        'highlights' => 'array',
        'facilities' => 'array',
        'sort_order' => 'integer',
    ];

    public function package(): BelongsTo
    {
        return $this->belongsTo(ServicePackage::class, 'service_package_id');
    }
}
