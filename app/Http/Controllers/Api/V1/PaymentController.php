<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\BillingResource;
use App\Http\Resources\PaymentResource;
use App\Models\Payment;
use App\Services\Billing\BillingQueryService;
use App\Services\Payment\PaymentQueryService;
use App\Services\Finance\MoneyTrail;
use App\Services\Payment\PaymentService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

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

        // Kelebihan melunasi tagihan lain customer dulu, sisanya deposit (sisa deposit butuh
        // deposits.create). Tidak untuk API key.
        $allowExcess = $request->boolean('excess_to_deposit') && ! $request->attributes->get('api_key_principal');

        $validated = $request->validate(
            PaymentService::rules(max($billing->outstandingAmount(), 0), $allowExcess),
            [
                'amount.max' => 'Nominal melebihi sisa tagihan.',
                'payment_date.before_or_equal' => 'Tanggal bayar tidak boleh di masa depan.',
            ] + PaymentService::bankMessages()
        );

        $excess = null;
        if ($allowExcess) {
            $result = MoneyTrail::withProof($validated, fn (array $data) => $this->paymentService->recordWithExcess($billing, $data, $request->user()?->id, (bool) $request->user()?->can('deposits.create')));
            $payment = $result['payment'];
            $excess = [
                'other_billings' => $result['others'],
                'deposit_number' => $result['deposit']?->deposit_number,
                'deposit_amount' => $result['deposit'] ? number_format((float) $result['deposit']->amount, 2, '.', '') : null,
            ];
        } else {
            $payment = MoneyTrail::withProof($validated, fn (array $data) => $this->paymentService->record($billing, $data, $request->user()?->id));
        }

        return response()->json([
            'message' => 'Pembayaran berhasil dicatat.',
            'data' => [
                'payment' => new PaymentResource($payment->load('creator')),
                'billing' => new BillingResource(
                    $billing->fresh()->load(['billingPeriod', 'customer'])->loadSum('payments', 'amount')
                ),
                // Hanya bila excess_to_deposit: tagihan lain yang ikut dibayar & sisa deposit.
                'excess' => $excess,
            ],
        ], 201);
    }

    /**
     * GET /api/v1/payments — daftar pembayaran + rekap transfer (filter sama dengan web).
     */
    public function all(Request $request, PaymentQueryService $query)
    {
        $filters = $request->validate(PaymentQueryService::rules());
        $page = $query->paginate($filters);

        return PaymentResource::collection($page)->additional(['meta_summary' => [
            'by_method' => $query->byMethod($filters),
            'banks' => $query->bankChips($filters),
            'transfer' => $query->transferRecap($filters),
        ]]);
    }

    /** POST /api/v1/payments/{payment}/verify — tandai cocok mutasi (tidak mengubah tagihan). */
    public function verify(Request $request, Payment $payment)
    {
        $data = $request->validate(['verification_note' => ['nullable', 'string', 'max:500'], 'verified' => ['sometimes', 'boolean']]);
        $verified = $request->boolean('verified', true);
        abort_if(! $verified && blank($data['verification_note'] ?? null), 422, 'Alasan pembatalan verifikasi wajib diisi.');

        $user = $request->user() ?? abort(403, 'Butuh login user.');
        try {
            $payment = $this->paymentService->verify($payment, $user, $data['verification_note'] ?? null, $verified);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        }

        return response()->json(['message' => $verified ? 'Pembayaran diverifikasi.' : 'Verifikasi dibatalkan.', 'data' => new PaymentResource($payment->load('verifier'))]);
    }

    /** PUT /api/v1/payments/{payment} — ubah info (metode, bank, referensi, catatan). */
    public function update(Request $request, Payment $payment)
    {
        $data = $request->validate([
            'payment_method' => ['required', Rule::in(array_keys(Payment::METHODS))],
            'reference_number' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ] + PaymentService::bankRules(keepDestinationId: $payment->destination_account_id) + MoneyTrail::incomingRules(), PaymentService::bankMessages());

        try {
            $user = $request->user() ?? abort(403, 'Butuh login user.');
            $payment = MoneyTrail::withProof($data, fn (array $data) => $this->paymentService->updateInfo($payment, $data, $user));
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['message' => 'Info pembayaran diperbarui.', 'data' => new PaymentResource($payment)]);
    }
}
