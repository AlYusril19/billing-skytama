<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Billing;
use App\Models\Payment;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class PaymentController extends Controller
{
    public function create(Billing $billing)
    {
        return view('payments.create', [
            'billing' => $billing,
        ]);
    }

    public function store(Request $request, Billing $billing)
    {
        $totalPaid = $billing->payments()
            ->sum('amount');

        $remainingAmount = $billing->total_amount - $totalPaid;

        if ($remainingAmount <= 0) {
            return redirect()
                ->route('billings.show', $billing)
                ->with('error', 'Billing ini sudah lunas.');
        }

        $validated = $request->validate([
            'amount' => [
                'required',
                'numeric',
                'min:1',
                'max:' . $remainingAmount,
            ],

            'payment_date' => [
                'required',
                'date',
            ],

            'payment_method' => [
                'nullable',
                'string',
                'max:50',
            ],

            'reference_number' => [
                'nullable',
                'string',
                'max:100',
            ],

            'notes' => [
                'nullable',
                'string',
            ],
        ]);

        DB::transaction(function () use (
            $billing,
            $validated
        ) {

            Payment::create([
                'billing_id' => $billing->id,
                'amount' => $validated['amount'],
                'payment_date' => $validated['payment_date'],
                'payment_method' => $validated['payment_method'] ?? null,
                'reference_number' => $validated['reference_number'] ?? null,
                'notes' => $validated['notes'] ?? null,
                'created_by' => Auth::id(),
            ]);

            $totalPaid = $billing->payments()
                ->sum('amount');

            if ($totalPaid >= $billing->total_amount) {

                $billing->update([
                    'status' => 'paid',
                    'paid_at' => now(),
                ]);
            }
        });

        return redirect()
            ->route('billings.show', $billing)
            ->with(
                'success',
                'Pembayaran berhasil dicatat.'
            );
    }
}
