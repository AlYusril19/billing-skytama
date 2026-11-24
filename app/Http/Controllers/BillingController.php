<?php

namespace App\Http\Controllers;

use App\Models\Billing;
use Illuminate\Http\Request;
use App\Services\Configuration\ConfigurationService;
use App\Models\BillingPeriod;
use App\Services\Billing\BillingService;
use App\Models\Customer;

class BillingController extends Controller
{
    public function __construct(
        private ConfigurationService $configurationService,
        private BillingService $billingService
    ) {}

    public function index(Request $request)
    {
        $query = Billing::query();

        if ($request->filled('search')) {

            $search = $request->search;

            $query->where(function ($query) use ($search) {

                $query->where(
                    'invoice_number',
                    'like',
                    "%{$search}%"
                );

                $query->orWhere(
                    'customer_name',
                    'like',
                    "%{$search}%"
                );

                $query->orWhere(
                    'service_number',
                    'like',
                    "%{$search}%"
                );

            });
        }

        if ($request->filled('status')) {

            $query->where(
                'status',
                $request->status
            );
        }

        if ($request->filled('billing_period_id')) {

            $query->where(
                'billing_period_id',
                $request->billing_period_id
            );
        }

        $billings = $query
            ->latest()
            ->paginate(20)
            ->withQueryString();

        $billingPeriods = \App\Models\BillingPeriod::query()
            ->latest('year')
            ->latest('month')
            ->get();

        return view('billings.index', [
            'billings' => $billings,
            'billingPeriods' => $billingPeriods,
        ]);
    }

    public function show(Billing $billing)
    {
        $billing->load([
            'customer',
            'customerService',
            'billingPeriod',
            'payments',
        ]);

        $totalPaid = $billing->payments->sum('amount');

        $remainingAmount = max(
            0,
            $billing->total_amount - $totalPaid
        );

        return view('billings.show', [
            'billing' => $billing,
            'totalPaid' => $totalPaid,
            'remainingAmount' => $remainingAmount,
        ]);
    }

    public function invoice(Billing $billing)
    {
        $billing->load([
            'customer',
            'customerService',
            'billingPeriod',
            'payments',
        ]);

        $totalPaid = $billing->payments->sum('amount');

        $remainingAmount = max(
            0,
            $billing->total_amount - $totalPaid
        );

        $companyName = $this->configurationService->get(
            'company_name',
            'Skynet Media Utama'
        );

        $companyShortName = $this->configurationService->get(
            'company_short_name',
            'Skytama'
        );

        $companyAddress = $this->configurationService->get(
            'company_address'
        );

        $companyPhone = $this->configurationService->get(
            'company_phone'
        );

        $companyEmail = $this->configurationService->get(
            'company_email'
        );

        $companyLogo = $this->configurationService->get(
            'company_logo'
        );

        return view('billings.invoice', [
            'billing' => $billing,
            'totalPaid' => $totalPaid,
            'remainingAmount' => $remainingAmount,
            'companyName' => $companyName,
            'companyShortName' => $companyShortName,
            'companyAddress' => $companyAddress,
            'companyPhone' => $companyPhone,
            'companyEmail' => $companyEmail,
            'companyLogo' => $companyLogo,
        ]);
    }

    public function dashboard(Request $request)
    {
        $billingPeriodId = $request->billing_period_id;

        $query = Billing::query();

        if ($billingPeriodId) {
            $query->where(
                'billing_period_id',
                $billingPeriodId
            );
        }

        $billings = $query
            ->withSum('payments', 'amount')
            ->get();

        $totalBilling = $billings->count();

        $totalAmount = $billings->sum('total_amount');

        $totalPaid = $billings->sum(
            'payments_sum_amount'
        );

        $totalRemaining = $billings->sum(function ($billing) {
            return max(
                0,
                $billing->total_amount -
                $billing->payments_sum_amount
            );
        });

        $totalOverdue = $billings
            ->filter(function ($billing) {
                return $billing->status === 'unpaid'
                    && $billing->due_date->isPast();
            })
            ->sum(function ($billing) {
                return max(
                    0,
                    $billing->total_amount -
                    $billing->payments_sum_amount
                );
            });

        $billingPeriods = BillingPeriod::query()
            ->latest('year')
            ->latest('month')
            ->get();

        return view('billings.dashboard', [
            'totalBilling' => $totalBilling,
            'totalAmount' => $totalAmount,
            'totalPaid' => $totalPaid,
            'totalRemaining' => $totalRemaining,
            'totalOverdue' => $totalOverdue,
            'billingPeriods' => $billingPeriods,
            'billingPeriodId' => $billingPeriodId,
        ]);
    }

    public function receivables(Request $request)
    {
        $query = Billing::query()
            ->withSum('payments', 'amount')
            ->where('status', 'unpaid');

        if ($request->filled('billing_period_id')) {

            $query->where(
                'billing_period_id',
                $request->billing_period_id
            );
        }

        if ($request->filled('search')) {

            $search = $request->search;

            $query->where(function ($query) use ($search) {

                $query->where(
                    'customer_name',
                    'like',
                    "%{$search}%"
                );

                $query->orWhere(
                    'service_number',
                    'like',
                    "%{$search}%"
                );

                $query->orWhere(
                    'invoice_number',
                    'like',
                    "%{$search}%"
                );

            });
        }

        $billings = $query
            ->latest('due_date')
            ->paginate(20)
            ->withQueryString();

        $billingPeriods = BillingPeriod::query()
            ->latest('year')
            ->latest('month')
            ->get();

        return view('billings.receivables', [
            'billings' => $billings,
            'billingPeriods' => $billingPeriods,
        ]);
    }

    public function paymentReport(Request $request)
    {
        $query = \App\Models\Payment::query()
            ->with(['billing']);

        if ($request->filled('start_date')) {
            $query->whereDate('payment_date', '>=', $request->start_date);
        }

        if ($request->filled('end_date')) {
            $query->whereDate('payment_date', '<=', $request->end_date);
        }

        if ($request->filled('payment_method')) {
            $query->where('payment_method', $request->payment_method);
        }

        if ($request->filled('billing_period_id')) {
            $query->whereHas('billing', function ($query) use ($request) {
                $query->where('billing_period_id', $request->billing_period_id);
            });
        }

        if ($request->filled('search')) {
            $search = $request->search;

            $query->whereHas('billing', function ($query) use ($search) {
                $query->where('invoice_number', 'like', "%{$search}%");
                $query->orWhere('customer_name', 'like', "%{$search}%");
                $query->orWhere('service_number', 'like', "%{$search}%");
            });
        }

        /*
        |--------------------------------------------------------------------------
        | Summary
        |--------------------------------------------------------------------------
        */

        $totalTransactions = (clone $query)->count();

        $totalAmount = (clone $query)->sum('amount');

        $cashAmount = (clone $query)
            ->where('payment_method', 'cash')
            ->sum('amount');

        $transferAmount = (clone $query)
            ->where('payment_method', 'transfer')
            ->sum('amount');

        $qrisAmount = (clone $query)
            ->where('payment_method', 'qris')
            ->sum('amount');

        $otherAmount = (clone $query)
            ->where('payment_method', 'other')
            ->sum('amount');

        /*
        |--------------------------------------------------------------------------
        | Pagination
        |--------------------------------------------------------------------------
        */

        $payments = $query
            ->latest('payment_date')
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        $billingPeriods = \App\Models\BillingPeriod::query()
            ->latest('year')
            ->latest('month')
            ->get();

        return view('payments.report', [
            'payments' => $payments,
            'billingPeriods' => $billingPeriods,

            'totalTransactions' => $totalTransactions,
            'totalAmount' => $totalAmount,
            'cashAmount' => $cashAmount,
            'transferAmount' => $transferAmount,
            'qrisAmount' => $qrisAmount,
            'otherAmount' => $otherAmount,
        ]);
    }

    public function report(Request $request)
    {
        $query = Billing::query()
            ->withSum('payments', 'amount');

        /*
        |--------------------------------------------------------------------------
        | Filter
        |--------------------------------------------------------------------------
        */

        if ($request->filled('billing_period_id')) {
            $query->where(
                'billing_period_id',
                $request->billing_period_id
            );
        }

        if ($request->filled('start_date')) {
            $query->whereDate(
                'due_date',
                '>=',
                $request->start_date
            );
        }

        if ($request->filled('end_date')) {
            $query->whereDate(
                'due_date',
                '<=',
                $request->end_date
            );
        }

        if ($request->filled('status')) {
            $query->where(
                'status',
                $request->status
            );
        }

        if ($request->filled('search')) {
            $search = $request->search;

            $query->where(function ($query) use ($search) {
                $query->where(
                    'invoice_number',
                    'like',
                    "%{$search}%"
                );

                $query->orWhere(
                    'customer_name',
                    'like',
                    "%{$search}%"
                );

                $query->orWhere(
                    'service_number',
                    'like',
                    "%{$search}%"
                );
            });
        }

        /*
        |--------------------------------------------------------------------------
        | Summary
        |--------------------------------------------------------------------------
        */

        $summaryBillings = (clone $query)->get();

        $totalBilling = $summaryBillings->count();

        $totalAmount = $summaryBillings->sum('total_amount');

        $totalPaid = $summaryBillings->sum(
            'payments_sum_amount'
        );

        $totalOutstanding = $summaryBillings->sum(function ($billing) {
            return max(
                0,
                $billing->total_amount
                    - ($billing->payments_sum_amount ?? 0)
            );
        });

        $overdueBillings = $summaryBillings->filter(function ($billing) {
            return $billing->status === 'unpaid'
                && $billing->due_date->isPast();
        });

        $totalOverdue = $overdueBillings->sum(function ($billing) {
            return max(
                0,
                $billing->total_amount
                    - ($billing->payments_sum_amount ?? 0)
            );
        });

        $totalOverdueBilling = $overdueBillings->count();

        /*
        |--------------------------------------------------------------------------
        | Billing Detail
        |--------------------------------------------------------------------------
        */

        $billings = $query
            ->latest('due_date')
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        /*
        |--------------------------------------------------------------------------
        | Billing Period
        |--------------------------------------------------------------------------
        */

        $billingPeriods = BillingPeriod::query()
            ->latest('year')
            ->latest('month')
            ->get();

        return view('billings.report', [
            'billings' => $billings,
            'billingPeriods' => $billingPeriods,

            'totalBilling' => $totalBilling,
            'totalAmount' => $totalAmount,
            'totalPaid' => $totalPaid,
            'totalOutstanding' => $totalOutstanding,
            'totalOverdue' => $totalOverdue,
            'totalOverdueBilling' => $totalOverdueBilling,
        ]);
    }

    public function receivableAging(Request $request)
    {
        $query = Billing::query()
            ->withSum('payments', 'amount')
            ->where('status', 'unpaid');

        if ($request->filled('billing_period_id')) {
            $query->where(
                'billing_period_id',
                $request->billing_period_id
            );
        }

        if ($request->filled('search')) {
            $search = $request->search;

            $query->where(function ($query) use ($search) {
                $query->where(
                    'invoice_number',
                    'like',
                    "%{$search}%"
                );

                $query->orWhere(
                    'customer_name',
                    'like',
                    "%{$search}%"
                );

                $query->orWhere(
                    'service_number',
                    'like',
                    "%{$search}%"
                );
            });
        }

        $billings = $query
            ->orderBy('due_date')
            ->get();

        /*
        |--------------------------------------------------------------------------
        | Aging
        |--------------------------------------------------------------------------
        */

        $aging = [
            'current' => [
                'label' => 'Belum Jatuh Tempo',
                'count' => 0,
                'amount' => 0,
            ],

            '1_7' => [
                'label' => '1–7 Hari',
                'count' => 0,
                'amount' => 0,
            ],

            '8_30' => [
                'label' => '8–30 Hari',
                'count' => 0,
                'amount' => 0,
            ],

            '31_60' => [
                'label' => '31–60 Hari',
                'count' => 0,
                'amount' => 0,
            ],

            'over_60' => [
                'label' => '>60 Hari',
                'count' => 0,
                'amount' => 0,
            ],
        ];

        foreach ($billings as $billing) {

            $totalPaid = $billing->payments_sum_amount ?? 0;

            $outstanding = max(
                0,
                $billing->total_amount - $totalPaid
            );

            if ($outstanding <= 0) {
                continue;
            }

            $daysOverdue = $billing->due_date->startOfDay()
                ->diffInDays(now()->startOfDay());

            if ($daysOverdue < 0) {

                $bucket = 'current';

            } elseif ($daysOverdue <= 7) {

                $bucket = '1_7';

            } elseif ($daysOverdue <= 30) {

                $bucket = '8_30';

            } elseif ($daysOverdue <= 60) {

                $bucket = '31_60';

            } else {

                $bucket = 'over_60';
            }

            $aging[$bucket]['count']++;

            $aging[$bucket]['amount'] += $outstanding;

            $billing->aging_days = max(0, $daysOverdue);
            $billing->outstanding_amount = $outstanding;
            $billing->aging_bucket = $bucket;
        }

        $billingPeriods = BillingPeriod::query()
            ->latest('year')
            ->latest('month')
            ->get();

        return view('billings.receivable-aging', [
            'billings' => $billings,
            'aging' => $aging,
            'billingPeriods' => $billingPeriods,
        ]);
    }

    public function customerBillingHistory(Request $request, Customer $customer)
    {
        $query = Billing::query()
            ->withSum('payments', 'amount')
            ->where('customer_id', $customer->id);

        if ($request->filled('billing_period_id')) {
            $query->where(
                'billing_period_id',
                $request->billing_period_id
            );
        }

        if ($request->filled('status')) {
            $query->where(
                'status',
                $request->status
            );
        }

        if ($request->filled('search')) {
            $search = $request->search;

            $query->where(function ($query) use ($search) {
                $query->where(
                    'invoice_number',
                    'like',
                    "%{$search}%"
                );

                $query->orWhere(
                    'service_number',
                    'like',
                    "%{$search}%"
                );
            });
        }

        $summaryBillings = (clone $query)->get();

        $totalBilling = $summaryBillings->count();

        $totalAmount = $summaryBillings->sum('total_amount');

        $totalPaid = $summaryBillings->sum(
            'payments_sum_amount'
        );

        $totalOutstanding = $summaryBillings->sum(function ($billing) {
            return max(
                0,
                $billing->total_amount
                    - ($billing->payments_sum_amount ?? 0)
            );
        });

        $totalOverdue = $summaryBillings
            ->filter(function ($billing) {
                return $billing->status === 'unpaid'
                    && $billing->due_date->isPast();
            })
            ->sum(function ($billing) {
                return max(
                    0,
                    $billing->total_amount
                        - ($billing->payments_sum_amount ?? 0)
                );
            });

        $billings = $query
            ->with([
                'customerService',
                'payments',
            ])
            ->latest('due_date')
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        $billingPeriods = BillingPeriod::query()
            ->latest('year')
            ->latest('month')
            ->get();

        return view('billings.customer-history', [
            'customer' => $customer,
            'billings' => $billings,
            'billingPeriods' => $billingPeriods,

            'totalBilling' => $totalBilling,
            'totalAmount' => $totalAmount,
            'totalPaid' => $totalPaid,
            'totalOutstanding' => $totalOutstanding,
            'totalOverdue' => $totalOverdue,
        ]);
    }

    public function customerOutstanding(Request $request, Customer $customer)
    {
        $query = Billing::query()
            ->withSum('payments', 'amount')
            ->where('customer_id', $customer->id)
            ->where('status', 'unpaid');

        if ($request->filled('billing_period_id')) {
            $query->where(
                'billing_period_id',
                $request->billing_period_id
            );
        }

        if ($request->filled('search')) {
            $search = $request->search;

            $query->where(function ($query) use ($search) {
                $query->where(
                    'invoice_number',
                    'like',
                    "%{$search}%"
                );

                $query->orWhere(
                    'service_number',
                    'like',
                    "%{$search}%"
                );
            });
        }

        /*
        |--------------------------------------------------------------------------
        | Summary
        |--------------------------------------------------------------------------
        */

        $summaryBillings = (clone $query)->get();

        $totalOutstandingBilling = 0;
        $totalOutstandingAmount = 0;
        $totalOverdueBilling = 0;
        $totalOverdueAmount = 0;

        foreach ($summaryBillings as $billing) {

            $totalPaid = $billing->payments_sum_amount ?? 0;

            $outstanding = max(
                0,
                $billing->total_amount - $totalPaid
            );

            if ($outstanding <= 0) {
                continue;
            }

            $totalOutstandingBilling++;

            $totalOutstandingAmount += $outstanding;

            if ($billing->due_date->isPast()) {
                $totalOverdueBilling++;
                $totalOverdueAmount += $outstanding;
            }
        }

        /*
        |--------------------------------------------------------------------------
        | Detail
        |--------------------------------------------------------------------------
        */

        $billings = $query
            ->with([
                'customerService',
                'billingPeriod',
                'payments',
            ])
            ->latest('due_date')
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        $billingPeriods = BillingPeriod::query()
            ->latest('year')
            ->latest('month')
            ->get();

        return view('billings.customer-outstanding', [
            'customer' => $customer,
            'billings' => $billings,
            'billingPeriods' => $billingPeriods,

            'totalOutstandingBilling' => $totalOutstandingBilling,
            'totalOutstandingAmount' => $totalOutstandingAmount,
            'totalOverdueBilling' => $totalOverdueBilling,
            'totalOverdueAmount' => $totalOverdueAmount,
        ]);
    }

    public function suspensionReview()
    {
        $candidates = $this->billingService
            ->getSuspensionCandidates();

        return view('billings.suspension-review', [
            'candidates' => $candidates,
        ]);
    }

    public function processSuspensionReview(Request $request)
    {
        $validated = $request->validate([
            'action' => [
                'required',
                'in:suspend,tolerance',
            ],

            'service_ids' => [
                'required',
                'array',
                'min:1',
            ],

            'service_ids.*' => [
                'integer',
                'exists:customer_services,id',
            ],

            'tolerance_until' => [
                'required_if:action,tolerance',
                'nullable',
                'date',
                'after_or_equal:today',
            ],

            'tolerance_note' => [
                'nullable',
                'string',
                'max:1000',
            ],
        ]);

        $count = $this->billingService->processSuspensionReview(
            $validated['service_ids'],
            $validated['action'],
            $validated['tolerance_until'] ?? null,
            $validated['tolerance_note'] ?? null,
        );

        $message = $validated['action'] === 'suspend'
            ? "{$count} layanan berhasil disuspend."
            : "{$count} layanan berhasil diberikan toleransi.";

        return redirect()
            ->route('billings.suspension-review')
            ->with('success', $message);
    }
}
