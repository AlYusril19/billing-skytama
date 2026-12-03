<?php

namespace App\Http\Resources;

use App\Models\CustomerRating;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin CustomerRating */
class CustomerRatingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $customer = $this->customer;
        $service = $this->service;

        return [
            'customer_id' => $this->customer_id,
            'score' => $this->score,
            'score_raw' => (float) $this->score_raw,
            'tier' => $this->tier,
            'tier_label' => $this->tierLabel(),
            'raffle_eligible' => $this->raffle_eligible,
            'service_status' => $this->service_status,
            'tenure_months' => $this->tenure_months,
            'overdue_count' => $this->overdue_count,
            'overdue_amount' => (float) $this->overdue_amount,
            'outstanding_amount' => (float) $this->outstanding_amount,
            'formula_version' => $this->formula_version,
            'calculated_at' => $this->calculated_at?->toIso8601String(),
            'customer' => $customer ? [
                'id' => $customer->id,
                'customer_code' => $customer->customer_code,
                'name' => $customer->name,
                'alias' => $customer->alias,
                'display_name' => $customer->displayName(),
                'phone' => $customer->phone,
                'village' => $customer->village,
                'address' => $customer->address,
                'latitude' => $customer->latitude,
                'longitude' => $customer->longitude,
                'google_maps_url' => $customer->google_maps_url,
            ] : null,
            'service' => $service ? [
                'id' => $service->id,
                'service_number' => $service->service_number,
                'package_name' => $service->package?->name,
                'monthly_price' => (float) $service->monthly_price,
            ] : null,
            'components' => $this->when($request->boolean('with_components') || $request->route('customer') !== null, $this->components),
        ];
    }
}
