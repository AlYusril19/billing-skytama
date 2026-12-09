<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HandlesReceiptPrinting;
use App\Models\Billing;
use App\Models\Payment;
use App\Services\PublicCatalog\PublicCatalogService;
use App\Services\Receipts\UnpaidBillingsSummary;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Kwitansi 58mm untuk satu pembayaran yang dicatat admin (halaman tagihan / laporan).
 * Pembayaran dari loket kasir diarahkan ke kwitansi kasirnya (satu transaksi, satu kwitansi).
 */
class PaymentReceiptController extends Controller
{
    use HandlesReceiptPrinting;

    /** Kwitansi pembayaran terakhir (bukan potong deposit) sebuah tagihan. */
    public function latest(Request $request, Billing $billing): RedirectResponse
    {
        $payment = $billing->payments()
            ->where('payment_method', '!=', Payment::METHOD_DEPOSIT)
            ->latest('id')
            ->first();

        if (! $payment) {
            return redirect()->route('billings.show', $billing)
                ->with('error', 'Tagihan ini belum punya pembayaran yang bisa dicetak kwitansinya.');
        }

        return redirect()->route('payments.receipt', [$payment] + $request->only('cetak', 'ulang'));
    }

    public function show(Request $request, Payment $payment)
    {
        if ($payment->cashier_receipt_id) {
            return redirect()->route('cashier.receipt', [$payment->cashier_receipt_id] + $request->only('cetak', 'ulang'));
        }

        $payment->load('billing.customer', 'billing.billingPeriod', 'creator:id,name', 'destinationAccount');
        $billing = $payment->billing;
        $number = $payment->receiptNumber();

        $state = $this->receiptPrintState($request, $payment, route('billings.show', $billing));
        if ($state['blocked']) {
            return $state['blocked'];
        }

        // Sisa tagihan tepat setelah pembayaran ini (pembayaran lain sesudahnya tidak dihitung).
        $paidUpTo = (float) $billing->payments()->where('id', '<=', $payment->id)->sum('amount');
        $after = max(0, round((float) $billing->total_amount - $paidUpTo, 2));
        $period = $billing->billingPeriod;

        return view('receipts.thermal', [
            'company' => app(PublicCatalogService::class)->company(),
            'number' => $number,
            'date' => $payment->created_at ?? $payment->payment_date,
            'customer' => $billing->customer,
            'items' => [[
                'invoice_number' => $billing->invoice_number,
                'period' => $period ? Carbon::create($period->year, $period->month, 1)->translatedFormat('F Y') : $billing->period_start?->translatedFormat('F Y'),
                'package' => $billing->package_name,
                'amount' => (float) $payment->amount,
                'outstanding_after' => $after,
                'paid_off' => $after <= 0,
            ]],
            'total' => (float) $payment->amount,
            'deposit' => 0.0,
            'cash' => null,
            'change' => null,
            'method' => $payment->methodLabel().($payment->destinationLabel() ? ' ke '.$payment->destinationLabel() : ''),
            'paidOff' => $after <= 0,
            'staff' => $payment->creator?->name,
            'staffRole' => 'Petugas',
            'reprint' => $state['reprint'],
            'printMode' => $state['print'],
            'remaining' => $state['remaining'],
            'backUrl' => route('billings.show', $billing),
            'reprintUrl' => route('payments.receipt', [$payment, 'ulang' => 1]),
            'newUrl' => null,
            'unpaid' => app(UnpaidBillingsSummary::class)->forCustomer($billing->customer_id),
        ]);
    }
}
