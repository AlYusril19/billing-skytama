<?php

namespace App\Http\Controllers;

use App\Models\BillingPeriod;
use App\Services\Billing\CollectionTargetService;
use Illuminate\Http\Request;

/**
 * Target penagihan (laporan & acuan bonus staf administrasi).
 */
class CollectionTargetController extends Controller
{
    public function __construct(
        private CollectionTargetService $targets,
    ) {}

    public function index(Request $request)
    {
        $request->validate(['billing_period_id' => ['nullable', 'integer', 'exists:billing_periods,id']]);

        $periods = BillingPeriod::query()->latest('year')->latest('month')->get();
        $period = $request->integer('billing_period_id')
            ? $periods->firstWhere('id', $request->integer('billing_period_id'))
            : $periods->first(fn (BillingPeriod $p) => $p->status !== 'draft') ?? $periods->first();

        return view('collection-targets.index', [
            'periods' => $periods,
            'period' => $period,
            'report' => $period ? $this->targets->report($period) : null,
            'defaults' => $this->targets->defaults(),
        ]);
    }

    public function updateDefaults(Request $request)
    {
        $data = $request->validate(CollectionTargetService::rules());
        $this->targets->updateDefaults((float) $data['target_1'], (float) $data['target_2']);

        return back()->with('success', 'Target global disimpan. Berlaku untuk periode yang belum digenerate.');
    }

    public function updatePeriod(Request $request, BillingPeriod $billingPeriod)
    {
        $data = $request->validate(CollectionTargetService::rules());
        $this->targets->updateForPeriod($billingPeriod, (float) $data['target_1'], (float) $data['target_2']);

        return back()->with('success', "Target periode {$billingPeriod->code} disimpan.");
    }
}
