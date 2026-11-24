<?php

namespace App\Services\Billing;

use App\Models\Billing;
use App\Models\BillingPeriod;
use App\Models\CustomerService;
use App\Services\Configuration\ConfigurationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;

class BillingService
{
    public function __construct(
        private ConfigurationService $configurationService
    ) {}
    public function generate(BillingPeriod $period): int
    {
        $this->validateGenerate($period);

        $count = 0;

        DB::transaction(function () use ($period, &$count) {

            $services = $this->getActiveServices();

            foreach ($services as $service) {

                $this->createBilling($period, $service);

                $count++;
            }

            $this->updateBillingPeriod($period);

        });

        return $count;
    }

    private function generateInvoiceNumber(BillingPeriod $period): string
    {
        $prefix = 'INV';

        $year = str_pad($period->year % 100, 2, '0', STR_PAD_LEFT);

        $month = str_pad($period->month, 2, '0', STR_PAD_LEFT);

        $lastInvoice = Billing::query()

            ->where('billing_period_id', $period->id)

            ->latest('id')

            ->first();

        if (!$lastInvoice) {

            $sequence = 1;

        } else {

            $sequence = (int) substr($lastInvoice->invoice_number, -5) + 1;

        }

        return sprintf(
            '%s%s%s%05d',
            $prefix,
            $year,
            $month,
            $sequence
        );
    }

    private function validateGenerate(BillingPeriod $period): void
    {
        if ($period->status === 'generated') {

            throw new \Exception(
                'Billing periode ini sudah pernah digenerate.'
            );

        }

        if (
            Billing::where(
                'billing_period_id',
                $period->id
            )->exists()
        ) {

            throw new \Exception(
                'Billing pada periode ini sudah tersedia.'
            );

        }
    }

    private function getActiveServices()
    {
        return CustomerService::query()

            ->with([
                'customer',
                'package',
            ])

            ->where('status', 'active')

            // Pengaman: layanan milik customer yang diarsipkan tidak ditagih.
            ->whereHas('customer')

            ->get();
    }

    private function createBilling(
        BillingPeriod $period,
        CustomerService $service
    ): void {

        Billing::create([

            'billing_period_id' => $period->id,

            'customer_id' => $service->customer_id,

            'customer_service_id' => $service->id,

            'invoice_number' => $this->generateInvoiceNumber($period),

            'customer_name' => $service->customer->name,

            'service_number' => $service->service_number,

            'package_name' => $service->package->name,

            'monthly_price' => $service->monthly_price,

            'installation_fee' => 0,

            'discount' => 0,

            'tax' => 0,

            'total_amount' => $service->monthly_price,

            'due_date' => $period->billing_date,

            'status' => 'unpaid',

            'created_by' => Auth::id(),

        ]);

    }

    private function updateBillingPeriod(
    BillingPeriod $period
    ): void {

        $period->update([

            'status' => 'generated',

            'generated_at' => now(),

        ]);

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

                $totalPaid = $billing->payments_sum_amount ?? 0;

                $outstanding = max(
                    0,
                    $billing->total_amount - $totalPaid
                );

                if ($outstanding <= 0) {
                    continue;
                }

                $daysOverdue = $billing->due_date
                    ->startOfDay()
                    ->diffInDays(now()->startOfDay());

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

        return $processed;
    }
}