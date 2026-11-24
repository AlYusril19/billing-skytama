<?php

namespace App\Services\Billing;

use App\Models\Billing;
use App\Models\BillingPeriod;
use App\Models\CustomerService;
use App\Services\Configuration\ConfigurationService;
use App\Services\Notification\BillingNotifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;

class BillingService
{
    public function __construct(
        private ConfigurationService $configurationService,
        private BillingNotifier $notifier,
        private \App\Services\Audit\AuditLogger $audit,
    ) {}
    public const MODE_GLOBAL = 'global';
    public const MODE_PER_SERVICE = 'per_service';

    /**
     * Generate billing untuk satu periode (manual maupun otomatis).
     *
     * Aman dijalankan berulang: hanya layanan aktif yang BELUM punya billing
     * di periode ini yang dibuatkan tagihan, sehingga layanan yang baru aktif
     * setelah generate pertama ikut tertagih pada run berikutnya.
     * Periode dikunci (lockForUpdate) agar dua proses tidak membuat nomor
     * invoice / billing ganda.
     *
     * @return int jumlah billing baru
     *
     * @throws \DomainException periode sudah ditutup
     */
    public function generate(BillingPeriod $period, ?int $userId = null): int
    {
        $userId ??= Auth::id();
        $createdIds = [];

        $count = DB::transaction(function () use ($period, $userId, &$createdIds) {

            /** @var BillingPeriod $locked */
            $locked = BillingPeriod::query()
                ->whereKey($period->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status === 'closed') {
                throw new \DomainException('Periode billing sudah ditutup dan tidak dapat digenerate.');
            }

            $mode = $this->billingMode();
            $prefix = $this->invoicePrefix();
            $sequence = $this->lastInvoiceSequence($locked);
            $count = 0;

            foreach ($this->billableServices($locked) as $service) {

                $createdIds[] = $this->createBilling(
                    $locked,
                    $service,
                    $this->formatInvoiceNumber($prefix, $locked, ++$sequence),
                    $this->dueDateFor($locked, $service, $mode),
                    $userId
                );

                $count++;
            }

            $locked->update([
                'status' => 'generated',
                'generated_at' => $locked->generated_at ?? now(),
                'updated_by' => $userId ?? $locked->updated_by,
            ]);

            $period->setRawAttributes($locked->getAttributes(), true);

            return $count;
        });

        $this->audit->record('billing.generated', 'billing', $period, null, [
            'created' => $count,
            'status' => $period->status,
        ], $period->code, ['billing_ids' => array_slice($createdIds, 0, 500)]);

        // Notifikasi diantrikan setelah commit; kegagalannya tidak membatalkan generate.
        if ($createdIds !== []) {
            rescue(fn () => $this->notifier->invoicesIssued($createdIds));
            rescue(fn () => $this->notifier->generateSummary($period, $count));
        }

        return $count;
    }

    /** Jumlah layanan yang akan ditagih bila generate dijalankan sekarang. */
    public function countBillableServices(BillingPeriod $period): int
    {
        return $this->billableServicesQuery($period)->count();
    }

    public function billingMode(): string
    {
        $mode = (string) $this->configurationService->get('billing_mode', self::MODE_GLOBAL);

        return $mode === self::MODE_PER_SERVICE ? self::MODE_PER_SERVICE : self::MODE_GLOBAL;
    }

    /**
     * Jatuh tempo:
     * - global      : tanggal billing periode (billing_date).
     * - per_service : tanggal penagihan layanan (billing_day) pada bulan periode,
     *                 dibatasi akhir bulan; tanpa billing_day → billing_date periode.
     */
    public function dueDateFor(BillingPeriod $period, CustomerService $service, ?string $mode = null): Carbon
    {
        $mode ??= $this->billingMode();

        if ($mode === self::MODE_PER_SERVICE && $service->billing_day) {
            $month = Carbon::create($period->year, $period->month, 1);

            return $month->day(min((int) $service->billing_day, $month->daysInMonth));
        }

        return $period->billing_date->copy();
    }

    /**
     * Layanan yang ditagih: status aktif, customer tidak diarsipkan, mulai
     * ditagih (billing_start_date) paling lambat akhir periode, dan belum
     * punya billing di periode ini (termasuk billing yang sudah dihapus).
     */
    private function billableServicesQuery(BillingPeriod $period)
    {
        return CustomerService::query()
            ->where('status', CustomerService::STATUS_ACTIVE)
            ->whereHas('customer')
            ->where(fn ($q) => $q
                ->whereNull('billing_start_date')
                ->orWhereDate('billing_start_date', '<=', $period->end_date))
            ->whereDoesntHave('billings', fn ($q) => $q
                ->withTrashed()
                ->where('billing_period_id', $period->id));
    }

    private function billableServices(BillingPeriod $period)
    {
        return $this->billableServicesQuery($period)
            ->with(['customer', 'package'])
            ->orderBy('id')
            ->get();
    }

    private function invoicePrefix(): string
    {
        $prefix = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $this->configurationService->get('invoice_prefix', 'INV')));

        return $prefix !== '' ? $prefix : 'INV';
    }

    private function lastInvoiceSequence(BillingPeriod $period): int
    {
        $last = Billing::withTrashed()
            ->where('billing_period_id', $period->id)
            ->orderByDesc('id')
            ->value('invoice_number');

        return $last ? (int) substr($last, -5) : 0;
    }

    private function formatInvoiceNumber(string $prefix, BillingPeriod $period, int $sequence): string
    {
        return sprintf('%s%02d%02d%05d', $prefix, $period->year % 100, $period->month, $sequence);
    }

    private function createBilling(
        BillingPeriod $period,
        CustomerService $service,
        string $invoiceNumber,
        Carbon $dueDate,
        ?int $userId
    ): int {
        return Billing::create([
            'billing_period_id' => $period->id,
            'customer_id' => $service->customer_id,
            'customer_service_id' => $service->id,
            'invoice_number' => $invoiceNumber,
            'customer_name' => $service->customer->name,
            'service_number' => $service->service_number,
            'package_name' => $service->package->name,
            'monthly_price' => $service->monthly_price,
            'installation_fee' => 0,
            'discount' => 0,
            'tax' => 0,
            'total_amount' => $service->monthly_price,
            'due_date' => $dueDate->toDateString(),
            'status' => Billing::STATUS_UNPAID,
            'created_by' => $userId,
            'updated_by' => $userId,
        ])->id;
    }

    public function getSuspensionCandidates()
    {
        $suspendAfterDays = (int) $this->configurationService->get(
            'suspend_after_days',
            15
        );

        $services = CustomerService::query()
            ->with([
                'customer',
                'billings' => function ($query) {
                    $query
                        ->where('status', 'unpaid')
                        ->withSum('payments', 'amount')
                        ->orderBy('due_date');
                },
            ])
            ->where('status', CustomerService::STATUS_ACTIVE)
            ->whereHas('customer')
            ->get();

        $candidates = collect();

        foreach ($services as $service) {

            /*
            |--------------------------------------------------------------------------
            | Jika masih ada toleransi aktif, jangan tampilkan sebagai kandidat
            |--------------------------------------------------------------------------
            */

            if (
                $service->suspension_tolerance_until
                && $service->suspension_tolerance_until->isFuture()
            ) {
                continue;
            }

            foreach ($service->billings as $billing) {

                $outstanding = $billing->outstandingAmount();

                if ($outstanding <= 0 || ! $billing->isOverdue()) {
                    continue;
                }

                $daysOverdue = $billing->daysPastDue();

                if ($daysOverdue >= $suspendAfterDays) {

                    $service->suspension_billing = $billing;
                    $service->suspension_outstanding = $outstanding;
                    $service->suspension_days_overdue = $daysOverdue;

                    $candidates->push($service);

                    break;
                }
            }
        }

        return $candidates;
    }

    public function processSuspensionReview(
        array $serviceIds,
        string $action,
        ?string $toleranceUntil = null,
        ?string $toleranceNote = null
    ): int {
        $services = CustomerService::query()
            ->whereIn('id', $serviceIds)
            ->where('status', CustomerService::STATUS_ACTIVE)
            ->get();

        $processed = 0;

        DB::transaction(function () use (
            $services,
            $action,
            $toleranceUntil,
            $toleranceNote,
            &$processed
        ) {
            foreach ($services as $service) {

                if ($action === 'suspend') {

                    $service->update([
                        'status' => CustomerService::STATUS_SUSPENDED,
                        'suspension_tolerance_until' => null,
                        'suspension_tolerance_note' => null,
                    ]);

                    $processed++;

                    continue;
                }

                if ($action === 'tolerance') {

                    $service->update([
                        'suspension_tolerance_until' => $toleranceUntil,
                        'suspension_tolerance_note' => $toleranceNote,
                    ]);

                    $processed++;
                }
            }
        });

        if ($processed > 0) {
            $this->audit->record('billing.suspension', 'billing', null, null, array_filter([
                'action' => $action,
                'tolerance_until' => $toleranceUntil,
                'tolerance_note' => $toleranceNote,
            ], fn ($v) => $v !== null), ($action === 'suspend' ? 'Suspend ' : 'Toleransi ').$processed.' layanan', [
                'service_ids' => $services->pluck('id')->all(),
                'service_numbers' => $services->pluck('service_number')->all(),
            ]);
        }

        return $processed;
    }
}