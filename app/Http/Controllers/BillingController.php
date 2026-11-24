<?php

namespace App\Http\Controllers;

use App\Models\Billing;
use Illuminate\Http\Request;
use App\Services\Configuration\ConfigurationService;
use App\Models\BillingPeriod;
use App\Services\Billing\BillingService;
use App\Models\Customer;
use App\Models\CustomerService;
use App\Models\Payment;

class BillingController extends Controller
{
    public function __construct(
        private ConfigurationService $configurationService,
        private BillingService $billingService
    ) {}

    public function index(Request $request, \App\Services\Billing\BillingQueryService $queryService)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:unpaid,paid,cancelled,overdue'],
            'billing_period_id' => ['nullable', 'integer'],
        ]);

        return view('billings.index', [
            'billings' => $queryService->filter($filters + ['per_page' => 20]),
            'billingPeriods' => BillingPeriod::query()->latest('year')->latest('month')->get(),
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
            'notifications' => \App\Models\NotificationLog::query()
                ->where('billing_id', $billing->id)
                ->latest('id')
                ->limit(10)
                ->get(),
            'whatsappEnabled' => app(\App\Services\Notification\NotificationSettings::class)->whatsappEnabled(),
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
        $billingPeriodId = $request->integer('billing_period_id') ?: null;

        $billings = Billing::query()
            ->when($billingPeriodId, fn ($q) => $q->where('billing_period_id', $billingPeriodId))
            ->withSum('payments', 'amount')
            ->get();

        // Billing yang dibatalkan tidak dihitung sebagai tagihan.
        $billable = $billings->where('status', '!=', Billing::STATUS_CANCELLED);
        $overdue = $billable->filter(fn (Billing $billing) => $billing->isOverdue());

        $totalAmount = (float) $billable->sum('total_amount');
        $totalPaid = (float) $billable->sum(fn (Billing $billing) => $billing->paidAmount());

        $recentPayments = Payment::query()
            ->with('billing')
            ->when($billingPeriodId, fn ($q) => $q->whereHas('billing', fn ($b) => $b->where('billing_period_id', $billingPeriodId)))
            ->latest('payment_date')
            ->latest('id')
            ->limit(6)
            ->get();

        return view('billings.dashboard', [
            'totalBilling' => $billable->count(),
            'totalAmount' => $totalAmount,
            'totalPaid' => $totalPaid,
            'totalRemaining' => $billable->sum(fn (Billing $billing) => $billing->outstandingAmount()),
            'totalOverdue' => $overdue->sum(fn (Billing $billing) => $billing->outstandingAmount()),
            'collectionRate' => $totalAmount > 0 ? round($totalPaid / $totalAmount * 100, 1) : 0,
            'statusCounts' => [
                'paid' => $billable->where('status', Billing::STATUS_PAID)->count(),
                'unpaid' => $billable->where('status', Billing::STATUS_UNPAID)->count() - $overdue->count(),
                'overdue' => $overdue->count(),
                'cancelled' => $billings->where('status', Billing::STATUS_CANCELLED)->count(),
            ],
            'activeServices' => CustomerService::where('status', CustomerService::STATUS_ACTIVE)->whereHas('customer')->count(),
            'suspensionCandidates' => $this->billingService->getSuspensionCandidates()->count(),
            'recentPayments' => $recentPayments,
            'billingPeriods' => BillingPeriod::query()->latest('year')->latest('month')->get(),
            'billingPeriodId' => $billingPeriodId,
        ]);
    }

    public function receivables(Request $request)
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'billing_period_id' => ['nullable', 'integer'],
            'overdue_only' => ['nullable', 'boolean'],
        ]);

        $search = $request->input('search');

        $query = Billing::query()
            ->unpaid()
            ->with('customer')
            ->withSum('payments', 'amount')
            ->when($request->boolean('overdue_only'), fn ($q) => $q->overdue())
            ->when($request->integer('billing_period_id'), fn ($q, $id) => $q->where('billing_period_id', $id))
            ->when($search, fn ($q) => $q->where(fn ($q) => $q
                ->where('customer_name', 'like', "%{$search}%")
                ->orWhere('service_number', 'like', "%{$search}%")
                ->orWhere('invoice_number', 'like', "%{$search}%")));

        $all = (clone $query)->get();
        $overdue = $all->filter(fn (Billing $billing) => $billing->isOverdue());

        return view('billings.receivables', [
            'billings' => $query->orderBy('due_date')->orderBy('id')->paginate(20)->withQueryString(),
            'billingPeriods' => BillingPeriod::query()->latest('year')->latest('month')->get(),
            'summary' => [
                'count' => $all->count(),
                'outstanding' => $all->sum(fn (Billing $billing) => $billing->outstandingAmount()),
                'overdueCount' => $overdue->count(),
                'overdue' => $overdue->sum(fn (Billing $billing) => $billing->outstandingAmount()),
                'customers' => $all->pluck('customer_id')->unique()->count(),
            ],
        ]);
    }

    public function paymentReport(Request $request)
    {
        $request->validate([
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'payment_method' => ['nullable', 'string', 'max:50'],
            'billing_period_id' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        $search = $request->input('search');

        $query = Payment::query()
            ->with(['billing', 'creator'])
            ->when($request->input('start_date'), fn ($q, $date) => $q->whereDate('payment_date', '>=', $date))
            ->when($request->input('end_date'), fn ($q, $date) => $q->whereDate('payment_date', '<=', $date))
            ->when($request->input('payment_method'), fn ($q, $method) => $q->where('payment_method', $method))
            ->when($request->integer('billing_period_id'), fn ($q, $id) => $q->whereHas('billing', fn ($b) => $b->where('billing_period_id', $id)))
            ->when($search, fn ($q) => $q->whereHas('billing', fn ($b) => $b->where(fn ($b) => $b
                ->where('invoice_number', 'like', "%{$search}%")
                ->orWhere('customer_name', 'like', "%{$search}%")
                ->orWhere('service_number', 'like', "%{$search}%"))));

        // Ringkasan per metode (metode tak dikenal/kosong tetap tampil).
        $byMethod = (clone $query)
            ->reorder()
            ->selectRaw('payment_method, COUNT(*) as transactions, SUM(amount) as total')
            ->groupBy('payment_method')
            ->get()
            ->map(fn ($row) => [
                'label' => Payment::METHODS[$row->payment_method] ?? ($row->payment_method ?: 'Tanpa metode'),
                'transactions' => (int) $row->transactions,
                'total' => (float) $row->total,
            ])
            ->sortByDesc('total')
            ->values();

        return view('payments.report', [
            'payments' => $query->latest('payment_date')->latest('id')->paginate(20)->withQueryString(),
            'billingPeriods' => BillingPeriod::query()->latest('year')->latest('month')->get(),
            'methods' => Payment::METHODS,
            'byMethod' => $byMethod,
            'totalTransactions' => $byMethod->sum('transactions'),
            'totalAmount' => $byMethod->sum('total'),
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

        if ($request->input('status') === 'overdue') {
            $query->overdue();
        } elseif ($request->filled('status')) {
            $query->where('status', $request->status);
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

        // Billing yang dibatalkan tidak dihitung dalam total tagihan.
        $billableBillings = $summaryBillings->where('status', '!=', Billing::STATUS_CANCELLED);

        $totalBilling = $billableBillings->count();

        $totalAmount = $billableBillings->sum('total_amount');

        $totalPaid = $billableBillings->sum(fn (Billing $billing) => $billing->paidAmount());

        $totalOutstanding = $summaryBillings->sum(fn (Billing $billing) => $billing->outstandingAmount());

        $overdueBillings = $summaryBillings->filter(function ($billing) {
            return $billing->isOverdue();
        });

        $totalOverdue = $overdueBillings->sum(fn (Billing $billing) => $billing->outstandingAmount());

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

            $outstanding = $billing->outstandingAmount();

            if ($outstanding <= 0) {
                continue;
            }

            $daysOverdue = $billing->daysPastDue();

            // Jatuh tempo hari ini belum overdue (aturan Billing::isOverdue).
            if ($daysOverdue <= 0) {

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

        // Hanya billing yang masih bersisa; opsional saring per kelompok umur.
        $billings = $billings->filter(fn (Billing $billing) => isset($billing->aging_bucket));

        if (array_key_exists((string) $request->input('bucket'), $aging)) {
            $billings = $billings->where('aging_bucket', $request->input('bucket'));
        }

        return view('billings.receivable-aging', [
            'billings' => $billings->values(),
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

        if ($request->input('status') === 'overdue') {
            $query->overdue();
        } elseif ($request->filled('status')) {
            $query->where('status', $request->status);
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

        $billable = $summaryBillings->where('status', '!=', Billing::STATUS_CANCELLED);

        $totalBilling = $billable->count();

        $totalAmount = $billable->sum('total_amount');

        $totalPaid = $billable->sum(fn (Billing $billing) => $billing->paidAmount());

        $totalOutstanding = $summaryBillings->sum(fn (Billing $billing) => $billing->outstandingAmount());

        $totalOverdue = $summaryBillings
            ->filter(function ($billing) {
                return $billing->status === 'unpaid'
                    && $billing->isOverdue();
            })
            ->sum(fn (Billing $billing) => $billing->outstandingAmount());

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

            $outstanding = $billing->outstandingAmount();

            if ($outstanding <= 0) {
                continue;
            }

            $totalOutstandingBilling++;

            $totalOutstandingAmount += $outstanding;

            if ($billing->isOverdue()) {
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
            ->orderBy('due_date')
            ->orderBy('id')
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
            'suspendAfterDays' => (int) $this->configurationService->get('suspend_after_days', 15),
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
