<?php

namespace App\Services\Finance;

use App\Models\Billing;
use App\Models\CollectionVillagePic;
use App\Models\Customer;
use App\Services\Customer\CustomerStatsService;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Pendapatan bersih per desa dalam satu bulan, berdasarkan tanggal uang diterima (bukan bulan tagihannya):
 * uang masuk − biaya admin Duitku − refund − revenue share yang dicairkan.
 * Sumbernya FinanceFeed, jadi sama dengan ringkasan API finance, ditambah kolom `migrasi`: yang dibayar sebelum migrasi
 * (Tagihan Manual & saldo awal) masuk ke bulan periode tagihannya. Uang itu tidak punya baris kas, jadi tidak ada di API finance.
 */
class NetRevenueService
{
    private const EMPTY = ['tunai' => 0, 'transfer' => 0, 'duitku' => 0, 'lainnya' => 0, 'migrasi' => 0, 'masuk' => 0, 'biaya' => 0, 'refund' => 0, 'revenue_share' => 0, 'bersih' => 0, 'belum_diterima' => 0];

    public function __construct(private FinanceFeed $feed, private CustomerStatsService $customers) {}

    /**
     * @param  string  $month  Y-m
     * @return array{rows: Collection<int, array<string, mixed>>, total: array<string, int>, transactions: ?Collection<int, array<string, mixed>>, villages: array<string, string>}
     */
    public function report(string $month, ?string $village = null): array
    {
        $start = Carbon::createFromFormat('!Y-m', $month);
        [$from, $to] = [$start->toDateString(), $start->copy()->endOfMonth()->toDateString()];
        $names = $this->customers->villageOptions();
        $keys = Customer::withTrashed()->pluck('village', 'id')->map(fn ($v) => CollectionVillagePic::keyFor($v) ?? CustomerStatsService::NO_VILLAGE);
        $keyOf = fn (?int $id) => $keys[$id] ?? CustomerStatsService::NO_VILLAGE;

        $rows = [];
        foreach ($this->feed->realizedByCustomer($from, $to) as $r) {
            $row = $rows[$keyOf($r->pelanggan_id)] ?? self::EMPTY;
            if (in_array($r->sumber, FinanceFeed::INCOMING, true)) {
                $row[match ($r->metode) {
                    'cash' => 'tunai', 'transfer' => 'transfer', 'duitku' => 'duitku', default => 'lainnya'
                }] += $r->jumlah;
                $row['masuk'] += $r->jumlah;
                $row['biaya'] += $r->jumlah - $r->bersih;
                $row['bersih'] += $r->bersih;
            } else {
                $row[$r->sumber === 'revenue-share' ? 'revenue_share' : 'refund'] += $r->jumlah;
                $row['bersih'] -= $r->jumlah;
            }
            $rows[$keyOf($r->pelanggan_id)] = $row;
        }
        $migrated = $this->paidBeforeMigration($start);
        foreach ($migrated as $b) {
            $key = $keyOf($b->customer_id);
            $rows[$key] ??= self::EMPTY;
            foreach (['migrasi', 'masuk', 'bersih'] as $column) {
                $rows[$key][$column] += $this->paidBefore($b);
            }
        }
        foreach ($this->feed->heldByCustomer($from, $to) as $r) {
            $key = $keyOf($r->pelanggan_id === null ? null : (int) $r->pelanggan_id);
            $rows[$key] ??= self::EMPTY;
            $rows[$key]['belum_diterima'] += (int) $r->jumlah;
        }

        $rows = collect($rows)
            ->map(fn (array $row, string|int $key) => ['key' => (string) $key, 'name' => $names[$key] ?? ($key === CustomerStatsService::NO_VILLAGE ? CustomerStatsService::NO_VILLAGE_LABEL : ucwords((string) $key))] + $row)
            ->when($village !== null, fn (Collection $c) => $c->where('key', $village))
            ->sortBy([['bersih', 'desc'], ['name', 'asc']])->values();

        return [
            'rows' => $rows,
            'total' => collect(self::EMPTY)->map(fn ($v, string $column) => (int) $rows->sum($column))->all(),
            'transactions' => $village === null ? null
                : $this->migrationRows($migrated->filter(fn (Billing $b) => $keyOf($b->customer_id) === $village))
                    ->concat($this->feed->realizedRows($from, $to, Customer::withTrashed()->villageKey($village)->select('customers.id'))),
            'villages' => $names,
        ];
    }

    /**
     * Ringkasan satu bulan untuk dashboard: uang yang diterima bulan itu, dipisah menurut bulan tagihan yang dibayar.
     * masuk = tagihan + tunggakan + deposit; masuk & bersih sama dengan total report().
     *
     * @return array{masuk: int, tagihan: int, bulan_lain: int, deposit: int, belum_diterima: int, bersih: int}
     */
    public function month(string $month): array
    {
        $start = Carbon::createFromFormat('!Y-m', $month);
        [$from, $to] = [$start->toDateString(), $start->copy()->endOfMonth()->toDateString()];
        [$held, $money] = $this->feed->incomingByService($from, $to)->partition('ditahan');
        $migrated = (int) $this->paidBeforeMigration($start)->sum(fn (Billing $b) => $this->paidBefore($b));
        $net = $this->feed->realizedByCustomer($from, $to)
            ->sum(fn ($r) => in_array($r->sumber, FinanceFeed::INCOMING, true) ? $r->bersih : -$r->jumlah);

        return [
            'masuk' => (int) $money->sum('jumlah') + $migrated,
            'tagihan' => (int) $money->where('periode', $month)->sum('jumlah') + $migrated,
            'bulan_lain' => (int) $money->filter(fn ($r) => $r->periode !== null && $r->periode !== $month)->sum('jumlah'),
            'deposit' => (int) $money->whereNull('periode')->sum('jumlah'),
            'belum_diterima' => (int) $held->sum('jumlah'),
            'bersih' => (int) $net + $migrated,
        ];
    }

    /** Tagihan migrasi periode ini yang sebagian / seluruhnya sudah dibayar sebelum memakai web. */
    private function paidBeforeMigration(Carbon $month): Collection
    {
        return Billing::query()->with(['customer' => fn ($q) => $q->withTrashed()->select('id', 'name', 'is_mitra')])
            ->where('billing_type', Billing::TYPE_OPENING)->where('status', '!=', Billing::STATUS_CANCELLED)
            ->whereHas('billingPeriod', fn ($q) => $q->withTrashed()->where('year', $month->year)->where('month', $month->month))
            ->orderBy('id')->get()->filter(fn (Billing $b) => $this->paidBefore($b) > 0)->values();
    }

    private function paidBefore(Billing $billing): int
    {
        return (int) round($billing->openingInfo()['paid_before_cutover'] ?? 0);
    }

    /** Bentuk baris sama dengan FinanceFeed::realizedRows(); tanggal & rekeningnya memang tidak tercatat. */
    private function migrationRows(Collection $billings): Collection
    {
        return $billings->toBase()->map(fn (Billing $b) => [
            'jenis' => 'sebelum_migrasi',
            'keluar' => false,
            'metode' => 'di luar web',
            'jumlah' => $this->paidBefore($b),
            'tanggal_bayar' => null,
            'pelanggan' => ['jenis' => $b->customer?->is_mitra ? 'mitra' : 'pelanggan', 'id' => $b->customer_id, 'nama' => $b->customer?->name ?? $b->customer_name],
            'tagihan' => ['id' => $b->id, 'nomor' => $b->invoice_number],
            'rekening_tujuan' => null,
            'diverifikasi' => null,
        ])->values();
    }
}
