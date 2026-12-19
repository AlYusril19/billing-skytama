<?php

namespace App\Http\Controllers;

use App\Models\OnlinePayment;
use App\Services\PaymentGateway\DuitkuException;
use App\Services\PaymentGateway\GatewayFeeService;
use App\Services\PaymentGateway\OnlinePaymentQueryService;
use App\Services\PaymentGateway\OnlinePaymentService;
use DomainException;
use Illuminate\Http\Request;

/**
 * Pemantauan pembayaran online (Duitku). Route: perm:payments.online.
 */
class OnlinePaymentController extends Controller
{
    public function __construct(
        private OnlinePaymentService $online,
        private OnlinePaymentQueryService $query,
    ) {}

    public function index(Request $request)
    {
        $filters = $request->validate(OnlinePaymentQueryService::rules());

        return view('online-payments.index', [
            'payments' => $this->query->filter($filters),
            'counts' => $this->query->counts(),
            'enabled' => $this->online->enabled(),
            'sandbox' => (bool) config('services.duitku.sandbox'),
            'testModeInProduction' => $this->online->testModeInProduction(),
            'feeBearer' => GatewayFeeService::feeBearer(),
        ]);
    }

    /** Cek status ke Duitku (untuk transaksi yang belum mendapat callback). */
    public function check(OnlinePayment $onlinePayment)
    {
        if ($onlinePayment->status !== OnlinePayment::STATUS_PENDING) {
            return back()->with('error', 'Transaksi ini sudah '.strtolower($onlinePayment->statusLabel()).'.');
        }

        try {
            $result = $this->online->refresh($onlinePayment);
        } catch (DuitkuException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with(
            $result->status === OnlinePayment::STATUS_PAID ? 'success' : 'info',
            'Status Duitku: '.$result->statusLabel().'.'
        );
    }

    /** Isi / koreksi biaya admin gateway secara manual (bila Duitku tidak mengembalikannya). */
    public function updateFee(Request $request, OnlinePayment $onlinePayment, GatewayFeeService $fees)
    {
        $data = $request->validate(['fee' => ['required', 'numeric', 'min:0']], [], ['fee' => 'biaya admin']);

        try {
            $online = $fees->setManual($onlinePayment, (float) $data['fee'], $request->user());
        } catch (DomainException $e) {
            return back()->withErrors(['fee' => $e->getMessage()])->with('error', $e->getMessage());
        }

        return back()->with('success', 'Biaya admin '.$online->merchant_order_id.' disimpan. Uang bersih Rp '.number_format((float) $online->net_amount, 0, ',', '.').'.');
    }
}
