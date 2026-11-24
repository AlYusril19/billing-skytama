<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Billing (tagihan per layanan per periode).
 * Nominal dikirim sebagai string desimal; is_overdue & days_past_due
 * dihitung dari aturan tunggal di model Billing.
 */
class BillingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $money = fn (float $value) => number_format($value, 2, '.', '');

        return [
            'id' => $this->id,
            'invoice_number' => $this->invoice_number,

            'billing_period' => $this->whenLoaded('billingPeriod', fn () => [
                'id' => $this->billingPeriod->id,
                'code' => $this->billingPeriod->code,
                'month' => $this->billingPeriod->month,
                'year' => $this->billingPeriod->year,
            ]),

            'customer' => $this->whenLoaded('customer', fn () => $this->customer ? [
                'id' => $this->customer->id,
                'customer_code' => $this->customer->customer_code,
                'name' => $this->customer->name,
                'phone' => $this->customer->phone,
                'is_archived' => $this->customer->trashed(),
            ] : null),

            'customer_service_id' => $this->customer_service_id,

            // Snapshot saat billing dibuat.
            'customer_name' => $this->customer_name,
            'service_number' => $this->service_number,
            'package_name' => $this->package_name,

            'monthly_price' => $this->monthly_price,
            'installation_fee' => $this->installation_fee,
            'discount' => $this->discount,
            'tax' => $this->tax,
            'total_amount' => $this->total_amount,
            'paid_amount' => $money($this->paidAmount()),
            'outstanding_amount' => $money($this->outstandingAmount()),

            'due_date' => $this->due_date?->toDateString(),
            'status' => $this->status,
            'is_overdue' => $this->isOverdue(),
            'days_past_due' => $this->isOverdue() ? $this->daysPastDue() : 0,
            'paid_at' => $this->paid_at?->toIso8601String(),
            'notes' => $this->notes,

            'payments' => PaymentResource::collection($this->whenLoaded('payments')),

            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
