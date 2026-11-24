<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreBillingPeriodRequest;
use App\Http\Resources\BillingPeriodResource;
use App\Models\BillingPeriod;
use App\Services\Billing\BillingService;
use App\Services\BillingPeriod\BillingPeriodService;
use Illuminate\Http\Request;

class BillingPeriodController extends Controller
{
    public function __construct(
        private BillingPeriodService $periodService,
        private BillingService $billingService
    ) {}

    /** GET /api/v1/billing-periods */
    public function index(Request $request)
    {
        $request->validate(['per_page' => ['nullable', 'integer', 'min:1', 'max:100']]);

        return BillingPeriodResource::collection(
            $this->periodService->paginate((int) $request->input('per_page', 15))->withQueryString()
        );
    }

    /** GET /api/v1/billing-periods/{billing_period} */
    public function show(BillingPeriod $billingPeriod)
    {
        return new BillingPeriodResource($billingPeriod->loadCount('billings'));
    }

    /** POST /api/v1/billing-periods */
    public function store(StoreBillingPeriodRequest $request)
    {
        $period = $this->periodService->create($request->validated(), $request->user()?->id);

        return (new BillingPeriodResource($period->loadCount('billings')))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * POST /api/v1/billing-periods/{billing_period}/generate
     *
     * Aman diulang: hanya layanan aktif yang belum punya billing di periode ini.
     */
    public function generate(Request $request, BillingPeriod $billingPeriod)
    {
        try {
            $created = $this->billingService->generate($billingPeriod, $request->user()?->id);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        }

        return response()->json([
            'message' => $created > 0
                ? "Billing berhasil digenerate untuk {$created} layanan."
                : 'Tidak ada layanan baru yang perlu ditagih pada periode ini.',
            'data' => [
                'created' => $created,
                'billing_period' => new BillingPeriodResource($billingPeriod->fresh()->loadCount('billings')),
            ],
        ]);
    }
}
