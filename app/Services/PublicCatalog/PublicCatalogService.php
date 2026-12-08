<?php

namespace App\Services\PublicCatalog;

use App\Models\ServicePackage;
use App\Services\Configuration\ConfigurationService;
use Illuminate\Support\Facades\Cache;

/**
 * Data Billing yang aman untuk publik (Phase 13): profil perusahaan dan paket
 * internet yang sedang dijual. Dipakai API publik `/api/v1/public/*` dan modul
 * landing page — satu sumber, bentuk data sama.
 *
 * Hanya field publik yang dikeluarkan (tanpa audit, pembuat, jumlah pelanggan).
 * Cache singkat (60 detik) agar perubahan harga di Billing cepat tampil.
 */
class PublicCatalogService
{
    public const CACHE_SECONDS = 60;

    /** Key konfigurasi group "company" yang boleh tampil ke publik. */
    private const COMPANY_KEYS = [
        'name' => 'company_name',
        'short_name' => 'company_short_name',
        'address' => 'company_address',
        'phone' => 'company_phone',
        'email' => 'company_email',
        'logo' => 'company_logo',
    ];

    public function __construct(private ConfigurationService $config) {}

    /** @return array{name: ?string, short_name: ?string, address: ?string, phone: ?string, email: ?string, logo: ?string} */
    public function company(): array
    {
        $company = Cache::remember('public-catalog:company', self::CACHE_SECONDS, function () {
            $company = [];
            foreach (self::COMPANY_KEYS as $field => $key) {
                $value = trim((string) $this->config->get($key, ''));
                $company[$field] = $value === '' ? null : $value;
            }

            return $company;
        });

        // Dibentuk di luar cache supaya host URL mengikuti domain yang sedang dibuka (billing / landing).
        $company['logo'] = self::logoUrl($company['logo'] ?? null);

        return $company;
    }

    /**
     * Logo yang diunggah lewat Konfigurasi tersimpan sebagai path disk public
     * (mis. "configurations/abc.png") → URL /storage/...; URL absolut dipakai apa adanya.
     */
    public static function logoUrl(?string $value): ?string
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        if (preg_match('#^(https?:)?//#i', $value) || str_starts_with($value, 'data:')) {
            return $value;
        }

        $path = ltrim($value, '/');

        return asset(str_starts_with($path, 'storage/') ? $path : 'storage/'.$path);
    }

    /**
     * Paket aktif dari katalog aktif, urut harga termurah.
     *
     * @return list<array<string, mixed>>
     */
    public function packages(): array
    {
        return Cache::remember('public-catalog:packages', self::CACHE_SECONDS, fn () => ServicePackage::query()
            ->with('catalog:id,name,is_active')
            ->where('is_active', true)
            ->whereHas('catalog', fn ($q) => $q->where('is_active', true)->withoutMitra())
            ->orderBy('monthly_price')
            ->orderBy('name')
            ->get()
            ->map(fn (ServicePackage $p) => self::present($p))
            ->all());
    }

    /** @return array<string, mixed>|null */
    public function package(int $id): ?array
    {
        foreach ($this->packages() as $package) {
            if ($package['id'] === $id) {
                return $package;
            }
        }

        return null;
    }

    public static function forget(): void
    {
        Cache::forget('public-catalog:company');
        Cache::forget('public-catalog:packages');
    }

    /** @return array<string, mixed> */
    private static function present(ServicePackage $p): array
    {
        return [
            'id' => $p->id,
            'code' => $p->package_code,
            'name' => $p->name,
            'catalog' => $p->catalog?->name,
            'download_speed' => $p->download_speed,
            'upload_speed' => $p->upload_speed,
            'monthly_price' => (float) $p->monthly_price,
            'installation_fee' => (float) $p->installation_fee,
            'description' => $p->description,
        ];
    }
}
