<?php

namespace App\Services\BillingPeriod;

use App\Models\BillingPeriod;

class BillingPeriodService
{
    public function paginate(int $perPage = 10)
    {
        return BillingPeriod::query()
            ->latest('year')
            ->latest('month')
            ->paginate($perPage);
    }

    public function create(array $data): BillingPeriod
    {
        $month = (int) $data['month'];
        $year = (int) $data['year'];

        $startDate = now()
            ->setYear($year)
            ->setMonth($month)
            ->startOfMonth();

        $endDate = $startDate->copy()
            ->endOfMonth();

        $data['code'] = sprintf(
            'BP%04d%02d',
            $year,
            $month
        );

        $data['start_date'] = $startDate->toDateString();

        $data['end_date'] = $endDate->toDateString();

        $data['status'] = 'draft';

        return BillingPeriod::create($data);
    }

    public function update(
        BillingPeriod $billingPeriod,
        array $data
    ): BillingPeriod {

        $billingPeriod->update($data);

        return $billingPeriod;
    }

    public function delete(
        BillingPeriod $billingPeriod
    ): void {

        $billingPeriod->delete();
    }
}