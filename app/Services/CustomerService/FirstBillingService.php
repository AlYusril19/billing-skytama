<?php

namespace App\Services\CustomerService;

use App\Models\Billing;
use App\Models\CustomerService;
use App\Models\Payment;
use App\Services\Audit\AuditLogger;
use App\Services\Billing\BillingCycleService;
use App\Services\Billing\BillingService;
use App\Services\Billing\ServiceBillingLifecycle;
use App\Services\BillingPeriod\BillingPeriodService;
use App\Services\Payment\PaymentService;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Kebijakan tagihan awal layanan baru (dipakai bila prorata aktif).
 *
 * Contoh: tanggal tagihan 5, aktif 26 Nov, harga 150.000 → siklus 5 Nov–4 Des (30 hari).
 * - prorate_only : tagihan prorata 26 Nov–4 Des (9 hari = Rp45.000) dibuat sekarang.
 * - prorate_next : prorata di atas + tagihan periode berikutnya (5 Des–4 Jan, Rp150.000)
 *                  langsung dibuat sekarang → total Rp195.000 dalam 2 invoice.
 * - full_next    : hari sebelum siklus berikutnya tidak ditagih; tagihan periode
 *                  berikutnya langsung dibuat sekarang (billing_start_date digeser).
 * Tagihan periode berikutnya memakai jatuh tempo normal (aturan billing yang ada) dan
 * tidak dibuat ulang saat periode itu digenerate (satu tagihan per layanan per periode).
 * Pembayaran awal (opsional) melunasi semua tagihan yang dibuat di sini.
 * Rincian & kebijakan disimpan di first_billing_snapshot.
 */
class FirstBillingService
{
    public const DEFAULT_POLICY = 'prorate_only';

    public function __construct(
        private BillingCycleService $cycles,
        private BillingService $billingService,
        private BillingPeriodService $periods,
        private AuditLogger $audit,
    ) {}

    public static function rules(): array
    {
        return [
            'first_billing_policy' => ['nullable', 'in:'.implode(',', array_keys(CustomerService::availableFirstBillingPolicies()))],
            'initial_payment' => ['nullable', 'boolean'],
            'initial_payment_date' => ['required_if:initial_payment,1', 'nullable', 'date', 'before_or_equal:today'],
            'initial_payment_method' => ['required_if:initial_payment,1', 'nullable', 'in:'.implode(',', array_keys(Payment::METHODS))],
            'initial_payment_reference' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * Rincian komponen tagihan awal (tanpa menyimpan).
     *
     * @return array<string, mixed>
     */
    public function preview(CustomerService $service, ?string $policy = null): array
    {
        $policy = $policy ?: self::DEFAULT_POLICY;
        $activation = Carbon::parse($service->activation_date ?? today())->startOfDay();
        $price = (float) $service->monthly_price;
        $cycle = $this->cycles->cycleContaining($activation, $service);
        $next = Carbon::create($cycle['year'], $cycle['month'], 1)->addMonthNoOverflow();
        $nextCycle = $this->cycles->cycle($next->year, $next->month, $service);
        $days = (int) $activation->diffInDays($cycle['end']) + 1;
        $prorata = $this->cycles->amount($price, $days, $cycle['days']);

        $components = [];

        if ($policy !== 'full_next') {
            $components['prorata'] = [
                'label' => $days < $cycle['days'] ? 'Prorata' : 'Tagihan bulan berjalan',
                'period_code' => BillingPeriodService::codeFor($cycle['year'], $cycle['month']),
                'start' => $activation->toDateString(),
                'end' => $cycle['end']->toDateString(),
                'days' => $days,
                'period_days' => $cycle['days'],
                'amount' => $prorata,
                'billed_as' => 'billing',
            ];
        }

        if ($policy !== 'prorate_only') {
            $components['next_month'] = [
                'label' => 'Bulan berikutnya',
                'period_code' => BillingPeriodService::codeFor($nextCycle['year'], $nextCycle['month']),
                'start' => $nextCycle['start']->toDateString(),
                'end' => $nextCycle['end']->toDateString(),
                'days' => $nextCycle['days'],
                'period_days' => $nextCycle['days'],
                'amount' => round($price, 2),
                'billed_as' => 'billing',
            ];
        }

        return [
            'policy' => $policy,
            'policy_label' => CustomerService::FIRST_BILLING_POLICIES[$policy],
            'prorate_enabled' => $this->cycles->prorateEnabled(),
            'activation_date' => $activation->toDateString(),
            'monthly_price' => round($price, 2),
            'components' => $components,
            'total' => round(array_sum(array_column($components, 'amount')), 2),
            'rule' => BillingCycleService::RULE,
        ];
    }

    /**
     * Terapkan kebijakan saat layanan dibuat aktif / diaktifkan.
     *
     * @param  array<string, mixed>  $payment  initial_payment_* (opsional): pembayaran awal diterima sekarang
     * @return array<string, mixed> snapshot
     */
    public function apply(CustomerService $service, ?string $policy, array $payment = [], ?int $userId = null): ?array
    {
        // Bayar di akhir: tidak ada tagihan awal; pemakaian pertama ditagih di tanggal tagih berikutnya.
        // Mitra reseller: tagihan dibuat manual per bulan dari menu Mitra Reseller.
        if (! $this->cycles->prorateEnabled() || $service->status !== CustomerService::STATUS_ACTIVE || $service->isPostpaid() || $service->isMitra()) {
            return null;
        }

        $userId ??= Auth::id();
        $preview = $this->preview($service, $policy);
        $billings = [];

        if (isset($preview['components']['next_month'])) {
            // Mulai ditagih penuh dari siklus berikutnya (full_next tanpa prorata).
            if (! isset($preview['components']['prorata'])) {
                $service->update(['billing_start_date' => $preview['components']['next_month']['start']]);
            }
        }

        foreach ($preview['components'] as $key => $component) {
            $billing = $this->createBilling($service->fresh(), $component, $key === 'prorata' ? $preview['activation_date'] : null, $userId);

            if ($billing) {
                $billings[$key] = $billing;
                $preview['components'][$key]['billing_id'] = $billing->id;
                $preview['components'][$key]['invoice_number'] = $billing->invoice_number;
            }
        }

        $snapshot = $preview + [
            'billing_ids' => array_map(fn (Billing $b) => $b->id, $billings),
            'applied_at' => now()->toDateTimeString(),
            'applied_by' => $userId,
        ];

        if (! empty($payment['initial_payment'])) {
            $snapshot['initial_payment'] = $this->recordInitialPayment($billings, $payment, $userId);
        }

        $service->forceFill([
            'first_billing_policy' => $preview['policy'],
            'first_billing_snapshot' => $snapshot,
        ])->saveQuietly();

        $this->audit->record('service.first_billing', 'services', $service, null, [
            'policy' => $preview['policy'],
            'total' => $preview['total'],
            'components' => array_map(fn ($c) => ['amount' => $c['amount'], 'days' => $c['days'], 'invoice' => $c['invoice_number'] ?? null], $preview['components']),
        ], $service->service_number.' — '.$preview['policy_label']);

        // Periode setelahnya yang sudah digenerate sebelum layanan dibuat ikut ditagih.
        $last = end($preview['components']);
        app(ServiceBillingLifecycle::class)->catchUp($service->fresh(), Carbon::parse($last['end']));

        return $snapshot;
    }

    /** Buat tagihan satu komponen di periode siklusnya; error periode tertutup tampil di form. */
    private function createBilling(CustomerService $service, array $component, ?string $from, ?int $userId): ?Billing
    {
        $start = Carbon::parse($component['start']);
        $cycle = $this->cycles->cycleContaining($start, $service);
        $period = $this->periods->findOrCreateFor(Carbon::create($cycle['year'], $cycle['month'], 1), $userId);

        try {
            return $this->billingService->billService($period, $service, $userId, $from, $from ? Billing::TYPE_PRORATE : null);
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['activation_date' => $e->getMessage()]);
        }
    }

    /**
     * Lunasi tagihan awal yang baru dibuat.
     *
     * @param  array<string, Billing>  $billings
     * @return array<string, mixed>
     */
    private function recordInitialPayment(array $billings, array $payment, ?int $userId): array
    {
        $recorded = ['payments' => [], 'total' => 0.0];

        foreach ($billings as $billing) {
            $billing = $billing->fresh();
            $amount = $billing->outstandingAmount();

            if ($amount <= 0) {
                continue; // mis. sudah lunas dari saldo deposit
            }

            $paid = app(PaymentService::class)->record($billing, [
                'amount' => $amount,
                'payment_date' => $payment['initial_payment_date'],
                'payment_method' => $payment['initial_payment_method'],
                'reference_number' => $payment['initial_payment_reference'] ?? null,
                'notes' => 'Pembayaran awal layanan baru',
            ], $userId);

            $recorded['payments'][] = ['payment_id' => $paid->id, 'invoice_number' => $billing->invoice_number, 'amount' => (float) $paid->amount];
            $recorded['total'] = round($recorded['total'] + (float) $paid->amount, 2);
        }

        return $recorded;
    }
}
