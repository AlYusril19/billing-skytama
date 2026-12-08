<?php

namespace App\Services\Mitra;

use App\Models\CustomerService;
use App\Models\MitraBandwidthChange;
use App\Models\NetworkMonitorEvent;
use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * Cashback mitra reseller per invoice (keputusan pengguna 2026-12-08):
 *
 *   cashback = total invoice − (biaya internet + komponen invoice: biaya admin, BHP USO, dst.)
 *            = harga pokok − biaya internet   (minimal 0)
 *
 *   biaya internet = Σ segmen (harga/Mbps × Mbps × hari segmen / hari sebulan) × faktor SLA
 *   faktor SLA     = 1 − jam gangguan / (hari sebulan × 24)
 *
 * Segmen berasal dari riwayat bandwidth (mitra_bandwidth_changes, per tanggal berlaku), sehingga
 * upgrade di tengah bulan dihitung prorata hari. Hari sebelum mitra mulai (riwayat pertama) tidak dihitung.
 * Jam gangguan diisi admin di form invoice; sistem menyarankan angka dari riwayat monitoring IP.
 */
class MitraCashback
{
    /**
     * @param  array{base_price: float, components: list<array<string, mixed>>, total: float}  $breakdown
     * @return array<string, mixed>
     */
    public function calculate(CustomerService $service, CarbonInterface $month, array $breakdown, float $downtimeHours = 0): array
    {
        $start = Carbon::parse($month)->startOfMonth()->startOfDay();
        $end = $start->copy()->endOfMonth()->startOfDay();
        $days = $start->daysInMonth;
        $downtimeHours = round(min(max($downtimeHours, 0), $days * 24), 2);
        $uptime = 1 - $downtimeHours / ($days * 24);

        $segments = [];
        $gross = 0.0;
        foreach ($this->segments($service, $start, $end) as [$from, $to, $row]) {
            $segmentDays = (int) round($from->diffInDays($to)) + 1;
            $cost = round((float) $row['price_per_mbps'] * $row['bandwidth_down'] * $segmentDays / $days, 2);
            $gross += $cost;
            $segments[] = [
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'days' => $segmentDays,
                'bandwidth_down' => $row['bandwidth_down'],
                'price_per_mbps' => (float) $row['price_per_mbps'],
                'cost' => $cost,
            ];
        }

        $internetCost = round($gross * $uptime, 2);
        $componentsTotal = round(array_sum(array_map(fn ($c) => (float) ($c['amount'] ?? 0), $breakdown['components'] ?? [])), 2);
        $total = (float) ($breakdown['total'] ?? 0);

        return [
            'segments' => $segments,
            'days_in_month' => $days,
            'internet_cost_before_sla' => round($gross, 2),
            'sla_downtime_hours' => $downtimeHours,
            'sla_uptime_percent' => round($uptime * 100, 4),
            'internet_cost' => $internetCost,
            'components_total' => $componentsTotal,
            'amount' => max(0.0, round($total - $internetCost - $componentsTotal, 2)),
        ];
    }

    /**
     * Potongan bulan per baris riwayat bandwidth yang berlaku.
     *
     * @return list<array{0: Carbon, 1: Carbon, 2: array{bandwidth_down: int, price_per_mbps: float}}>
     */
    private function segments(CustomerService $service, Carbon $start, Carbon $end): array
    {
        $rows = MitraBandwidthChange::query()
            ->where('customer_service_id', $service->id)
            ->whereDate('effective_date', '<=', $end->toDateString())
            ->orderBy('effective_date')
            ->get()
            ->map(fn ($r) => [
                'date' => Carbon::parse($r->effective_date)->startOfDay(),
                'bandwidth_down' => (int) $r->bandwidth_down,
                'price_per_mbps' => (float) $r->price_per_mbps,
            ])
            ->values();

        // Data lama tanpa riwayat: pakai bandwidth & harga layanan saat ini sebulan penuh.
        if ($rows->isEmpty()) {
            if ($service->price_per_mbps === null || ! $service->bandwidth_down) {
                return [];
            }

            return [[$start->copy(), $end->copy(), ['bandwidth_down' => (int) $service->bandwidth_down, 'price_per_mbps' => (float) $service->price_per_mbps]]];
        }

        $segments = [];
        foreach ($rows as $i => $row) {
            $from = $row['date']->lt($start) ? $start->copy() : $row['date']->copy();
            $next = $rows[$i + 1]['date'] ?? null;
            $to = $next ? $next->copy()->subDay() : $end->copy();
            if ($to->gt($end)) {
                $to = $end->copy();
            }
            if ($to->lt($start) || $from->gt($to)) {
                continue;
            }
            $segments[] = [$from, $to, $row];
        }

        return $segments;
    }

    /** Saran jam gangguan dari riwayat monitoring IP (event client) yang beririsan dengan bulan itu. */
    public function suggestedDowntimeHours(CustomerService $service, CarbonInterface $month): float
    {
        $start = Carbon::parse($month)->startOfMonth()->startOfDay();
        $end = $start->copy()->addMonth();
        $now = now();

        $seconds = NetworkMonitorEvent::query()
            ->where('kind', NetworkMonitorEvent::KIND_CLIENT)
            ->where('customer_service_id', $service->id)
            ->where('started_at', '<', $end)
            ->where(fn ($q) => $q->whereNull('ended_at')->orWhere('ended_at', '>', $start))
            ->get(['started_at', 'ended_at'])
            ->sum(function ($event) use ($start, $end, $now) {
                $from = $event->started_at->max($start);
                $to = ($event->ended_at ?? $now)->min($end);

                return max(0, $from->diffInSeconds($to, false));
            });

        return round($seconds / 3600, 2);
    }
}
