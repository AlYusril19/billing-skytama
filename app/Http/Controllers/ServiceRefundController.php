<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Models\ServiceRefund;
use App\Services\Finance\MoneyTrail;
use App\Services\Refund\ServiceRefundService;
use Illuminate\Http\Request;

/** Antrian refund pelanggan (layanan diputus, sisa saldo / hari terbayar). */
class ServiceRefundController extends Controller
{
    public function __construct(
        private ServiceRefundService $refunds,
    ) {}

    public function index(Request $request)
    {
        $filters = $request->validate(ServiceRefundService::filterRules());

        return view('refunds.index', [
            'refunds' => $this->refunds->filter($filters),
            'summary' => $this->refunds->summary(),
            'statuses' => ServiceRefund::STATUSES,
            'methods' => Payment::METHODS,
        ]);
    }

    public function pay(Request $request, ServiceRefund $refund)
    {
        $refund = MoneyTrail::withProof(
            $request->validate(ServiceRefundService::payRules(strict: true), MoneyTrail::messages()),
            fn (array $data) => $this->refunds->pay($refund, $data),
        );

        return redirect()->route('refunds.index')
            ->with('success', "{$refund->refund_number} dibayar Rp ".number_format((float) $refund->amount, 0, ',', '.').'.');
    }

    public function cancel(Request $request, ServiceRefund $refund)
    {
        $data = $request->validate(['cancel_reason' => ['required', 'string', 'max:255']]);
        $this->refunds->cancel($refund, $data['cancel_reason']);

        return redirect()->route('refunds.index')->with('success', "{$refund->refund_number} dibatalkan; saldo tetap di akun customer.");
    }
}
