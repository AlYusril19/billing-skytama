<?php

namespace Landing\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Landing\Models\AddonService;
use Landing\Models\Banner;
use Landing\Models\GalleryItem;
use Landing\Models\PackageDisplay;
use Landing\Models\Post;
use Landing\Models\Promo;
use Landing\Support\LandingSettings;
use Landing\Support\RichText;
use Landing\Support\WhatsAppLink;

/**
 * Data untuk situs publik & API konten publik.
 *
 * Baris konten di-cache (config landing.cache_seconds) dan cache dibuang
 * setiap admin menyimpan (trait LandingContent). Syarat waktu (periode
 * banner/promo, tanggal publikasi) dihitung saat request, bukan saat cache
 * dibuat, jadi jadwal tetap tepat walau dari cache.
 *
 * Paket: gabungan data Billing (nama, kecepatan, harga — selalu dari Billing)
 * dengan info pemasaran landing. Paket hanya tampil bila aktif di Billing
 * DAN berstatus "active" di landing.
 */
class SiteContent
{
    private const KEYS = ['landing:banners', 'landing:services', 'landing:gallery', 'landing:promos', 'landing:displays', 'landing:posts-latest'];

    public function __construct(
        private BillingData $billing,
        private LandingSettings $settings,
    ) {}

    public static function flush(): void
    {
        foreach (self::KEYS as $key) {
            Cache::forget($key);
        }
        Cache::forget(LandingSettings::CACHE_KEY);
    }

    public function settings(): LandingSettings
    {
        return $this->settings;
    }

    public function company(): array
    {
        $company = $this->billing->company();
        $company['brand'] = strtoupper($company['short_name'] ?: ($company['name'] ?: 'SKYTAMA'));

        return $company;
    }

    /** Nomor WA tujuan: pengaturan landing, fallback telepon perusahaan di Billing. */
    public function whatsappNumber(string $target = 'admin'): ?string
    {
        $number = $target === 'sales' ? ($this->settings->get('whatsapp_sales') ?: $this->settings->get('whatsapp_admin')) : $this->settings->get('whatsapp_admin');

        return $number ?: $this->company()['phone'];
    }

    /** Link WA tombol "Hubungi" layanan tambahan (Admin / Sales sesuai pengaturan layanan). */
    public function serviceWhatsAppUrl(AddonService $service): ?string
    {
        $brand = $this->company()['brand'];

        return WhatsAppLink::to(
            $this->whatsappNumber($service->contact_target),
            $service->contact_message ?: "Halo {$brand}, saya tertarik dengan layanan {$service->name}. Mohon informasinya."
        );
    }

    /** Link WA umum ke Admin. */
    public function adminWhatsAppUrl(?string $message = null): ?string
    {
        return WhatsAppLink::to($this->whatsappNumber('admin'), $message ?? 'Halo Admin '.$this->company()['brand'].', saya ingin bertanya tentang layanan internet.');
    }

    public function portalUrl(): string
    {
        // Default: host yang sedang dibuka (domain landing & Billing melayani route portal yang sama),
        // bukan APP_URL yang bisa berbeda dari alamat yang dipakai pengunjung (IP LAN, port dev).
        return config('landing.portal_url') ?: route('portal.login');
    }

    /** @return Collection<int, Banner> */
    public function banners(): Collection
    {
        return $this->remember('landing:banners', fn () => Banner::where('is_active', true)->orderBy('sort_order')->orderByDesc('id')->get())
            ->filter(fn (Banner $b) => $b->isLive())->values();
    }

    /** @return Collection<int, AddonService> */
    public function services(): Collection
    {
        return $this->remember('landing:services', fn () => AddonService::where('is_active', true)->orderBy('sort_order')->orderBy('name')->get());
    }

    /** @return Collection<int, Post> */
    public function latestPosts(int $limit = 3): Collection
    {
        return $this->remember('landing:posts-latest', fn () => Post::where('status', Post::STATUS_PUBLISHED)->whereNotNull('published_at')->orderByDesc('published_at')->limit(12)->get())
            ->filter(fn (Post $p) => $p->isVisible())->take($limit)->values();
    }

    /** @return Collection<int, GalleryItem> */
    public function gallery(): Collection
    {
        return $this->remember('landing:gallery', fn () => GalleryItem::where('is_active', true)->orderBy('sort_order')->orderByDesc('id')->get());
    }

    /**
     * Paket yang ditawarkan ke calon pelanggan baru.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function packages(): Collection
    {
        $billing = $this->billing->packages();
        $promos = $this->runningPromos();

        return $this->displays()
            ->filter(fn (PackageDisplay $d) => $d->status === PackageDisplay::STATUS_ACTIVE && isset($billing[$d->service_package_id]))
            ->map(fn (PackageDisplay $d) => $this->presentPackage($d, $billing[$d->service_package_id], $promos))
            ->sortBy([['sort_order', 'asc'], ['monthly_price', 'asc']])
            ->values();
    }

    /** @return array<string, mixed>|null */
    public function package(string $slug): ?array
    {
        return $this->packages()->firstWhere('slug', $slug);
    }

    /**
     * Promo yang sedang berjalan beserta paketnya yang masih ditawarkan.
     *
     * @return Collection<int, array{promo: Promo, packages: Collection}>
     */
    public function promos(): Collection
    {
        $packages = $this->packages()->keyBy('id');

        return $this->runningPromos()
            ->map(fn (Promo $promo) => [
                'promo' => $promo,
                'packages' => $promo->packages->map(fn ($p) => $packages->get($p->id))->filter()->values(),
            ])
            ->filter(fn (array $row) => $row['packages']->isNotEmpty())
            ->values();
    }

    /** @return array{promo: Promo, packages: Collection}|null */
    public function promo(string $slug): ?array
    {
        return $this->promos()->first(fn (array $row) => $row['promo']->slug === $slug);
    }

    /**
     * Paket untuk pratinjau admin: info pemasaran dari $display (boleh belum disimpan),
     * data Billing tetap dari Billing. null bila paket tidak aktif di Billing.
     *
     * @return array<string, mixed>|null
     */
    public function previewPackage(PackageDisplay $display): ?array
    {
        $billing = $this->billing->packages();

        return isset($billing[$display->service_package_id])
            ? $this->presentPackage($display, $billing[$display->service_package_id], $this->runningPromos())
            : null;
    }

    /** @return Collection<int, PackageDisplay> */
    private function displays(): Collection
    {
        return $this->remember('landing:displays', fn () => PackageDisplay::all());
    }

    /** @return Collection<int, Promo> */
    private function runningPromos(): Collection
    {
        return $this->remember('landing:promos', fn () => Promo::with('packages:id')->where('status', Promo::STATUS_ACTIVE)->orderBy('starts_at')->get())
            ->filter(fn (Promo $p) => $p->isRunning())->values();
    }

    /** @param  Collection<int, Promo>  $promos */
    private function presentPackage(PackageDisplay $display, array $billing, Collection $promos): array
    {
        $promo = $promos->first(fn (Promo $p) => $p->packages->contains('id', $display->service_package_id));

        return $billing + [
            'slug' => $display->slug,
            'tagline' => $display->tagline,
            'badge' => $display->badge,
            'highlights' => array_values(array_filter($display->highlights ?? [])),
            'facilities' => array_values(array_filter($display->facilities ?? [])),
            'usage_note' => $display->usage_note,
            'extra_info' => $display->extra_info,
            'extra_info_html' => (string) RichText::render($display->extra_info),
            'sort_order' => $display->sort_order,
            'promo' => $promo ? ['title' => $promo->title, 'slug' => $promo->slug, 'ends_at' => $promo->ends_at?->toIso8601String()] : null,
        ];
    }

    private function remember(string $key, \Closure $callback): Collection
    {
        return Cache::remember($key, (int) config('landing.cache_seconds'), $callback);
    }
}
