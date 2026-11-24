<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\AuditLogResource;
use App\Models\AuditLog;
use App\Services\Audit\AuditLogQueryService;
use Illuminate\Http\Request;

/**
 * Audit trail lewat API — hanya baca (Phase 10).
 */
class AuditLogController extends Controller
{
    public function __construct(
        private AuditLogQueryService $query
    ) {}

    /** GET /api/v1/audit-logs?user_id=&module=&event=&date_from=&date_to=&search=&logins_only=1 */
    public function index(Request $request)
    {
        $filters = $request->validate(AuditLogQueryService::rules() + [
            'logins_only' => ['nullable', 'boolean'],
        ]);

        return AuditLogResource::collection($this->query->filter(
            $filters,
            (int) ($filters['per_page'] ?? 25),
            (bool) ($filters['logins_only'] ?? false),
        ));
    }

    /** GET /api/v1/audit-logs/{auditLog} */
    public function show(AuditLog $auditLog)
    {
        return new AuditLogResource($auditLog);
    }
}
