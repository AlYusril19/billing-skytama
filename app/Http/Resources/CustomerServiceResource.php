<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CustomerServiceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'service_number' => $this->service_number,

            'package' => $this->whenLoaded('package', fn () => [
                'id' => $this->package?->id,
                'package_code' => $this->package?->package_code,
                'name' => $this->package?->name,
                'download_speed' => $this->package?->download_speed,
                'upload_speed' => $this->package?->upload_speed,
            ]),

            'activation_date' => $this->activation_date?->toDateString(),
            'billing_start_date' => $this->billing_start_date?->toDateString(),
            'billing_day' => $this->billing_day,
            'monthly_price' => $this->monthly_price,

            // broadband | dedicated | mitra (dari katalog paket).
            'service_type' => $this->whenLoaded('package', fn () => $this->package?->catalog?->service_type ?? 'broadband'),
            'price_breakdown' => $this->when($this->base_price !== null, fn () => $this->priceBreakdown()),
            'bandwidth' => $this->when($this->bandwidth_down !== null || $this->bandwidth_up !== null, fn () => [
                'download_mbps' => $this->bandwidth_down,
                'upload_mbps' => $this->bandwidth_up ?? $this->bandwidth_down,
            ]),
            'cashback' => $this->when($this->cashback_amount !== null, fn () => [
                'amount' => (float) $this->cashback_amount,
                'payout_day' => $this->cashback_payout_day,
            ]),

            'status' => $this->status,
        ];
    }
}
