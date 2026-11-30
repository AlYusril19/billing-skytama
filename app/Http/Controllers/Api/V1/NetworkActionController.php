<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\NetworkActionResource;
use App\Models\CustomerService;
use App\Models\NetworkAction;
use App\Services\Network\NetworkActionService;
use App\Services\Network\NetworkQueryService;
use App\Services\Network\RestoreReviewService;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * API tindakan jaringan & Review Restore (Phase 11).
 */
class NetworkActionController extends Controller
{
    public function __construct(
        private NetworkActionService $actions,
        private NetworkQueryService $query,
        private RestoreReviewService $restore,
    ) {}

    /** GET /network/actions */
    public function index(Request $request)
    {
        $filters = $request->validate(NetworkQueryService::actionRules());

        return NetworkActionResource::collection($this->query->actions($filters, (int) ($filters['per_page'] ?? 25)));
    }

    /** GET /network/actions/{action} */
    public function show(NetworkAction $action)
    {
        return new NetworkActionResource($action->load(['service.customer' => fn ($q) => $q->withTrashed(), 'router', 'requester', 'approver', 'logs']));
    }

    /**
     * POST /network/actions — ajukan suspend / restore manual untuk satu layanan.
     * Disetujui otomatis bila user punya network.actions.approve dan auto_approve=true.
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'customer_service_id' => ['required', 'integer', 'exists:customer_services,id'],
            'type' => ['required', Rule::in(array_keys(NetworkAction::TYPES))],
            'reason' => ['required', 'string', 'max:1000'],
            'auto_approve' => ['sometimes', 'boolean'],
        ]);

        // Request X-API-Key tidak pernah membawa user (tidak bisa auto-approve).
        $user = $request->attributes->get('api_key_principal') ? null : $request->user();
        $service = CustomerService::findOrFail($data['customer_service_id']);
        $existingId = $service->networkActions()->whereIn('status', NetworkAction::OPEN_STATUSES)->value('id');

        try {
            $action = $this->actions->request($service, $data['type'], [
                'source' => 'manual',
                'reason' => $data['reason'],
                'user' => $user,
                'auto_approve' => ($data['auto_approve'] ?? false) && $user?->can('network.actions.approve'),
            ]);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return (new NetworkActionResource($action->load(['service.customer', 'router'])))
            // 200 = layanan sudah punya tindakan terbuka (dikembalikan, tidak dibuat ganda).
            ->response()->setStatusCode($action->id === $existingId ? 200 : 201);
    }

    /** POST /network/actions/{action}/approve */
    public function approve(NetworkAction $action)
    {
        return $this->respond(fn () => $this->actions->approve($action));
    }

    /** POST /network/actions/{action}/cancel */
    public function cancel(Request $request, NetworkAction $action)
    {
        $reason = $request->validate(['reason' => ['nullable', 'string', 'max:500']])['reason'] ?? null;

        return $this->respond(fn () => $this->actions->cancel($action, null, $reason));
    }

    /** POST /network/actions/{action}/retry */
    public function retry(NetworkAction $action)
    {
        return $this->respond(fn () => $this->actions->retry($action));
    }

    /** GET /network/restore-candidates */
    public function restoreCandidates()
    {
        return response()->json([
            'data' => $this->restore->candidates()->map(fn (CustomerService $service) => [
                'service_id' => $service->id,
                'service_number' => $service->service_number,
                'customer' => ['id' => $service->customer->id, 'name' => $service->customer->name],
                'eligible' => $service->restore_eligible,
                'outstanding' => $service->restore_outstanding,
                'overdue_count' => $service->restore_overdue_count,
                'mapped' => $service->isNetworkMapped(),
                'network_state' => $service->connection ? $service->connection->networkState() : 'unmapped',
                'open_action_id' => $service->open_network_action?->id,
            ])->values(),
            'meta' => ['suspend_after_days' => $this->restore->suspendAfterDays()],
        ]);
    }

    /** POST /network/restore-review */
    public function processRestore(Request $request)
    {
        $data = $request->validate([
            'service_ids' => ['required', 'array', 'min:1'],
            'service_ids.*' => ['integer'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $user = $request->attributes->get('api_key_principal') ? null : $request->user();

        return response()->json(['data' => $this->restore->process($data['service_ids'], $data['reason'] ?? null, $user)]);
    }

    private function respond(callable $callback)
    {
        try {
            $action = $callback();
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        }

        return new NetworkActionResource($action->load(['service.customer', 'router', 'logs']));
    }
}
