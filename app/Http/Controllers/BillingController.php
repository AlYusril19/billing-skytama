<?php

namespace App\Http\Controllers;

use App\Models\Billing;
use App\Models\BillingPeriod;
use App\Models\CollectionReceipt;
use App\Models\Customer;
use App\Models\CustomerService;
use App\Models\NotificationLog;
use App\Models\OnlinePayment;
use App\Models\Payment;
use App\Services\Billing\BillingQueryService;
use App\Services\Billing\BillingService;
use App\Services\Billing\BillingStatsService;
use App\Services\BillingPeriod\BillingPeriodService;
use App\Services\Customer\CustomerStatsService;
use App\Services\Configuration\ConfigurationService;
use App\Services\Deposit\DepositService;
use App\Services\Finance\NetRevenueService;
use App\Services\Network\NetworkQueryService;
use App\Services\Notification\NotificationSettings;
use App\Services\Payment\PaymentQueryService;
use App\Services\PaymentGateway\OnlinePaymentService;
use App\Support\BillingListReturn;
use Carbon\Carbon;
use Illuminate\Http\Request;

class BillingController extends Controller
{
    public function __construct(
        private ConfigurationService $configurationService,
        private BillingService $billingService
    ) {}

    public function index(Request $request, BillingQueryService $queryService)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:unpaid,paid,cancelled,overdue'],
            'billing_period_id' => ['nullable', 'integer'],
            'billing_type' => ['nullable', 'in:'.implode(',', array_keys(Billing::TYPES))],
            'due_from' => ['nullable', 'date'],
            'due_to' => ['nullable', 'date'],
        ]);

        $billings = $queryService->filter($filters + ['per_page' => 20]);
        if ($redirect = BillingListReturn::remember($request, $billings)) {
            return $redirect;
        }

        return view('billings.index', [
            'billings' => $billings,
            'billingPeriods' => BillingPeriod::query()->latest('year')->latest('month')->get(),
        ]);
    }

    public function show(Billing $billing)
    {
        $billing->load([
            'customer',
            'customerService',
            'billingPeriod',
            'payments.depositAllocation.deposit',
            'payments.creator:id,name',
            'payments.verifier:id,name',
            'payments.destinationAccount',
            'compensationApplications.compensation',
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
            'onlinePayments' => OnlinePayment::query()
                ->where('billing_id', $billing->id)
                ->latest('id')
                ->limit(5)
                ->get(),
            'payLink' => app(OnlinePaymentService::class)->publicUrlIfPayable($billing),
            'canCancelPayments' => \App\Services\Payment\PaymentCancellationService::canRequest(auth()->user()),
            'pendingCancellations' => app(\App\Services\Payment\PaymentCancellationService::class)->pendingForBilling($billing),
            'manualEditable' => $this->manualEditable($billing),
            'pendingTakedown' => app(\App\Services\Billing\BillingTakedownRequestService::class)->pendingFor($billing),
            'onlineTestMode' => app(OnlinePaymentService::class)->testModeInProduction(),
            'availableDeposit' => $billing->status === Billing::STATUS_UNPAID
                ? app(DepositService::class)->availableFor($billing->customer_id, $billing->customer_service_id)
                : 0.0,
            'onlineEnabled' => app(OnlinePaymentService::class)->enabled(),
            'notifications' => NotificationLog::query()
                ->where('billing_id', $billing->id)
                ->latest('id')
                ->limit(10)
                ->get(),
            'whatsappEnabled' => app(NotificationSettings::class)->whatsappEnabled(),
        ]);
    }

    /** Tombol Tagihan Manual: hanya selama masa migrasi dan untuk bulan yang masih boleh diubah. */
    private function manualEditable(Billing $billing): bool
    {
        $window = app(\App\Services\Billing\ManualBillingWindow::class);

        return auth()->user()->canAny([\App\Services\Billing\ManualBillingService::REQUEST_PERMISSION, \App\Services\Billing\ManualBillingService::APPROVE_PERMISSION])
            && $window->closedReason() === null
            && $billing->customer && ! $billing->customer->trashed()
            && ! $billing->isMitraInvoice()
            && sprintf('%04d-%02d', $billing->billingPeriod->year, $billing->billingPeriod->month) <= $window->lastMonth();
    }

    public function invoice(Billing $billing)
    {
        $billing->load([
            'customer',
            'customerService',
            'billingPeriod',
            'payments.depositAllocation.deposit',
            'compensationApplications.compensation',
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

    public function dashboard(Request $request, BillingStatsService $stats)
    {
        // Petugas kolektif tanpa akses billing tidak melihat ringkasan perusahaan;
        // diarahkan ke dashboard tugasnya sendiri.
        if (! $request->user()->can('billings.view') && $request->user()->can('collection.tasks')) {
            return redirect()->route('collection.my.index');
        }
        // Kasir loket langsung ke layar kasir.
        if (! $request->user()->can('billings.view') && $request->user()->can('cashier.operate')) {
            return redirect()->route('cashier.index');
        }

        // Tanpa pilihan periode di URL: tampilkan bulan ini (atau periode terdekat).
        // "Semua periode" dipilih eksplisit dengan billing_period_id kosong.
        $billingPeriodId = $request->has('billing_period_id')
            ? ($request->integer('billing_period_id') ?: null)
            : $this->defaultDashboardPeriod($request)?->id;

        // Ringkasan dihitung di database (tidak memuat semua tagihan ke memori).
        $summary = $stats->summary(
            Billing::query()->when($billingPeriodId, fn ($q) => $q->where('billing_period_id', $billingPeriodId))
        );

        // Uang yang diterima di bulan itu, apa pun bulan tagihannya (untuk mencocokkan keuangan).
        $period = $billingPeriodId ? BillingPeriod::query()->find($billingPeriodId) : null;
        $month = $period ? Carbon::create($period->year, $period->month, 1) : null;

        $recentPayments = Payment::query()
            ->with('billing')
            ->when($month, fn ($q) => $q->whereDate('payment_date', '>=', $month->toDateString())->whereDate('payment_date', '<=', $month->copy()->endOfMonth()->toDateString()))
            ->latest('payment_date')
            ->latest('id')
            ->limit(8)
            ->get();

        $user = $request->user();

        // Jumlah pelanggan per desa (hanya untuk yang boleh melihat pelanggan).
        $customerVillage = $request->validate(['village' => ['nullable', 'string', 'max:150']])['village'] ?? null;
        $customerStats = null;
        if ($user->can('customers.view')) {
            $villages = app(CustomerStatsService::class)->byVillage();
            $customerStats = [
                'village' => $customerVillage,
                'village_name' => $villages->firstWhere('key', $customerVillage)['name'] ?? null,
                'summary' => app(CustomerStatsService::class)->summary($customerVillage, $villages),
                'villages' => $villages,
            ];
        }

        return view('billings.dashboard', [
            'customerStats' => $customerStats,
            'today' => $stats->today(),
            'daily' => $stats->dailyCollections(14),
            'pendingReceipts' => $user->can('collection.approve-payment')
                ? CollectionReceipt::where('status', CollectionReceipt::STATUS_PENDING)->count() : null,
            'network' => $user->can('network.view') ? app(NetworkQueryService::class)->dashboardStats() : null,
            'received' => $month ? app(NetRevenueService::class)->month($month->format('Y-m')) : null,
            'receivedMonth' => $month,
            'totalBilling' => $summary['count'],
            'totalAmount' => $summary['amount'],
            'totalPaid' => $summary['paid'],
            'totalRemaining' => $summary['outstanding'],
            'totalOverdue' => $summary['overdue_amount'],
            'collectionRate' => $summary['amount'] > 0 ? round($summary['paid'] / $summary['amount'] * 100, 1) : 0,
            'statusCounts' => [
                'paid' => $summary['paid_count'],
                'unpaid' => $summary['unpaid_count'] - $summary['overdue_count'],
                'overdue' => $summary['overdue_count'],
                'cancelled' => $summary['cancelled_count'],
            ],
            'activeServices' => CustomerService::where('status', CustomerService::STATUS_ACTIVE)->whereHas('customer')->count(),
            'suspensionCandidates' => $stats->countSuspensionCandidates((int) $this->configurationService->get('suspend_after_days', 15)),
            'recentPayments' => $recentPayments,
            'billingPeriods' => BillingPeriod::query()->latest('year')->latest('month')->get(),
            'billingPeriodId' => $billingPeriodId,
        ]);
    }

    /**
     * Periode bawaan dashboard: periode bulan berjalan; bila belum ada, periode
     * dengan jarak bulan terdekat (yang lalu didahulukan bila sama jauh). Bila
     * belum ada periode sama sekali, periode bulan ini dibuat (draft, tanpa
     * tagihan) untuk user yang boleh mengelola periode.
     */
    private function defaultDashboardPeriod(Request $request): ?BillingPeriod
    {
        $now = now();
        $current = $now->year * 12 + $now->month;

        $nearest = BillingPeriod::query()->get(['id', 'year', 'month'])
            ->sortBy(function (BillingPeriod $period) use ($current) {
                $diff = $period->year * 12 + $period->month - $current;

                return abs($diff) * 2 + ($diff > 0 ? 1 : 0);
            })
            ->first();

        if ($nearest || ! $request->user()->can('billing-periods.manage')) {
            return $nearest;
        }

        return app(BillingPeriodService::class)->findOrCreateFor($now, $request->user()->id);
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
                ->orWhereHas('customer', fn ($c) => $c->withTrashed()->where('alias', 'like', "%{$search}%"))
                ->orWhere('service_number', 'like', "%{$search}%")
                ->orWhere('invoice_number', 'like', "%{$search}%")));

        $summary = app(BillingStatsService::class)->summary($query);

        $billings = $query->orderBy('due_date')->orderBy('id')->paginate(20)->withQueryString();
        if ($redirect = BillingListReturn::remember($request, $billings)) {
            return $redirect;
        }

        return view('billings.receivables', [
            'billings' => $billings,
            'billingPeriods' => BillingPeriod::query()->latest('year')->latest('month')->get(),
            'summary' => [
                'count' => $summary['unpaid_count'],
                'outstanding' => $summary['outstanding'],
                'overdueCount' => $summary['overdue_count'],
                'overdue' => $summary['overdue_amount'],
                'customers' => $summary['customers'],
            ],
        ]);
    }

    /**
     * Daftar & laporan pembayaran (Finance / rekonsiliasi bank). Filter tanggal, metode,
     * bank asal (deretan abjad), status verifikasi, referensi, invoice/pelanggan/layanan.
     * Ringkasan & rekap transfer mengikuti filter aktif. Hanya membaca data.
     */
    public function paymentReport(Request $request, PaymentQueryService $payments)
    {
        $filters = $request->validate(PaymentQueryService::rules());

        $byMethod = $payments->byMethod($filters);

        // Uang masuk (basis kas): pembayaran tagihan selain dari saldo + deposit
        // diterima − refund. Pembayaran dari saldo deposit bukan uang masuk baru.
        $start = $filters['start_date'] ?? null;
        $end = $filters['end_date'] ?? null;
        $depositCash = app(DepositService::class)->cashSummary($start, $end);
        $billingCash = (float) Payment::query()
            ->where(fn ($q) => $q->whereNull('payment_method')->orWhere('payment_method', '!=', Payment::METHOD_DEPOSIT))
            ->when($start, fn ($q, $date) => $q->whereDate('payment_date', '>=', $date))
            ->when($end, fn ($q, $date) => $q->whereDate('payment_date', '<=', $date))
            ->sum('amount');

        // Uang yang benar-benar diterima pada filter ini: kelebihan bayar ikut, pemakaian saldo tidak (uangnya sudah masuk dulu).
        $page = $payments->paginate($filters);
        $excess = round((float) $payments->excess($filters)->sum('total'), 2);
        $fromBalance = round((float) $byMethod->where('method', Payment::METHOD_DEPOSIT)->sum('total'), 2);

        return view('payments.report', [
            'payments' => $page,
            'receipts' => $payments->receipts($page->getCollection()),
            'excess' => $excess,
            'fromBalance' => $fromBalance,
            'received' => round($byMethod->sum('total') + $excess - $fromBalance, 2),
            'filters' => $filters,
            'billingPeriods' => BillingPeriod::query()->latest('year')->latest('month')->get(),
            'methods' => Payment::METHODS + Payment::ONLINE_METHODS + Payment::SYSTEM_METHODS,
            'byMethod' => $byMethod,
            'totalTransactions' => $byMethod->sum('transactions'),
            'totalAmount' => $byMethod->sum('total'),
            'bankChips' => $payments->bankChips($filters),
            'destinationAccounts' => \App\Models\CompanyBankAccount::query()->ordered()->get(),
            'transfer' => $payments->transferRecap($filters),
            'cash' => [
                'billing_payments' => round($billingCash, 2),
                'deposit_received' => $depositCash['received'],
                'deposit_count' => $depositCash['received_count'],
                'refunded' => $depositCash['refunded'],
                'refund_count' => $depositCash['refund_count'],
                'net' => round($billingCash + $depositCash['received'] - $depositCash['refunded'], 2),
                'deposit_allocated' => $depositCash['allocated'],
            ],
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

        // Dihitung di database; billing dibatalkan tidak masuk total tagihan.
        $summary = app(BillingStatsService::class)->summary($query);

        $totalBilling = $summary['count'];
        $totalAmount = $summary['amount'];
        $totalPaid = $summary['paid'];
        $totalOutstanding = $summary['outstanding'];
        $totalOverdue = $summary['overdue_amount'];
        $totalOverdueBilling = $summary['overdue_count'];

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

        // Kelompok umur dihitung di database; daftar dipaginasi.
        $stats = app(BillingStatsService::class);
        $aging = $stats->aging($query);
        $bucket = array_key_exists((string) $request->input('bucket'), $aging) ? $request->input('bucket') : null;

        $list = $stats->outstandingList(clone $query)
            ->when($bucket, fn ($q) => $stats->whereAgingBucket($q, $bucket))
            ->orderBy('billings.due_date')
            ->orderBy('billings.id')
            ->paginate(25)
            ->withQueryString();

        if ($redirect = BillingListReturn::remember($request, $list)) {
            return $redirect;
        }

        $list->getCollection()->each(function (Billing $billing) {
            $days = $billing->daysPastDue();
            $billing->aging_days = max(0, $days);
            $billing->outstanding_amount = $billing->outstandingAmount();
            $billing->aging_bucket = BillingStatsService::bucketFor($days);
        });

        $billingPeriods = BillingPeriod::query()
            ->latest('year')
            ->latest('month')
            ->get();

        return view('billings.receivable-aging', [
            'billings' => $list,
            'aging' => $aging,
            'listTotal' => $bucket ? $aging[$bucket]['amount'] : array_sum(array_column($aging, 'amount')),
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

        if ($redirect = BillingListReturn::remember($request, $billings)) {
            return $redirect;
        }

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

        if ($redirect = BillingListReturn::remember($request, $billings)) {
            return $redirect;
        }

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

        $result = $this->billingService->processSuspensionReview(
            $validated['service_ids'],
            $validated['action'],
            $validated['tolerance_until'] ?? null,
            $validated['tolerance_note'] ?? null,
        );

        if ($validated['action'] !== 'suspend') {
            return redirect()
                ->route('billings.suspension-review')
                ->with('success', "{$result['processed']} layanan berhasil diberikan toleransi.");
        }

        $parts = [];
        if ($result['network'] > 0) {
            $parts[] = "{$result['network']} layanan diajukan ke router (status berubah setelah isolir terverifikasi)";
        }
        if ($result['direct'] > 0) {
            $parts[] = "{$result['direct']} layanan belum dipetakan PPPoE disuspend di Billing saja";
        }

        $redirect = redirect()->route('billings.suspension-review');

        if ($parts !== []) {
            $redirect->with('success', implode('; ', $parts).'.');
        }

        if ($result['skipped'] !== []) {
            $redirect->with('error', 'Dilewati: '.implode(' ', $result['skipped']));
        }

        return $redirect;
    }
}
