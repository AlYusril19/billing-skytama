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

            'status' => $this->status,
        ];
    }
}
