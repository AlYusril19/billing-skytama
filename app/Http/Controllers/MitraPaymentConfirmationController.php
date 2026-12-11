<?php

namespace App\Http\Controllers;

use App\Models\MitraPaymentConfirmation;
use App\Services\Mitra\MitraPaymentConfirmationService;
use DomainException;
use Illuminate\Http\Request;

/** Admin: cek bukti transfer mitra, lalu terima (jadi pembayaran) atau tolak. */
class MitraPaymentConfirmationController extends Controller
{
    public function __construct(private MitraPaymentConfirmationService $confirmations) {}

    public function proof(MitraPaymentConfirmation $confirmation)
    {
        return $this->confirmations->proofResponse($confirmation);
    }

    public function approve(Request $request, MitraPaymentConfirmation $confirmation)
    {
        $data = $request->validate(MitraPaymentConfirmationService::decisionRules());

        try {
            $confirmation = $this->confirmations->approve($request->user(), $confirmation, $data['decision_note'] ?? null);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Pembayaran '.$confirmation->billing->invoice_number.' Rp '
            .number_format((float) $confirmation->amount, 0, ',', '.').' dicatat dari konfirmasi mitra.');
    }

    public function reject(Request $request, MitraPaymentConfirmation $confirmation)
    {
        $data = $request->validate(MitraPaymentConfirmationService::decisionRules(true));

        try {
            $this->confirmations->reject($request->user(), $confirmation, $data['decision_note']);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Konfirmasi pembayaran ditolak; mitra diberi tahu.');
    }
}
