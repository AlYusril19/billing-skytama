<?php

namespace App\Services\Billing;

use App\Models\Billing;
use App\Models\BillingPeriod;
use App\Models\CustomerService;
use App\Services\BillingPeriod\BillingPeriodService;
use App\Services\Deposit\DepositService;
use App\Services\Refund\ServiceRefundService;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Tagihan saat status layanan berubah.
 *
 * Bayar di awal (prepaid) — suspend/restore hanya bila konfigurasi prorata aktif:
 * - Suspend tanggal S : tagihan siklus yang memuat S dipotong menjadi hari aktif
 *   s/d S − 1; tagihan siklus sesudahnya (bila sudah digenerate) menjadi 0 hari
 *   (dibatalkan bila belum dibayar). Kelebihan bayar pindah ke saldo layanan.
 * - Restore tanggal R : hari R s/d akhir siklus ditagihkan (ditambahkan ke tagihan
 *   siklus itu, atau tagihan restore baru), lalu periode berikutnya yang sudah
 *   digenerate selama layanan disuspend ikut ditagihkan penuh.
 * - Putus tanggal T : tagihan dipotong seperti suspend (selalu); hari yang sudah
 *   dibayar tetapi tidak terpakai menjadi saldo, lalu sisa saldo customer masuk
 *   antrian refund (dibayar admin).
 *
 * Bayar di akhir (postpaid) — selalu dihitung per hari pemakaian:
 * - Suspend / putus tanggal T : tagihan akhir pemakaian (awal siklus s/d T − 1)
 *   langsung terbit, jatuh tempo hari itu.
 * - Restore tanggal R : pemakaian R s/d akhir siklus ditagih di tanggal tagih berikutnya.
 */
class ServiceBillingLifecycle
{
    public function __construct(
        private BillingCycleService $cycles,
        private BillingAdjustmentService $adjustments,
        private BillingService $billingService,
        private BillingPeriodService $periods,
    ) {}

    public function statusChanged(CustomerService $service, ?string $from, ?string $to, ?CarbonInterface $date = null): void
    {
        if ($from === $to) {
            return;
        }

        $date = Carbon::parse($date ?? today())->startOfDay();
        // Mitra reseller: tagihan dibuat manual per bulan dari penjualan mitra, tidak ada
        // prorata / tagihan akhir otomatis saat suspend, putus, atau restore.
        $mitra = $service->isMitra();
        $postpaid = ! $mitra && $service->isPostpaid();
        $prorate = ! $mitra && ($this->cycles->prorateEnabled() || $postpaid);
        $refunds = app(ServiceRefundService::class);

        if ($from === CustomerService::STATUS_ACTIVE && $to === CustomerService::STATUS_SUSPENDED) {
            if ($prorate) {
                $this->suspended($service, $date);
            }
            if ($postpaid) {
                $this->finalUsage($service, $date);
            }
        } elseif ($to === CustomerService::STATUS_TERMINATED) {
            if ($from === CustomerService::STATUS_ACTIVE) {
                $this->suspended($service, $date); // bayar di awal: sisa hari terbayar → saldo
                if ($postpaid) {
                    $this->finalUsage($service, $date);
                }
            }
            $refunds->requestForTermination($service, $date);
        } elseif (in_array($from, [CustomerService::STATUS_SUSPENDED, CustomerService::STATUS_TERMINATED], true) && $to === CustomerService::STATUS_ACTIVE) {
            // Restore setelah suspend, atau berlangganan lagi (layanan diputus diaktifkan kembali).
            if ($from === CustomerService::STATUS_TERMINATED) {
                $refunds->cancelPendingFor($service, 'Layanan diaktifkan kembali; saldo dipakai untuk tagihan berikutnya.');
            }
            if ($prorate) {
                $this->restored($service, $date);
            }
        }
    }

    /**
     * Bayar di akhir: tagih pemakaian yang belum bertagihan s/d sehari sebelum $date
     * (siklus berjalan, dan siklus sebelumnya bila periodenya belum digenerate).
     */
    public function finalUsage(CustomerService $service, Carbon $date): void
    {
        $lastDay = $date->copy()->subDay();
        $current = $this->cycles->cycleContaining($lastDay, $service);
        $previous = $this->cycles->cycleContaining($current['start']->copy()->subDay(), $service);

        foreach ([$previous, $current] as $cycle) {
            [$year, $month] = $this->cycles->billingMonthFor($cycle, $service);
            $period = $this->periods->findOrCreateFor(Carbon::create($year, $month, 1));

            $exists = Billing::withTrashed()
                ->where('billing_period_id', $period->id)
                ->where('customer_service_id', $service->id)
                ->exists();

            if ($exists || $period->status === 'closed') {
                continue; // sudah ditagih (dan sudah dipotong oleh suspended())
            }

            $this->billingService->billService($period, $service, Auth::id(), null, Billing::TYPE_FINAL, $lastDay->toDateString());
        }
    }

    public function suspended(CustomerService $service, Carbon $date): void
    {
        $billings = Billing::query()
            ->where('customer_service_id', $service->id)
            ->where('status', '!=', Billing::STATUS_CANCELLED)
            ->systemManaged() // saldo awal (migrasi) tidak pernah dipotong prorata
            ->with('billingPeriod')
            ->get()
            ->filter(function (Billing $billing) use ($service, $date) {
                $cycle = $this->cycleOf($billing, $service);

                return $cycle['end']->gte($date); // siklus yang masih berjalan / belum mulai
            });

        foreach ($billings as $billing) {
            $cycle = $this->cycleOf($billing, $service);
            $segments = [];

            foreach ($this->segmentsOf($billing, $cycle) as [$start, $end]) {
                if (Carbon::parse($start)->gte($date)) {
                    continue; // seluruh segmen setelah suspend
                }
                $segments[] = [$start, Carbon::parse($end)->min($date->copy()->subDay())->toDateString()];
            }

            $this->apply($billing, $service, $cycle, $segments, 'Prorata suspend '.$date->format('d/m/Y'));
        }
    }

    public function restored(CustomerService $service, Carbon $date): void
    {
        $cycle = $this->cycles->cycleContaining($date, $service);
        [$year, $month] = $this->cycles->billingMonthFor($cycle, $service);
        $period = $this->periods->findOrCreateFor(Carbon::create($year, $month, 1));

        $billing = Billing::query()
            ->where('billing_period_id', $period->id)
            ->where('customer_service_id', $service->id)
            ->first();

        if ($billing?->isOpening()) {
            // Siklus ini sudah ditagih di pembukuan lama (saldo awal): tidak diubah.
        } elseif ($billing) {
            $segments = $billing->status === Billing::STATUS_CANCELLED ? [] : $this->segmentsOf($billing, $cycle);
            $segments[] = [$date->toDateString(), $cycle['end']->toDateString()];

            if ($billing->status === Billing::STATUS_CANCELLED) {
                $billing->update(['status' => Billing::STATUS_UNPAID]);
            }

            $this->apply($billing, $service, $cycle, $segments, 'Prorata restore '.$date->format('d/m/Y'));
        } elseif ($period->status !== 'closed') {
            $this->billingService->billService($period, $service, Auth::id(), $date->toDateString(), Billing::TYPE_RESTORE);
        }

        $this->catchUp($service, $cycle['end']);
    }

    /**
     * Tagih penuh periode setelah $after yang sudah digenerate tetapi belum punya
     * tagihan untuk layanan ini (layanan aktif / pulih setelah generate berjalan).
     */
    public function catchUp(CustomerService $service, CarbonInterface $after): void
    {
        $after = Carbon::parse($after);

        BillingPeriod::query()
            ->where('status', 'generated')
            ->orderBy('year')->orderBy('month')
            ->get()
            ->filter(fn (BillingPeriod $p) => $this->cycles->usageCycleForPeriod($p, $service)['start']->gt($after))
            ->each(fn (BillingPeriod $p) => $this->billingService->billService($p, $service->fresh(), Auth::id()));
    }

    /** @param  list<array{0: string, 1: string}>  $segments */
    private function apply(Billing $billing, CustomerService $service, array $cycle, array $segments, string $reason): void
    {
        $segments = $this->merge($segments);
        $price = (float) $billing->monthly_price;
        $snapshot = $this->cycles->snapshot($price, $cycle, $segments, $reason, (array) ($billing->prorate_snapshot['price_changes'] ?? []));
        $snapshot['history'] = array_merge((array) ($billing->prorate_snapshot['history'] ?? []), [[
            'at' => now()->toDateTimeString(),
            'reason' => $reason,
            'billed_days' => $snapshot['billed_days'],
            'amount' => $snapshot['amount'],
        ]]);

        $billing = DB::transaction(function () use ($billing, $snapshot, $cycle, $reason) {
            $locked = $this->adjustments->lock($billing);

            return $this->adjustments->recalculate($locked, $reason, [
                'period_start' => $cycle['start']->toDateString(),
                'period_end' => $cycle['end']->toDateString(),
                'period_days' => $cycle['days'],
                'billed_days' => $snapshot['billed_days'],
                'subscription_amount' => $snapshot['amount'],
                'prorate_snapshot' => $snapshot,
            ]);
        });

        if ($billing->status === Billing::STATUS_UNPAID) {
            app(DepositService::class)->autoAllocate($billing);
        }
    }

    /** @return array{year: int, month: int, start: Carbon, end: Carbon, days: int} */
    private function cycleOf(Billing $billing, CustomerService $service): array
    {
        if ($billing->period_start && $billing->period_end) {
            return [
                'year' => (int) $billing->billingPeriod?->year,
                'month' => (int) $billing->billingPeriod?->month,
                'start' => $billing->period_start->copy()->startOfDay(),
                'end' => $billing->period_end->copy()->startOfDay(),
                'days' => (int) ($billing->period_days ?: $billing->period_start->diffInDays($billing->period_end) + 1),
            ];
        }

        return $this->cycles->usageCycleForPeriod($billing->billingPeriod, $service);
    }

    /** @return list<array{0: string, 1: string}> */
    private function segmentsOf(Billing $billing, array $cycle): array
    {
        $segments = $billing->prorate_snapshot['segments'] ?? null;

        return is_array($segments) && $segments !== []
            ? $segments
            : [[$cycle['start']->toDateString(), $cycle['end']->toDateString()]]; // tagihan lama: satu siklus penuh
    }

    /** @return list<array{0: string, 1: string}> */
    private function merge(array $segments): array
    {
        $segments = array_values(array_filter($segments, fn ($s) => Carbon::parse($s[0])->lte(Carbon::parse($s[1]))));
        usort($segments, fn ($a, $b) => strcmp($a[0], $b[0]));
        $merged = [];

        foreach ($segments as $segment) {
            $last = count($merged) - 1;
            if ($last >= 0 && Carbon::parse($merged[$last][1])->addDay()->gte(Carbon::parse($segment[0]))) {
                $merged[$last][1] = max($merged[$last][1], $segment[1]);
            } else {
                $merged[] = [$segment[0], $segment[1]];
            }
        }

        return $merged;
    }
}
