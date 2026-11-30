<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Kompensasi pelanggan beserta dasar perhitungannya. */
class CustomerCompensationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $money = fn (float $value) => number_format($value, 2, '.', '');

        return [
            'id' => $this->id,
            'compensation_number' => $this->compensation_number,
            'customer' => $this->whenLoaded('customer', fn () => $this->customer ? [
                'id' => $this->customer->id,
                'name' => $this->customer->name,
            ] : null),
            'customer_service_id' => $this->customer_service_id,
            'service_number' => $this->whenLoaded('service', fn () => $this->service?->service_number),
            'billing_period' => $this->whenLoaded('period', fn () => $this->period ? [
                'id' => $this->period->id,
                'code' => $this->period->code,
            ] : null),
            'method' => $this->method,
            'downtime_start' => $this->downtime_start?->toIso8601String(),
            'downtime_end' => $this->downtime_end?->toIso8601String(),
            'downtime_minutes' => $this->downtime_minutes,
            'downtime_label' => $this->downtimeLabel(),
            'cycle_start' => $this->cycle_start?->toDateString(),
            'cycle_end' => $this->cycle_end?->toDateString(),
            'cycle_minutes' => $this->cycle_minutes,
            'percentage' => $this->percentage,
            'base_price' => $this->base_price,
            'amount' => $this->amount,
            'applied_amount' => $this->applied_amount,
            'remaining_amount' => $money($this->remainingAmount()),
            'status' => $this->status,
            'status_label' => $this->statusLabel(),
            'reason' => $this->reason,
            'calculation' => $this->calculation,
            'group_key' => $this->group_key,
            'applications' => $this->whenLoaded('applications', fn () => $this->applications->map(fn ($a) => [
                'billing_id' => $a->billing_id,
                'invoice_number' => $a->billing?->invoice_number,
                'amount' => $a->amount,
            ])->values()),
            'created_by' => $this->whenLoaded('creator', fn () => $this->creator ? ['id' => $this->creator->id, 'name' => $this->creator->name] : null),
            'approved_by' => $this->whenLoaded('approver', fn () => $this->approver ? ['id' => $this->approver->id, 'name' => $this->approver->name] : null),
            'approved_at' => $this->approved_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'cancel_reason' => $this->cancel_reason,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
