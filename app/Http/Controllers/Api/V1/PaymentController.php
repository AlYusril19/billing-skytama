<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\BillingResource;
use App\Http\Resources\PaymentResource;
use App\Services\Billing\BillingQueryService;
use App\Services\Payment\PaymentService;
use Illuminate\Http\Request;

class PaymentController extends Controller
{
    public function __construct(
        private BillingQueryService $queryService,
        private PaymentService $paymentService
    ) {}

    /** GET /api/v1/billings/{billing}/payments */
    public function index(string $billing)
    {
        $billing = $this->queryService->findByIdentifier($billing);

        return PaymentResource::collection(
            $billing->payments()->with('creator')->orderBy('payment_date')->orderBy('id')->get()
        );
    }

    /**
     * POST /api/v1/billings/{billing}/payments
     *
     * Status billing otomatis menjadi "paid" saat sisa tagihan lunas.
     */
    public function store(Request $request, string $billing)
    {
        $billing = $this->queryService->findByIdentifier($billing);

        $validated = $request->validate(
            PaymentService::rules(max($billing->outstandingAmount(), 0)),
            [
                'amount.max' => 'Nominal melebihi sisa tagihan.',
                'payment_date.before_or_equal' => 'Tanggal bayar tidak boleh di masa depan.',
            ]
        );

        $payment = $this->paymentService->record($billing, $validated, $request->user()?->id);

        return response()->json([
            'message' => 'Pembayaran berhasil dicatat.',
            'data' => [
                'payment' => new PaymentResource($payment->load('creator')),
                'billing' => new BillingResource(
                    $billing->fresh()->load(['billingPeriod', 'customer'])->loadSum('payments', 'amount')
                ),
            ],
        ], 201);
    }
}
