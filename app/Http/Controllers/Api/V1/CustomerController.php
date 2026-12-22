<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCustomerRequest;
use App\Http\Requests\UpdateCustomerRequest;
use App\Http\Resources\CustomerResource;
use App\Services\Customer\CustomerService;
use App\Services\Customer\CustomerStatsService;
use Illuminate\Http\Request;

/**
 * Customer API (v1) untuk aplikasi eksternal.
 *
 * Arsip/hapus customer sengaja tidak disediakan di API;
 * hanya bisa dilakukan dari aplikasi billing.
 */
class CustomerController extends Controller
{
    public function __construct(
        private CustomerService $customerService
    ) {}

    /**
     * GET /api/v1/customers
     *
     * Query: search, status, village (kunci desa dari /customers/stats, "-" = tanpa desa),
     * include_archived (0/1), per_page (maks 100), page.
     */
    public function index(Request $request)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:prospect,active,inactive'],
            'village' => ['nullable', 'string', 'max:150'],
            'package' => $this->customerService::PACKAGE_FILTER_RULES,
            'include_archived' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        return CustomerResource::collection(
            $this->customerService->filter($filters)
        );
    }

    /**
     * GET /api/v1/customers/stats
     *
     * Jumlah pelanggan (aktif termasuk isolir, nonaktif, prospek) total dan per desa.
     * Query: village (kunci desa, opsional) untuk ringkasan satu desa.
     */
    public function stats(Request $request, CustomerStatsService $stats)
    {
        $village = $request->validate(['village' => ['nullable', 'string', 'max:150']])['village'] ?? null;

        return response()->json(['data' => [
            'village' => $village,
            'summary' => $stats->summary($village),
            'villages' => $stats->byVillage(),
        ]]);
    }

    /**
     * GET /api/v1/customers/{id atau customer_code}
     *
     * Query: include_archived (0/1).
     */
    public function show(Request $request, string $customer)
    {
        $customer = $this->customerService->findByIdentifier(
            $customer,
            $request->boolean('include_archived')
        );

        return new CustomerResource(
            $customer->load('services.package')
        );
    }

    /**
     * POST /api/v1/customers
     *
     * Validasi sama dengan form web. customer_code dibuat otomatis.
     */
    public function store(StoreCustomerRequest $request)
    {
        $customer = $this->customerService->create(
            $request->validated()
        );

        return (new CustomerResource($customer->fresh()))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * PUT/PATCH /api/v1/customers/{id atau customer_code}
     *
     * Validasi sama dengan form web (field wajib harus dikirim).
     * Customer yang diarsipkan tidak dapat diubah.
     */
    public function update(UpdateCustomerRequest $request, string $customer)
    {
        $customer = $this->customerService->findByIdentifier($customer);

        $customer = $this->customerService->update(
            $customer,
            $request->validated()
        );

        return new CustomerResource(
            $customer->load('services.package')
        );
    }
}
