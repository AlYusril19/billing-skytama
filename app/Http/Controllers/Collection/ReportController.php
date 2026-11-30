<?php

namespace App\Http\Controllers\Collection;

use App\Http\Controllers\Controller;
use App\Models\BillingPeriod;
use App\Models\CollectionTeam;
use App\Models\CollectorTarget;
use App\Services\Billing\CollectionTargetService;
use App\Services\Collection\AssignmentService;
use App\Services\Collection\CollectionPerformanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Laporan pencapaian & target kolektif (per tim, petugas, desa, periode). */
class ReportController extends Controller
{
    use ResolvesPeriod;

    public function __construct(private CollectionPerformanceService $performance) {}

    public function index(Request $request, AssignmentService $assignments, CollectionTargetService $company): View
    {
        $period = $this->resolvePeriod($request);
        $historyUser = $request->integer('petugas') ?: null;

        return view('collection.reports.index', [
            'period' => $period,
            'periods' => $this->periodOptions(),
            'report' => $period ? $this->performance->report($period) : null,
            'companyTarget' => $period ? $company->targetsFor($period) : null,
            'customTargets' => $period ? CollectorTarget::with('user:id,name', 'team:id,name')->where('billing_period_id', $period->id)->where('is_custom', true)->get() : collect(),
            'collectors' => $assignments->activeCollectors(),
            'teams' => CollectionTeam::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'historyUser' => $historyUser,
            'history' => $historyUser ? $this->performance->history($historyUser) : collect(),
        ]);
    }

    public function updateTarget(Request $request, BillingPeriod $billingPeriod): RedirectResponse
    {
        $data = $request->validate([
            'scope' => ['required', 'in:collector,team'],
            'user_id' => ['required_if:scope,collector', 'nullable', 'integer', 'exists:collection_collectors,user_id'],
            'team_id' => ['required_if:scope,team', 'nullable', 'integer', 'exists:collection_teams,id'],
        ] + CollectionTargetService::rules(), [
            'target_2.gte' => 'Target 2 tidak boleh lebih kecil dari Target 1.',
        ]);

        $this->performance->setTarget($billingPeriod, $data['scope'] === 'collector' ? (int) $data['user_id'] : null,
            $data['scope'] === 'team' ? (int) $data['team_id'] : null, (float) $data['target_1'], (float) $data['target_2'], $request->user());

        return back()->with('success', 'Target khusus disimpan untuk periode '.$billingPeriod->code.'. Target perusahaan tidak berubah.');
    }

    public function resetTarget(Request $request, CollectorTarget $target): RedirectResponse
    {
        $this->performance->resetTarget($target, $request->user());

        return back()->with('success', 'Target khusus dihapus; kembali memakai target tim / umum.');
    }
}
