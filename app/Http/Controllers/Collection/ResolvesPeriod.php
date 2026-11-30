<?php

namespace App\Http\Controllers\Collection;

use App\Models\BillingPeriod;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

trait ResolvesPeriod
{
    /** Periode dari ?periode=<id>, default periode terbaru. */
    protected function resolvePeriod(Request $request): ?BillingPeriod
    {
        $id = $request->integer('periode') ?: $request->integer('billing_period_id');

        return ($id ? BillingPeriod::find($id) : null)
            ?? BillingPeriod::orderByDesc('start_date')->first();
    }

    /** @return Collection<int, BillingPeriod> */
    protected function periodOptions(): Collection
    {
        return BillingPeriod::orderByDesc('start_date')->get(['id', 'code', 'month', 'year', 'start_date', 'end_date']);
    }
}
