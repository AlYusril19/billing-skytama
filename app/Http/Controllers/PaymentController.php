<?php

namespace App\Http\Controllers;

use App\Models\Billing;
use App\Services\Finance\MoneyTrail;
use App\Services\Payment\PaymentService;
use App\Support\BillingListReturn;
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
            // Dibuka dari daftar tagihan: setelah simpan / batal kembali ke halaman daftar yang sama.
            'returnTo' => BillingListReturn::valid(old('return_to', url()->previous())),
            // Untuk pratinjau: kelebihan bayar melunasi tagihan lain dulu, sisanya deposit.
            'otherUnpaid' => $this->paymentService->otherUnpaidBillings($billing),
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

        $back = BillingListReturn::valid($request->input('return_to')) ?? route('billings.show', $billing);
        $label = $billing->invoice_number.' ('.$billing->customer_name.')';
        $allowExcess = $request->boolean('excess_to_deposit');

        $validated = $request->validate(
            PaymentService::rules($remaining, $allowExcess),
            [
                'amount.max' => 'Nominal melebihi sisa tagihan.',
                'payment_date.before_or_equal' => 'Tanggal bayar tidak boleh di masa depan.',
            ] + PaymentService::bankMessages()
        );

        if (! $allowExcess) {
            $payment = MoneyTrail::withProof($validated, fn (array $data) => $this->paymentService->record($billing, $data, $request->user()?->id));

            return redirect()->to($back)->with('success', 'Pembayaran '.$label.' berhasil dicatat.')
                ->with('receipt_payment_id', $payment->id);
        }

        $result = MoneyTrail::withProof($validated, fn (array $data) => $this->paymentService->recordWithExcess($billing, $data, $request->user()?->id, (bool) $request->user()?->can('deposits.create')));
        $rupiah = fn (float $v) => 'Rp '.number_format($v, 0, ',', '.');
        $parts = array_map(fn ($o) => $o['invoice_number'].' '.$rupiah($o['amount']).($o['paid_off'] ? ' (lunas)' : ' (sebagian)'), $result['others']);

        if ($result['deposit']) {
            $parts[] = 'saldo deposit '.$rupiah((float) $result['deposit']->amount);
        }

        return redirect()
            ->to($back)
            ->with('receipt_payment_id', $result['payment']->id)
            ->with('success', $parts
                ? 'Pembayaran '.$label.' dicatat. Kelebihan dipakai untuk: '.implode(', ', $parts).'.'
                : 'Pembayaran '.$label.' berhasil dicatat.');
    }
}
