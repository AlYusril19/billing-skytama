<?php

namespace App\Services\CustomerService;

use App\Services\Configuration\ConfigurationService;
use Illuminate\Validation\ValidationException;

/**
 * Rincian harga layanan dedicated (harga kesepakatan sales per pelanggan).
 *
 * Harga pokok + komponen berurutan. Komponen:
 * - type percent : value % dari dasar (basis);
 * - type fixed   : nominal tetap per bulan.
 * Basis komponen persen:
 * - base      : harga pokok (bawaan: biaya admin & BHP USO);
 * - subtotal  : pokok + semua komponen sebelumnya;
 * - <key>     : nominal komponen lain yang ada di atasnya (mis. "admin").
 *
 * Total (pokok + komponen) disimpan sebagai customer_services.monthly_price sehingga
 * generator tagihan, prorata, ubah paket, dan saldo bekerja seperti layanan biasa.
 * Tidak ada PPN (keputusan pengguna 2026-12-08).
 */
class DedicatedPricing
{
    public const TYPE_PERCENT = 'percent';

    public const TYPE_FIXED = 'fixed';

    public const BASIS_BASE = 'base';

    public const BASIS_SUBTOTAL = 'subtotal';

    public const MAX_COMPONENTS = 10;

    public function __construct(private ConfigurationService $config) {}

    /**
     * Komponen bawaan dari pengaturan (bisa diubah per layanan).
     *
     * @return list<array{key: string, name: string, type: string, value: float, basis: string}>
     */
    public function defaults(): array
    {
        return [
            ['key' => 'admin', 'name' => 'Biaya admin', 'type' => self::TYPE_PERCENT,
                'value' => (float) $this->config->get('dedicated_admin_fee_percent', 0), 'basis' => self::BASIS_BASE],
            ['key' => 'bhp_uso', 'name' => 'BHP USO', 'type' => self::TYPE_PERCENT,
                'value' => (float) $this->config->get('dedicated_bhp_uso_percent', 1.75), 'basis' => self::BASIS_BASE],
        ];
    }

    /** @return array<string, mixed> aturan validasi input form / API */
    public static function rules(string $prefix = ''): array
    {
        return [
            $prefix.'base_price' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            $prefix.'price_components' => ['nullable', 'array', 'max:'.self::MAX_COMPONENTS],
            $prefix.'price_components.*.key' => ['nullable', 'string', 'max:30', 'regex:/^[a-z0-9_]+$/'],
            $prefix.'price_components.*.name' => ['nullable', 'string', 'max:60'],
            $prefix.'price_components.*.type' => ['nullable', 'in:percent,fixed'],
            $prefix.'price_components.*.value' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            $prefix.'price_components.*.basis' => ['nullable', 'string', 'max:30'],
            $prefix.'bandwidth_down' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            $prefix.'bandwidth_up' => ['nullable', 'integer', 'min:1', 'max:1000000'],
        ];
    }

    /** @return array<string, mixed> cashback mitra (tidak memengaruhi tagihan) */
    public static function cashbackRules(): array
    {
        return [
            'cashback_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'cashback_payout_day' => ['nullable', 'integer', 'between:1,28'],
        ];
    }

    /**
     * Rapikan komponen input: baris tanpa nama dibuang, key unik, basis hanya boleh
     * base / subtotal / key komponen di atasnya. Null = pakai bawaan.
     *
     * @param  array<int, array<string, mixed>>|null  $components
     * @return list<array{key: string, name: string, type: string, value: float, basis: string}>
     */
    public function normalize(?array $components): array
    {
        if ($components === null) {
            return $this->defaults();
        }

        $result = [];
        $keys = [];

        foreach (array_values($components) as $i => $row) {
            $name = trim((string) ($row['name'] ?? ''));
            if ($name === '') {
                continue;
            }

            $type = ($row['type'] ?? self::TYPE_PERCENT) === self::TYPE_FIXED ? self::TYPE_FIXED : self::TYPE_PERCENT;
            $value = round((float) ($row['value'] ?? 0), 4);
            if ($type === self::TYPE_PERCENT && $value > 100) {
                throw ValidationException::withMessages(["price_components.{$i}.value" => "Persen komponen \"{$name}\" maksimal 100%."]);
            }

            $key = trim((string) ($row['key'] ?? '')) ?: (\Illuminate\Support\Str::slug($name, '_') ?: 'item');
            $base = $key;
            $n = 2;
            while (in_array($key, $keys, true) || in_array($key, [self::BASIS_BASE, self::BASIS_SUBTOTAL], true)) {
                $key = $base.'_'.$n++;
            }

            $basis = (string) ($row['basis'] ?? self::BASIS_BASE);
            if (! in_array($basis, [self::BASIS_BASE, self::BASIS_SUBTOTAL], true) && ! in_array($basis, $keys, true)) {
                throw ValidationException::withMessages(["price_components.{$i}.basis" => "Dasar perhitungan \"{$name}\" harus harga pokok, subtotal, atau komponen di atasnya."]);
            }

            $keys[] = $key;
            $result[] = ['key' => $key, 'name' => mb_substr($name, 0, 60), 'type' => $type, 'value' => $value,
                'basis' => $type === self::TYPE_FIXED ? self::BASIS_BASE : $basis];
        }

        if (count($result) > self::MAX_COMPONENTS) {
            throw ValidationException::withMessages(['price_components' => 'Maksimal '.self::MAX_COMPONENTS.' komponen harga.']);
        }

        return $result;
    }

    /**
     * Hitung rincian. Nominal tiap komponen dibulatkan ke rupiah penuh.
     *
     * @param  list<array<string, mixed>>  $components  sudah dinormalisasi
     * @return array{base_price: float, components: list<array<string, mixed>>, total: float}
     */
    public function compute(float $basePrice, array $components): array
    {
        $basePrice = round($basePrice, 2);
        $amounts = [];
        $running = $basePrice;
        $rows = [];

        foreach ($components as $c) {
            $amount = $c['type'] === self::TYPE_FIXED
                ? round((float) $c['value'], 2)
                : round(match ($c['basis']) {
                    self::BASIS_BASE => $basePrice,
                    self::BASIS_SUBTOTAL => $running,
                    default => $amounts[$c['basis']] ?? 0.0,
                } * (float) $c['value'] / 100, 0);

            $amounts[$c['key']] = $amount;
            $running = round($running + $amount, 2);
            $rows[] = $c + ['amount' => $amount];
        }

        return ['base_price' => $basePrice, 'components' => $rows, 'total' => $running];
    }

    /**
     * Rincian dari input (harga pokok wajib).
     *
     * @return array{base_price: float, components: list<array<string, mixed>>, total: float}
     */
    public function fromInput(mixed $basePrice, ?array $components, string $field = 'base_price'): array
    {
        if ($basePrice === null || $basePrice === '' || ! is_numeric($basePrice)) {
            throw ValidationException::withMessages([$field => 'Harga pokok kesepakatan wajib diisi untuk layanan dedicated.']);
        }

        return $this->compute((float) $basePrice, $this->normalize($components));
    }

    /** Label dasar perhitungan untuk tampilan. */
    public static function basisLabel(array $component, array $all = []): string
    {
        if (($component['type'] ?? null) === self::TYPE_FIXED) {
            return 'nominal tetap';
        }

        return match ($component['basis'] ?? self::BASIS_BASE) {
            self::BASIS_BASE => 'dari harga pokok',
            self::BASIS_SUBTOTAL => 'dari subtotal',
            default => 'dari '.(collect($all)->firstWhere('key', $component['basis'])['name'] ?? $component['basis']),
        };
    }
}
