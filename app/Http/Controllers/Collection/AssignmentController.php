<?php

namespace App\Http\Controllers\Collection;

use App\Http\Controllers\Controller;
use App\Models\BillingPeriod;
use App\Models\CollectionAssignment;
use App\Models\Customer;
use App\Services\Collection\AssignmentService;
use App\Services\Collection\CollectionPerformanceService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Admin: daftar penagihan periode, penugasan individual, pindah, keluarkan. */
class AssignmentController extends Controller
{
    use ResolvesPeriod;

    public function __construct(
        private AssignmentService $assignments,
        private CollectionPerformanceService $performance,
    ) {}

    public function index(Request $request): View
    {
        $period = $this->resolvePeriod($request);
        $filters = [
            'collector' => (string) $request->query('petugas', ''),
            'village' => (string) $request->query('desa', ''),
            'state' => (string) $request->query('status', ''),
            'q' => trim((string) $request->query('q', '')),
            'history' => $request->boolean('riwayat'),
        ];

        $rows = collect();
        $candidates = collect();
        if ($period) {
            $rows = $this->performance->query()
                ->where('billing_period_id', $period->id)
                ->when(! $filters['history'], fn ($q) => $q->whereNull('ended_at'))
                ->when($filters['collector'] === 'none', fn ($q) => $q->whereNull('collector_user_id'))
                ->when(ctype_digit($filters['collector']), fn ($q) => $q->where('collector_user_id', (int) $filters['collector']))
                ->when($filters['village'] !== '', fn ($q) => $q->where('village_key', $filters['village']))
                ->when($filters['q'] !== '', fn ($q) => $q->whereHas('customer', fn ($c) => $c->nameLike($filters['q'])->orWhere('customer_code', 'like', '%'.$filters['q'].'%')))
                ->orderBy('village_name')->orderBy('id')
                ->get()
                ->map(fn ($a) => ['a' => $a] + $this->performance->assignmentStats($a))
                ->when($filters['state'] !== '', fn ($c) => $c->where('state', $filters['state']))
                ->values();

            $listed = CollectionAssignment::where('billing_period_id', $period->id)->whereNull('ended_at')->pluck('customer_id');
            $candidates = Customer::whereIn('id', $this->assignments->candidateCustomerIds($period)->diff($listed))
                ->orderBy('name')->get(['id', 'name', 'customer_code', 'village']);
        }

        $active = $rows->filter(fn ($r) => $r['a']->isActive());

        return view('collection.assignments.index', [
            'period' => $period,
            'periods' => $this->periodOptions(),
            'rows' => $rows,
            'filters' => $filters,
            'collectors' => $this->assignments->activeCollectors(),
            'villages' => $this->assignments->villages(),
            'candidates' => $candidates,
            'summary' => [
                'customers' => $active->count(),
                'unassigned' => $active->filter(fn ($r) => $r['a']->collector_user_id === null)->count(),
                'paid' => $active->where('state', 'paid')->count(),
                'outstanding_customers' => $active->where('state', '!=', 'paid')->count(),
                'responsibility' => $active->sum('responsibility'),
                'outstanding' => $active->sum('outstanding'),
                'collected' => $rows->sum('collected'),
            ],
        ]);
    }

    public function show(CollectionAssignment $assignment): View
    {
        $assignment->load(['billings' => fn ($q) => $q->withSum('payments', 'amount'), 'receipts.collector:id,name', 'receipts.reviewer:id,name',
            'visits.collector:id,name', 'customer', 'collector:id,name', 'assigner:id,name', 'period', 'team:id,name']);

        return view('collection.assignments.show', [
            'assignment' => $assignment,
            'stats' => $this->performance->assignmentStats($assignment),
            'history' => CollectionAssignment::with('collector:id,name', 'assigner:id,name')
                ->where('billing_period_id', $assignment->billing_period_id)->where('customer_id', $assignment->customer_id)
                ->orderBy('assigned_at')->get(),
            'collectors' => $this->assignments->activeCollectors(),
            'pic' => $this->assignments->activePic($assignment->village_key),
        ]);
    }

    public function generate(Request $request, BillingPeriod $billingPeriod): RedirectResponse
    {
        $result = $this->assignments->generate($billingPeriod, $request->user());

        return redirect()->route('collection.assignments.index', ['periode' => $billingPeriod->id])
            ->with('success', "Daftar penagihan {$billingPeriod->code}: {$result['created']} pelanggan ditambahkan"
                .($result['unassigned'] ? ", {$result['unassigned']} belum punya petugas" : '').'.');
    }

    public function assign(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'billing_period_id' => ['required', 'integer', Rule::exists('billing_periods', 'id')->whereNull('deleted_at')],
            'customer_ids' => ['required', 'array', 'min:1', 'max:500'],
            'customer_ids.*' => ['integer', 'distinct', 'exists:customers,id'],
            'collector_user_id' => ['required', 'integer', 'exists:users,id'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], ['customer_ids.required' => 'Pilih minimal satu pelanggan.', 'collector_user_id.required' => 'Pilih petugas kolektif.']);

        // Memindahkan pelanggan yang sudah punya petugas lain butuh izin "pindahkan".
        $movesOthers = CollectionAssignment::active()->where('billing_period_id', $data['billing_period_id'])
            ->whereIn('customer_id', $data['customer_ids'])->whereNotNull('collector_user_id')
            ->where('collector_user_id', '!=', $data['collector_user_id'])->exists();
        abort_if($movesOthers && ! $request->user()->can('collection.reassign'), 403, 'Anda tidak memiliki izin memindahkan pelanggan antarpetugas.');
        abort_if(! $movesOthers && ! $request->user()->can('collection.assign'), 403, 'Anda tidak memiliki izin menugaskan pelanggan.');

        try {
            $result = $this->assignments->assign(BillingPeriod::findOrFail($data['billing_period_id']), $data['customer_ids'], $data['collector_user_id'], $data['notes'] ?? null, $request->user());
        } catch (DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', $result['assigned'].' pelanggan ditugaskan.'
            .($result['skipped'] ? ' Dilewati: '.implode('; ', array_slice($result['skipped'], 0, 5)) : ''));
    }

    public function move(Request $request, CollectionAssignment $assignment): RedirectResponse
    {
        $data = $request->validate([
            'collector_user_id' => ['required', 'integer', 'exists:users,id'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $new = $this->assignments->move($assignment, $data['collector_user_id'], $data['notes'] ?? null, $request->user());
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('collection.assignments.show', $new)->with('success', 'Pelanggan dipindahkan ke '.$new->collector?->name.'.');
    }

    public function exclude(Request $request, CollectionAssignment $assignment): RedirectResponse
    {
        $data = $request->validate(['notes' => ['required', 'string', 'max:500']], ['notes.required' => 'Alasan wajib diisi.']);

        try {
            $this->assignments->exclude($assignment, $data['notes'], $request->user());
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('collection.assignments.index', ['periode' => $assignment->billing_period_id])->with('success', 'Pelanggan dikeluarkan dari daftar penagihan.');
    }
}
