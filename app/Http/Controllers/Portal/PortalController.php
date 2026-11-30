<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsurePortalCustomer;
use App\Models\CustomerAccount;
use App\Models\CustomerChangeRequest;
use App\Models\OnlinePayment;
use App\Services\Deposit\DepositService;
use App\Services\Notification\NotificationSettings;
use App\Services\PaymentGateway\GatewayException;
use App\Services\PaymentGateway\PaymentGatewayClient;
use App\Services\Portal\ChangeRequestService;
use App\Services\Portal\CustomerAccountService;
use App\Services\Portal\PortalPaymentService;
use App\Services\Portal\PortalQueryService;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Halaman portal pelanggan. Semua data diambil lewat PortalQueryService yang
 * selalu memfilter customer milik akun yang login (proteksi IDOR di backend).
 */
class PortalController extends Controller
{
    public function __construct(
        private PortalQueryService $query,
        private PortalPaymentService $payments,
        private NotificationSettings $settings,
    ) {}

    private function account(): CustomerAccount
    {
        /** @var CustomerAccount */
        return Auth::guard('customer')->user()->loadMissing('customer');
    }

    public function dashboard()
    {
        return view('portal.dashboard', $this->query->dashboard($this->account()->customer) + [
            'onlineEnabled' => $this->payments->enabled(),
        ]);
    }

    public function service()
    {
        $customer = $this->account()->customer;

        return view('portal.service', [
            'service' => $customer->service()->with('package')->first(),
        ]);
    }

    public function billings(Request $request)
    {
        $filters = $request->validate(PortalQueryService::billingFilterRules());

        return view('portal.billings.index', [
            'billings' => $this->query->billings($this->account()->customer, $filters),
            'filters' => $filters + ['status' => 'all', 'period' => null],
        ]);
    }

    public function billing(string $invoice)
    {
        $billing = $this->query->billing($this->account()->customer, $invoice);

        return view('portal.billings.show', [
            'billing' => $billing,
            'payable' => $this->payments->payable($billing),
            'onlineEnabled' => $this->payments->enabled(),
            'pending' => OnlinePayment::query()->where('billing_id', $billing->id)
                ->where('status', OnlinePayment::STATUS_PENDING)->where('expires_at', '>', now())->latest('id')->first(),
        ]);
    }

    public function invoice(string $invoice)
    {
        $billing = $this->query->billing($this->account()->customer, $invoice);
        $totalPaid = (float) $billing->payments->sum('amount');

        return view('portal.billings.invoice', [
            'billing' => $billing,
            'totalPaid' => $totalPaid,
            'remainingAmount' => max(0, (float) $billing->total_amount - $totalPaid),
            'companyName' => $this->settings->company('company_name', 'Skynet Media Utama'),
            'companyShortName' => $this->settings->company('company_short_name', 'Skytama'),
            'companyAddress' => $this->settings->company('company_address'),
            'companyPhone' => $this->settings->company('company_phone'),
            'companyEmail' => $this->settings->company('company_email'),
            'companyLogo' => $this->settings->company('company_logo'),
        ]);
    }

    /** POST: buat / pakai ulang transaksi lalu buka halaman transaksi (popup Duitku). */
    public function pay(string $invoice)
    {
        try {
            $online = $this->payments->payBilling($this->account(), $invoice);
        } catch (DomainException|GatewayException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('portal.transactions.show', $online->merchant_order_id);
    }

    public function topup(Request $request)
    {
        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:'.PortalPaymentService::TOPUP_MIN, 'max:'.PortalPaymentService::TOPUP_MAX],
        ]);

        try {
            $online = $this->payments->topup($this->account(), (int) $data['amount']);
        } catch (DomainException|GatewayException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('portal.transactions.show', $online->merchant_order_id);
    }

    public function transaction(string $order, PaymentGatewayClient $gateway)
    {
        $online = $this->payments->status($this->query->transaction($this->account()->customer, $order));

        return view('portal.transactions.show', [
            'online' => $online,
            'status' => PortalPaymentService::displayStatus($online),
            'scriptUrl' => $gateway->checkoutScriptUrl(),
        ]);
    }

    /** JSON status (polling dari halaman transaksi). Status hanya dari backend. */
    public function transactionStatus(string $order)
    {
        $online = $this->payments->status($this->query->transaction($this->account()->customer, $order));

        return response()->json([
            'status' => PortalPaymentService::displayStatus($online),
            'label' => $online->statusLabel(),
            'billing_status' => $online->billing?->status,
        ]);
    }

    /**
     * Kembali dari halaman Duitku (mode redirect). Parameter URL hanya dipakai untuk
     * mencari transaksi milik pelanggan ini; status tetap dari backend.
     */
    public function transactionReturn(Request $request)
    {
        $order = (string) $request->query('merchantOrderId', '');
        $online = $order !== '' ? OnlinePayment::query()->where('customer_id', $this->account()->customer_id)
            ->where('merchant_order_id', $order)->first() : null;

        return $online
            ? redirect()->route('portal.transactions.show', [$online->merchant_order_id, 'checking' => 1])
            : redirect()->route('portal.payments');
    }

    public function payments()
    {
        $customer = $this->account()->customer;

        return view('portal.payments', [
            'payments' => $this->query->payments($customer),
            'transactions' => $this->query->transactions($customer),
            'deposits' => $this->query->deposits($customer),
            'refunds' => $this->query->refunds($customer),
            'balance' => app(DepositService::class)->balance($customer),
            'depositBlocker' => app(DepositService::class)->arrearsBlocker($customer->id),
            'onlineEnabled' => $this->payments->enabled(),
        ]);
    }

    public function profile()
    {
        $account = $this->account();

        return view('portal.profile', [
            'account' => $account,
            'customer' => $account->customer,
            'requests' => $this->query->changeRequests($account->customer),
            'fields' => CustomerChangeRequest::FIELDS,
        ]);
    }

    public function updateEmail(Request $request, CustomerAccountService $accounts)
    {
        $data = $request->validate(['email' => ['nullable', 'email:rfc', 'max:255']]);
        $accounts->updateEmail($this->account(), $data['email'] ?? null);

        return back()->with('success', 'Email diperbarui.');
    }

    public function updatePassword(Request $request, CustomerAccountService $accounts)
    {
        $data = $request->validateWithBag('password', [
            'current_password' => ['required', 'string'],
            'password' => CustomerAccountService::passwordRules(),
        ]);

        $account = $this->account();
        $accounts->changePassword($account, $data['current_password'], $data['password']);
        // Sesi ini tetap login; sesi lain berakhir karena stempel password berubah.
        $request->session()->put(EnsurePortalCustomer::SESSION_PASSWORD_KEY, (string) $account->fresh()->password_changed_at?->timestamp);
        $request->session()->regenerate();

        return back()->with('success', 'Password berhasil diganti.');
    }

    public function submitChange(Request $request, ChangeRequestService $changes)
    {
        $changes->submit($this->account(), $request->validateWithBag('change', ChangeRequestService::rules()));

        return back()->with('success', 'Permintaan perubahan data dikirim. Data diperbarui setelah disetujui admin.');
    }

    public function cancelChange(CustomerChangeRequest $changeRequest, ChangeRequestService $changes)
    {
        abort_unless($changeRequest->customer_id === $this->account()->customer_id, 404);

        try {
            $changes->cancel($this->account(), $changeRequest);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Permintaan dibatalkan.');
    }
}
