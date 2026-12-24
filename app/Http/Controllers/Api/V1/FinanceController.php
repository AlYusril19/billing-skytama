<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\CustomerCompensationResource;
use App\Http\Resources\CustomerDepositResource;
use App\Http\Resources\OnlinePaymentResource;
use App\Models\Billing;
use App\Models\BillingPeriod;
use App\Models\Customer;
use App\Models\CustomerCompensation;
use App\Models\CustomerDeposit;
use App\Models\CustomerService;
use App\Models\ServiceRefund;
use App\Services\Billing\CollectionTargetService;
use App\Services\Compensation\CompensationService;
use App\Services\CustomerService\FirstBillingService;
use App\Services\Deposit\DepositService;
use App\Services\Finance\MoneyTrail;
use App\Services\PaymentGateway\DuitkuException;
use App\Services\PaymentGateway\OnlinePaymentService;
use App\Services\Refund\ServiceRefundService;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

/**
 * API deposit, kompensasi, target penagihan & pratinjau tagihan awal.
 *
 * Request X-API-Key tidak membawa user: tidak dapat menyetujui kompensasi
 * (approved_by wajib user) dan dicatat sebagai API Key di audit.
 */
class FinanceController extends Controller
{
    public function __construct(
        private DepositService $deposits,
        private CompensationService $compensations,
        private CollectionTargetService $targets,
    ) {}

    /* ---------------------------- Deposit ---------------------------- */

    /** GET /deposits */
    public function deposits(Request $request)
    {
        $filters = $request->validate(DepositService::filterRules());

        return CustomerDepositResource::collection($this->deposits->filter($filters, (int) ($filters['per_page'] ?? 25)));
    }

    /** POST /deposits */
    public function storeDeposit(Request $request)
    {
        $data = $request->validate(['customer_id' => ['required', 'integer', 'exists:customers,id'], 'idempotency_key' => ['nullable', 'string', 'max:64']] + DepositService::rules(), MoneyTrail::messages());

        $data['idempotency_key'] = isset($data['idempotency_key']) ? 'api:'.$data['idempotency_key'] : null;
        $existed = $data['idempotency_key'] && CustomerDeposit::where('idempotency_key', $data['idempotency_key'])->exists();

        $customer = Customer::findOrFail($data['customer_id']);
        $deposit = $existed
            ? $this->deposits->record($customer, Arr::except($data, 'proof'), $this->user($request)?->id)
            : MoneyTrail::withProof($data, fn (array $data) => $this->deposits->record($customer, $data, $this->user($request)?->id));

        // 200 = kunci idempotensi sudah pernah dipakai (deposit lama dikembalikan, tidak dibuat ganda).
        return (new CustomerDepositResource($deposit->load(['customer', 'service', 'allocations.billing'])))
            ->response()->setStatusCode($existed ? 200 : 201);
    }

    /** GET /deposits/{deposit} */
    public function deposit(CustomerDeposit $deposit)
    {
        return new CustomerDepositResource($deposit->load(['customer', 'service', 'allocations.billing', 'refunds', 'creator']));
    }

    /** POST /deposits/{deposit}/refund */
    public function refund(Request $request, CustomerDeposit $deposit)
    {
        MoneyTrail::withProof(
            $request->validate(DepositService::refundRules(), MoneyTrail::messages()),
            fn (array $data) => $this->deposits->refund($deposit, $data, $this->user($request)?->id),
        );

        return new CustomerDepositResource($deposit->fresh()->load(['customer', 'service', 'allocations.billing', 'refunds']));
    }

    /** POST /billings/{billing}/allocate-deposit */
    public function allocate(Request $request, Billing $billing)
    {
        $data = $request->validate(['amount' => ['nullable', 'numeric', 'min:1']]);

        try {
            $amount = $this->deposits->allocate($billing, isset($data['amount']) ? (float) $data['amount'] : null, $this->user($request)?->id);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $billing->refresh();

        return response()->json(['data' => [
            'billing_id' => $billing->id,
            'allocated' => number_format($amount, 2, '.', ''),
            'billing_status' => $billing->status,
            'outstanding_amount' => number_format($billing->outstandingAmount(), 2, '.', ''),
        ]]);
    }

    /** POST /customers/{customer}/deposit-topup — link Duitku untuk isi saldo. */
    public function topup(Request $request, Customer $customer)
    {
        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:10000', 'max:100000000'],
            'customer_service_id' => ['nullable', 'integer'],
        ]);

        try {
            $online = app(OnlinePaymentService::class)
                ->depositCheckout($customer, (int) $data['amount'], $data['customer_service_id'] ?? null, $this->user($request)?->id);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (DuitkuException $e) {
            return response()->json(['message' => $e->getMessage()], 502);
        }

        return (new OnlinePaymentResource($online->load('customer')))->response()->setStatusCode(201);
    }

    /** GET /customers/{customer}/balance */
    public function balance(Customer $customer)
    {
        $balance = $this->deposits->balance($customer);

        return response()->json(['data' => [
            'customer_id' => $customer->id,
            'total' => number_format($balance['total'], 2, '.', ''),
            'general' => number_format($balance['general'], 2, '.', ''),
            'services' => collect($balance['services'])->map(fn ($v, $id) => ['customer_service_id' => $id, 'remaining' => number_format($v, 2, '.', '')])->values(),
            'deposits' => CustomerDepositResource::collection($this->deposits->history($customer)),
        ]]);
    }

    /* --------------------------- Kompensasi -------------------------- */

    /** GET /compensations — meta.summary berisi total untuk filter yang sama. */
    public function compensations(Request $request)
    {
        $filters = $request->validate(CompensationService::filterRules());

        return CustomerCompensationResource::collection($this->compensations->filter($filters, (int) ($filters['per_page'] ?? 25)))
            ->additional(['meta' => ['summary' => $this->compensations->summary($filters)]]);
    }

    /** POST /compensations/preview */
    public function previewCompensation(Request $request)
    {
        $data = $request->validate(CompensationService::rules());

        return response()->json(['data' => $this->compensations->calculate(CustomerService::findOrFail($data['customer_service_id']), $data)]);
    }

    /** POST /compensations — gangguan lintas siklus menghasilkan beberapa kompensasi. */
    public function storeCompensation(Request $request)
    {
        $data = $request->validate(CompensationService::rules());
        $created = $this->compensations->create(CustomerService::findOrFail($data['customer_service_id']), $data, $this->user($request)?->id);

        return CustomerCompensationResource::collection(collect($created)->each->load(['customer', 'service', 'period']))
            ->response()->setStatusCode(201);
    }

    /** GET /compensations/{compensation} */
    public function compensation(CustomerCompensation $compensation)
    {
        return new CustomerCompensationResource($compensation->load(['customer', 'service', 'period', 'applications.billing', 'creator', 'approver']));
    }

    /** POST /compensations/{compensation}/approve */
    public function approveCompensation(Request $request, CustomerCompensation $compensation)
    {
        if (! $this->user($request)) {
            return response()->json(['message' => 'Persetujuan kompensasi harus dilakukan oleh user.'], 403);
        }

        try {
            $this->compensations->approve($compensation, $this->user($request)->id);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        }

        return $this->compensation($compensation->fresh());
    }

    /** POST /compensations/{compensation}/cancel */
    public function cancelCompensation(Request $request, CustomerCompensation $compensation)
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'max:1000']])['reason'];

        try {
            $this->compensations->cancel($compensation, $reason, $this->user($request)?->id);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        }

        return $this->compensation($compensation->fresh());
    }

    /* ------------------------- Target penagihan ------------------------ */

    /** GET /collection-targets?billing_period_id= (default: periode terbaru yang sudah digenerate) */
    public function collectionTarget(Request $request)
    {
        $request->validate(['billing_period_id' => ['nullable', 'integer', 'exists:billing_periods,id']]);

        $period = $request->integer('billing_period_id')
            ? BillingPeriod::findOrFail($request->integer('billing_period_id'))
            : BillingPeriod::query()->where('status', '!=', 'draft')->latest('year')->latest('month')->first();

        return response()->json([
            'data' => $period ? $this->targets->report($period) : null,
            'meta' => ['defaults' => $this->targets->defaults()],
        ]);
    }

    /** PUT /collection-targets/defaults */
    public function updateTargetDefaults(Request $request)
    {
        $data = $request->validate(CollectionTargetService::rules());
        $this->targets->updateDefaults((float) $data['target_1'], (float) $data['target_2']);

        return response()->json(['data' => $this->targets->defaults()]);
    }

    /** PUT /collection-targets/periods/{billingPeriod} */
    public function updatePeriodTarget(Request $request, BillingPeriod $billingPeriod)
    {
        $data = $request->validate(CollectionTargetService::rules());
        $this->targets->updateForPeriod($billingPeriod, (float) $data['target_1'], (float) $data['target_2']);

        return response()->json(['data' => $this->targets->report($billingPeriod)]);
    }

    /* -------------------------- Tagihan awal -------------------------- */

    /** POST /first-billing/preview — rincian prorata & bulan berikutnya sebelum layanan dibuat. */
    public function firstBillingPreview(Request $request)
    {
        $data = $request->validate([
            'activation_date' => ['required', 'date'],
            'monthly_price' => ['required', 'numeric', 'min:0'],
            'billing_day' => ['nullable', 'integer', 'between:1,31'],
            'first_billing_policy' => ['nullable', 'in:'.implode(',', array_keys(CustomerService::availableFirstBillingPolicies()))],
        ]);

        $service = new CustomerService([
            'activation_date' => $data['activation_date'],
            'monthly_price' => $data['monthly_price'],
            'billing_day' => $data['billing_day'] ?? null,
        ]);

        return response()->json(['data' => app(FirstBillingService::class)->preview($service, $data['first_billing_policy'] ?? null)]);
    }

    /** GET /refunds — antrian refund (filter status, search); meta.summary. */
    public function refunds(Request $request, ServiceRefundService $refunds)
    {
        $page = $refunds->filter($request->validate(ServiceRefundService::filterRules()), (int) $request->integer('per_page', 25) ?: 25);

        return response()->json([
            'data' => collect($page->items())->map(fn (ServiceRefund $r) => $this->presentRefund($r))->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total(), 'summary' => $refunds->summary()],
        ]);
    }

    /** POST /refunds/{refund}/pay — paid_date, payment_method, reference_number. */
    public function payRefund(Request $request, ServiceRefund $refund, ServiceRefundService $refunds)
    {
        $refund = MoneyTrail::withProof(
            $request->validate(ServiceRefundService::payRules(), MoneyTrail::messages()),
            fn (array $data) => $refunds->pay($refund, $data, $this->user($request)?->id),
        );

        return response()->json(['data' => $this->presentRefund($refund)]);
    }

    /** POST /refunds/{refund}/cancel — cancel_reason. */
    public function cancelRefund(Request $request, ServiceRefund $refund, ServiceRefundService $refunds)
    {
        $data = $request->validate(['cancel_reason' => ['required', 'string', 'max:255']]);

        return response()->json(['data' => $this->presentRefund($refunds->cancel($refund, $data['cancel_reason'], $this->user($request)?->id))]);
    }

    /** @return array<string, mixed> */
    private function presentRefund(ServiceRefund $refund): array
    {
        return [
            'id' => $refund->id,
            'refund_number' => $refund->refund_number,
            'customer_id' => $refund->customer_id,
            'customer_service_id' => $refund->customer_service_id,
            'amount' => (float) $refund->amount,
            'reason' => $refund->reason,
            'status' => $refund->status,
            'details' => $refund->details ?? [],
            'paid_date' => $refund->paid_date?->toDateString(),
            'payment_method' => $refund->payment_method,
            'reference_number' => $refund->reference_number,
            'cancel_reason' => $refund->cancel_reason,
            'created_at' => $refund->created_at?->toIso8601String(),
        ];
    }

    private function user(Request $request)
    {
        return $request->attributes->get('api_key_principal') ? null : $request->user();
    }
}
