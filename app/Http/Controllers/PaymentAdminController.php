<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Services\Audit\AuditLogger;
use App\Services\Finance\MoneyTrail;
use App\Services\Payment\PaymentService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Finance: verifikasi (cocok mutasi), ubah info pembayaran & rekonsiliasi massal.
 * Tidak mensyaratkan penugasan kolektif, tidak mengubah nominal / status tagihan.
 */
class PaymentAdminController extends Controller
{
    public function __construct(private PaymentService $payments) {}

    public function verify(Request $request, Payment $payment): RedirectResponse
    {
        $data = $request->validate(['verification_note' => ['nullable', 'string', 'max:500']]);
        try {
            $this->payments->verify($payment, $request->user(), $data['verification_note'] ?? null);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Pembayaran '.$payment->billing?->invoice_number.' ditandai terverifikasi.');
    }

    public function unverify(Request $request, Payment $payment): RedirectResponse
    {
        $data = $request->validate(['verification_note' => ['required', 'string', 'max:500']], ['verification_note.required' => 'Alasan pembatalan verifikasi wajib diisi.']);
        try {
            $this->payments->verify($payment, $request->user(), $data['verification_note'], false);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Verifikasi pembayaran dibatalkan.');
    }

    /** Rekonsiliasi: verifikasi beberapa pembayaran sekaligus (mis. satu lembar mutasi bank). */
    public function bulkVerify(Request $request, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'payment_ids' => ['required', 'array', 'min:1', 'max:200'],
            'payment_ids.*' => ['integer', 'distinct', 'exists:payments,id'],
            'verification_note' => ['nullable', 'string', 'max:500'],
        ], ['payment_ids.required' => 'Pilih minimal satu pembayaran.']);

        try {
            $count = DB::transaction(function () use ($data, $request, $audit) {
                $done = 0;
                foreach (Payment::whereIn('id', $data['payment_ids'])->whereNull('verified_at')->get() as $payment) {
                    $this->payments->verify($payment, $request->user(), $data['verification_note'] ?? 'Rekonsiliasi mutasi bank');
                    $done++;
                }
                $audit->record('payment.reconciled', 'payments', null, null, [
                    'payment_ids' => $data['payment_ids'],
                    'verified' => $done,
                    'note' => $data['verification_note'] ?? null,
                ], 'Rekonsiliasi bank: '.$done.' pembayaran diverifikasi');

                return $done;
            });
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $count.' pembayaran diverifikasi.');
    }

    public function edit(Payment $payment): View
    {
        return view('payments.edit', ['payment' => $payment->load('billing', 'creator:id,name', 'verifier:id,name')]);
    }

    public function update(Request $request, Payment $payment): RedirectResponse
    {
        $data = $request->validate([
            'payment_method' => ['required', Rule::in(array_keys(Payment::METHODS))],
            'reference_number' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ] + PaymentService::bankRules(keepDestinationId: $payment->destination_account_id) + MoneyTrail::incomingRules(), PaymentService::bankMessages());

        try {
            MoneyTrail::withProof($data, fn (array $data) => $this->payments->updateInfo($payment, $data, $request->user()));
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('billings.show', $payment->billing_id)->with('success', 'Info pembayaran diperbarui. Verifikasi (bila ada) perlu dicek ulang.');
    }
}
