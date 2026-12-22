<?php

namespace App\Services\Cashier;

use App\Models\CashierOffice;
use App\Models\CashierReceipt;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/**
 * Kunci lokasi kasir magang (role `kasir-magang`): pembayaran tunai hanya lewat APK dari dalam radius
 * kantor aktif. Akun kasir lain bebas lokasi. Web tidak dicek di sini karena akun magang tidak bisa
 * membukanya (EnsureGudangSessionValid). Belum ada kantor aktif = magang tidak bisa melayani.
 *
 * Aturan: jarak ke titik kantor ≤ radius kantor, akurasi GPS ≤ MAX_ACCURACY meter, dan lokasi
 * bukan lokasi palsu (mock location, dilaporkan APK). Lokasi tiap transaksi masuk log audit.
 */
class CashierGeofenceService
{
    public const MAX_ACCURACY = 100; // meter

    public const RADIUS_MIN = 10;

    public const RADIUS_MAX = 5000;

    private const CACHE_KEY = 'cashier-offices-active';

    public function __construct(private AuditLogger $audit) {}

    /** @return Collection<int, CashierOffice> */
    public function activeOffices(): Collection
    {
        return Cache::remember(self::CACHE_KEY, 600, fn () => CashierOffice::query()->where('is_active', true)->orderBy('name')->get());
    }

    public function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    public function appliesTo(User $user): bool
    {
        return $user->isMobileOnly();
    }

    /** Aturan validasi field lokasi (semua opsional; wajib-tidaknya diputuskan evaluate()). */
    public static function rules(): array
    {
        return [
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'mocked' => ['nullable', 'boolean'],
        ];
    }

    /**
     * Hasil cek lokasi. allowed=true juga saat kunci tidak berlaku (required=false).
     *
     * @param  array{latitude?:mixed, longitude?:mixed, accuracy?:mixed, mocked?:mixed}  $loc
     */
    public function evaluate(User $user, array $loc): array
    {
        if (! $this->appliesTo($user)) {
            return ['required' => false, 'allowed' => true, 'reason' => null, 'message' => null, 'office' => null, 'distance_m' => null, 'accuracy_m' => null];
        }

        $lat = $loc['latitude'] ?? null;
        $lng = $loc['longitude'] ?? null;
        $acc = isset($loc['accuracy']) && $loc['accuracy'] !== '' ? (int) round((float) $loc['accuracy']) : null;
        $base = ['required' => true, 'allowed' => false, 'office' => null, 'distance_m' => null, 'accuracy_m' => $acc];

        if ($this->activeOffices()->isEmpty()) {
            return $base + ['reason' => 'no_office', 'message' => 'Kantor Kasir belum diatur. Minta admin menambahkannya di web (Sistem → Kantor Kasir).'];
        }
        if ($lat === null || $lng === null || $lat === '' || $lng === '') {
            return $base + ['reason' => 'no_location', 'message' => 'Lokasi belum terbaca. Nyalakan GPS/lokasi dan izinkan aplikasi membaca lokasi, lalu coba lagi.'];
        }
        if (filter_var($loc['mocked'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            return $base + ['reason' => 'mocked', 'message' => 'Terdeteksi lokasi palsu (aplikasi pengubah lokasi). Matikan aplikasi tersebut untuk melayani kasir.'];
        }

        $nearest = null;
        $nearestDistance = null;
        foreach ($this->activeOffices() as $office) {
            $d = self::distance((float) $lat, (float) $lng, $office->latitude, $office->longitude);
            if ($nearestDistance === null || $d - $office->radius_m < $nearestDistance - $nearest->radius_m) {
                $nearest = $office;
                $nearestDistance = $d;
            }
        }
        $distance = (int) round($nearestDistance);
        $base['office'] = ['id' => $nearest->id, 'name' => $nearest->name, 'radius_m' => $nearest->radius_m];
        $base['distance_m'] = $distance;

        if ($acc !== null && $acc > self::MAX_ACCURACY) {
            return $base + ['reason' => 'low_accuracy', 'message' => "Sinyal GPS kurang akurat (±{$acc} m). Pindah ke dekat jendela/luar ruangan sebentar, lalu coba lagi."];
        }
        if ($distance > $nearest->radius_m) {
            return $base + ['reason' => 'outside', 'message' => "Anda di luar area kantor. Jarak ke {$nearest->name} ".self::human($distance)." (batas {$nearest->radius_m} m). Kasir hanya bisa dilayani di kantor."];
        }

        return ['allowed' => true, 'reason' => null, 'message' => null] + $base;
    }

    /**
     * Tolak (422, field `location`) bila kasir di luar area; penolakan dicatat di audit.
     *
     * @return array hasil evaluate() untuk dicatat bersama transaksi
     */
    public function assertAllowed(User $user, array $loc, string $channel): array
    {
        $result = $this->evaluate($user, $loc);
        if (! $result['allowed']) {
            $this->audit->record('cashier.location_rejected', 'payments', null, null, [
                'channel' => $channel,
                'reason' => $result['reason'],
                'office' => $result['office']['name'] ?? null,
                'distance_m' => $result['distance_m'],
                'accuracy_m' => $result['accuracy_m'],
                'latitude' => isset($loc['latitude']) ? (float) $loc['latitude'] : null,
                'longitude' => isset($loc['longitude']) ? (float) $loc['longitude'] : null,
            ], 'Pembayaran kasir ditolak: '.$result['message']);

            throw ValidationException::withMessages(['location' => $result['message']]);
        }

        return $result;
    }

    /** Catat lokasi transaksi kasir yang lolos cek (bukti di kantor). */
    public function recordPayment(CashierReceipt $receipt, array $result, array $loc, string $channel): void
    {
        if (! $result['required']) {
            return;
        }
        $this->audit->record('cashier.location_verified', 'payments', $receipt, null, [
            'channel' => $channel,
            'office' => $result['office']['name'] ?? null,
            'distance_m' => $result['distance_m'],
            'accuracy_m' => $result['accuracy_m'],
            'latitude' => (float) $loc['latitude'],
            'longitude' => (float) $loc['longitude'],
        ], 'Lokasi kasir saat transaksi: '.($result['office']['name'] ?? '-').' ('.$result['distance_m'].' m dari titik kantor).');
    }

    // ── Kelola kantor (menu Konfigurasi) ────────────────────────────────

    public static function officeRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'radius_m' => ['required', 'integer', 'min:'.self::RADIUS_MIN, 'max:'.self::RADIUS_MAX],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    public function saveOffice(?CashierOffice $office, array $data): CashierOffice
    {
        $data['is_active'] = (bool) ($data['is_active'] ?? false);
        $old = $office?->only(['name', 'latitude', 'longitude', 'radius_m', 'is_active']);
        $office ??= new CashierOffice;
        $office->fill($data)->save();
        $this->flush();
        $this->audit->record($old ? 'cashier_office.updated' : 'cashier_office.created', 'configurations', $office,
            $old, $office->only(['name', 'latitude', 'longitude', 'radius_m', 'is_active']),
            ($old ? 'Ubah' : 'Tambah').' kantor kasir '.$office->name.' (radius '.$office->radius_m.' m).');

        return $office;
    }

    public function deleteOffice(CashierOffice $office): void
    {
        $old = $office->only(['name', 'latitude', 'longitude', 'radius_m', 'is_active']);
        $office->delete();
        $this->flush();
        $this->audit->record('cashier_office.deleted', 'configurations', null, $old, null, 'Hapus kantor kasir '.$old['name'].'.');
    }

    /** Jarak dua titik (meter), rumus haversine. */
    public static function distance(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $r = 6371000.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * $r * asin(min(1.0, sqrt($a)));
    }

    private static function human(int $m): string
    {
        return $m >= 1000 ? number_format($m / 1000, 1, ',', '.').' km' : $m.' m';
    }
}
