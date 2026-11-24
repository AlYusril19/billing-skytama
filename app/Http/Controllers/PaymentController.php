<?php

namespace App\Http\Controllers;

use App\Models\Billing;
use App\Services\Payment\PaymentService;
use Illuminate\Http\Request;

class PaymentController extends Controller
{
    public function __construct(
        private PaymentService $paymentService
    ) {}

    public function create(Billing $billing)
    {
        if ($billing->status !== Billing::STATUS_UNPAID) {
            return redirect()
                ->route('billings.show', $billing)
                ->with('error', $billing->status === Billing::STATUS_PAID
                    ? 'Billing ini sudah lunas.'
                    : 'Billing ini dibatalkan dan tidak dapat dibayar.');
        }

        return view('payments.create', [
            'billing' => $billing,
        ]);
    }

    public function store(Request $request, Billing $billing)
    {
        $remaining = $billing->outstandingAmount();

        if ($remaining <= 0) {
            return redirect()
                ->route('billings.show', $billing)
                ->with('error', 'Billing ini sudah lunas atau dibatalkan.');
        }

        $validated = $request->validate(
            PaymentService::rules($remaining),
            [
                'amount.max' => 'Nominal melebihi sisa tagihan.',
                'payment_date.before_or_equal' => 'Tanggal bayar tidak boleh di masa depan.',
            ]
        );

        $this->paymentService->record($billing, $validated, $request->user()?->id);

        return redirect()
            ->route('billings.show', $billing)
            ->with('success', 'Pembayaran berhasil dicatat.');
    }
}
