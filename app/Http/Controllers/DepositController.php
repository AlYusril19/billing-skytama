<?php

namespace App\Http\Controllers;

use App\Models\Billing;
use App\Models\Customer;
use App\Models\CustomerDeposit;
use App\Models\OnlinePayment;
use App\Services\Deposit\DepositService;
use App\Services\Finance\MoneyTrail;
use App\Services\PaymentGateway\DuitkuException;
use App\Services\PaymentGateway\OnlinePaymentService;
use App\Services\Refund\ServiceRefundService;
use DomainException;
use Illuminate\Http\Request;

/**
 * Deposit / saldo pelanggan (web).
 */
class DepositController extends Controller
{
    public function __construct(
        private DepositService $deposits,
    ) {}

    public function index(Request $request)
    {
        $filters = $request->validate(DepositService::filterRules());

        return view('deposits.index', [
            'deposits' => $this->deposits->filter($filters),
            'sources' => CustomerDeposit::SOURCES,
        ]);
    }

    public function create(Request $request)
    {
        $customer = $request->integer('customer_id') ? Customer::with('services.package')->find($request->integer('customer_id')) : null;

        return view('deposits.create', [
            'customer' => $customer,
            'customers' => $customer ? collect() : Customer::orderBy('name')->get(['id', 'customer_code', 'name']),
            'balance' => $customer ? $this->deposits->balance($customer) : null,
            'blocker' => $customer ? $this->deposits->arrearsBlocker($customer->id) : null,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['customer_id' => ['required', 'integer', 'exists:customers,id']] + DepositService::rules(), MoneyTrail::messages());
        $customer = Customer::findOrFail($data['customer_id']);

        $data['idempotency_key'] = $request->input('form_token') ? 'form:'.substr((string) $request->input('form_token'), 0, 64) : null;

        $deposit = MoneyTrail::withProof($data, fn (array $data) => $this->deposits->record($customer, $data, $request->user()->id));

        return redirect()
            ->route('customers.deposits', $customer)
            ->with('success', "Deposit {$deposit->deposit_number} sebesar Rp ".number_format((float) $deposit->amount, 0, ',', '.').' dicatat.');
    }

    public function show(CustomerDeposit $deposit)
    {
        return view('deposits.show', [
            'deposit' => $deposit->load(['customer', 'service', 'allocations.billing', 'allocations.creator', 'refunds.creator', 'creator']),
        ]);
    }

    /** Riwayat deposit, alokasi & refund satu customer. */
    public function customer(Customer $customer)
    {
        return view('deposits.customer', [
            'customer' => $customer->load('services.package'),
            'balance' => $this->deposits->balance($customer),
            'deposits' => $this->deposits->history($customer),
            'unpaid' => Billing::query()->where('customer_id', $customer->id)->unpaid()->withSum('payments', 'amount')->orderBy('due_date')->get(),
            'topups' => OnlinePayment::query()
                ->where('customer_id', $customer->id)
                ->where('purpose', OnlinePayment::PURPOSE_DEPOSIT)
                ->latest('id')->limit(10)->get(),
            'onlineEnabled' => app(OnlinePaymentService::class)->enabled(),
            'blocker' => $this->deposits->arrearsBlocker($customer->id),
            'pendingRefund' => app(ServiceRefundService::class)->pendingFor($customer->id),
        ]);
    }

    public function refund(Request $request, CustomerDeposit $deposit)
    {
        $data = $request->validate(DepositService::refundRules(strict: true), MoneyTrail::messages());
        MoneyTrail::withProof($data, fn (array $data) => $this->deposits->refund($deposit, $data, $request->user()->id));

        return back()->with('success', 'Refund Rp '.number_format((float) $data['amount'], 0, ',', '.').' dicatat.');
    }

    /** Buat link Duitku untuk isi saldo; link dikirim admin ke pelanggan. */
    public function topup(Request $request, Customer $customer)
    {
        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:10000', 'max:100000000'],
            'customer_service_id' => ['nullable', 'integer'],
        ]);

        try {
            $online = app(OnlinePaymentService::class)->depositCheckout($customer, (int) $data['amount'], $data['customer_service_id'] ?? null, $request->user()->id);
        } catch (DomainException|DuitkuException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()
            ->with('success', 'Link isi saldo Rp '.number_format((int) $data['amount'], 0, ',', '.').' dibuat. Kirim link ini ke pelanggan.')
            ->with('topup_url', $online->payment_url);
    }

    /** Alokasikan saldo ke satu tagihan (sebagian bila nominal diisi). */
    public function allocate(Request $request, Billing $billing)
    {
        $data = $request->validate(['amount' => ['nullable', 'numeric', 'min:1']]);

        try {
            $amount = $this->deposits->allocate($billing, isset($data['amount']) ? (float) $data['amount'] : null, $request->user()->id);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Saldo Rp '.number_format($amount, 0, ',', '.')." dialokasikan ke {$billing->invoice_number}.");
    }
}
