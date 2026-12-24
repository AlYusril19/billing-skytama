<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Controllers\RevenueShareController as WebRevenueShareController;
use App\Models\RevenueShare;
use App\Services\Finance\MoneyTrail;
use App\Services\RevenueShare\RevenueShareService;
use Illuminate\Http\Request;

/**
 * API revenue share / cashback mitra (terpisah dari invoice tagihan).
 * Lihat: revenue-shares.view; ubah / cairkan / batalkan: revenue-shares.manage.
 */
class RevenueShareController extends Controller
{
    public function __construct(private RevenueShareService $shares) {}

    /** GET /revenue-shares?status=pending|due|paid|cancelled&customer_id=&search=&payout_from=&payout_to=&per_page= */
    public function index(Request $request)
    {
        $filters = $request->validate(RevenueShareService::filterRules() + ['per_page' => ['nullable', 'integer', 'min:1', 'max:200']]);
        $page = $this->shares->filter($filters, (int) ($filters['per_page'] ?? 25));

        return response()->json([
            'data' => collect($page->items())->map(fn (RevenueShare $s) => $this->present($s))->values(),
            'meta' => [
                'total' => $page->total(), 'page' => $page->currentPage(), 'per_page' => $page->perPage(), 'last_page' => $page->lastPage(),
                'summary' => $this->shares->summary($filters),
            ],
        ]);
    }

    /** GET /revenue-shares/{id} */
    public function show(RevenueShare $revenueShare)
    {
        return response()->json(['data' => $this->present($revenueShare)]);
    }

    /** PUT /revenue-shares/{id} {amount, payout_date, notes} */
    public function update(Request $request, RevenueShare $revenueShare)
    {
        return response()->json(['data' => $this->present($this->shares->update($revenueShare, $request->validate(WebRevenueShareController::updateRules())))]);
    }

    /** POST /revenue-shares/{id}/pay {paid_at?, payout_method, payout_reference?, notes?} */
    public function pay(Request $request, RevenueShare $revenueShare)
    {
        return response()->json(['data' => $this->present(MoneyTrail::withProof(
            $request->validate(WebRevenueShareController::payRules(), MoneyTrail::messages()),
            fn (array $data) => $this->shares->pay($revenueShare, $data),
        ))]);
    }

    /** POST /revenue-shares/{id}/cancel {reason?} */
    public function cancel(Request $request, RevenueShare $revenueShare)
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);

        return response()->json(['data' => $this->present($this->shares->cancel($revenueShare, $data['reason'] ?? null))]);
    }

    /** @return array<string, mixed> */
    private function present(RevenueShare $s): array
    {
        return [
            'id' => $s->id,
            'number' => $s->number,
            'status' => $s->status,
            'status_label' => $s->statusLabel(),
            'customer' => ['id' => $s->customer_id, 'name' => $s->customer_name],
            'service' => ['id' => $s->customer_service_id, 'service_number' => $s->service_number],
            'billing' => ['id' => $s->billing_id, 'invoice_number' => $s->invoice_number, 'total' => (float) $s->billing_total,
                'period_start' => $s->period_start?->toDateString(), 'period_end' => $s->period_end?->toDateString()],
            'amount' => (float) $s->amount,
            'payout_date' => $s->payout_date?->toDateString(),
            'is_due' => $s->isDue(),
            'paid_at' => $s->paid_at?->toIso8601String(),
            'payout_method' => $s->payout_method,
            'payout_reference' => $s->payout_reference,
            'notes' => $s->notes,
            'created_at' => $s->created_at?->toIso8601String(),
        ];
    }
}
