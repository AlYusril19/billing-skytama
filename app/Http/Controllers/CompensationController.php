<?php

namespace App\Http\Controllers;

use App\Models\BillingPeriod;
use App\Models\CustomerCompensation;
use App\Models\CustomerService;
use App\Services\Compensation\CompensationService;
use DomainException;
use Illuminate\Http\Request;

/**
 * Kompensasi pelanggan (web).
 */
class CompensationController extends Controller
{
    public function __construct(
        private CompensationService $compensations,
    ) {}

    public function index(Request $request)
    {
        $filters = $request->validate(CompensationService::filterRules());

        return view('compensations.index', [
            'compensations' => $this->compensations->filter($filters),
            'summary' => $this->compensations->summary($filters),
            'periods' => BillingPeriod::query()->latest('year')->latest('month')->get(),
        ]);
    }

    public function create(Request $request)
    {
        return view('compensations.create', [
            'service' => $request->integer('customer_service_id')
                ? CustomerService::with(['customer', 'package'])->find($request->integer('customer_service_id'))
                : null,
            'services' => CustomerService::query()
                ->with('customer')
                ->whereHas('customer')
                ->whereIn('status', [CustomerService::STATUS_ACTIVE, CustomerService::STATUS_SUSPENDED])
                ->orderBy('service_number')
                ->get(),
            'periods' => BillingPeriod::query()->latest('year')->latest('month')->limit(24)->get(),
        ]);
    }

    /** Pratinjau nominal sebelum diajukan (JSON). */
    public function preview(Request $request)
    {
        $data = $request->validate(CompensationService::rules());

        return response()->json([
            'data' => $this->compensations->calculate(CustomerService::findOrFail($data['customer_service_id']), $data),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(CompensationService::rules());
        $created = $this->compensations->create(CustomerService::findOrFail($data['customer_service_id']), $data, $request->user()->id);
        $total = array_sum(array_map(fn ($c) => (float) $c->amount, $created));

        return redirect()
            ->route('compensations.show', $created[0])
            ->with('success', count($created).' kompensasi diajukan (Rp '.number_format($total, 0, ',', '.').'). Menunggu persetujuan.');
    }

    public function show(CustomerCompensation $compensation)
    {
        return view('compensations.show', [
            'compensation' => $compensation->load(['customer', 'service.package', 'period', 'applications.billing', 'creator', 'approver', 'canceller']),
            'related' => $compensation->group_key
                ? CustomerCompensation::where('group_key', $compensation->group_key)->whereKeyNot($compensation->id)->get()
                : collect(),
            'effects' => $compensation->status === CustomerCompensation::STATUS_CANCELLED ? [] : $this->compensations->cancelEffects($compensation),
            'canCancelPaid' => CompensationService::canCancelPaid(request()->user()),
        ]);
    }

    public function approve(Request $request, CustomerCompensation $compensation)
    {
        try {
            $this->compensations->approve($compensation, $request->user()->id);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Kompensasi {$compensation->compensation_number} disetujui.");
    }

    public function cancel(Request $request, CustomerCompensation $compensation)
    {
        $reason = $request->validate(['cancel_reason' => ['required', 'string', 'max:1000']])['cancel_reason'];

        try {
            $this->compensations->cancel($compensation, $reason, $request->user()->id);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Kompensasi {$compensation->compensation_number} dibatalkan. Tagihan yang dipotongnya sudah dihitung ulang.");
    }
}
