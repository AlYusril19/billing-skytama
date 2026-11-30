<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Billing;
use App\Models\CustomerAccount;
use App\Models\CustomerAccountToken;
use App\Models\CustomerChangeRequest;
use App\Models\CustomerDeposit;
use App\Models\CustomerService;
use App\Models\OnlinePayment;
use App\Models\Payment;
use App\Models\ServiceRefund;
use App\Services\Audit\AuditLogger;
use App\Services\Deposit\DepositService;
use App\Services\PaymentGateway\GatewayException;
use App\Services\PaymentGateway\PaymentGatewayClient;
use App\Services\Portal\ChangeRequestService;
use App\Services\Portal\CustomerAccountService;
use App\Services\Portal\PortalPaymentService;
use App\Services\Portal\PortalQueryService;
use App\Services\Portal\PortalTokenService;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * API portal pelanggan (/api/v1/portal/...). Autentikasi: Bearer token dari
 * POST /portal/auth/login (bukan token Gudang admin). Semua data dibatasi ke
 * customer milik token; respons hanya berisi field yang aman untuk pelanggan.
 */
class PortalController extends Controller
{
    public function __construct(
        private CustomerAccountService $accounts,
        private PortalTokenService $tokens,
        private PortalQueryService $query,
        private PortalPaymentService $payments,
        private AuditLogger $audit,
    ) {}

    private function account(): CustomerAccount
    {
        /** @var CustomerAccount */
        return Auth::guard('customer')->user()->loadMissing('customer');
    }

    // ── Auth (tanpa token) ──

    public function login(Request $request)
    {
        $data = $request->validate([
            'identifier' => ['required', 'string', 'max:50'],
            'password' => ['required', 'string', 'max:255'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $account = $this->accounts->attempt($data['identifier'], $data['password'], $request->ip());
        $token = $this->tokens->issue($account, CustomerAccountToken::TYPE_API, $data['device_name'] ?? 'api');
        Auth::guard('customer')->setUser($account);
        $this->audit->record('portal.login', 'portal', $account, null, null, $account->displayName(), ['via' => 'api']);

        return response()->json([
            'data' => [
                'token' => $token,
                'token_type' => 'Bearer',
                'expires_in_days' => PortalTokenService::API_DAYS,
                'customer' => $this->presentCustomer($account),
            ],
        ]);
    }

    public function requestActivation(Request $request)
    {
        $data = $request->validate([
            'customer_code' => ['required', 'string', 'max:30'],
            'nik' => ['required', 'digits:16'],
            'phone' => ['required', 'string', 'max:20'],
        ]);
        $this->accounts->requestActivation($data['customer_code'], $data['nik'], $data['phone']);

        return response()->json(['message' => 'Permintaan diterima. Bila data cocok, admin akan memverifikasi dan link aktivasi dikirim ke WhatsApp terdaftar.'], 202);
    }

    public function activate(Request $request)
    {
        $data = $request->validate(['token' => ['required', 'string'], 'password' => CustomerAccountService::passwordRules()]);

        try {
            $this->accounts->activate($data['token'], $data['password']);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['message' => 'Akun aktif. Silakan login.']);
    }

    public function forgotPassword(Request $request)
    {
        $data = $request->validate(['identifier' => ['required', 'string', 'max:50']]);
        $this->accounts->sendResetLink($data['identifier']);

        return response()->json(['message' => 'Bila akun ditemukan, link reset password dikirim ke WhatsApp terdaftar.'], 202);
    }

    public function resetPassword(Request $request)
    {
        $data = $request->validate(['token' => ['required', 'string'], 'password' => CustomerAccountService::passwordRules()]);

        try {
            $this->accounts->resetPassword($data['token'], $data['password']);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['message' => 'Password diganti. Silakan login.']);
    }

    // ── Dengan token ──

    public function logout(Request $request)
    {
        $account = $this->account();
        CustomerAccountToken::whereKey($request->attributes->get('portal_token_id'))->delete();
        $this->audit->record('portal.logout', 'portal', $account, null, null, $account->displayName(), ['via' => 'api']);

        return response()->json(['message' => 'Logout berhasil.']);
    }

    public function dashboard()
    {
        $d = $this->query->dashboard($this->account()->customer);

        return response()->json(['data' => [
            'customer' => $this->presentCustomer($this->account()),
            'service' => $d['service'] ? $this->presentService($d['service']) : null,
            'unpaid_total' => $d['unpaid_total'],
            'unpaid_count' => $d['unpaid_count'],
            'overdue_count' => $d['overdue_count'],
            'next_due' => $d['next_due'] ? $this->presentBilling($d['next_due']) : null,
            'latest_billings' => $d['latest_billings']->map(fn ($b) => $this->presentBilling($b))->values(),
            'balance' => $d['balance']['total'],
            'pending_refund' => $d['pending_refund'] ? $this->presentRefund($d['pending_refund']) : null,
            'online_payment_enabled' => $this->payments->enabled(),
        ]]);
    }

    public function service()
    {
        $service = $this->account()->customer->service()->with('package')->first();

        return response()->json(['data' => $service ? $this->presentService($service) : null]);
    }

    public function billings(Request $request)
    {
        $page = $this->query->billings($this->account()->customer, $request->validate(PortalQueryService::billingFilterRules()));

        return response()->json([
            'data' => collect($page->items())->map(fn ($b) => $this->presentBilling($b))->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function billing(string $invoice)
    {
        $billing = $this->query->billing($this->account()->customer, $invoice);

        return response()->json(['data' => $this->presentBilling($billing, true) + [
            'payable_online' => $this->payments->payable($billing),
        ]]);
    }

    public function pay(string $invoice, PaymentGatewayClient $gateway)
    {
        try {
            $online = $this->payments->payBilling($this->account(), $invoice);
        } catch (DomainException|GatewayException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $this->presentTransaction($online, $gateway)], $online->wasRecentlyCreated ? 201 : 200);
    }

    public function topup(Request $request, PaymentGatewayClient $gateway)
    {
        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:'.PortalPaymentService::TOPUP_MIN, 'max:'.PortalPaymentService::TOPUP_MAX],
        ]);

        try {
            $online = $this->payments->topup($this->account(), (int) $data['amount']);
        } catch (DomainException|GatewayException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $this->presentTransaction($online, $gateway)], 201);
    }

    public function transactions(PaymentGatewayClient $gateway)
    {
        return response()->json(['data' => $this->query->transactions($this->account()->customer, 50)
            ->map(fn ($o) => $this->presentTransaction($o, $gateway))->values()]);
    }

    public function transaction(string $order, PaymentGatewayClient $gateway)
    {
        $online = $this->payments->status($this->query->transaction($this->account()->customer, $order));

        return response()->json(['data' => $this->presentTransaction($online, $gateway)]);
    }

    public function payments()
    {
        $page = $this->query->payments($this->account()->customer);

        return response()->json([
            'data' => collect($page->items())->map(fn (Payment $p) => [
                'payment_date' => $p->payment_date?->toDateString(),
                'amount' => (float) $p->amount,
                'payment_method' => $p->payment_method,
                'payment_method_label' => $p->methodLabel(),
                'reference_number' => $p->reference_number,
                'status' => 'success',
                'invoice_number' => $p->billing?->invoice_number,
                'billing_outstanding' => $p->billing?->outstandingAmount(),
            ])->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function deposits(DepositService $deposits)
    {
        $customer = $this->account()->customer;

        return response()->json(['data' => [
            'balance' => $deposits->balance($customer)['total'],
            'topup_blocked_reason' => $deposits->arrearsBlocker($customer->id),
            'deposits' => $this->query->deposits($customer)->map(fn (CustomerDeposit $d) => [
                'deposit_number' => $d->deposit_number,
                'received_date' => $d->received_date?->toDateString(),
                'source' => $d->sourceLabel(),
                'amount' => (float) $d->amount,
                'remaining' => $d->remainingAmount(),
                'allocations' => $d->allocations->map(fn ($a) => ['invoice_number' => $a->billing?->invoice_number, 'amount' => (float) $a->amount])->values(),
                'refunds' => $d->refunds->map(fn ($r) => ['refund_date' => $r->refund_date?->toDateString(), 'amount' => (float) $r->amount])->values(),
            ])->values(),
            'refunds' => $this->query->refunds($customer)->map(fn ($r) => $this->presentRefund($r))->values(),
        ]]);
    }

    public function profile()
    {
        $account = $this->account();

        return response()->json(['data' => $this->presentCustomer($account) + [
            'change_requests' => $this->query->changeRequests($account->customer)->map(fn (CustomerChangeRequest $r) => [
                'id' => $r->id,
                'new_values' => $r->new_values,
                'status' => $r->status,
                'review_note' => $r->review_note,
                'created_at' => $r->created_at?->toIso8601String(),
            ])->values(),
        ]]);
    }

    public function updateEmail(Request $request)
    {
        $data = $request->validate(['email' => ['nullable', 'email:rfc', 'max:255']]);
        $this->accounts->updateEmail($this->account(), $data['email'] ?? null);

        return response()->json(['data' => $this->presentCustomer($this->account()->fresh('customer'))]);
    }

    public function changePassword(Request $request)
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => CustomerAccountService::passwordRules(),
        ]);
        $this->accounts->changePassword($this->account(), $data['current_password'], $data['password'], $request->attributes->get('portal_token_id'));

        return response()->json(['message' => 'Password diganti. Token di perangkat lain dicabut.']);
    }

    public function submitChange(Request $request, ChangeRequestService $changes)
    {
        $change = $changes->submit($this->account(), $request->validate(ChangeRequestService::rules()));

        return response()->json(['data' => ['id' => $change->id, 'status' => $change->status, 'new_values' => $change->new_values]], 201);
    }

    // ── Presenter: hanya field yang aman untuk pelanggan ──

    private function presentCustomer(CustomerAccount $account): array
    {
        $c = $account->customer;

        return [
            'customer_code' => $c->customer_code,
            'name' => $c->name,
            'phone' => $c->phone,
            'email' => $c->email,
            'address' => $c->address,
            'account_status' => $account->status,
            'last_login_at' => $account->last_login_at?->toIso8601String(),
        ];
    }

    private function presentService(CustomerService $s): array
    {
        return [
            'service_number' => $s->service_number,
            'package_name' => $s->package?->name,
            'monthly_price' => (float) $s->monthly_price,
            'status' => $s->status,
            'billing_term' => $s->billing_term,
            'billing_term_label' => $s->billingTermLabel(),
            'activation_date' => $s->activation_date?->toDateString(),
            'billing_day' => $s->billing_day,
        ];
    }

    private function presentBilling(Billing $b, bool $detail = false): array
    {
        $data = [
            'invoice_number' => $b->invoice_number,
            'period' => $b->billingPeriod ? sprintf('%04d-%02d', $b->billingPeriod->year, $b->billingPeriod->month) : null,
            'created_at' => $b->created_at?->toDateString(),
            'due_date' => $b->due_date?->toDateString(),
            'total_amount' => (float) $b->total_amount,
            'paid_amount' => $b->paidAmount(),
            'outstanding_amount' => $b->outstandingAmount(),
            'status' => $b->status,
            'is_overdue' => $b->isOverdue(),
        ];

        if ($detail) {
            $data += [
                'service_number' => $b->service_number,
                'package_name' => $b->package_name,
                'billing_term' => $b->billing_term,
                'period_start' => $b->period_start?->toDateString(),
                'period_end' => $b->period_end?->toDateString(),
                'monthly_price' => (float) $b->monthly_price,
                'subscription_amount' => $b->subscriptionAmount(),
                'prorate' => $b->isProrated() ? ['billed_days' => $b->billed_days, 'period_days' => $b->period_days] : null,
                'price_changes' => $b->priceChangePieces(),
                'installation_fee' => (float) $b->installation_fee,
                'discount' => (float) $b->discount,
                'tax' => (float) $b->tax,
                'payments' => $b->payments->map(fn (Payment $p) => [
                    'payment_date' => $p->payment_date?->toDateString(),
                    'amount' => (float) $p->amount,
                    'payment_method_label' => $p->methodLabel(),
                    'reference_number' => $p->reference_number,
                ])->values(),
                'invoice_url' => route('portal.billings.invoice', $b->invoice_number),
            ];
        }

        return $data;
    }

    private function presentTransaction(OnlinePayment $o, PaymentGatewayClient $gateway): array
    {
        $status = PortalPaymentService::displayStatus($o);

        return [
            'merchant_order_id' => $o->merchant_order_id,
            'reference' => $o->reference,
            'purpose' => $o->purpose,
            'invoice_number' => $o->billing?->invoice_number,
            'amount' => (float) $o->amount,
            'status' => $status,
            'payment_method' => $o->payment_code ? $o->paymentCodeLabel() : null,
            'expires_at' => $o->expires_at?->toIso8601String(),
            'paid_at' => $o->paid_at?->toIso8601String(),
            // Untuk frontend: muat checkout_script lalu checkout.process(reference), atau redirect ke payment_url.
            'payment_url' => $status === OnlinePayment::STATUS_PENDING ? $o->payment_url : null,
            'checkout_script' => $status === OnlinePayment::STATUS_PENDING ? $gateway->checkoutScriptUrl() : null,
        ];
    }

    private function presentRefund(ServiceRefund $r): array
    {
        return [
            'refund_number' => $r->refund_number,
            'amount' => (float) $r->amount,
            'status' => $r->status,
            'paid_date' => $r->paid_date?->toDateString(),
        ];
    }
}
