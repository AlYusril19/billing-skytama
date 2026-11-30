<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\OpeningBalanceBatch;
use App\Services\Billing\OpeningBalanceService;
use DomainException;
use Illuminate\Http\Request;

/**
 * Saldo awal / migrasi piutang (API v1). Hanya user login (bukan API key):
 * mengubah piutang massal, jadi pelakunya harus jelas.
 *
 * 1. GET  opening-balances/template           → file .xlsx
 * 2. POST opening-balances/preview            → validasi (multipart: file, cutover_date, control_receivable, control_deposit?)
 * 3. POST opening-balances                    → posting {token}
 * 4. GET  opening-balances, opening-balances/{id}
 * 5. POST opening-balances/{id}/revert        → {reason}
 */
class OpeningBalanceController extends Controller
{
    public function __construct(private OpeningBalanceService $openings) {}

    public function index()
    {
        $batches = OpeningBalanceBatch::with('poster')->latest('id')->paginate(20);

        return response()->json([
            'data' => $batches->getCollection()->map(fn ($b) => $this->batch($b))->values(),
            'meta' => ['current_page' => $batches->currentPage(), 'last_page' => $batches->lastPage(), 'total' => $batches->total()],
        ]);
    }

    public function template()
    {
        return response()->download($this->openings->template(), 'template-saldo-awal.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    public function preview(Request $request)
    {
        $this->requireUser($request);
        $meta = $request->validate(OpeningBalanceService::metaRules() + [
            'file' => ['required', 'file', 'mimes:xlsx', 'max:'.OpeningBalanceService::MAX_FILE_KB],
        ]);

        try {
            $preview = $this->openings->preview($request->file('file'), $meta, $request->user());
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => [
            'token' => $preview['token'],
            'file' => $preview['file'],
            'valid' => $preview['valid'],
            'blockers' => $preview['blockers'],
            'expires_in_minutes' => OpeningBalanceService::PREVIEW_TTL_MINUTES,
            'meta' => $preview['meta'],
            'summary' => $this->money($preview['summary']),
            'errors' => collect($preview['errors'])->map(fn ($m, $row) => ['row' => $row, 'messages' => $m])->values(),
            'warnings' => collect($preview['warnings'])->map(fn ($m, $row) => ['row' => $row, 'messages' => $m])->values(),
            'rows' => collect($preview['rows'])->map(fn ($r, $row) => ['row' => $row] + collect($r)->except(['customer_id', 'service_id'])->all())->values(),
        ]]);
    }

    public function store(Request $request)
    {
        $this->requireUser($request);
        $data = $request->validate(['token' => ['required', 'string', 'size:40']]);

        try {
            $batch = $this->openings->post($data['token'], $request->user());
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['message' => "Batch {$batch->code} diposting.", 'data' => $this->batch($batch->load('poster'))], 201);
    }

    public function show(OpeningBalanceBatch $openingBalance)
    {
        $billings = $openingBalance->billings()->withSum('payments', 'amount')->orderBy('id')->get();

        return response()->json(['data' => $this->batch($openingBalance->load(['poster', 'reverter'])) + [
            'revert_blockers' => $this->openings->revertBlockers($openingBalance),
            'billings' => $billings->map(fn ($b) => [
                'id' => $b->id,
                'invoice_number' => $b->invoice_number,
                'customer_id' => $b->customer_id,
                'customer_name' => $b->customer_name,
                'opening' => $b->openingInfo(),
                'total_amount' => $b->total_amount,
                'outstanding_amount' => number_format($b->outstandingAmount(), 2, '.', ''),
                'due_date' => $b->due_date?->toDateString(),
                'status' => $b->status,
            ])->values(),
            'deposits' => $openingBalance->deposits()->get()->map(fn ($d) => [
                'id' => $d->id, 'deposit_number' => $d->deposit_number, 'customer_id' => $d->customer_id,
                'amount' => $d->amount, 'allocated_amount' => $d->allocated_amount,
            ])->values(),
        ]]);
    }

    public function revert(Request $request, OpeningBalanceBatch $openingBalance)
    {
        $this->requireUser($request);
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);

        try {
            $batch = $this->openings->revert($openingBalance, $data['reason'], $request->user());
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['message' => "Batch {$batch->code} dibatalkan.", 'data' => $this->batch($batch)]);
    }

    private function requireUser(Request $request): void
    {
        abort_if($request->user() === null || $request->attributes->get('api_key_principal'), 403, 'Endpoint ini membutuhkan login user, bukan API key.');
    }

    private function batch(OpeningBalanceBatch $b): array
    {
        return [
            'id' => $b->id,
            'code' => $b->code,
            'cutover_date' => $b->cutover_date?->toDateString(),
            'status' => $b->status,
            'file_name' => $b->file_name,
            'rows_total' => $b->rows_total,
            'billing_count' => $b->billing_count,
            'billing_amount' => $b->billing_amount,
            'deposit_count' => $b->deposit_count,
            'deposit_amount' => $b->deposit_amount,
            'control_receivable' => $b->control_receivable,
            'control_deposit' => $b->control_deposit,
            'notes' => $b->notes,
            'posted_by' => $b->poster ? ['id' => $b->poster->id, 'name' => $b->poster->name] : null,
            'posted_at' => $b->posted_at?->toIso8601String(),
            'reverted_at' => $b->reverted_at?->toIso8601String(),
            'revert_reason' => $b->revert_reason,
        ];
    }

    /** Nominal sebagai string desimal (konvensi API). */
    private function money(array $summary): array
    {
        foreach (['billing_original', 'billing_paid_before', 'billing_amount', 'deposit_amount', 'control_receivable', 'control_deposit'] as $key) {
            $summary[$key] = number_format((float) $summary[$key], 2, '.', '');
        }
        $summary['by_month'] = array_map(fn ($m) => ['amount' => number_format($m['amount'], 2, '.', '')] + $m, $summary['by_month']);

        return $summary;
    }
}
