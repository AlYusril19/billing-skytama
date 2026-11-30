<?php

namespace App\Services\Billing;

use App\Models\BillingPeriod;
use App\Models\CustomerService;
use App\Services\BillingPeriod\BillingPeriodService;
use App\Services\Configuration\ConfigurationService;
use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * Siklus layanan & prorata.
 *
 * Siklus mengikuti tanggal tagihan, bukan bulan kalender. Tagihan periode
 * November (jatuh tempo 5 Nov) dibayar di muka untuk 5 Nov – 4 Des.
 *
 * - Tanggal tagihan bulan M (anchor): mode per_service → billing_day layanan;
 *   selain itu → billing_date periode M (bila sudah dibuat) atau konfigurasi
 *   billing_day. Selalu dibatasi akhir bulan.
 * - Siklus periode M = anchor(M) s/d anchor(M+1) − 1 hari; pembagi prorata =
 *   jumlah hari aktual siklus (Februari & kabisat otomatis ikut).
 * - Hari dihitung inklusif: aktif 29 Okt, siklus berakhir 4 Nov → 7 hari.
 * - Nominal = harga × hari layanan / hari siklus, dibulatkan ke rupiah penuh
 *   (setengah ke atas).
 */
class BillingCycleService
{
    public const RULE = 'Harga × hari layanan ÷ hari siklus (tanggal mulai & akhir ikut dihitung), dibulatkan ke rupiah';

    public function __construct(
        private ConfigurationService $configurationService,
    ) {}

    public function prorateEnabled(): bool
    {
        return (string) $this->configurationService->get('prorate_enabled', '0') === '1';
    }

    /** Tanggal tagihan layanan di bulan tertentu. */
    public function anchor(int $year, int $month, ?CustomerService $service = null): Carbon
    {
        $first = Carbon::create($year, $month, 1)->startOfDay();
        $mode = app(BillingService::class)->billingMode();

        if ($mode === BillingService::MODE_PER_SERVICE && $service?->billing_day) {
            return $first->copy()->day(min((int) $service->billing_day, $first->daysInMonth));
        }

        $period = BillingPeriod::query()
            ->where('code', BillingPeriodService::codeFor($year, $month))
            ->first();

        if ($period) {
            return $period->billing_date->copy()->startOfDay();
        }

        $day = max(1, (int) $this->configurationService->get('billing_day', 5));

        return $first->copy()->day(min($day, $first->daysInMonth));
    }

    /**
     * Siklus milik periode (tahun, bulan).
     *
     * @return array{year: int, month: int, start: Carbon, end: Carbon, days: int}
     */
    public function cycle(int $year, int $month, ?CustomerService $service = null): array
    {
        $start = $this->anchor($year, $month, $service);
        $next = Carbon::create($year, $month, 1)->addMonthNoOverflow();
        $end = $this->anchor($next->year, $next->month, $service)->subDay();

        if ($end->lt($start)) {
            $end = $start->copy(); // konfigurasi tak wajar: minimal 1 hari
        }

        return [
            'year' => $year,
            'month' => $month,
            'start' => $start,
            'end' => $end,
            'days' => (int) $start->diffInDays($end) + 1,
        ];
    }

    /** @return array{year: int, month: int, start: Carbon, end: Carbon, days: int} */
    public function cycleForPeriod(BillingPeriod $period, ?CustomerService $service = null): array
    {
        return $this->cycle((int) $period->year, (int) $period->month, $service);
    }

    /**
     * Siklus PEMAKAIAN yang ditagih di periode (tahun, bulan):
     * bayar di awal → siklus periode itu; bayar di akhir → siklus bulan sebelumnya
     * (tagihan tgl 5 Des = pemakaian 5 Nov – 4 Des).
     *
     * @return array{year: int, month: int, start: Carbon, end: Carbon, days: int}
     */
    public function usageCycle(int $year, int $month, ?CustomerService $service = null): array
    {
        if ($service?->isPostpaid()) {
            $previous = Carbon::create($year, $month, 1)->subMonthNoOverflow();

            return $this->cycle($previous->year, $previous->month, $service);
        }

        return $this->cycle($year, $month, $service);
    }

    /** @return array{year: int, month: int, start: Carbon, end: Carbon, days: int} */
    public function usageCycleForPeriod(BillingPeriod $period, ?CustomerService $service = null): array
    {
        return $this->usageCycle((int) $period->year, (int) $period->month, $service);
    }

    /**
     * Bulan periode yang menagih siklus pemakaian $cycle.
     *
     * @return array{0: int, 1: int} [tahun, bulan]
     */
    public function billingMonthFor(array $cycle, ?CustomerService $service = null): array
    {
        $month = Carbon::create($cycle['year'], $cycle['month'], 1);

        if ($service?->isPostpaid()) {
            $month->addMonthNoOverflow();
        }

        return [$month->year, $month->month];
    }

    /**
     * Siklus yang memuat tanggal tertentu.
     *
     * @return array{year: int, month: int, start: Carbon, end: Carbon, days: int}
     */
    public function cycleContaining(CarbonInterface $date, ?CustomerService $service = null): array
    {
        $date = Carbon::parse($date)->startOfDay();
        $cycle = $this->cycle($date->year, $date->month, $service);

        if ($date->lt($cycle['start'])) {
            $previous = Carbon::create($date->year, $date->month, 1)->subMonthNoOverflow();
            $cycle = $this->cycle($previous->year, $previous->month, $service);
        }

        return $cycle;
    }

    /** Jumlah hari inklusif dalam daftar segmen [[mulai, akhir], …]. */
    public function segmentDays(array $segments): int
    {
        return array_sum(array_map(
            fn (array $s) => max(0, (int) Carbon::parse($s[0])->diffInDays(Carbon::parse($s[1]), false) + 1),
            $segments
        ));
    }

    public function amount(float $price, int $days, int $periodDays): float
    {
        if ($periodDays <= 0 || $days >= $periodDays) {
            return round($price, 2);
        }

        return (float) round($price * max($days, 0) / $periodDays, 0, PHP_ROUND_HALF_UP);
    }

    /**
     * Rincian perhitungan untuk disimpan sebagai snapshot di billing.
     *
     * $priceChanges (ubah paket di tengah siklus): [['from' => 'Y-m-d', 'price' => harga baru], …].
     * Hari sebelum tanggal 'from' memakai harga lama, sejak tanggal itu harga baru:
     * nominal = Σ harga × hari ÷ hari siklus, dibulatkan sekali di akhir.
     *
     * @param  list<array{0: string, 1: string}>  $segments
     * @param  list<array{from: string, price: float|int|string}>  $priceChanges
     * @return array<string, mixed>
     */
    public function snapshot(float $price, array $cycle, array $segments, string $reason, array $priceChanges = []): array
    {
        $segments = array_values(array_filter(
            $segments,
            fn (array $s) => Carbon::parse($s[0])->lte(Carbon::parse($s[1]))
        ));
        $days = $this->segmentDays($segments);
        $priceChanges = $this->normalizePriceChanges($priceChanges, $cycle);

        $snapshot = [
            'price' => round($price, 2),
            'cycle_start' => $cycle['start']->toDateString(),
            'cycle_end' => $cycle['end']->toDateString(),
            'period_days' => $cycle['days'],
            'billed_days' => $days,
            'segments' => $segments,
            'amount' => $this->amount($price, $days, $cycle['days']),
            'prorated' => $days < $cycle['days'],
            'reason' => $reason,
            'rule' => self::RULE,
            'calculated_at' => now()->toDateTimeString(),
        ];

        if ($priceChanges !== []) {
            $pieces = $this->pricedPieces($price, $segments, $priceChanges);
            $raw = array_sum(array_map(fn ($p) => $p['price'] * $p['days'], $pieces)) / max(1, $cycle['days']);

            $snapshot['price_changes'] = $priceChanges;
            $snapshot['pieces'] = array_map(fn ($p) => $p + [
                'amount' => (float) round($p['price'] * $p['days'] / max(1, $cycle['days']), 0, PHP_ROUND_HALF_UP),
            ], $pieces);
            $snapshot['amount'] = (float) round($raw, 0, PHP_ROUND_HALF_UP);
        }

        return $snapshot;
    }

    /** @return list<array{from: string, price: float}> perubahan harga di dalam siklus, urut tanggal */
    private function normalizePriceChanges(array $changes, array $cycle): array
    {
        $changes = array_values(array_filter(array_map(fn ($c) => [
            'from' => Carbon::parse($c['from'])->toDateString(),
            'price' => round((float) $c['price'], 2),
        ], $changes), fn ($c) => $c['from'] <= $cycle['end']->toDateString()));

        usort($changes, fn ($a, $b) => strcmp($a['from'], $b['from']));

        return $changes;
    }

    /**
     * Pecah segmen layanan per harga yang berlaku.
     *
     * @return list<array{start: string, end: string, days: int, price: float}>
     */
    private function pricedPieces(float $basePrice, array $segments, array $changes): array
    {
        $priceAt = function (string $date) use ($basePrice, $changes): float {
            $price = $basePrice;
            foreach ($changes as $change) {
                if ($change['from'] <= $date) {
                    $price = $change['price'];
                }
            }

            return $price;
        };

        $pieces = [];
        foreach ($segments as [$start, $end]) {
            $cuts = array_values(array_filter(
                array_column($changes, 'from'),
                fn ($d) => $d > $start && $d <= $end
            ));
            $cursor = $start;
            foreach ([...$cuts, null] as $cut) {
                $pieceEnd = $cut ? Carbon::parse($cut)->subDay()->toDateString() : $end;
                if ($cursor <= $pieceEnd) {
                    $pieces[] = [
                        'start' => $cursor,
                        'end' => $pieceEnd,
                        'days' => $this->segmentDays([[$cursor, $pieceEnd]]),
                        'price' => $priceAt($cursor),
                    ];
                }
                $cursor = $cut ?? $cursor;
            }
        }

        return $pieces;
    }
}
