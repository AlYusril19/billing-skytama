<?php

namespace App\Services\Billing;

use App\Models\Billing;
use App\Models\CustomerService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Ringkasan billing yang dihitung di database (SUM/COUNT), bukan dengan
 * memuat semua tagihan ke memori PHP. Hasilnya sama dengan aturan model:
 *
 * - dibayar   = jumlah payments per billing;
 * - sisa      = max(total - dibayar, 0) hanya untuk status unpaid (Billing::outstandingAmount);
 * - overdue   = unpaid dengan due_date < hari ini (Billing::isOverdue).
 *
 * Query dibuat portabel (MySQL/MariaDB & SQLite untuk test): tanpa GREATEST/DATEDIFF,
 * umur piutang memakai batas tanggal yang dihitung di PHP.
 */
class BillingStatsService
{
    /** Ekspresi SQL sisa tagihan (dipakai bersama alias join "paid_sum"). */
    private const OUTSTANDING = 'CASE WHEN billings.status = \'unpaid\' AND billings.total_amount - COALESCE(paid_sum.paid, 0) > 0 '
        .'THEN billings.total_amount - COALESCE(paid_sum.paid, 0) ELSE 0 END';

    /** Kelompok umur piutang: [label, hari minimum lewat, hari maksimum lewat]. */
    public const AGING_BUCKETS = [
        'current' => ['Belum Jatuh Tempo', null, 0],
        '1_7' => ['1–7 Hari', 1, 7],
        '8_30' => ['8–30 Hari', 8, 30],
        '31_60' => ['31–60 Hari', 31, 60],
        'over_60' => ['>60 Hari', 61, null],
    ];

    /**
     * Gabungkan total pembayaran per billing (alias paid_sum.paid) ke query billing.
     */
    public function withPaid(Builder $query): Builder
    {
        $payments = DB::table('payments')
            ->selectRaw('billing_id, SUM(amount) as paid')
            ->groupBy('billing_id');

        return $query->leftJoinSub($payments, 'paid_sum', 'paid_sum.billing_id', '=', 'billings.id');
    }

    /**
     * Ringkasan untuk query billing yang sudah difilter.
     *
     * @return array{count: int, amount: float, paid: float, outstanding: float, overdue_count: int, overdue_amount: float, paid_count: int, unpaid_count: int, cancelled_count: int, customers: int}
     */
    public function summary(Builder $query): array
    {
        $today = today()->toDateString();
        $outstanding = self::OUTSTANDING;

        $row = $this->withPaid($this->base($query))
            ->selectRaw("
                SUM(CASE WHEN billings.status <> 'cancelled' THEN 1 ELSE 0 END) as total_count,
                SUM(CASE WHEN billings.status <> 'cancelled' THEN billings.total_amount ELSE 0 END) as total_amount,
                SUM(CASE WHEN billings.status <> 'cancelled' THEN COALESCE(paid_sum.paid, 0) ELSE 0 END) as total_paid,
                SUM({$outstanding}) as total_outstanding,
                SUM(CASE WHEN billings.status = 'unpaid' AND billings.due_date < ? THEN 1 ELSE 0 END) as overdue_count,
                SUM(CASE WHEN billings.status = 'unpaid' AND billings.due_date < ? THEN {$outstanding} ELSE 0 END) as overdue_amount,
                SUM(CASE WHEN billings.status = 'paid' THEN 1 ELSE 0 END) as paid_count,
                SUM(CASE WHEN billings.status = 'unpaid' THEN 1 ELSE 0 END) as unpaid_count,
                SUM(CASE WHEN billings.status = 'cancelled' THEN 1 ELSE 0 END) as cancelled_count,
                COUNT(DISTINCT billings.customer_id) as customers
            ", [$today, $today])
            ->first();

        return [
            'count' => (int) ($row->total_count ?? 0),
            'amount' => round((float) ($row->total_amount ?? 0), 2),
            'paid' => round((float) ($row->total_paid ?? 0), 2),
            'outstanding' => round((float) ($row->total_outstanding ?? 0), 2),
            'overdue_count' => (int) ($row->overdue_count ?? 0),
            'overdue_amount' => round((float) ($row->overdue_amount ?? 0), 2),
            'paid_count' => (int) ($row->paid_count ?? 0),
            'unpaid_count' => (int) ($row->unpaid_count ?? 0),
            'cancelled_count' => (int) ($row->cancelled_count ?? 0),
            'customers' => (int) ($row->customers ?? 0),
        ];
    }

    /**
     * Jumlah & nominal piutang per kelompok umur (hanya unpaid dengan sisa > 0).
     *
     * @return array<string, array{label: string, count: int, amount: float}>
     */
    /**
     * Uang masuk per hari (pembayaran tagihan selain dari saldo deposit), $days hari terakhir
     * termasuk hari ini. Untuk grafik dashboard.
     *
     * @return list<array{date: string, amount: float, count: int}>
     */
    public function dailyCollections(int $days = 14): array
    {
        $start = today()->subDays($days - 1);
        $rows = DB::table('payments')
            ->selectRaw('payment_date as day, SUM(amount) as amount, COUNT(*) as n')
            ->whereDate('payment_date', '>=', $start->toDateString())
            ->whereDate('payment_date', '<=', today()->toDateString())
            ->where('amount', '>', 0)
            ->where(fn ($q) => $q->whereNull('payment_method')->orWhere('payment_method', '!=', 'deposit'))
            ->groupBy('payment_date')
            ->get()
            ->keyBy(fn ($r) => substr((string) $r->day, 0, 10));

        $result = [];
        for ($date = $start->copy(); $date->lte(today()); $date->addDay()) {
            $row = $rows[$date->toDateString()] ?? null;
            $result[] = ['date' => $date->toDateString(), 'amount' => round((float) ($row->amount ?? 0), 2), 'count' => (int) ($row->n ?? 0)];
        }

        return $result;
    }

    /**
     * Ringkasan hari ini untuk dashboard.
     *
     * @return array{collected: float, collected_count: int, due_today: int, due_today_amount: float, new_billings: int}
     */
    public function today(): array
    {
        $collections = $this->dailyCollections(1)[0];
        $due = Billing::query()->unpaid()->whereDate('due_date', today())->withSum('payments', 'amount')->get();

        return [
            'collected' => $collections['amount'],
            'collected_count' => $collections['count'],
            'due_today' => $due->count(),
            'due_today_amount' => round($due->sum(fn (Billing $b) => $b->outstandingAmount()), 2),
            'new_billings' => Billing::query()->whereDate('created_at', today())->count(),
        ];
    }

    public function aging(Builder $query): array
    {
        $outstanding = self::OUTSTANDING;
        $selects = [];
        $bindings = [];

        foreach (self::AGING_BUCKETS as $key => [$label, $min, $max]) {
            [$condition, $params] = $this->bucketCondition($key);
            $selects[] = "SUM(CASE WHEN {$condition} THEN 1 ELSE 0 END) as c_{$key}";
            $selects[] = "SUM(CASE WHEN {$condition} THEN {$outstanding} ELSE 0 END) as a_{$key}";
            array_push($bindings, ...$params, ...$params);
        }

        $row = $this->withPaid($this->base($query))
            ->whereRaw("({$outstanding}) > 0")
            ->selectRaw(implode(', ', $selects), $bindings)
            ->first();

        $result = [];
        foreach (self::AGING_BUCKETS as $key => [$label]) {
            $result[$key] = [
                'label' => $label,
                'count' => (int) ($row->{"c_{$key}"} ?? 0),
                'amount' => round((float) ($row->{"a_{$key}"} ?? 0), 2),
            ];
        }

        return $result;
    }

    /**
     * Batasi query billing ke satu kelompok umur (berdasarkan due_date).
     */
    public function whereAgingBucket(Builder $query, string $bucket): Builder
    {
        [$condition, $params] = $this->bucketCondition($bucket);

        return $query->whereRaw($condition, $params);
    }

    /**
     * Query daftar piutang bersisa > 0 dengan kolom payments_sum_amount
     * (agar Billing::paidAmount/outstandingAmount tidak query ulang).
     */
    public function outstandingList(Builder $query): Builder
    {
        return $this->withPaid($query)
            ->select('billings.*')
            ->selectRaw('COALESCE(paid_sum.paid, 0) as payments_sum_amount')
            ->whereRaw('('.self::OUTSTANDING.') > 0');
    }

    /** Kelompok umur untuk satu billing (dipakai saat menampilkan baris). */
    public static function bucketFor(int $daysPastDue): string
    {
        foreach (self::AGING_BUCKETS as $key => [, $min, $max]) {
            if (($min === null || $daysPastDue >= $min) && ($max === null || $daysPastDue <= $max)) {
                return $key;
            }
        }

        return 'over_60';
    }

    /**
     * Kandidat suspend: layanan aktif (customer tidak diarsipkan, tanpa toleransi
     * yang masih berlaku) yang punya tagihan unpaid bersisa dengan jatuh tempo
     * paling lambat (hari ini - batas hari). Tagihan yang dipakai = jatuh tempo
     * paling awal, sama seperti perilaku sebelumnya.
     *
     * @return Collection<int, CustomerService>
     */
    public function suspensionCandidates(int $suspendAfterDays): Collection
    {
        $billings = $this->suspensionBillings($suspendAfterDays)
            ->orderBy('billings.due_date')
            ->orderBy('billings.id')
            ->get()
            ->unique('customer_service_id');

        if ($billings->isEmpty()) {
            return collect();
        }

        $services = CustomerService::query()
            ->with(['customer', 'connection.router'])
            ->whereIn('id', $billings->pluck('customer_service_id'))
            ->orderBy('id')
            ->get();

        $byService = $billings->keyBy('customer_service_id');

        return $services->map(function (CustomerService $service) use ($byService) {
            $billing = $byService[$service->id];
            $service->suspension_billing = $billing;
            $service->suspension_outstanding = $billing->outstandingAmount();
            $service->suspension_days_overdue = $billing->daysPastDue();

            return $service;
        })->values();
    }

    /** Jumlah kandidat suspend (untuk dashboard) tanpa memuat datanya. */
    public function countSuspensionCandidates(int $suspendAfterDays): int
    {
        return (int) $this->suspensionBillings($suspendAfterDays)
            ->reorder()
            ->distinct()
            ->count('billings.customer_service_id');
    }

    /**
     * Sisa tagihan per layanan (Phase 11, snapshot & Review Restore).
     *
     * @param  list<int>  $serviceIds
     * @return array<int, array{outstanding: float, unpaid_count: int, overdue_count: int, oldest_due: string|null}>
     */
    public function serviceOutstanding(array $serviceIds, int $suspendAfterDays): array
    {
        if ($serviceIds === []) {
            return [];
        }

        $before = today()->subDays(max($suspendAfterDays, 1) - 1);
        $result = array_fill_keys($serviceIds, ['outstanding' => 0.0, 'unpaid_count' => 0, 'overdue_count' => 0, 'oldest_due' => null]);

        $this->outstandingList(Billing::query())
            ->where('billings.status', Billing::STATUS_UNPAID)
            ->whereIn('billings.customer_service_id', $serviceIds)
            ->orderBy('billings.due_date')
            ->get()
            ->each(function (Billing $billing) use (&$result, $before) {
                $row = &$result[$billing->customer_service_id];
                $row['outstanding'] = round($row['outstanding'] + $billing->outstandingAmount(), 2);
                $row['unpaid_count']++;
                $row['oldest_due'] ??= $billing->due_date?->toDateString();

                if ($billing->due_date !== null && $billing->due_date->lt($before)) {
                    $row['overdue_count']++;
                }
            });

        return $result;
    }

    /**
     * Kandidat Review Restore: layanan suspend milik customer yang tidak diarsipkan.
     * restore_eligible = tidak ada lagi tagihan bersisa yang lewat batas suspend
     * (pembayaran sebagian belum cukup). Restore tetap harus disetujui admin.
     *
     * @return Collection<int, CustomerService>
     */
    public function restoreCandidates(int $suspendAfterDays): Collection
    {
        $services = CustomerService::query()
            ->with(['customer', 'connection.router'])
            ->where('status', CustomerService::STATUS_SUSPENDED)
            ->whereHas('customer')
            ->orderBy('id')
            ->get();

        $outstanding = $this->serviceOutstanding($services->pluck('id')->all(), $suspendAfterDays);

        return $services->map(function (CustomerService $service) use ($outstanding) {
            $row = $outstanding[$service->id];
            $service->restore_outstanding = $row['outstanding'];
            $service->restore_overdue_count = $row['overdue_count'];
            $service->restore_eligible = $row['overdue_count'] === 0;
            // Nilai hitungan, bukan kolom: jangan sampai ikut tersimpan saat layanan di-update.
            $service->syncOriginalAttributes(['restore_outstanding', 'restore_overdue_count', 'restore_eligible']);

            return $service;
        })->values();
    }

    /** Tagihan yang membuat layanannya layak disuspend. */
    private function suspensionBillings(int $suspendAfterDays): Builder
    {
        // due_date <= today - N  ⇔  due_date < today - N + 1
        $before = today()->subDays(max($suspendAfterDays, 1) - 1)->toDateString();

        return $this->outstandingList(Billing::query())
            ->where('billings.status', Billing::STATUS_UNPAID)
            ->where('billings.due_date', '<', $before)
            ->whereHas('customerService', fn ($q) => $q
                ->where('status', CustomerService::STATUS_ACTIVE)
                ->where(fn ($q) => $q->whereNull('suspension_tolerance_until')
                    ->orWhere('suspension_tolerance_until', '<=', now()->toDateTimeString()))
                ->dedicated(false) // dedicated: suspend manual oleh admin, bukan Review Suspend
                ->whereHas('customer'));
    }

    /** Query dasar tanpa kolom/urutan/eager load, siap diagregasi. */
    private function base(Builder $query): Builder
    {
        $base = clone $query;
        $base->getQuery()->orders = null;
        $base->getQuery()->columns = null;

        return $base->setEagerLoads([]);
    }

    /** @return array{0: string, 1: list<string>} */
    private function bucketCondition(string $bucket): array
    {
        [, $min, $max] = self::AGING_BUCKETS[$bucket];
        $today = today();
        $conditions = [];
        $params = [];

        // lewat >= min hari  ⇔  due_date <= today - min  ⇔  due_date < today - min + 1
        // (pakai "<" agar benar juga bila kolom tersimpan sebagai "Y-m-d 00:00:00").
        if ($min !== null) {
            $conditions[] = 'billings.due_date < ?';
            $params[] = $today->copy()->subDays($min - 1)->toDateString();
        }

        // lewat <= max hari  ⇔  due_date >= today - max
        if ($max !== null) {
            $conditions[] = 'billings.due_date >= ?';
            $params[] = $today->copy()->subDays($max)->toDateString();
        }

        return [implode(' AND ', $conditions) ?: '1 = 1', $params];
    }
}
