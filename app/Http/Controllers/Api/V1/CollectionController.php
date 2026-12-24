<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Collection\MyCollectionController;
use App\Http\Controllers\Controller;
use App\Models\BillingPeriod;
use App\Models\CollectionAssignment;
use App\Models\CollectionReceipt;
use App\Models\CollectionVillagePic;
use App\Models\Collector;
use App\Models\User;
use App\Services\Collection\AssignmentService;
use App\Services\Collection\CollectionPerformanceService;
use App\Services\Collection\FieldService;
use App\Services\Finance\MoneyTrail;
use App\Services\Payment\PaymentService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * API penagihan kolektif. Aturan & validasi sama dengan web (service yang sama).
 * Endpoint petugas (my/*) butuh user login (Bearer) — API key tidak punya "tugas sendiri".
 */
class CollectionController extends Controller
{
    public function __construct(
        private AssignmentService $assignments,
        private CollectionPerformanceService $performance,
        private FieldService $field,
    ) {}

    // ── Petugas ──

    public function mySummary(Request $request): JsonResponse
    {
        $this->ensureCollector($request);
        $user = $this->user($request);
        $period = $request->integer('billing_period_id')
            ? BillingPeriod::findOrFail($request->integer('billing_period_id'))
            : BillingPeriod::whereIn('id', CollectionAssignment::where('collector_user_id', $user->id)->pluck('billing_period_id'))->orderByDesc('start_date')->first();

        return response()->json(['data' => $period ? ['period' => $period->only('id', 'code')] + $this->performance->collectorSummary($user->id, $period) : null]);
    }

    public function myTasks(Request $request): JsonResponse
    {
        $this->ensureCollector($request);
        $user = $this->user($request);
        $tasks = $this->performance->query()->where('collector_user_id', $user->id)->whereNull('ended_at')
            ->when($request->filled('village'), fn ($q) => $q->where('village_key', CollectionVillagePic::keyFor($request->query('village'))))
            ->get()->map(fn ($a) => $this->present($a))
            ->when(! $request->boolean('include_paid'), fn ($c) => $c->filter(fn ($t) => $t['outstanding'] > 0))
            ->values();

        return response()->json(['data' => $tasks]);
    }

    public function myTask(Request $request, CollectionAssignment $assignment): JsonResponse
    {
        $this->ensureCollector($request);
        abort_unless($assignment->collector_user_id === $this->user($request)->id, 403, 'Pelanggan ini bukan tugas Anda.');

        return response()->json(['data' => $this->present($this->performance->query()->findOrFail($assignment->id), true)]);
    }

    public function storeVisit(Request $request, CollectionAssignment $assignment): JsonResponse
    {
        $this->ensureCollector($request);
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(array_diff_key(CollectionAssignment::VISIT_STATUSES, ['not_visited' => 1])))],
            'notes' => ['nullable', 'string', 'max:1000'],
            'reason' => ['nullable', 'string', 'max:500', 'required_if:status,unable,extension,admin_followup'],
            'promised_date' => ['nullable', 'date', 'after_or_equal:today'],
        ]);

        try {
            $visit = $this->field->recordVisit($assignment, $this->user($request), $data);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['message' => 'Hasil kunjungan disimpan.', 'data' => $visit], 201);
    }

    public function storeReceipt(Request $request, CollectionAssignment $assignment): JsonResponse
    {
        $this->ensureCollector($request);
        $data = $request->validate([
            'billing_id' => ['required', 'integer'],
            'amount' => ['required', 'numeric', 'min:1'],
            'received_at' => ['required', 'date', 'before_or_equal:today'],
            'payment_method' => ['required', Rule::in(array_keys(CollectionReceipt::METHODS))],
            'notes' => ['nullable', 'string', 'max:500'],
            'proof' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ] + array_diff_key(PaymentService::bankRules(destinationRequired: false), ['transfer_date' => 1]), PaymentService::bankMessages());

        try {
            $receipt = $this->field->submitReceipt($assignment, $this->user($request), $data, $request->file('proof'));
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['message' => 'Setoran dicatat, menunggu pengesahan.', 'data' => $receipt->makeHidden('proof_path')], 201);
    }

    /** Laporan cepat: outcome paid (lunas / sebagian) atau not_paid. Sama dengan form web. */
    public function reportTask(Request $request, CollectionAssignment $assignment): JsonResponse
    {
        $this->ensureCollector($request);
        $data = $request->validate(MyCollectionController::reportRules(),
            MyCollectionController::reportMessages());
        $user = $this->user($request);
        abort_unless($user->can($data['outcome'] === 'paid' ? 'collection.receive-payment' : 'collection.visit'), 403, 'Anda tidak memiliki izin untuk mencatat hasil ini.');

        try {
            $visit = $this->field->report($assignment, $user, $data, $request->file('proof'));
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        $visit->load('receipts');

        return response()->json(['message' => 'Laporan penagihan disimpan.', 'data' => [
            'visit_id' => $visit->id,
            'status' => $visit->status,
            'status_label' => $visit->statusLabel(),
            'receipt_number' => $visit->receipt_number,
            'kwitansi_url' => $visit->receipt_number ? route('collection.kwitansi', $visit) : null,
            'receipts' => $visit->receipts->map->only('id', 'billing_id', 'amount', 'status')->values(),
        ]], 201);
    }

    // ── Admin ──

    public function assignments(Request $request): JsonResponse
    {
        $period = BillingPeriod::findOrFail($request->integer('billing_period_id'));
        $rows = $this->performance->query()->where('billing_period_id', $period->id)
            ->when(! $request->boolean('include_history'), fn ($q) => $q->whereNull('ended_at'))
            ->when($request->query('collector_user_id') === 'none', fn ($q) => $q->whereNull('collector_user_id'))
            ->when(ctype_digit((string) $request->query('collector_user_id')), fn ($q) => $q->where('collector_user_id', (int) $request->query('collector_user_id')))
            ->get()->map(fn ($a) => $this->present($a));

        return response()->json(['data' => $rows]);
    }

    public function generate(Request $request, BillingPeriod $billingPeriod): JsonResponse
    {
        return response()->json(['message' => 'Daftar penagihan dibuat.', 'data' => $this->assignments->generate($billingPeriod, $this->user($request))]);
    }

    public function assign(Request $request): JsonResponse
    {
        $data = $request->validate([
            'billing_period_id' => ['required', 'integer', 'exists:billing_periods,id'],
            'customer_ids' => ['required', 'array', 'min:1', 'max:500'],
            'customer_ids.*' => ['integer', 'distinct', 'exists:customers,id'],
            'collector_user_id' => ['required', 'integer', 'exists:users,id'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        $user = $this->user($request);
        $movesOthers = CollectionAssignment::active()->where('billing_period_id', $data['billing_period_id'])
            ->whereIn('customer_id', $data['customer_ids'])->whereNotNull('collector_user_id')
            ->where('collector_user_id', '!=', $data['collector_user_id'])->exists();
        abort_if($movesOthers && ! $user->can('collection.reassign'), 403, 'Anda tidak memiliki izin memindahkan pelanggan antarpetugas.');
        abort_if(! $movesOthers && ! $user->can('collection.assign'), 403, 'Anda tidak memiliki izin menugaskan pelanggan.');

        try {
            $result = $this->assignments->assign(BillingPeriod::findOrFail($data['billing_period_id']), $data['customer_ids'], $data['collector_user_id'], $data['notes'] ?? null, $user);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['message' => $result['assigned'].' pelanggan ditugaskan.', 'data' => $result]);
    }

    public function villages(): JsonResponse
    {
        return response()->json(['data' => $this->assignments->villages()->map(fn ($v) => [
            'key' => $v['key'], 'name' => $v['name'], 'customers' => $v['customers'],
            'pic' => $v['pic'] ? ['id' => $v['pic']->id, 'collector_user_id' => $v['pic']->collector_user_id, 'collector' => $v['pic']->collector?->name, 'started_at' => $v['pic']->started_at] : null,
        ])]);
    }

    public function setVillagePic(Request $request): JsonResponse
    {
        $data = $request->validate([
            'villages' => ['required', 'array', 'min:1'],
            'villages.*' => ['string', 'max:150'],
            'collector_user_id' => ['required', 'integer', 'exists:users,id'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $result = $this->assignments->setVillagePic($data['villages'], $data['collector_user_id'], $data['notes'] ?? null, $this->user($request));
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['message' => 'PIC desa ditetapkan.', 'data' => $result]);
    }

    public function receipts(Request $request): JsonResponse
    {
        $status = $request->query('status', CollectionReceipt::STATUS_PENDING);

        return response()->json(['data' => CollectionReceipt::with('collector:id,name', 'billing:id,invoice_number,customer_name')
            ->where('status', $status)->orderByDesc('id')->limit(200)->get()->makeHidden('proof_path')]);
    }

    public function approveReceipt(Request $request, CollectionReceipt $receipt): JsonResponse
    {
        $data = $request->validate(['cash_account_id' => MoneyTrail::incomingRules()['cash_account_id']], MoneyTrail::messages());

        try {
            $receipt = $this->field->approve($receipt, $this->user($request), $request->input('review_note'), isset($data['cash_account_id']) ? (int) $data['cash_account_id'] : null);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['message' => 'Setoran disahkan.', 'data' => $receipt->makeHidden('proof_path')]);
    }

    public function rejectReceipt(Request $request, CollectionReceipt $receipt): JsonResponse
    {
        $data = $request->validate(['review_note' => ['required', 'string', 'max:500']]);

        try {
            $receipt = $this->field->reject($receipt, $this->user($request), $data['review_note']);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['message' => 'Setoran ditolak.', 'data' => $receipt->makeHidden('proof_path')]);
    }

    public function report(Request $request): JsonResponse
    {
        $report = $this->performance->report(BillingPeriod::findOrFail($request->integer('billing_period_id')));
        $report['period'] = $report['period']->only('id', 'code', 'month', 'year');

        return response()->json(['data' => $report]);
    }

    // ── internal ──

    /** Endpoint petugas (my/*) hanya untuk petugas kolektif aktif. */
    private function ensureCollector(Request $request): void
    {
        abort_unless(Collector::where('user_id', $this->user($request)->id)->where('is_active', true)->exists(), 403,
            'Endpoint ini khusus petugas kolektif aktif.');
    }

    /** Endpoint ini butuh user (bukan API key). */
    private function user(Request $request): User
    {
        $user = $request->user();
        abort_if($user === null, 403, 'Endpoint ini membutuhkan login user, bukan API key.');

        return $user;
    }

    private function present(CollectionAssignment $a, bool $detail = false): array
    {
        $stats = $this->performance->assignmentStats($a);

        return [
            'id' => $a->id,
            'billing_period' => $a->period?->only('id', 'code'),
            'customer' => $a->customer?->only('id', 'customer_code', 'name', 'alias', 'phone', 'village', 'address', 'google_maps_url'),
            'collector' => $a->collector?->only('id', 'name'),
            'source' => $a->source,
            'village' => $a->village_name,
            'visit_status' => $a->last_visit_status,
            'visit_status_label' => $a->visitLabel(),
            'assigned_at' => $a->assigned_at?->toIso8601String(),
            'ended_at' => $a->ended_at?->toIso8601String(),
            'end_reason' => $a->end_reason,
        ] + $stats + ($detail ? [
            'billings' => $a->billings->map(fn ($b) => [
                'id' => $b->id, 'invoice_number' => $b->invoice_number, 'service_number' => $b->service_number, 'status' => $b->status,
                'total_amount' => (float) $b->total_amount, 'outstanding_snapshot' => (float) $b->pivot->outstanding_snapshot, 'outstanding' => $b->outstandingAmount(),
            ])->values(),
            'receipts' => $a->receipts->map(fn ($r) => $r->only('id', 'billing_id', 'amount', 'received_at', 'payment_method', 'status', 'review_note'))->values(),
        ] : []);
    }
}
