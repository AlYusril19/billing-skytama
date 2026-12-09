<?php

namespace App\Services\Mitra;

use App\Models\CustomerService;
use App\Models\MitraBandwidthChange;
use App\Models\NetworkMonitorEvent;
use App\Services\Configuration\ConfigurationService;
use App\Services\CustomerService\DedicatedPricing;
use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * Hitungan invoice bulanan mitra reseller (alur pengguna, 2026-12-09):
 *
 * Invoice 1 — TAGIHAN ke mitra (satu-satunya yang dibayar):
 *    pokok tagihan bulan itu (tanpa prorata) + biaya admin + BHP USO (komponen tarif mitra, dari pokok).
 *    Contoh: 10.000.000 + 1.575.000 = 11.575.000.
 * Invoice 2 — RINCIAN tagihan internet (hanya informasi untuk mitra, bukan tagihan):
 *    Σ baris bandwidth yang berlaku bulan itu ("Internet Dedicated 200Mbps 1 November - 2 November 2026"
 *    = 200 × harga/Mbps × 2 / 30; pembagi = Konfigurasi mitra_prorate_days, bawaan 30; 0 = jumlah hari bulan itu)
 *    − potongan SLA + biaya admin & BHP USO yang sama. Contoh: 7.140.000 + 1.575.000 = 8.715.000.
 *
 * Cashback / revenue share = invoice 1 − invoice 2 (contoh 2.860.000), minimal 0.
 */
class MitraInvoicing
{
    public function __construct(
        private DedicatedPricing $pricing,
        private ConfigurationService $config,
    ) {}

    /**
     * @return array{invoice: array<string, mixed>, internet: array<string, mixed>, cashback: array<string, mixed>}
     */
    public function build(CustomerService $service, CarbonInterface $month, mixed $basePrice, mixed $downtimeHours = 0): array
    {
        $start = Carbon::parse($month)->startOfMonth()->startOfDay();
        $base = round((float) $basePrice, 2);

        // Biaya admin & BHP USO (komponen tarif mitra) dari pokok tagihan.
        $components = $service->price_components === null ? null : (array) $service->price_components;
        $fees = $this->pricing->fromInput($base, $components);
        $feesTotal = round((float) $fees['total'] - $base, 2);

        $lines = $this->internetLines($service, $start);
        $subtotal = round(array_sum(array_column($lines, 'amount')), 2);
        $billedDays = array_sum(array_column($lines, 'days'));
        $hours = round(min(max((float) $downtimeHours, 0), max($billedDays, 0) * 24), 2);
        $slaDeduction = $billedDays > 0 ? round($subtotal * $hours / ($billedDays * 24)) : 0.0;

        $internetTotal = round($subtotal - $slaDeduction + $feesTotal, 2);
        $invoiceTotal = round($base + $feesTotal, 2);

        return [
            // Invoice 1: yang ditagih & dibayar mitra.
            'invoice' => [
                'mitra_invoice' => 'tagihan',
                'month' => $start->format('Y-m'),
                'base_price' => $base,
                'components' => $fees['components'],
                'fees_total' => $feesTotal,
                'total' => $invoiceTotal,
            ],
            // Invoice 2: rincian tagihan internet, hanya informasi.
            'internet' => [
                'month' => $start->format('Y-m'),
                'prorate_days' => $this->divisor($start),
                'lines' => $lines,
                'internet_subtotal' => $subtotal,
                'sla' => ['downtime_hours' => $hours, 'billed_days' => $billedDays, 'deduction' => $slaDeduction],
                'base_price' => $base, // dasar biaya admin & BHP USO
                'components' => $fees['components'],
                'fees_total' => $feesTotal,
                'total' => $internetTotal,
            ],
            'cashback' => [
                'invoice_total' => $invoiceTotal,
                'internet_total' => $internetTotal,
                'amount' => max(0.0, round($invoiceTotal - $internetTotal, 2)),
            ],
        ];
    }

    /** Pembagi hari prorata: Konfigurasi mitra_prorate_days (bawaan 30), 0 = jumlah hari bulan itu. */
    public function divisor(CarbonInterface $month): int
    {
        $days = (int) $this->config->get('mitra_prorate_days', 30);

        return $days > 0 ? $days : Carbon::parse($month)->daysInMonth;
    }

    /**
     * Baris tagihan internet per bandwidth yang berlaku di bulan itu.
     *
     * @return list<array<string, mixed>>
     */
    public function internetLines(CustomerService $service, CarbonInterface $month): array
    {
        $start = Carbon::parse($month)->startOfMonth()->startOfDay();
        $end = $start->copy()->endOfMonth()->startOfDay();
        $divisor = $this->divisor($start);

        $lines = [];
        foreach ($this->segments($service, $start, $end) as [$from, $to, $row]) {
            $days = (int) round($from->diffInDays($to)) + 1;
            $monthly = $row['price_per_mbps'] * $row['bandwidth_down'];
            $lines[] = [
                'description' => 'Internet Dedicated '.$row['bandwidth_down'].'Mbps '
                    .$from->translatedFormat('j F').' - '.$to->translatedFormat('j F Y'),
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'days' => $days,
                'bandwidth_down' => $row['bandwidth_down'],
                'bandwidth_up' => $row['bandwidth_up'],
                'price_per_mbps' => $row['price_per_mbps'],
                'monthly_amount' => round($monthly, 2),
                'amount' => round($monthly * $days / $divisor),
            ];
        }

        return $lines;
    }

    /**
     * Potongan bulan per baris riwayat bandwidth yang berlaku.
     *
     * @return list<array{0: Carbon, 1: Carbon, 2: array{bandwidth_down: int, bandwidth_up: ?int, price_per_mbps: float}}>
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
                'bandwidth_up' => $r->bandwidth_up !== null ? (int) $r->bandwidth_up : null,
                'price_per_mbps' => (float) $r->price_per_mbps,
            ])
            ->values();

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
