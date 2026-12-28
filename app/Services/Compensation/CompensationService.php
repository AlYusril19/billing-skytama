<?php

namespace App\Services\Compensation;

use App\Events\NotificationCenter\ApprovalDecided;
use App\Events\NotificationCenter\ApprovalRequested;
use App\Models\Billing;
use App\Models\BillingPeriod;
use App\Models\CompensationApplication;
use App\Models\Customer;
use App\Models\CustomerCompensation;
use App\Models\CustomerService;
use App\Models\RevenueShare;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Billing\BillingAdjustmentService;
use App\Services\Billing\BillingCycleService;
use App\Services\BillingPeriod\BillingPeriodService;
use App\Services\Deposit\DepositService;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Kompensasi pelanggan.
 *
 * - Downtime: harga × menit gangguan ÷ menit siklus. Gangguan yang melewati
 *   pergantian siklus dipecah per siklus (satu baris per siklus).
 * - Persentase: harga × persen.
 * - Nominal dibulatkan ke rupiah penuh. Harga = harga bulanan layanan saat diajukan.
 * - Hanya kompensasi yang disetujui yang memotong tagihan: tagihan siklus itu bila
 *   belum lunas, sisanya / bila sudah lunas → tagihan berikutnya (bukan deposit,
 *   agar tidak terhitung sebagai uang terkumpul).
 * - Cegah ganda: downtime tumpang tindih ditolak; persentase maks. satu per
 *   layanan per periode.
 * - Yang sudah disetujui hanya bisa dibatalkan (beralasan). Bila potongannya sudah
 *   dipakai di tagihan lunas, hanya superadmin; tagihannya terbuka lagi.
 */
class CompensationService
{
    /** Batalkan kompensasi yang potongannya sudah dipakai di tagihan lunas (superadmin). */
    public const CANCEL_PAID_PERMISSION = 'compensations.cancel-paid';

    public function __construct(
        private AuditLogger $audit,
        private BillingCycleService $cycles,
        private BillingPeriodService $periods,
    ) {}

    public static function rules(): array
    {
        return [
            'customer_service_id' => ['required', 'integer', 'exists:customer_services,id'],
            'method' => ['required', 'in:'.implode(',', array_keys(CustomerCompensation::METHODS))],
            'downtime_start' => ['required_if:method,downtime', 'nullable', 'date'],
            'downtime_end' => ['required_if:method,downtime', 'nullable', 'date', 'after:downtime_start', 'before_or_equal:now'],
            'percentage' => ['required_if:method,percentage', 'nullable', 'numeric', 'gt:0', 'max:100'],
            'billing_period_id' => ['required_if:method,percentage', 'nullable', 'integer', 'exists:billing_periods,id'],
            'reason' => ['required', 'string', 'max:1000'],
        ];
    }

    /**
     * Hitung tanpa menyimpan (pratinjau sebelum diajukan).
     *
     * @param  array<string, mixed>  $data
     * @return list<array<string, mixed>>
     */
    public function calculate(CustomerService $service, array $data): array
    {
        $price = (float) $service->monthly_price;

        if ($data['method'] === CustomerCompensation::METHOD_PERCENTAGE) {
            $period = BillingPeriod::findOrFail($data['billing_period_id']);
            $cycle = $this->cycles->usageCycleForPeriod($period, $service);
            $percentage = round((float) $data['percentage'], 2);

            return [[
                'billing_period_id' => $period->id,
                'period_code' => $period->code,
                'cycle_start' => $cycle['start']->toDateString(),
                'cycle_end' => $cycle['end']->toDateString(),
                'percentage' => $percentage,
                'base_price' => $price,
                'amount' => (float) round($price * $percentage / 100, 0, PHP_ROUND_HALF_UP),
                'formula' => 'Harga × persentase',
            ]];
        }

        $start = Carbon::parse($data['downtime_start'])->seconds(0);
        $end = Carbon::parse($data['downtime_end'])->seconds(0);
        $rows = [];
        $cursor = $start->copy();

        while ($cursor->lt($end)) {
            $cycle = $this->cycles->cycleContaining($cursor, $service);
            $cycleEndExclusive = $cycle['end']->copy()->addDay()->startOfDay();
            $segmentEnd = $end->copy()->min($cycleEndExclusive);
            $minutes = (int) $cursor->diffInMinutes($segmentEnd);
            $cycleMinutes = $cycle['days'] * 1440;
            // Bayar di akhir: gangguan di siklus November memotong tagihan periode Desember.
            [$billYear, $billMonth] = $this->cycles->billingMonthFor($cycle, $service);
            $period = $this->periods->findOrCreateFor(Carbon::create($billYear, $billMonth, 1));

            $rows[] = [
                'billing_period_id' => $period->id,
                'period_code' => $period->code,
                'cycle_start' => $cycle['start']->toDateString(),
                'cycle_end' => $cycle['end']->toDateString(),
                'downtime_start' => $cursor->toDateTimeString(),
                'downtime_end' => $segmentEnd->toDateTimeString(),
                'downtime_minutes' => $minutes,
                'cycle_minutes' => $cycleMinutes,
                'base_price' => $price,
                'amount' => (float) round($price * $minutes / $cycleMinutes, 0, PHP_ROUND_HALF_UP),
                'formula' => 'Harga × menit gangguan ÷ menit siklus',
            ];

            $cursor = $segmentEnd;
        }

        return $rows;
    }

    /**
     * Ajukan kompensasi (status pending). Satu gangguan lintas siklus → beberapa baris.
     *
     * @param  array<string, mixed>  $data
     * @return list<CustomerCompensation>
     */
    public function create(CustomerService $service, array $data, ?int $userId = null): array
    {
        $userId ??= Auth::id();

        return DB::transaction(function () use ($service, $data, $userId) {
            // Kunci layanan: dua pengajuan bersamaan tidak lolos cek duplikasi.
            CustomerService::query()->whereKey($service->id)->lockForUpdate()->first();
            $this->guardDuplicate($service, $data);

            $rows = $this->calculate($service, $data);
            $group = (string) Str::uuid();
            $created = [];

            foreach ($rows as $row) {
                $compensation = CustomerCompensation::create([
                    'compensation_number' => 'TMP-'.uniqid('', true),
                    'customer_id' => $service->customer_id,
                    'customer_service_id' => $service->id,
                    'billing_period_id' => $row['billing_period_id'],
                    'method' => $data['method'],
                    'downtime_start' => $row['downtime_start'] ?? null,
                    'downtime_end' => $row['downtime_end'] ?? null,
                    'downtime_minutes' => $row['downtime_minutes'] ?? null,
                    'cycle_start' => $row['cycle_start'],
                    'cycle_end' => $row['cycle_end'],
                    'cycle_minutes' => $row['cycle_minutes'] ?? null,
                    'percentage' => $row['percentage'] ?? null,
                    'base_price' => $row['base_price'],
                    'amount' => $row['amount'],
                    'status' => CustomerCompensation::STATUS_PENDING,
                    'reason' => $data['reason'],
                    'calculation' => $row,
                    'group_key' => count($rows) > 1 ? $group : null,
                    'created_by' => $userId,
                ]);
                $compensation->update(['compensation_number' => sprintf('KMP%s%06d', now()->format('ym'), $compensation->id)]);

                $this->audit->record('compensation.created', 'compensations', $compensation, null, [
                    'method' => $compensation->method,
                    'amount' => (float) $compensation->amount,
                    'period' => $row['period_code'],
                    'downtime_minutes' => $compensation->downtime_minutes,
                    'percentage' => $compensation->percentage !== null ? (float) $compensation->percentage : null,
                ], $compensation->compensation_number.' · '.$service->service_number.' — '.$data['reason']);
                ApprovalRequested::dispatch('compensation', $compensation->id, $userId);

                $created[] = $compensation;
            }

            return $created;
        });
    }

    /** Setujui lalu langsung potong tagihan yang sudah ada (bila ada). */
    public function approve(CustomerCompensation $compensation, ?int $userId = null): CustomerCompensation
    {
        $userId ??= Auth::id();

        DB::transaction(function () use ($compensation, $userId) {
            $locked = CustomerCompensation::query()->whereKey($compensation->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== CustomerCompensation::STATUS_PENDING) {
                throw new DomainException('Hanya kompensasi yang menunggu persetujuan yang dapat disetujui.');
            }

            $locked->update([
                'status' => CustomerCompensation::STATUS_APPROVED,
                'approved_by' => $userId,
                'approved_at' => now(),
            ]);

            $this->audit->record('compensation.approved', 'compensations', $locked, ['status' => 'pending'], [
                'status' => 'approved',
                'amount' => (float) $locked->amount,
            ], $locked->compensation_number);
            ApprovalDecided::dispatch('compensation', $locked->id, 'approved', $userId);
        });

        $this->applyToOpenBillings($compensation->fresh());

        return $compensation->fresh();
    }

    public static function canCancelPaid(?User $user): bool
    {
        return (bool) $user?->can(self::CANCEL_PAID_PERMISSION);
    }

    /**
     * Tagihan yang dihitung ulang bila kompensasi ini dibatalkan.
     *
     * @return list<array{billing: Billing, before: float, after: float, outstanding: float, paid: bool}>
     */
    public function cancelEffects(CustomerCompensation $compensation): array
    {
        return $compensation->applications()->with('billing')->get()
            ->filter(fn (CompensationApplication $a) => $a->billing && ! $a->billing->trashed() && $a->billing->status !== Billing::STATUS_CANCELLED)
            ->map(function (CompensationApplication $a) {
                $after = round((float) $a->billing->total_amount + (float) $a->amount, 2);

                return [
                    'billing' => $a->billing,
                    'before' => (float) $a->billing->total_amount,
                    'after' => $after,
                    'outstanding' => max(0, round($after - (float) $a->billing->payments()->sum('amount'), 2)),
                    'paid' => $a->billing->status === Billing::STATUS_PAID,
                ];
            })->values()->all();
    }

    /**
     * Batalkan beserta potongannya di tagihan. Bila tagihannya sudah lunas, hanya pemegang CANCEL_PAID_PERMISSION
     * (superadmin): tagihan itu terbuka lagi sebesar potongannya. Pembayaran yang sudah masuk tidak diubah.
     */
    public function cancel(CustomerCompensation $compensation, string $reason, ?int $userId = null): CustomerCompensation
    {
        $userId ??= Auth::id();

        DB::transaction(function () use ($compensation, $reason, $userId) {
            // Urutan kunci sama dengan potongan & pembayaran: pelanggan dulu.
            Customer::withTrashed()->whereKey($compensation->customer_id)->lockForUpdate()->first();
            $locked = CustomerCompensation::query()->whereKey($compensation->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === CustomerCompensation::STATUS_CANCELLED) {
                throw new DomainException('Kompensasi ini sudah dibatalkan.');
            }

            $applications = $locked->applications()->with('billing')->get();
            $paidIds = $applications->filter(fn ($a) => $a->billing?->status === Billing::STATUS_PAID)->pluck('billing_id');

            if ($paidIds->isNotEmpty()) {
                if (! self::canCancelPaid($userId ? User::find($userId) : null)) {
                    throw new DomainException('Potongan kompensasi ini sudah dipakai di tagihan yang lunas; hanya superadmin yang dapat membatalkannya.');
                }

                $share = RevenueShare::query()->whereIn('billing_id', $paidIds)->where('status', RevenueShare::STATUS_PAID)->lockForUpdate()->first();
                if ($share) {
                    throw new DomainException("Revenue share mitra {$share->number} untuk tagihan {$share->invoice_number} sudah dicairkan; batalkan pencairannya dulu.");
                }
            }

            $old = $locked->only(['status', 'applied_amount']);
            $billingIds = $applications->pluck('billing_id')->all();

            foreach ($applications as $application) {
                $application->delete();
            }

            $locked->update([
                'status' => CustomerCompensation::STATUS_CANCELLED,
                'applied_amount' => 0,
                'cancelled_by' => $userId,
                'cancelled_at' => now(),
                'cancel_reason' => $reason,
            ]);

            $this->audit->record('compensation.cancelled', 'compensations', $locked, $old, [
                'status' => 'cancelled',
                'applied_amount' => 0,
            ], $locked->compensation_number.' — '.$reason, ['released_billing_ids' => $billingIds, 'reopened_billing_ids' => $paidIds->values()->all()]);

            // Satu transaksi: potongan tidak pernah lepas tanpa tagihannya ikut dihitung ulang.
            foreach (Billing::query()->whereIn('id', $billingIds)->orderBy('id')->get() as $billing) {
                app(BillingAdjustmentService::class)->recalculateNow($billing, 'Kompensasi '.$locked->compensation_number.' dibatalkan', [], $userId);
            }

            ApprovalDecided::dispatch('compensation', $locked->id, 'cancelled', $userId, $reason);
        });

        return $compensation->fresh();
    }

    /**
     * Potong satu tagihan dengan kompensasi disetujui milik layanannya yang masih
     * bersisa dan periodenya ≤ periode tagihan (tertua dulu).
     */
    public function applyPendingTo(Billing $billing): void
    {
        // Kompensasi hanya memotong tagihan hasil sistem, bukan saldo awal migrasi.
        if ($billing->status !== Billing::STATUS_UNPAID || $billing->isOpening()) {
            return;
        }

        $ordinal = $this->ordinal($billing->billingPeriod);

        $pending = CustomerCompensation::query()
            ->where('customer_service_id', $billing->customer_service_id)
            ->where('status', CustomerCompensation::STATUS_APPROVED)
            ->whereRaw('amount - applied_amount > 0')
            ->with('period')
            ->orderBy('billing_period_id')
            ->orderBy('id')
            ->get()
            ->filter(fn (CustomerCompensation $c) => $this->ordinal($c->period) <= $ordinal);

        if ($pending->isEmpty()) {
            return;
        }

        $adjustments = app(BillingAdjustmentService::class);

        DB::transaction(function () use ($billing, $pending, $adjustments) {
            $locked = $adjustments->lock($billing);

            foreach ($pending as $compensation) {
                $comp = CustomerCompensation::query()->whereKey($compensation->id)->lockForUpdate()->first();
                $room = round((float) $locked->total_amount - (float) $locked->payments()->sum('amount'), 2);
                $take = round(min($comp->remainingAmount(), max($room, 0)), 2);

                if ($take <= 0 || $comp->status !== CustomerCompensation::STATUS_APPROVED) {
                    continue;
                }

                $application = CompensationApplication::firstOrNew([
                    'customer_compensation_id' => $comp->id,
                    'billing_id' => $locked->id,
                ]);
                $application->amount = round((float) $application->amount + $take, 2);
                $application->save();

                $applied = round((float) $comp->applied_amount + $take, 2);
                $comp->update([
                    'applied_amount' => $applied,
                    'status' => $applied >= (float) $comp->amount ? CustomerCompensation::STATUS_APPLIED : CustomerCompensation::STATUS_APPROVED,
                ]);

                $locked = $adjustments->recalculate($locked, 'Kompensasi '.$comp->compensation_number);

                $this->audit->record('compensation.applied', 'compensations', $comp, null, [
                    'billing' => $locked->invoice_number,
                    'amount' => $take,
                    'remaining' => $comp->remainingAmount(),
                ], $comp->compensation_number.' memotong '.$locked->invoice_number);
            }
        });
    }

    /** Total kompensasi yang memotong tagihan ini. */
    public function appliedTo(Billing $billing): float
    {
        return round((float) CompensationApplication::where('billing_id', $billing->id)->sum('amount'), 2);
    }

    /**
     * Lepas sebagian potongan dari tagihan (nominal tagihan turun di bawah
     * kompensasinya, mis. karena prorata suspend). Sisa kembali "disetujui" dan
     * dipakai di tagihan berikutnya. Dipanggil di dalam transaksi yang mengunci billing.
     */
    public function release(Billing $billing, float $amount): void
    {
        $applications = CompensationApplication::where('billing_id', $billing->id)->orderByDesc('id')->get();
        $left = $amount;

        foreach ($applications as $application) {
            if ($left <= 0) {
                break;
            }

            $take = round(min((float) $application->amount, $left), 2);
            $comp = CustomerCompensation::query()->whereKey($application->customer_compensation_id)->lockForUpdate()->first();

            if ($take >= (float) $application->amount) {
                $application->delete();
            } else {
                $application->update(['amount' => round((float) $application->amount - $take, 2)]);
            }

            $comp->update([
                'applied_amount' => max(0, round((float) $comp->applied_amount - $take, 2)),
                'status' => CustomerCompensation::STATUS_APPROVED,
            ]);
            $left = round($left - $take, 2);
        }
    }

    private function applyToOpenBillings(CustomerCompensation $compensation): void
    {
        $ordinal = $this->ordinal($compensation->period);

        $billings = Billing::query()
            ->with('billingPeriod')
            ->where('customer_service_id', $compensation->customer_service_id)
            ->unpaid()
            ->get()
            ->filter(fn (Billing $b) => $this->ordinal($b->billingPeriod) >= $ordinal)
            ->sortBy(fn (Billing $b) => $this->ordinal($b->billingPeriod));

        foreach ($billings as $billing) {
            if ($compensation->fresh()->remainingAmount() <= 0) {
                break;
            }

            $this->applyPendingTo($billing);
            app(DepositService::class)->autoAllocate($billing->fresh());
        }
    }

    /** @param  array<string, mixed>  $data */
    private function guardDuplicate(CustomerService $service, array $data): void
    {
        $active = CustomerCompensation::query()
            ->where('customer_service_id', $service->id)
            ->whereIn('status', CustomerCompensation::ACTIVE_STATUSES)
            ->where('method', $data['method']);

        if ($data['method'] === CustomerCompensation::METHOD_PERCENTAGE) {
            $duplicate = $active->where('billing_period_id', $data['billing_period_id'])->first();

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'billing_period_id' => "Layanan ini sudah punya kompensasi persentase di periode tersebut ({$duplicate->compensation_number}).",
                ]);
            }

            return;
        }

        $duplicate = $active
            ->where('downtime_start', '<', Carbon::parse($data['downtime_end'])->toDateTimeString())
            ->where('downtime_end', '>', Carbon::parse($data['downtime_start'])->toDateTimeString())
            ->first();

        if ($duplicate) {
            throw ValidationException::withMessages([
                'downtime_start' => "Waktu gangguan tumpang tindih dengan kompensasi {$duplicate->compensation_number}.",
            ]);
        }
    }

    private function ordinal(?BillingPeriod $period): int
    {
        return $period ? ((int) $period->year * 12 + (int) $period->month) : 0;
    }

    /** Daftar kompensasi dengan filter (web & API). */
    public function filter(array $filters, int $perPage = 25)
    {
        return $this->filtered($filters)
            ->with(['customer', 'service', 'period', 'creator', 'approver'])
            ->latest('id')
            ->paginate(min(max($perPage, 1), 100))
            ->withQueryString();
    }

    /**
     * Laporan total kompensasi (filter yang sama dengan daftar).
     *
     * @return array{count: int, amount: float, applied: float, by_status: array<string, array{count: int, amount: float}>}
     */
    public function summary(array $filters): array
    {
        $rows = $this->filtered($filters)
            ->reorder()
            ->selectRaw('status, COUNT(*) as total_count, SUM(amount) as total_amount, SUM(applied_amount) as total_applied')
            ->groupBy('status')
            ->get();

        $byStatus = [];
        foreach ($rows as $row) {
            $byStatus[$row->status] = ['count' => (int) $row->total_count, 'amount' => round((float) $row->total_amount, 2)];
        }

        $valid = $rows->where('status', '!=', CustomerCompensation::STATUS_CANCELLED);

        return [
            'count' => (int) $valid->sum('total_count'),
            'amount' => round((float) $valid->sum('total_amount'), 2),
            'applied' => round((float) $valid->sum('total_applied'), 2),
            'by_status' => $byStatus,
        ];
    }

    public static function filterRules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'customer_id' => ['nullable', 'integer'],
            'status' => ['nullable', 'in:'.implode(',', array_keys(CustomerCompensation::STATUSES))],
            'method' => ['nullable', 'in:'.implode(',', array_keys(CustomerCompensation::METHODS))],
            'billing_period_id' => ['nullable', 'integer'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    private function filtered(array $filters)
    {
        $search = $filters['search'] ?? null;

        return CustomerCompensation::query()
            ->when($filters['customer_id'] ?? null, fn ($q, $id) => $q->where('customer_id', $id))
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($filters['method'] ?? null, fn ($q, $m) => $q->where('method', $m))
            ->when($filters['billing_period_id'] ?? null, fn ($q, $id) => $q->where('billing_period_id', $id))
            ->when($search, fn ($q) => $q->where(fn ($q) => $q
                ->where('compensation_number', 'like', "%{$search}%")
                ->orWhereHas('customer', fn ($c) => $c->withTrashed()->nameLike($search))
                ->orWhereHas('service', fn ($s) => $s->withTrashed()->where('service_number', 'like', "%{$search}%"))));
    }
}
