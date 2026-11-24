<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreBillingPeriodRequest;
use App\Services\BillingPeriod\BillingPeriodService;
use App\Services\Billing\BillingService;

class BillingPeriodController extends Controller
{
    public function __construct(
        private BillingPeriodService $service,
        private BillingService $billingService
    ) {
    }

    public function index()
    {
        return view('billing-periods.index', [
            'periods' => $this->service->paginate(),
        ]);
    }

    public function create()
    {
        return view('billing-periods.create');
    }

    public function store(StoreBillingPeriodRequest $request)
    {
        $this->service->create(
            $request->validated()
        );

        return redirect()
            ->route('billing-periods.index')
            ->with(
                'success',
                'Periode billing berhasil ditambahkan.'
            );
    }
    
    public function generate($id)
    {
        $period = \App\Models\BillingPeriod::findOrFail($id);

        $count = $this->billingService->generate($period);

        return redirect()
            ->route('billing-periods.index')
            ->with(
                'success',
                "Billing berhasil digenerate untuk {$count} layanan."
            );
    }
}