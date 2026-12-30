<?php

namespace App\Services\Customer;

use App\Models\Billing;
use App\Models\Customer;
use App\Models\CustomerRating;
use App\Models\CustomerService;
use App\Models\NetworkAction;
use App\Services\Receipts\ReceiptPrintGuard;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Rating pelanggan semu 1–10 (prioritas gangguan & kandidat undian).
 *
 * - Hanya pelanggan TIDAK terarsip dengan layanan active/suspended yang dinilai.
 *   Pelanggan terarsip (soft delete = arsip/blacklist), prospek, layanan pending
 *   atau terminated tidak punya baris; barisnya dihapus pada perhitungan berikutnya.
 * - Data dibaca per potongan 500 pelanggan dengan query agregat (tanpa N+1),
 *   lalu ditulis dengan upsert (customer_id unik) → idempoten.
 * - Murni baca dari tabel transaksi; hanya menulis customer_ratings. Tidak
 *   mengubah tagihan, pembayaran, atau status layanan.
 */
class CustomerRatingService
{
    public const CHUNK = 500;

    private const RATED_STATUSES = [CustomerService::STATUS_ACTIVE, CustomerService::STATUS_SUSPENDED];

    /**
     * Hitung ulang rating. $customerIds null = semua pelanggan (sekaligus membersihkan
     * baris yang tidak lagi memenuhi syarat).
     *
     * @param  list<int>|null  $customerIds
     * @return array{rated: int, removed: int}
     */
    public function recalculate(?array $customerIds = null): array
    {
        $today = CarbonImmutable::now(ReceiptPrintGuard::OFFICE_TIMEZONE)->startOfDay();
        $now = Carbon::now()->startOfSecond();
        $referencePrice = $this->referencePrice();
        $rated = 0;
        $ratedIds = [];

        Customer::query()
            ->select(['id', 'installation_date'])
            ->regular()
            ->when($customerIds !== null, fn ($q) => $q->whereIn('id', $customerIds))
            ->whereHas('services', fn ($q) => $q->whereIn('status', self::RATED_STATUSES))
            ->chunkById(self::CHUNK, function (Collection $customers) use ($customerIds, $today, $now, $referencePrice, &$rated, &$ratedIds) {
                $rows = $this->rowsFor($customers, $today, $now, $referencePrice);
                if ($rows === []) {
                    return;
                }

                DB::table('customer_ratings')->upsert($rows, ['customer_id'], array_values(array_diff(array_keys($rows[0]), ['customer_id', 'created_at'])));
                $rated += count($rows);
                if ($customerIds !== null) {
                    array_push($ratedIds, ...array_column($rows, 'customer_id'));
                }
            });

        // Baris pelanggan yang tidak lagi memenuhi syarat (diarsipkan, layanan berhenti, dsb.).
        $removed = $customerIds === null
            ? CustomerRating::whereNotIn('customer_id', fn ($q) => $this->eligibleCustomerIds($q))->delete()
            : CustomerRating::whereIn('customer_id', array_diff($customerIds, $ratedIds))->delete();

        return ['rated' => $rated, 'removed' => $removed];
    }

    /**
     * Nilai komponen & skor dari sinyal mentah (fungsi murni, mudah diuji).
     *
     * @param  array{avg_days_late: ?float, paid_count: int, overdue_count: int, tenure_months: int, monthly_price: float, suspensions: int, currently_suspended: bool, promises: int, promises_kept: int, payments: int, collected_payments: int}  $s
     * @return array{score: int, score_raw: float, components: array<string, array{value: float, weight: int|float, points: float, detail: array}>}
     */
    public function score(array $s, float $referencePrice): array
    {
        $cfg = config('rating');
        $clamp = fn (float $v) => max(0.0, min(1.0, $v));

        $values = [
            'punctuality' => $s['avg_days_late'] === null
                ? (float) $cfg['punctuality_neutral']
                : $clamp(1 - $s['avg_days_late'] / max(1, (int) $cfg['punctuality_zero_at_days'])),
            'arrears' => (float) ($cfg['arrears_scale'][min($s['overdue_count'], count($cfg['arrears_scale']) - 1)] ?? 0),
            'tenure' => $clamp($s['tenure_months'] / max(1, (int) $cfg['tenure_full_months'])),
            'package' => $clamp($s['monthly_price'] / max(1.0, $referencePrice)),
            'suspension' => $clamp(1 - ($s['suspensions'] + ($s['currently_suspended'] ? 1 : 0)) * (float) $cfg['suspension_penalty']),
            'promises' => $s['promises'] === 0 ? 1.0 : $clamp($s['promises_kept'] / $s['promises']),
            'self_pay' => $s['payments'] === 0
                ? (float) $cfg['self_pay_neutral']
                : $clamp(($s['payments'] - $s['collected_payments']) / $s['payments']),
        ];

        $details = [
            'punctuality' => ['avg_days_late' => $s['avg_days_late'] === null ? null : round($s['avg_days_late'], 1), 'paid_billings' => $s['paid_count']],
            'arrears' => ['overdue_billings' => $s['overdue_count']],
            'tenure' => ['months' => $s['tenure_months']],
            'package' => ['monthly_price' => $s['monthly_price'], 'reference_price' => $referencePrice],
            'suspension' => ['suspends' => $s['suspensions'], 'currently_suspended' => $s['currently_suspended']],
            'promises' => ['due' => $s['promises'], 'kept' => $s['promises_kept']],
            'self_pay' => ['payments' => $s['payments'], 'collected_by_collector' => $s['collected_payments']],
        ];

        $weights = $cfg['weights'];
        $totalWeight = max(1, array_sum($weights));
        $components = [];
        $points = 0.0;
        foreach ($weights as $key => $weight) {
            $value = round($values[$key] ?? 0.0, 3);
            $earned = $weight * $value;
            $points += $earned;
            $components[$key] = ['value' => $value, 'weight' => $weight, 'points' => round($earned, 2), 'detail' => $details[$key] ?? []];
        }

        $raw = round($points * 100 / $totalWeight, 2);

        return [
            'score' => max(1, min(10, 1 + (int) round($raw * 9 / 100))),
            'score_raw' => $raw,
            'components' => $components,
        ];
    }

    public static function tierFor(int $score): string
    {
        $tiers = config('rating.tiers');

        return match (true) {
            $score >= (int) $tiers['high'] => CustomerRating::TIER_HIGH,
            $score >= (int) $tiers['medium'] => CustomerRating::TIER_MEDIUM,
            default => CustomerRating::TIER_LOW,
        };
    }

    /** Subquery customer_id yang boleh dinilai (tidak terarsip, layanan active/suspended). */
    private function eligibleCustomerIds($query)
    {
        return $query->select('customer_services.customer_id')
            ->from('customer_services')
            ->join('customers', 'customers.id', '=', 'customer_services.customer_id')
            ->whereNull('customers.deleted_at')
            ->whereNull('customer_services.deleted_at')
            ->whereIn('customer_services.status', self::RATED_STATUSES);
    }

    /** Harga acuan nilai paket: config, atau harga tertinggi layanan yang dinilai. */
    private function referencePrice(): float
    {
        $configured = config('rating.package_reference_price');
        if ($configured !== null && (float) $configured > 0) {
            return (float) $configured;
        }

        $max = (float) DB::table('customer_services')
            ->join('customers', 'customers.id', '=', 'customer_services.customer_id')
            ->whereNull('customers.deleted_at')
            ->whereNull('customer_services.deleted_at')
            ->whereIn('customer_services.status', self::RATED_STATUSES)
            ->max('customer_services.monthly_price');

        return $max > 0 ? $max : 1.0;
    }

    /**
     * @param  Collection<int, Customer>  $customers
     * @return list<array<string, mixed>>
     */
    private function rowsFor(Collection $customers, CarbonImmutable $today, Carbon $now, float $referencePrice): array
    {
        $ids = $customers->pluck('id')->all();
        $todayStr = $today->toDateString();
        $windowStart = $today->subMonths((int) config('rating.window_months', 12))->toDateString();
        $grace = (int) config('rating.promise_grace_days', 2);

        // Satu layanan per pelanggan (aturan ISP); bila lebih dari satu, ambil yang terbaru.
        $services = CustomerService::query()
            ->whereIn('customer_id', $ids)
            ->whereIn('status', self::RATED_STATUSES)
            ->orderBy('id')
            ->get(['id', 'customer_id', 'status', 'monthly_price', 'activation_date', 'created_at'])
            ->keyBy('customer_id');

        // Tagihan lunas dalam rentang (saldo awal tidak dinilai: tanggalnya dari pembukuan lama).
        $paid = Billing::query()
            ->whereIn('customer_id', $ids)
            ->where('status', Billing::STATUS_PAID)
            ->where('billing_type', '!=', Billing::TYPE_OPENING)
            ->whereNotNull('paid_at')
            ->where(fn ($q) => $q->where('total_amount', '>', 0)->orWhere('discount', '>', 0)) // gratis (Rp 0) bukan bukti tepat bayar
            ->whereBetween('due_date', [$windowStart, $todayStr])
            ->get(['customer_id', 'due_date', 'paid_at'])
            ->groupBy('customer_id');

        // Tagihan belum lunas (termasuk saldo awal: tetap utang nyata).
        $unpaid = Billing::query()
            ->whereIn('customer_id', $ids)
            ->unpaid()
            ->withSum('payments', 'amount')
            ->get(['id', 'customer_id', 'status', 'total_amount', 'due_date'])
            ->groupBy('customer_id');

        $suspensions = DB::table('network_actions')
            ->join('customer_services', 'customer_services.id', '=', 'network_actions.customer_service_id')
            ->whereIn('customer_services.customer_id', $ids)
            ->where('network_actions.type', NetworkAction::TYPE_SUSPEND)
            ->where('network_actions.status', NetworkAction::STATUS_SUCCEEDED)
            ->where('network_actions.source', '!=', 'archive')
            ->where('network_actions.created_at', '>=', $windowStart)
            ->groupBy('customer_services.customer_id')
            ->selectRaw('customer_services.customer_id, count(*) as total')
            ->pluck('total', 'customer_id');

        // Pembayaran sah dalam rentang; ditandai bila berasal dari setoran petugas kolektif.
        $payments = DB::table('payments')
            ->join('billings', 'billings.id', '=', 'payments.billing_id')
            ->leftJoin('collection_receipts', 'collection_receipts.payment_id', '=', 'payments.id')
            ->whereIn('billings.customer_id', $ids)
            ->whereNull('billings.deleted_at')
            ->where('payments.payment_date', '>=', $windowStart)
            ->get(['billings.customer_id', 'payments.payment_date', 'collection_receipts.id as receipt_id'])
            ->groupBy('customer_id');

        // Janji bayar yang tanggalnya (plus toleransi) sudah lewat.
        $promises = DB::table('collection_visits')
            ->join('collection_assignments', 'collection_assignments.id', '=', 'collection_visits.assignment_id')
            ->whereIn('collection_assignments.customer_id', $ids)
            ->whereNotNull('collection_visits.promised_date')
            ->where('collection_visits.promised_date', '>=', $windowStart)
            ->where('collection_visits.promised_date', '<', $today->subDays($grace)->toDateString())
            ->get(['collection_assignments.customer_id', 'collection_visits.visited_at', 'collection_visits.promised_date'])
            ->groupBy('customer_id');

        $rows = [];
        foreach ($customers as $customer) {
            $service = $services->get($customer->id);
            if (! $service) {
                continue;
            }

            // Ketepatan bayar: rata-rata hari terlambat (bayar sebelum jatuh tempo = 0).
            $late = ($paid->get($customer->id) ?? collect())->map(function (Billing $b) {
                // Bandingkan tanggal kalender (WIB), bukan selisih jam.
                $paidDate = CarbonImmutable::parse($b->paid_at->copy()->setTimezone(ReceiptPrintGuard::OFFICE_TIMEZONE)->toDateString());

                return max(0, (int) CarbonImmutable::parse($b->due_date->toDateString())->diffInDays($paidDate, false));
            });

            $overdueCount = 0;
            $overdueAmount = 0.0;
            $outstanding = 0.0;
            foreach ($unpaid->get($customer->id) ?? [] as $billing) {
                $sisa = $billing->outstandingAmount();
                $outstanding += $sisa;
                if ($sisa > 0 && $billing->due_date && $billing->due_date->toDateString() < $todayStr) {
                    $overdueCount++;
                    $overdueAmount += $sisa;
                }
            }

            $customerPayments = $payments->get($customer->id) ?? collect();
            $paymentDates = $customerPayments->pluck('payment_date')->map(fn ($d) => substr((string) $d, 0, 10));
            $customerPromises = $promises->get($customer->id) ?? collect();
            $kept = $customerPromises->filter(function ($p) use ($paymentDates, $grace) {
                $from = Carbon::parse($p->visited_at)->setTimezone(ReceiptPrintGuard::OFFICE_TIMEZONE)->toDateString();
                $until = Carbon::parse($p->promised_date)->addDays($grace)->toDateString();

                return $paymentDates->contains(fn ($d) => $d >= $from && $d <= $until);
            })->count();

            $start = $service->activation_date ?? $customer->installation_date ?? $service->created_at;
            $tenure = $start ? max(0, (int) floor(CarbonImmutable::parse($start->toDateString(), ReceiptPrintGuard::OFFICE_TIMEZONE)->diffInMonths($today, false))) : 0;

            $result = $this->score([
                'avg_days_late' => $late->isEmpty() ? null : (float) $late->avg(),
                'paid_count' => $late->count(),
                'overdue_count' => $overdueCount,
                'tenure_months' => $tenure,
                'monthly_price' => (float) $service->monthly_price,
                'suspensions' => (int) ($suspensions[$customer->id] ?? 0),
                'currently_suspended' => $service->status === CustomerService::STATUS_SUSPENDED,
                'promises' => $customerPromises->count(),
                'promises_kept' => $kept,
                'payments' => $customerPayments->count(),
                'collected_payments' => $customerPayments->whereNotNull('receipt_id')->count(),
            ], $referencePrice);

            $raffle = config('rating.raffle');
            $rows[] = [
                'customer_id' => $customer->id,
                'customer_service_id' => $service->id,
                'score' => $result['score'],
                'score_raw' => $result['score_raw'],
                'tier' => self::tierFor($result['score']),
                'raffle_eligible' => $result['score'] >= (int) $raffle['min_score']
                    && $service->status === CustomerService::STATUS_ACTIVE
                    && $overdueCount === 0
                    && $tenure >= (int) $raffle['min_tenure_months'],
                'service_status' => $service->status,
                'tenure_months' => min($tenure, 65535),
                'overdue_count' => $overdueCount,
                'overdue_amount' => round($overdueAmount, 2),
                'outstanding_amount' => round($outstanding, 2),
                'components' => json_encode($result['components']),
                'formula_version' => (string) config('rating.version'),
                'calculated_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        return $rows;
    }
}
