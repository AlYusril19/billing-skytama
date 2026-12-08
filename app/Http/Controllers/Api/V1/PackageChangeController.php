<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\CustomerService;
use App\Models\ServicePackageChange;
use App\Services\CustomerService\PackageChangeService;
use Illuminate\Http\Request;

/**
 * API ubah paket layanan (1 customer = 1 layanan; upgrade prorata selisih,
 * downgrade mulai siklus berikutnya).
 */
class PackageChangeController extends Controller
{
    public function __construct(
        private PackageChangeService $changes,
    ) {}

    /** GET /services/{service}/package-changes */
    public function index(CustomerService $service)
    {
        return response()->json([
            'data' => $this->changes->history($service)->map(fn ($c) => $this->present($c))->values(),
            'meta' => ['scheduled_id' => $this->changes->scheduled($service)?->id],
        ]);
    }

    /** POST /services/{service}/package-changes/preview */
    public function preview(Request $request, CustomerService $service)
    {
        return response()->json(['data' => $this->changes->preview($service, $request->validate(PackageChangeService::rules()))]);
    }

    /** POST /services/{service}/package-changes */
    public function store(Request $request, CustomerService $service)
    {
        $userId = $request->attributes->get('api_key_principal') ? null : $request->user()?->id;
        $change = $this->changes->change($service, $request->validate(PackageChangeService::rules()), $userId);

        return response()->json(['data' => $this->present($change)], 201);
    }

    /** POST /package-changes/{change}/cancel */
    public function cancel(Request $request, ServicePackageChange $change)
    {
        $userId = $request->attributes->get('api_key_principal') ? null : $request->user()?->id;

        return response()->json(['data' => $this->present($this->changes->cancel($change, $userId))]);
    }

    /** @return array<string, mixed> */
    private function present(ServicePackageChange $change): array
    {
        return [
            'id' => $change->id,
            'customer_service_id' => $change->customer_service_id,
            'customer_id' => $change->customer_id,
            'direction' => $change->direction,
            'status' => $change->status,
            'from_package' => ['id' => $change->from_package_id, 'name' => $change->from_package_name],
            'to_package' => ['id' => $change->to_package_id, 'name' => $change->to_package_name],
            'from_speed' => $change->from_speed,
            'to_speed' => $change->to_speed,
            'from_price' => (float) $change->from_price,
            'to_price' => (float) $change->to_price,
            'from_breakdown' => $change->from_breakdown,
            'to_breakdown' => $change->to_breakdown,
            'effective_date' => $change->effective_date?->toDateString(),
            'applied_at' => $change->applied_at?->toIso8601String(),
            'cancelled_at' => $change->cancelled_at?->toIso8601String(),
            'billing_adjustments' => $change->billing_adjustments ?? [],
            'notes' => $change->notes,
            'created_at' => $change->created_at?->toIso8601String(),
        ];
    }
}
