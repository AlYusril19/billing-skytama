<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BillingPeriodResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'month' => $this->month,
            'year' => $this->year,
            'start_date' => $this->start_date?->toDateString(),
            'end_date' => $this->end_date?->toDateString(),
            'billing_date' => $this->billing_date?->toDateString(),
            'status' => $this->status,
            'generated_at' => $this->generated_at?->toIso8601String(),
            'billings_count' => $this->whenCounted('billings'),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
