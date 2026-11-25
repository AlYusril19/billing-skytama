<?php

namespace App\Http\Controllers;

use App\Models\OnlinePayment;
use App\Services\PaymentGateway\DuitkuException;
use App\Services\PaymentGateway\OnlinePaymentQueryService;
use App\Services\PaymentGateway\OnlinePaymentService;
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
}
