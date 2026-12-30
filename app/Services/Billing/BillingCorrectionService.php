<?php

namespace App\Services\Billing;

use App\Models\Billing;
use App\Models\BillingPeriod;
use App\Models\CollectionReceipt;
use App\Models\CompensationApplication;
use App\Models\Customer;
use App\Models\CustomerService;
use App\Models\ServicePackage;
use App\Models\ServicePackageChange;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\BillingPeriod\BillingPeriodService;
use App\Services\Compensation\CompensationService;
use App\Services\CustomerService\CustomerServiceService;
use App\Services\CustomerService\DedicatedPricing;
use App\Services\CustomerService\PackageChangeService;
use App\Services\Deposit\DepositService;
use App\Services\Notification\BillingNotifier;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Take down & koreksi tagihan pelanggan biasa yang salah karena salah input layanan (permintaan owner 2026-12-23).
 * Cukup admin (billings.takedown), tanpa persetujuan. Invoice mitra tetap lewat MitraTakedownService.
 *
 * - correct: layanan dibetulkan (paket, harga, tanggal aktivasi, aturan bayar), lalu tagihan yang dipilih dan
 *   tagihan sesudahnya diterbitkan ulang dari data yang benar. Nomor invoice tetap: satu layanan hanya boleh punya
 *   satu tagihan per periode. Tagihan yang dibatalkan bisa diterbitkan ulang dengan cara yang sama.
 * - cancel : hanya tagihan yang dipilih dibatalkan; layanan tidak diubah.
 *
 * Hanya tagihan tanpa pembayaran / saldo / setoran menunggu, di periode yang belum ditutup.
 */
class BillingCorrectionService
{
    public const PERMISSION = 'billings.takedown';

    public const ACTION_CORRECT = 'correct';

    public const ACTION_CANCEL = 'cancel';

    /** Batas tagihan siklus terlewat yang dibuat otomatis; lebih dari itu hampir pasti salah ketik tanggal. */
    private const MAX_MISSING = 3;

    public function __construct(
        private AuditLogger $audit,
        private BillingService $billings,
        private BillingCycleService $cycles,
        private BillingAdjustmentService $adjustments,
        private BillingPeriodService $periods,
        private CompensationService $compensations,
        private CustomerServiceService $services,
    ) {}

    /** @return array<string, mixed> */
    public static function rules(bool $preview = false): array
    {
        $correct = 'required_if:action,'.self::ACTION_CORRECT;

        return [
            'action' => ['required', Rule::in([self::ACTION_CORRECT, self::ACTION_CANCEL])],
            'reason' => [$preview ? 'nullable' : 'required', 'string', $preview ? 'min:0' : 'min:5', 'max:500'],
            'service_package_id' => [$correct, 'nullable', 'integer'],
            'monthly_price' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'activation_date' => [$correct, 'nullable', 'date'],
            'billing_term' => [$correct, 'nullable', Rule::in(array_keys(CustomerService::BILLING_TERMS))],
            'notify' => ['nullable', 'boolean'],
        ] + DedicatedPricing::rules();
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'reason.required' => 'Alasan wajib diisi.',
            'reason.min' => 'Tulis alasan minimal 5 huruf.',
            'service_package_id.required_if' => 'Pilih paket yang benar.',
            'activation_date.required_if' => 'Isi tanggal aktivasi yang benar.',
            'billing_term.required_if' => 'Pilih aturan bayar.',
        ];
    }

    /** Alasan tagihan ini tidak bisa di-take down, atau null bila boleh. */
    public function blockReason(Billing $billing): ?string
    {
        if ($billing->isMitraInvoice() || $billing->customerService()->withTrashed()->first()?->isMitra()) {
            return 'Invoice mitra di-take down lewat menu Mitra Reseller.';
        }
        if ($billing->isOpening()) {
            return "Tagihan {$billing->invoice_number} adalah saldo awal dari pembukuan lama; koreksi lewat menu Tagihan Manual (Migrasi) atau Saldo Awal.";
        }
        if ($billing->billingPeriod?->status === 'closed') {
            return "Tagihan {$billing->invoice_number} berada di periode yang sudah ditutup.";
        }
        if (($billing->status === Billing::STATUS_PAID && ! $billing->isFree()) || $billing->payments()->exists() || $billing->depositAllocations()->exists()) {
            return "Tagihan {$billing->invoice_number} sudah ada pembayaran. Batalkan dulu pembayarannya bila salah input.";
        }
        if (CollectionReceipt::query()->where('billing_id', $billing->id)->where('status', CollectionReceipt::STATUS_PENDING)->exists()) {
            return "Tagihan {$billing->invoice_number} punya setoran petugas kolektif yang menunggu pengesahan. Putuskan dulu setorannya.";
        }

        return null;
    }

    /** Alasan layanan tidak bisa dikoreksi + ditagih ulang (batalkan saja tetap boleh), atau null. */
    public function correctionBlockReason(Billing $billing): ?string
    {
        $service = $billing->customerService;

        if (! $service || ! $billing->customer || $billing->customer->trashed()) {
            return 'Layanan atau pelanggannya sudah dihapus / diarsipkan, jadi tagihan ini hanya bisa dibatalkan.';
        }
        if ($service->status !== CustomerService::STATUS_ACTIVE) {
            return 'Layanan tidak berstatus aktif, jadi tagihan ini hanya bisa dibatalkan.';
        }
        if ($this->splitBySuspension($billing)) {
            return 'Tagihan ini sudah dihitung ulang karena suspend / restore, jadi tidak bisa diterbitkan ulang otomatis.';
        }
        if (app(PackageChangeService::class)->scheduled($service)) {
            return 'Masih ada jadwal ubah paket yang belum berlaku. Batalkan jadwal itu dulu di Ubah Paket.';
        }

        return null;
    }

    /**
     * Tanggal aktivasi & aturan bayar menggeser siklus: hanya aman bila tidak ada tagihan lebih lama,
     * karena masa layanan yang sudah ditagih bisa tertagih dua kali.
     */
    public function canShiftCycle(Billing $billing): bool
    {
        return ! $this->serviceBillings($billing)
            ->contains(fn (Billing $b) => $b->status !== Billing::STATUS_CANCELLED && $this->ordinal($b->billingPeriod) < $this->ordinal($billing->billingPeriod));
    }

    /**
     * Rincian sebelum → sesudah tanpa menyimpan: memakai jalur yang sama dengan penyimpanan, lalu dibatalkan.
     *
     * @return array{items: list<array<string, mixed>>, total_before: float, total_after: float}
     *
     * @throws DomainException
     */
    public function preview(Billing $billing, array $data): array
    {
        DB::beginTransaction();

        try {
            $items = $data['action'] === self::ACTION_CANCEL
                ? [$this->describe($billing, null)]
                : array_map(
                    fn (array $item) => $this->describe($item['billing'], $item['plan'], $item['period'], $item['due_date']),
                    $this->prepare($billing, $data, null)['items']
                );
        } finally {
            DB::rollBack();
        }

        return [
            'items' => $items,
            'total_before' => round(array_sum(array_column($items, 'before')), 2),
            'total_after' => round(array_sum(array_column($items, 'after')), 2),
        ];
    }

    /**
     * @return Collection<int, Billing> tagihan yang berubah / terbit
     *
     * @throws DomainException
     */
    public function execute(Billing $billing, array $data, User $user): Collection
    {
        if (! $user->can(self::PERMISSION)) {
            throw new DomainException('Anda tidak berhak melakukan take down tagihan.');
        }

        return $data['action'] === self::ACTION_CANCEL
            ? collect([$this->cancel($billing, $data['reason'], $user)])
            : $this->correct($billing, $data, $user);
    }

    private function cancel(Billing $billing, string $reason, User $user): Billing
    {
        return DB::transaction(function () use ($billing, $reason, $user) {
            $locked = $this->adjustments->lock($billing);
            if ($locked->status === Billing::STATUS_CANCELLED) {
                throw new DomainException("Tagihan {$locked->invoice_number} sudah dibatalkan.");
            }
            if ($block = $this->blockReason($locked)) {
                throw new DomainException($block);
            }
            $this->takeDown($locked, $reason, $user);

            return $locked;
        });
    }

    /** @return Collection<int, Billing> */
    private function correct(Billing $billing, array $data, User $user): Collection
    {
        $ids = DB::transaction(function () use ($billing, $data, $user) {
            ['service' => $service, 'before' => $before, 'items' => $items] = $this->prepare($billing, $data, $user);
            $reason = 'Koreksi salah input: '.$data['reason'];
            $ids = [];

            foreach ($items as ['billing' => $row, 'plan' => $plan, 'period' => $period, 'due_date' => $dueDate]) {
                if ($row === null) {
                    if ($new = $this->billings->createCorrected($period, $service, $plan, $user->id)) {
                        $ids[] = $new;
                    }

                    continue;
                }

                $row = $this->adjustments->lock($row);
                if ($plan === null) {
                    if ($row->status !== Billing::STATUS_CANCELLED) {
                        $this->takeDown($row, $data['reason'].' (tidak ada hari layanan di siklus ini)', $user);
                    }
                } else {
                    $this->reissue($row, $service, $plan, $dueDate, $reason, $user);
                }
                $ids[] = $row->id;
            }

            $after = $this->serviceState($service);
            $this->audit->record('billing.corrected', 'billing', $billing, $before, $after + ['reason' => $data['reason']],
                $billing->invoice_number, ['service_id' => $service->id, 'customer_id' => $service->customer_id, 'billing_ids' => $ids]);

            return $ids;
        });

        // Sama seperti tagihan baru: kompensasi yang menunggu, lalu saldo deposit.
        foreach ($ids as $id) {
            rescue(function () use ($id, $user) {
                if (Billing::findOrFail($id)->status === Billing::STATUS_UNPAID) {
                    $this->compensations->applyPendingTo(Billing::findOrFail($id));
                    app(DepositService::class)->autoAllocate(Billing::findOrFail($id), $user->id);
                }
            });
        }

        $result = Billing::query()->whereIn('id', $ids)->orderBy('period_start')->get();
        if (! empty($data['notify'])) {
            rescue(fn () => app(BillingNotifier::class)->invoicesCorrected($result->where('status', Billing::STATUS_UNPAID)));
        }

        return $result;
    }

    /**
     * Betulkan layanan dan susun rencana tiap tagihan. Wajib di dalam transaksi (pratinjau memakai rollback).
     *
     * @return array{service: CustomerService, before: array<string, mixed>, items: list<array{billing: ?Billing, plan: ?array<string, mixed>, period: BillingPeriod, due_date: ?Carbon}>}
     */
    private function prepare(Billing $billing, array $data, ?User $user): array
    {
        Customer::withTrashed()->whereKey($billing->customer_id)->lockForUpdate()->first();
        $billing = Billing::query()->with(['billingPeriod', 'customer', 'customerService'])->whereKey($billing->id)->lockForUpdate()->firstOrFail();

        if ($block = $this->blockReason($billing) ?? $this->correctionBlockReason($billing)) {
            throw new DomainException($block);
        }

        $service = CustomerService::query()->with('package.catalog')->whereKey($billing->customer_service_id)->lockForUpdate()->firstOrFail();
        $before = $this->serviceState($service);
        $selected = $this->ordinal($billing->billingPeriod);
        $oldStart = $service->activation_date?->toDateString();
        $activation = Carbon::parse($data['activation_date'])->startOfDay();
        $shifted = $activation->toDateString() !== $oldStart || $data['billing_term'] !== $before['billing_term'];

        if ($shifted && ! $this->canShiftCycle($billing)) {
            throw new DomainException('Tanggal aktivasi dan aturan bayar hanya bisa dikoreksi dari tagihan paling lama layanan ini. Buka tagihan yang lebih lama dulu.');
        }

        $this->correctService($service, $billing, $data, $activation, $user);
        $service = $service->fresh(['package.catalog', 'customer']);
        if ($before == $this->serviceState($service) && $billing->status !== Billing::STATUS_CANCELLED) {
            throw new DomainException('Data layanan sama dengan yang sekarang; tidak ada yang dikoreksi.');
        }

        // Tagihan yang dipilih (termasuk bila sudah dibatalkan) dan tagihan aktif sesudahnya.
        $all = $this->serviceBillings($billing);
        $targets = $all->filter(fn (Billing $b) => $b->id === $billing->id
            || ($b->status !== Billing::STATUS_CANCELLED && $this->ordinal($b->billingPeriod) > $selected));

        foreach ($targets as $row) {
            if ($block = $this->blockReason($row)) {
                throw new DomainException($block);
            }
            if ($this->splitBySuspension($row)) {
                throw new DomainException("Tagihan {$row->invoice_number} sudah dihitung ulang karena suspend / restore, jadi tidak bisa diterbitkan ulang otomatis.");
            }
        }

        $items = $targets->map(fn (Billing $row) => $this->item($row->billingPeriod, $service, $row));
        if ($shifted) {
            $items = $this->missingPeriods($service, $activation, $billing->billingPeriod, $user)
                ->map(fn (BillingPeriod $p) => $this->item($p, $service, $all->firstWhere('billing_period_id', $p->id)))
                ->filter(fn (array $item) => $item['plan'] !== null)
                ->concat($items);
        }

        return ['service' => $service, 'before' => $before, 'items' => $items->values()->all()];
    }

    private function correctService(CustomerService $service, Billing $billing, array $data, Carbon $activation, ?User $user): void
    {
        $package = ServicePackage::query()->with('catalog')->withoutMitra()->whereKey($data['service_package_id'])
            ->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $service->service_package_id))
            ->first() ?? throw new DomainException('Paket tidak ditemukan atau tidak aktif.');

        $old = $service->replicate();
        $old->setRelation('package', $service->package);
        $input = array_intersect_key($data, array_flip(['base_price', 'price_components', 'bandwidth_down', 'bandwidth_up']));
        $input['service_package_id'] = $package->id;
        $input['monthly_price'] = blank($data['monthly_price'] ?? null) ? $package->monthly_price : $data['monthly_price'];
        $fields = $this->services->pricing($input);

        // Tanggal mulai tagih ikut aktivasi, kecuali sengaja lebih akhir (kebijakan bulan berikutnya).
        $start = $service->billing_start_date;
        if (! $start || $start->toDateString() === $service->activation_date?->toDateString() || $start->lt($activation)) {
            $start = $activation;
        }

        $service->update($fields + [
            'activation_date' => $activation->toDateString(),
            'billing_start_date' => $start->toDateString(),
            'billing_term' => $data['billing_term'],
            'updated_by' => $user?->id ?? $service->updated_by,
        ]);

        $this->correctPackageHistory($service->fresh('package'), $old, $billing, $data, $user);
    }

    /**
     * Harga per siklus dibaca dari riwayat ubah paket bila ada. Supaya harga lama yang salah tidak dipakai lagi,
     * perubahan sejak awal siklus tagihan ini dibatalkan dan diganti satu baris koreksi.
     */
    private function correctPackageHistory(CustomerService $service, CustomerService $old, Billing $billing, array $data, ?User $user): void
    {
        $samePrice = abs((float) $service->monthly_price - (float) $old->monthly_price) < 0.01;
        if ($samePrice && $service->service_package_id === $old->service_package_id && $service->priceBreakdown() == $old->priceBreakdown()) {
            return;
        }

        $applied = fn () => ServicePackageChange::query()->where('customer_service_id', $service->id)
            ->where('status', ServicePackageChange::STATUS_APPLIED);
        if (! $applied()->exists()) {
            return; // tanpa riwayat, harga diambil langsung dari layanan
        }

        $from = $this->cycles->usageCycleForPeriod($billing->billingPeriod, $service)['start']->toDateString();
        $applied()->whereDate('effective_date', '>=', $from)
            ->get()
            ->each(fn (ServicePackageChange $c) => $c->update([
                'status' => ServicePackageChange::STATUS_CANCELLED, 'cancelled_by' => $user?->id, 'cancelled_at' => now(),
            ]));

        ServicePackageChange::create([
            'customer_service_id' => $service->id,
            'customer_id' => $service->customer_id,
            'from_package_id' => $old->service_package_id,
            'to_package_id' => $service->service_package_id,
            'from_package_name' => (string) $old->package?->name,
            'to_package_name' => (string) $service->package?->name,
            'from_speed' => PackageChangeService::speedOf($old->package, $old->bandwidth_down, $old->bandwidth_up),
            'to_speed' => PackageChangeService::speedOf($service->package, $service->bandwidth_down, $service->bandwidth_up),
            'from_price' => $old->monthly_price,
            'to_price' => $service->monthly_price,
            'from_breakdown' => $old->priceBreakdown(),
            'to_breakdown' => $service->priceBreakdown(),
            'direction' => match (true) {
                $samePrice => ServicePackageChange::DIRECTION_CHANGE,
                $service->monthly_price > $old->monthly_price => ServicePackageChange::DIRECTION_UPGRADE,
                default => ServicePackageChange::DIRECTION_DOWNGRADE,
            },
            'effective_date' => $from,
            'status' => ServicePackageChange::STATUS_APPLIED,
            'notes' => 'Koreksi salah input: '.($data['reason'] ?? ''),
            'created_by' => $user?->id,
        ]);
    }

    /**
     * Periode sebelum tagihan yang dipilih yang seharusnya ikut ditagih setelah aktivasi / aturan bayar dibetulkan
     * (mis. aktivasi maju ke siklus sebelumnya).
     *
     * @return Collection<int, BillingPeriod>
     */
    private function missingPeriods(CustomerService $service, Carbon $activation, BillingPeriod $until, ?User $user): Collection
    {
        // Tanpa prorata, bulan pertama hanya ditagih lewat generate; "bulan berikutnya" memang tidak menagihnya.
        if (! $service->isPostpaid() && (! $this->cycles->prorateEnabled() || $service->first_billing_policy === 'full_next')) {
            return collect();
        }

        [$year, $month] = $this->cycles->billingMonthFor($this->cycles->cycleContaining($activation, $service), $service);
        $cursor = Carbon::create($year, $month, 1);
        $months = [];
        while ($cursor->year * 12 + $cursor->month < $this->ordinal($until)) {
            $months[] = $cursor->copy();
            if (count($months) > self::MAX_MISSING) {
                throw new DomainException('Tanggal aktivasi terlalu jauh sebelum tagihan ini (lebih dari '.self::MAX_MISSING.' siklus belum ditagih). Periksa tanggalnya, atau catat tunggakan lama lewat Saldo Awal.');
            }
            $cursor->addMonthNoOverflow();
        }

        return collect($months)->map(function (Carbon $m) use ($user) {
            $period = $this->periods->findOrCreateFor($m, $user?->id);
            if ($period->status === 'closed') {
                throw new DomainException("Koreksi ini butuh tagihan di periode {$period->code} yang sudah ditutup.");
            }

            return $period;
        });
    }

    /** @return array{billing: ?Billing, plan: ?array<string, mixed>, period: BillingPeriod, due_date: ?Carbon} */
    private function item(BillingPeriod $period, CustomerService $service, ?Billing $billing): array
    {
        $plan = $this->billings->planFor($period, $service);

        return [
            'billing' => $billing,
            'plan' => $plan,
            'period' => $period,
            'due_date' => $plan ? $this->billings->dueDateForPlan($this->billings->dueDateFor($period, $service), $plan) : null,
        ];
    }

    private function reissue(Billing $row, CustomerService $service, array $plan, Carbon $dueDate, string $reason, User $user): void
    {
        $snapshot = $plan['snapshot'];
        $snapshot['history'] = array_merge((array) ($row->prorate_snapshot['history'] ?? []), [[
            'at' => now()->toDateTimeString(),
            'reason' => $reason,
            'billed_days' => $snapshot['billed_days'],
            'amount' => $snapshot['amount'],
        ]]);

        if ($row->status === Billing::STATUS_CANCELLED) {
            $row->update(['status' => Billing::STATUS_UNPAID]);
        }

        $this->adjustments->recalculate($row, $reason, [
            'billing_type' => $plan['type'],
            'billing_term' => $service->billing_term ?: CustomerService::TERM_PREPAID,
            'package_name' => $plan['package_name'],
            'monthly_price' => $snapshot['price'],
            'price_breakdown' => $plan['price_breakdown'],
            'period_start' => $snapshot['cycle_start'],
            'period_end' => $snapshot['cycle_end'],
            'period_days' => $snapshot['period_days'],
            'billed_days' => $snapshot['billed_days'],
            'subscription_amount' => $snapshot['amount'],
            'prorate_snapshot' => $snapshot,
            'due_date' => $dueDate->toDateString(),
        ], $user->id);
    }

    /** Batalkan satu tagihan (sudah dikunci & dicek); kompensasinya kembali bisa dipakai di tagihan berikutnya. */
    private function takeDown(Billing $row, string $reason, User $user): void
    {
        $oldStatus = $row->status;
        $applied = $this->compensations->appliedTo($row);
        if ($applied > 0) {
            $this->compensations->release($row, $applied);
            $row->discount = 0;
            $row->total_amount = round((float) $row->total_amount + $applied, 2);
        }

        $row->fill([
            'status' => Billing::STATUS_CANCELLED,
            'paid_at' => null,
            'prorate_snapshot' => array_merge((array) $row->prorate_snapshot, ['takedown' => [
                'reason' => $reason, 'by' => $user->name, 'at' => now()->toDateTimeString(),
            ]]),
            'updated_by' => $user->id,
        ])->save();

        $this->audit->record('billing.taken_down', 'billing', $row, ['status' => $oldStatus],
            ['status' => Billing::STATUS_CANCELLED, 'total_amount' => (float) $row->total_amount, 'reason' => $reason],
            $row->invoice_number, ['service_id' => $row->customer_service_id, 'customer_id' => $row->customer_id]);
    }

    /** @return array<string, mixed> */
    private function describe(?Billing $billing, ?array $plan, ?BillingPeriod $period = null, ?Carbon $dueDate = null): array
    {
        $old = $billing && $billing->status !== Billing::STATUS_CANCELLED;
        $after = 0.0;
        if ($plan) {
            $gross = (float) $plan['snapshot']['amount'] + (float) ($billing?->installation_fee ?? 0) + (float) ($billing?->tax ?? 0);
            $discount = $billing ? round((float) CompensationApplication::where('billing_id', $billing->id)->sum('amount'), 2) : 0;
            $after = max(0, round($gross - $discount, 2));
        }

        return [
            'invoice_number' => $billing?->invoice_number,
            'period_code' => ($period ?? $billing?->billingPeriod)?->code,
            'package_before' => $old ? $billing->package_name : null,
            'package_after' => $plan['package_name'] ?? null,
            'before' => $old ? (float) $billing->total_amount : 0.0,
            'after' => $after,
            'cancelled' => $plan === null,
            'segments' => $plan['snapshot']['segments'] ?? [],
            'billed_days' => $plan['snapshot']['billed_days'] ?? 0,
            'period_days' => $plan['snapshot']['period_days'] ?? 0,
            'due_date' => $dueDate?->toDateString(),
        ];
    }

    /** Semua tagihan layanan ini kecuali yang dihapus, urut periode. */
    private function serviceBillings(Billing $billing): Collection
    {
        return Billing::query()
            ->with('billingPeriod')
            ->where('customer_service_id', $billing->customer_service_id)
            ->get()
            ->sortBy(fn (Billing $b) => $this->ordinal($b->billingPeriod))
            ->values();
    }

    /** Masa layanan dipotong / disambung karena suspend atau restore: tidak bisa dihitung dari data layanan saja. */
    private function splitBySuspension(Billing $billing): bool
    {
        return in_array($billing->billing_type, [Billing::TYPE_RESTORE, Billing::TYPE_FINAL], true)
            || collect($billing->prorate_snapshot['history'] ?? [])
                ->contains(fn ($h) => preg_match('/^Prorata (suspend|restore)/', (string) ($h['reason'] ?? '')) === 1);
    }

    /** @return array<string, mixed> */
    private function serviceState(CustomerService $service): array
    {
        return [
            'package' => (string) $service->package?->name,
            'package_id' => (int) $service->service_package_id,
            'monthly_price' => (float) $service->monthly_price,
            'activation_date' => $service->activation_date?->toDateString(),
            'billing_term' => $service->billing_term ?: CustomerService::TERM_PREPAID,
            'bandwidth' => $service->bandwidthLabel(),
        ];
    }

    private function ordinal(?BillingPeriod $period): int
    {
        return $period ? (int) $period->year * 12 + (int) $period->month : 0;
    }
}
