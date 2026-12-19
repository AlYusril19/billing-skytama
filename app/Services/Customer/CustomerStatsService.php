<?php

namespace App\Services\Customer;

use App\Models\CollectionVillagePic;
use App\Models\Customer;
use App\Models\CustomerService;
use Illuminate\Support\Collection;

/**
 * Jumlah pelanggan untuk dashboard (web & API), total dan per desa.
 *
 * Definisi (DECISIONS.md, 2026-12-11):
 * - Aktif   = status pelanggan "active". Pelanggan isolir (punya layanan suspended)
 *             tetap dihitung aktif; angka isolir hanya rincian dari angka aktif.
 * - Nonaktif = status pelanggan "inactive" (berhenti/putus), tidak masuk angka utama.
 * - Prospek = status "prospect", angka terpisah.
 * - Pelanggan diarsipkan (soft delete) dan mitra reseller tidak dihitung sama sekali.
 *
 * Desa dikelompokkan memakai kunci yang sama dengan modul kolektif
 * (CollectionVillagePic::keyFor: huruf kecil, spasi dirapikan).
 */
class CustomerStatsService
{
    /** Nilai filter untuk pelanggan yang kolom desanya kosong. */
    public const NO_VILLAGE = '-';

    public const NO_VILLAGE_LABEL = '(Tanpa desa)';

    /**
     * Ringkasan total, opsional untuk satu desa (kunci desa / NO_VILLAGE).
     * $rows: hasil byVillage() yang sudah dihitung, agar tidak dihitung dua kali.
     *
     * @return array{active: int, isolir: int, inactive: int, prospect: int, new_this_month: int, total: int}
     */
    public function summary(?string $villageKey = null, ?Collection $rows = null): array
    {
        $rows ??= $this->byVillage();

        if ($villageKey !== null && $villageKey !== '') {
            $rows = $rows->where('key', $villageKey);
        }

        $sum = fn (string $field) => (int) $rows->sum($field);

        return [
            'active' => $sum('active'),
            'isolir' => $sum('isolir'),
            'inactive' => $sum('inactive'),
            'prospect' => $sum('prospect'),
            'new_this_month' => $sum('new_this_month'),
            'total' => $sum('active') + $sum('inactive') + $sum('prospect'),
        ];
    }

    /**
     * Jumlah per desa, urut nama desa ("Tanpa desa" paling akhir).
     *
     * new_this_month = pelanggan aktif dengan tanggal pasang di bulan berjalan.
     *
     * @return Collection<int, array{key: string, name: string, active: int, isolir: int, inactive: int, prospect: int, new_this_month: int}>
     */
    public function byVillage(): Collection
    {
        // Satu query agregat per (ejaan desa, status); pengelompokan per kunci di PHP
        // agar sama persis dengan modul kolektif dan jalan di MariaDB maupun SQLite.
        $counts = Customer::query()->regular()
            ->selectRaw('village, status, COUNT(*) as aggregate')
            ->groupBy('village', 'status')
            ->get();

        $isolir = Customer::query()->regular()
            ->where('status', 'active')
            ->whereHas('services', fn ($q) => $q->where('status', CustomerService::STATUS_SUSPENDED))
            ->selectRaw('village, COUNT(*) as aggregate')
            ->groupBy('village')
            ->get();

        $newThisMonth = Customer::query()->regular()
            ->where('status', 'active')
            ->whereBetween('installation_date', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()])
            ->selectRaw('village, COUNT(*) as aggregate')
            ->groupBy('village')
            ->get();

        $villages = [];
        $touch = function (?string $village) use (&$villages): string {
            $key = CollectionVillagePic::keyFor($village) ?? self::NO_VILLAGE;
            $villages[$key] ??= ['key' => $key, 'spellings' => [], 'active' => 0, 'isolir' => 0, 'inactive' => 0, 'prospect' => 0, 'new_this_month' => 0];

            return $key;
        };

        foreach ($counts as $row) {
            $key = $touch($row->village);
            $n = (int) $row->aggregate;
            if (array_key_exists($row->status, Customer::STATUSES)) {
                $villages[$key][$row->status] += $n;
            }
            if ($key !== self::NO_VILLAGE) {
                $spelling = trim((string) preg_replace('/\s+/u', ' ', (string) $row->village));
                $villages[$key]['spellings'][$spelling] = ($villages[$key]['spellings'][$spelling] ?? 0) + $n;
            }
        }

        foreach ($isolir as $row) {
            $villages[$touch($row->village)]['isolir'] += (int) $row->aggregate;
        }

        foreach ($newThisMonth as $row) {
            $villages[$touch($row->village)]['new_this_month'] += (int) $row->aggregate;
        }

        return collect($villages)
            ->map(function (array $v) {
                arsort($v['spellings']);
                $name = $v['key'] === self::NO_VILLAGE ? self::NO_VILLAGE_LABEL : (string) array_key_first($v['spellings']);
                unset($v['spellings']);

                return ['key' => $v['key'], 'name' => $name] + $v;
            })
            ->sort(fn ($a, $b) => [$a['key'] === self::NO_VILLAGE, mb_strtolower($a['name'])] <=> [$b['key'] === self::NO_VILLAGE, mb_strtolower($b['name'])])
            ->values();
    }

    /**
     * Pilihan desa untuk dropdown filter: kunci => nama tampilan.
     *
     * @return array<string, string>
     */
    public function villageOptions(): array
    {
        return $this->byVillage()->pluck('name', 'key')->all();
    }
}
