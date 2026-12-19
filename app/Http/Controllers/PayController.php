<?php

namespace App\Http\Controllers;

use App\Models\Billing;
use App\Models\OnlinePayment;
use App\Services\Notification\NotificationSettings;
use App\Services\PaymentGateway\DuitkuException;
use App\Services\PaymentGateway\OnlinePaymentService;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

/**
 * Halaman bayar publik untuk pelanggan (tanpa login).
 *
 * Akses dilindungi signed URL: link hanya bisa dibuat oleh aplikasi
 * (tombol admin / pesan WhatsApp {link_bayar}) dan tidak bisa ditebak.
 */
class PayController extends Controller
{
    public function __construct(
        private OnlinePaymentService $online,
        private NotificationSettings $settings,
    ) {}

    /** GET /bayar/{invoice}?signature=… */
    public function show(Billing $billing)
    {
        $billing->loadMissing(['customer', 'billingPeriod']);

        return view('pay.show', $this->viewData($billing) + [
            'checkoutUrl' => URL::signedRoute('pay.checkout', ['billing' => $billing->invoice_number]),
        ]);
    }

    /** POST /bayar/{invoice}/checkout?signature=… → redirect ke halaman Duitku. */
    public function checkout(Billing $billing)
    {
        try {
            $online = $this->online->checkoutUrl($billing, null, ['source' => OnlinePayment::SOURCE_PUBLIC]);
        } catch (DomainException|DuitkuException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->away($online->payment_url);
    }

    /**
     * GET /bayar/{invoice}/selesai?signature=…&merchantOrderId=…&resultCode=…&reference=…
     *
     * Parameter dari Duitku hanya dipakai untuk mencari transaksi; status selalu
     * dipastikan lewat callback / API cek status, bukan dari resultCode di URL.
     */
    public function finish(Request $request, Billing $billing)
    {
        abort_unless($request->hasValidSignatureWhileIgnoring(['merchantOrderId', 'resultCode', 'reference']), 403);

        $online = OnlinePayment::query()
            ->where('billing_id', $billing->id)
            ->where('merchant_order_id', (string) $request->query('merchantOrderId'))
            ->first();

        if ($online && $online->status === OnlinePayment::STATUS_PENDING
            && ($online->last_checked_at === null || $online->last_checked_at->lt(now()->subSeconds(30)))) {
            $online = rescue(fn () => $this->online->refresh($online), $online, report: false);
        }

        $billing->refresh()->loadMissing(['customer', 'billingPeriod']);

        return view('pay.finish', $this->viewData($billing) + [
            'online' => $online,
            'showUrl' => $this->online->publicUrl($billing),
        ]);
    }

    /**
     * GET /bayar/saldo/{order}/selesai?signature=… — kembali dari Duitku setelah isi saldo.
     * Status dipastikan lewat callback / API cek status, bukan dari parameter URL.
     */
    public function topupFinish(Request $request, string $order)
    {
        abort_unless($request->hasValidSignatureWhileIgnoring(['merchantOrderId', 'resultCode', 'reference']), 403);

        $online = OnlinePayment::query()
            ->where('purpose', OnlinePayment::PURPOSE_DEPOSIT)
            ->where('merchant_order_id', $order)
            ->firstOrFail();

        if ($online->status === OnlinePayment::STATUS_PENDING
            && ($online->last_checked_at === null || $online->last_checked_at->lt(now()->subSeconds(30)))) {
            $online = rescue(fn () => $this->online->refresh($online), $online, report: false);
        }

        return view('pay.topup-finish', [
            'online' => $online->loadMissing('customer'),
            'companyName' => $this->settings->company('company_name', config('app.name')),
            'companyPhone' => $this->settings->company('company_phone'),
        ]);
    }

    private function viewData(Billing $billing): array
    {
        return [
            'billing' => $billing,
            'enabled' => $this->online->enabledForVisitor(),
            'payable' => $this->online->payable($billing),
            'amount' => $this->online->amountFor($billing),
            'companyName' => $this->settings->company('company_name', config('app.name')),
            'companyPhone' => $this->settings->company('company_phone'),
        ];
    }
}
