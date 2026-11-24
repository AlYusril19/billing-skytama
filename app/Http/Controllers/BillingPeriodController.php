<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreBillingPeriodRequest;
use App\Models\BillingPeriod;
use App\Services\Billing\BillingService;
use App\Services\BillingPeriod\BillingPeriodService;

class BillingPeriodController extends Controller
{
    public function __construct(
        private BillingPeriodService $service,
        private BillingService $billingService
    ) {}

    public function index()
    {
        return view('billing-periods.index', [
            'periods' => $this->service->paginate(),
            'billingMode' => $this->billingService->billingMode(),
        ]);
    }

    public function create()
    {
        return view('billing-periods.create', [
            'defaults' => $this->service->defaultsFor(now()),
        ]);
    }

    public function store(StoreBillingPeriodRequest $request)
    {
        $this->service->create($request->validated());

        return redirect()
            ->route('billing-periods.index')
            ->with('success', 'Periode billing berhasil ditambahkan.');
    }

    public function generate(BillingPeriod $billingPeriod)
    {
        try {
            $count = $this->billingService->generate($billingPeriod);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('billing-periods.index')
            ->with(
                $count > 0 ? 'success' : 'info',
                $count > 0
                    ? "Billing berhasil digenerate untuk {$count} layanan."
                    : 'Tidak ada layanan baru yang perlu ditagih pada periode ini.'
            );
    }
}
