<?php

namespace App\Services\CustomerService;

use App\Models\Billing;
use App\Models\Customer;
use App\Models\CustomerService;
use App\Models\ServicePackage;
use App\Models\ServicePackageChange;
use App\Services\Audit\AuditLogger;
use App\Services\Billing\BillingAdjustmentService;
use App\Services\Billing\BillingCycleService;
use App\Services\Deposit\DepositService;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Ubah paket layanan (aturan ISP: 1 customer = 1 layanan, paket bisa diganti).
 *
 * - Upgrade (harga baru lebih tinggi): berlaku pada tanggal efektif (hari ini atau
 *   mundur ke awal siklus berjalan). Tagihan siklus itu dihitung ulang dengan prorata
 *   selisih: hari sebelum tanggal efektif harga lama, sejak tanggal efektif harga baru.
 *   Tagihan siklus sesudahnya yang sudah terbit ditagih penuh harga baru.
 * - Downgrade (lebih murah): dijadwalkan mulai siklus berikutnya. Siklus berjalan
 *   sudah dibayar di muka dengan harga lama (tanpa refund). Tagihan siklus baru
 *   memakai harga baru walau digenerate sebelum tanggal efektif.
 * - Ganti paket dengan harga sama: langsung berlaku, nominal tidak berubah.
 * - Prorata nonaktif (konfigurasi): upgrade juga dijadwalkan ke siklus berikutnya.
 *
 * Profile PPPoE di router tidak diubah otomatis.
 */
class PackageChangeService
{
    public function __construct(
        private BillingCycleService $cycles,
        private BillingAdjustmentService $adjustments,
        private AuditLogger $audit,
    ) {}

    /** @return array<string, mixed> */
    public static function rules(): array
    {
        return [
            'service_package_id' => ['required', 'integer', Rule::exists('service_packages', 'id')->where('is_active', true)],
            'monthly_price' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'effective_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function scheduled(CustomerService $service): ?ServicePackageChange
    {
        return ServicePackageChange::query()
            ->where('customer_service_id', $service->id)
            ->where('status', ServicePackageChange::STATUS_SCHEDULED)
            ->latest('id')
            ->first();
    }

    public function history(CustomerService $service): Collection
    {
        return ServicePackageChange::query()
            ->where('customer_service_id', $service->id)
            ->with('creator')
            ->latest('effective_date')->latest('id')
            ->get();
    }

    /**
     * Harga yang berlaku di satu siklus: harga di awal siklus + perubahan harga di
     * tengah siklus (upgrade). Memperhitungkan downgrade terjadwal dan ubah paket yang
     * sudah berlaku setelah siklus itu (tagihan bayar di akhir terbit belakangan).
     *
     * @param  array{start: CarbonInterface, end: CarbonInterface}  $cycle
     * @return array{price: float, package_name: string, changes: list<array{from: string, price: float}>}
     */
    public function pricingFor(CustomerService $service, array $cycle): array
    {
        $start = $cycle['start']->toDateString();
        $end = $cycle['end']->toDateString();
        $changes = ServicePackageChange::query()
            ->where('customer_service_id', $service->id)
            ->whereIn('status', [ServicePackageChange::STATUS_SCHEDULED, ServicePackageChange::STATUS_APPLIED])
            ->orderBy('effective_date')->orderBy('id')
            ->get();

        $before = $changes->filter(fn ($c) => $c->effective_date->toDateString() <= $start)->last();
        $within = $changes->filter(fn ($c) => $c->effective_date->toDateString() > $start && $c->effective_date->toDateString() <= $end)->values();
        $after = $changes->first(fn ($c) => $c->effective_date->toDateString() > $start);

        // Harga di awal siklus: perubahan terakhir sebelumnya; bila ada perubahan sesudahnya, harga asalnya.
        [$price, $name] = match (true) {
            $before !== null => [(float) $before->to_price, $before->to_package_name],
            $after !== null => [(float) $after->from_price, $after->from_package_name],
            default => [(float) $service->monthly_price, (string) $service->package?->name],
        };

        return [
            'price' => $price,
            'package_name' => $within->isNotEmpty() ? $within->last()->to_package_name : $name,
            'changes' => $within->map(fn ($c) => ['from' => $c->effective_date->toDateString(), 'price' => (float) $c->to_price])->all(),
        ];
    }

    /**
     * Rencana ubah paket tanpa menyimpan apa pun.
     *
     * @return array<string, mixed>
     */
    public function preview(CustomerService $service, array $data): array
    {
        $plan = $this->plan($service, $data);

        return $this->describe($plan, $this->affected($service, $plan['effective_date'], $plan['to_price'], $plan['package']->name));
    }

    /** Simpan ubah paket: langsung berlaku (upgrade / harga sama) atau dijadwalkan (downgrade). */
    public function change(CustomerService $service, array $data, ?int $userId = null): ServicePackageChange
    {
        $userId ??= Auth::id();

        $change = DB::transaction(function () use ($service, $data, $userId) {
            Customer::withTrashed()->whereKey($service->customer_id)->lockForUpdate()->first();
            $service = CustomerService::query()->whereKey($service->id)->lockForUpdate()->firstOrFail();
            $plan = $this->plan($service, $data);

            return ServicePackageChange::create([
                'customer_service_id' => $service->id,
                'customer_id' => $service->customer_id,
                'from_package_id' => $service->service_package_id,
                'to_package_id' => $plan['package']->id,
                'from_package_name' => (string) $service->package?->name,
                'to_package_name' => $plan['package']->name,
                'from_price' => $service->monthly_price,
                'to_price' => $plan['to_price'],
                'direction' => $plan['direction'],
                'effective_date' => $plan['effective_date']->toDateString(),
                'status' => ServicePackageChange::STATUS_SCHEDULED,
                'notes' => $data['notes'] ?? null,
                'created_by' => $userId,
            ]);
        });

        if ($change->effective_date->lte(today())) {
            return $this->apply($change, $userId);
        }

        // Dijadwalkan: tagihan siklus baru yang sudah terbit langsung memakai harga baru.
        $adjusted = $this->reprice($change->service, $change->effective_date, (float) $change->to_price, $change->to_package_name,
            "{$change->directionLabel()} {$change->from_package_name} → {$change->to_package_name} mulai {$change->effective_date->format('d/m/Y')}", $userId);
        $change->update(['billing_adjustments' => $adjusted]);

        $this->audit->record('service.package_change_scheduled', 'services', $change->service, $this->auditValues($change, 'from'), $this->auditValues($change, 'to'),
            "{$change->service->service_number}: {$change->directionLabel()} dijadwalkan {$change->effective_date->format('d/m/Y')}",
            ['change_id' => $change->id, 'billings' => $adjusted]);

        return $change->fresh();
    }

    /** Terapkan perubahan ke layanan (dipanggil saat tanggal efektif tiba). */
    public function apply(ServicePackageChange $change, ?int $userId = null): ServicePackageChange
    {
        $change = $change->fresh();
        if (! $change->isScheduled()) {
            return $change;
        }

        $service = $change->service;
        if (! $service || $service->trashed() || $service->status === CustomerService::STATUS_TERMINATED) {
            $change->update(['status' => ServicePackageChange::STATUS_CANCELLED, 'cancelled_at' => now(),
                'notes' => trim(($change->notes ?? '')."\nDibatalkan otomatis: layanan sudah berhenti.")]);

            return $change;
        }

        $old = ['service_package_id' => $service->service_package_id, 'monthly_price' => (float) $service->monthly_price];
        $service->forceFill([
            'service_package_id' => $change->to_package_id ?? $service->service_package_id,
            'monthly_price' => $change->to_price,
            'updated_by' => $userId ?? $service->updated_by,
        ])->save();

        $adjusted = $this->reprice($service, $change->effective_date, (float) $change->to_price, $change->to_package_name,
            "{$change->directionLabel()} {$change->from_package_name} → {$change->to_package_name} mulai {$change->effective_date->format('d/m/Y')}", $userId);

        $change->update([
            'status' => ServicePackageChange::STATUS_APPLIED,
            'applied_at' => now(),
            'billing_adjustments' => array_merge((array) $change->billing_adjustments, $adjusted),
        ]);

        $this->audit->record('service.package_changed', 'services', $service, $old,
            ['service_package_id' => $service->service_package_id, 'monthly_price' => (float) $service->monthly_price],
            "{$service->service_number}: {$change->directionLabel()} {$change->from_package_name} → {$change->to_package_name}",
            ['change_id' => $change->id, 'effective_date' => $change->effective_date->toDateString(), 'billings' => $adjusted]);

        return $change->fresh();
    }

    /** Terapkan semua jadwal yang tanggal efektifnya sudah tiba. */
    public function applyDue(?CarbonInterface $date = null): int
    {
        $date ??= today();

        return ServicePackageChange::query()
            ->where('status', ServicePackageChange::STATUS_SCHEDULED)
            ->whereDate('effective_date', '<=', $date->toDateString())
            ->orderBy('effective_date')
            ->get()
            ->each(fn (ServicePackageChange $change) => $this->apply($change))
            ->count();
    }

    /** Batalkan jadwal: tagihan yang sudah diubah ke harga baru dikembalikan. */
    public function cancel(ServicePackageChange $change, ?int $userId = null): ServicePackageChange
    {
        $userId ??= Auth::id();

        if (! $change->isScheduled()) {
            throw ValidationException::withMessages(['change' => 'Hanya jadwal ubah paket yang belum berlaku yang bisa dibatalkan.']);
        }

        $service = $change->service;
        $reverted = $this->reprice($service, $change->effective_date, (float) $service->monthly_price, (string) $service->package?->name,
            "Batal {$change->directionLabel()} ke {$change->to_package_name}", $userId);

        $change->update([
            'status' => ServicePackageChange::STATUS_CANCELLED,
            'cancelled_by' => $userId,
            'cancelled_at' => now(),
            'billing_adjustments' => array_merge((array) $change->billing_adjustments, $reverted),
        ]);

        $this->audit->record('service.package_change_cancelled', 'services', $service, null, null,
            "{$service->service_number}: jadwal {$change->directionLabel()} ke {$change->to_package_name} dibatalkan",
            ['change_id' => $change->id, 'billings' => $reverted]);

        return $change->fresh();
    }

    /**
     * Validasi aturan bisnis & tentukan arah, harga, dan tanggal efektif.
     *
     * @return array{package: ServicePackage, to_price: float, direction: string, effective_date: Carbon, immediate: bool}
     */
    private function plan(CustomerService $service, array $data): array
    {
        $fail = fn (string $field, string $message) => throw ValidationException::withMessages([$field => $message]);

        if ($service->status !== CustomerService::STATUS_ACTIVE) {
            $fail('service_package_id', 'Paket hanya bisa diubah untuk layanan berstatus aktif.');
        }
        if ($this->scheduled($service)) {
            $fail('service_package_id', 'Masih ada jadwal ubah paket yang belum berlaku. Batalkan jadwal itu dulu.');
        }

        $package = ServicePackage::query()->whereKey($data['service_package_id'] ?? 0)->where('is_active', true)->first()
            ?? $fail('service_package_id', 'Paket tidak ditemukan atau tidak aktif.');
        $toPrice = round((float) (($data['monthly_price'] ?? null) === null || $data['monthly_price'] === '' ? $package->monthly_price : $data['monthly_price']), 2);
        $fromPrice = round((float) $service->monthly_price, 2);

        if ($package->id === (int) $service->service_package_id && abs($toPrice - $fromPrice) < 0.01) {
            $fail('service_package_id', 'Paket dan harga sama dengan yang berjalan; tidak ada yang diubah.');
        }

        $direction = match (true) {
            $toPrice > $fromPrice => ServicePackageChange::DIRECTION_UPGRADE,
            $toPrice < $fromPrice => ServicePackageChange::DIRECTION_DOWNGRADE,
            default => ServicePackageChange::DIRECTION_CHANGE,
        };

        $today = today();
        $current = $this->cycles->cycleContaining($today, $service);
        $nextCycle = $current['end']->copy()->addDay();
        $immediate = $direction === ServicePackageChange::DIRECTION_CHANGE
            || ($direction === ServicePackageChange::DIRECTION_UPGRADE && $this->cycles->prorateEnabled());

        if (! $immediate) {
            $effective = $nextCycle;
        } else {
            $effective = Carbon::parse($data['effective_date'] ?? $today)->startOfDay();
            $earliest = $current['start']->copy()->max($service->activation_date?->copy()->startOfDay() ?? $current['start']);
            $lastApplied = ServicePackageChange::query()->where('customer_service_id', $service->id)
                ->where('status', ServicePackageChange::STATUS_APPLIED)->max('effective_date');
            if ($lastApplied) {
                $earliest = $earliest->max(Carbon::parse($lastApplied)->addDay());
            }

            if ($effective->gt($today)) {
                $fail('effective_date', 'Tanggal efektif upgrade tidak boleh melewati hari ini.');
            }
            if ($effective->lt($earliest)) {
                $fail('effective_date', 'Tanggal efektif paling awal '.$earliest->format('d/m/Y').' (awal siklus berjalan / aktivasi / ubah paket terakhir).');
            }
        }

        // Tagihan yang ikut berubah tidak boleh berada di periode yang sudah ditutup.
        $closed = Billing::query()
            ->where('customer_service_id', $service->id)
            ->where('status', '!=', Billing::STATUS_CANCELLED)
            ->whereDate('period_end', '>=', $effective->toDateString())
            ->systemManaged()
            ->whereHas('billingPeriod', fn ($q) => $q->where('status', 'closed'))
            ->value('invoice_number');
        if ($closed) {
            $fail('effective_date', "Tagihan {$closed} berada di periode yang sudah ditutup; pilih tanggal efektif lain.");
        }

        return [
            'package' => $package,
            'to_price' => $toPrice,
            'direction' => $direction,
            'effective_date' => $effective,
            'immediate' => $immediate,
        ];
    }

    /**
     * Tagihan layanan yang siklusnya berakhir pada / setelah tanggal efektif, beserta
     * nominal baru bila harga $price berlaku sejak $effective.
     *
     * @return list<array{billing: Billing, changes: array<string, mixed>}>
     */
    private function affected(CustomerService $service, CarbonInterface $effective, float $price, string $packageName, string $reason = 'Ubah paket'): array
    {
        $effective = Carbon::parse($effective)->startOfDay();

        return Billing::query()
            ->where('customer_service_id', $service->id)
            ->where('status', '!=', Billing::STATUS_CANCELLED)
            ->systemManaged() // saldo awal tidak ikut harga paket baru
            ->with('billingPeriod')
            ->orderBy('period_start')
            ->get()
            ->map(function (Billing $billing) use ($service, $effective, $price, $packageName, $reason) {
                $cycle = $this->cycleOf($billing, $service);
                if ($cycle['end']->lt($effective)) {
                    return null;
                }

                $snapshot = (array) $billing->prorate_snapshot;
                $segments = $snapshot['segments'] ?? [[$cycle['start']->toDateString(), $cycle['end']->toDateString()]];
                $changes = array_values(array_filter((array) ($snapshot['price_changes'] ?? []), fn ($c) => $c['from'] < $effective->toDateString()));

                if ($cycle['start']->gte($effective)) {
                    $basePrice = $price; // seluruh siklus memakai harga baru
                    $changes = [];
                } else {
                    $basePrice = (float) $billing->monthly_price;
                    $changes[] = ['from' => $effective->toDateString(), 'price' => $price];
                }

                $new = $this->cycles->snapshot($basePrice, $cycle, $segments, $reason, $changes);
                if (abs($new['amount'] - $billing->subscriptionAmount()) < 0.01
                    && abs($basePrice - (float) $billing->monthly_price) < 0.01
                    && $packageName === $billing->package_name) {
                    return null; // tidak ada perubahan
                }

                $new['history'] = array_merge((array) ($snapshot['history'] ?? []), [[
                    'at' => now()->toDateTimeString(),
                    'reason' => $reason,
                    'billed_days' => $new['billed_days'],
                    'amount' => $new['amount'],
                ]]);

                return ['billing' => $billing, 'changes' => [
                    'monthly_price' => $basePrice,
                    'package_name' => $packageName,
                    'period_start' => $cycle['start']->toDateString(),
                    'period_end' => $cycle['end']->toDateString(),
                    'period_days' => $cycle['days'],
                    'billed_days' => $new['billed_days'],
                    'subscription_amount' => $new['amount'],
                    'prorate_snapshot' => $new,
                ]];
            })
            ->filter()
            ->values()
            ->all();
    }

    /**
     * Hitung ulang tagihan terdampak. Kelebihan bayar (downgrade siklus yang sudah
     * dibayar) pindah ke saldo; kekurangan (upgrade) menjadi sisa tagihan.
     *
     * @return list<array<string, mixed>>
     */
    private function reprice(CustomerService $service, CarbonInterface $effective, float $price, string $packageName, string $reason, ?int $userId): array
    {
        $result = [];

        foreach ($this->affected($service, $effective, $price, $packageName, $reason) as ['billing' => $billing, 'changes' => $changes]) {
            $before = (float) $billing->total_amount;
            $billing = DB::transaction(fn () => $this->adjustments->recalculate($this->adjustments->lock($billing), $reason, $changes, $userId));

            if ($billing->status === Billing::STATUS_UNPAID) {
                app(DepositService::class)->autoAllocate($billing, $userId);
            }

            $result[] = [
                'billing_id' => $billing->id,
                'invoice_number' => $billing->invoice_number,
                'before' => $before,
                'after' => (float) $billing->fresh()->total_amount,
            ];
        }

        return $result;
    }

    /** @return array<string, mixed> */
    private function describe(array $plan, array $affected): array
    {
        return [
            'direction' => $plan['direction'],
            'direction_label' => ServicePackageChange::DIRECTIONS[$plan['direction']],
            'immediate' => $plan['immediate'],
            'effective_date' => $plan['effective_date']->toDateString(),
            'to_package' => ['id' => $plan['package']->id, 'name' => $plan['package']->name],
            'to_price' => $plan['to_price'],
            'billings' => array_map(fn ($a) => [
                'invoice_number' => $a['billing']->invoice_number,
                'period_start' => $a['changes']['period_start'],
                'period_end' => $a['changes']['period_end'],
                'subscription_before' => $a['billing']->subscriptionAmount(),
                'subscription_after' => (float) $a['changes']['subscription_amount'],
                'difference' => round((float) $a['changes']['subscription_amount'] - $a['billing']->subscriptionAmount(), 2),
                'pieces' => $a['changes']['prorate_snapshot']['pieces'] ?? null,
                'status' => $a['billing']->status,
            ], $affected),
        ];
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

    /** @return array<string, mixed> */
    private function auditValues(ServicePackageChange $change, string $side): array
    {
        return [
            'package' => $side === 'from' ? $change->from_package_name : $change->to_package_name,
            'monthly_price' => (float) ($side === 'from' ? $change->from_price : $change->to_price),
        ];
    }
}
