<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\BillingResource;
use App\Models\Billing;
use App\Services\Billing\BillingQueryService;
use Illuminate\Http\Request;

class BillingController extends Controller
{
    public function __construct(
        private BillingQueryService $queryService
    ) {}

    /**
     * GET /api/v1/billings
     *
     * Query: search, status (unpaid|paid|cancelled|overdue), billing_period_id,
     * customer_id, billing_type (regular|prorate|restore|final|opening), due_from, due_to, per_page, page.
     */
    public function index(Request $request)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:unpaid,paid,cancelled,overdue'],
            'billing_period_id' => ['nullable', 'integer'],
            'billing_type' => ['nullable', 'in:'.implode(',', array_keys(Billing::TYPES))],
            'customer_id' => ['nullable', 'integer'],
            'due_from' => ['nullable', 'date'],
            'due_to' => ['nullable', 'date', 'after_or_equal:due_from'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        return BillingResource::collection($this->queryService->filter($filters));
    }

    /** GET /api/v1/billings/{id atau invoice_number} */
    public function show(string $billing)
    {
        $billing = $this->queryService->findByIdentifier($billing)
            ->load(['billingPeriod', 'customer', 'payments.creator', 'compensationApplications.compensation'])
            ->loadSum('payments', 'amount');

        return new BillingResource($billing);
    }
}
