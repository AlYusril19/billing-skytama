<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\OnlinePaymentResource;
use App\Models\OnlinePayment;
use App\Services\Billing\BillingQueryService;
use App\Services\PaymentGateway\DuitkuException;
use App\Services\PaymentGateway\GatewayFeeService;
use App\Services\PaymentGateway\GatewayPaymentFeedService;
use App\Services\PaymentGateway\OnlinePaymentQueryService;
use App\Services\PaymentGateway\OnlinePaymentService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Pembayaran online (Duitku) lewat API. Route: perm:payments.online.
 */
class OnlinePaymentController extends Controller
{
    public function __construct(
        private OnlinePaymentService $online,
        private OnlinePaymentQueryService $query,
        private BillingQueryService $billings,
    ) {}

    /** GET /billings/{id | invoice_number}/payment-link — link bayar untuk dikirim ke pelanggan. */
    public function link(string $billing)
    {
        $billing = $this->billings->findByIdentifier($billing);
        $payable = $this->online->payable($billing);

        return response()->json(['data' => [
            'enabled' => $this->online->enabled(),
            'test_mode' => $this->online->testModeInProduction(),
            'payable' => $payable,
            'amount' => $payable ? $this->online->amountFor($billing) : 0,
            'url' => $this->online->enabled() && $payable ? $this->online->publicUrl($billing) : null,
            'transactions' => OnlinePaymentResource::collection(
                OnlinePayment::where('billing_id', $billing->id)->latest('id')->limit(10)->get()
            ),
        ]]);
    }

    /** GET /online-payments */
    public function index(Request $request)
    {
        $filters = $request->validate(OnlinePaymentQueryService::rules());

        return OnlinePaymentResource::collection($this->query->filter($filters, (int) ($filters['per_page'] ?? 25)))
            ->additional(['meta' => ['status_counts' => $this->query->counts()]]);
    }

    /** POST /online-payments/{id}/check — cek status ke Duitku. */
    public function check(OnlinePayment $onlinePayment)
    {
        if ($onlinePayment->status !== OnlinePayment::STATUS_PENDING) {
            return (new OnlinePaymentResource($onlinePayment))->response()->setStatusCode(409);
        }

        try {
            $result = $this->online->refresh($onlinePayment);
        } catch (DuitkuException $e) {
            return response()->json(['message' => $e->getMessage()], 502);
        }

        return new OnlinePaymentResource($result->load('billing'));
    }

    /**
     * GET /payments/gateway — uang masuk lewat payment gateway untuk finance:
     * nominal, biaya admin, uang bersih, tanggal settlement (perm:payments.view, API key: ya).
     */
    public function gateway(Request $request, GatewayPaymentFeedService $feed): JsonResponse
    {
        $filters = $request->validate(GatewayPaymentFeedService::rules());

        try {
            $result = $feed->feed($filters);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => ['end_date' => [$e->getMessage()]]], 422);
        }

        return response()->json(['data' => $result['rows'], 'meta' => $result['summary']]);
    }

    /** PUT /online-payments/{id}/fee — isi / koreksi biaya admin gateway secara manual. */
    public function updateFee(Request $request, OnlinePayment $onlinePayment, GatewayFeeService $fees)
    {
        $data = $request->validate(['fee' => ['required', 'numeric', 'min:0']]);

        try {
            $online = $fees->setManual($onlinePayment, (float) $data['fee'], $request->attributes->get('api_key_principal') ? null : $request->user());
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => ['fee' => [$e->getMessage()]]], 422);
        }

        return new OnlinePaymentResource($online->load('billing'));
    }
}
