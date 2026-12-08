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
                'alias' => $this->customer->alias,
                'phone' => $this->customer->phone,
                'is_archived' => $this->customer->trashed(),
            ] : null),

            'customer_service_id' => $this->customer_service_id,

            // Snapshot saat billing dibuat.
            'customer_name' => $this->customer_name,
            'service_number' => $this->service_number,
            'package_name' => $this->package_name,

            'billing_type' => $this->billing_type,
            'billing_term' => $this->billing_term ?: 'prepaid',
            // Siklus layanan & prorata (null pada tagihan lama sebelum fitur prorata).
            'period_start' => $this->period_start?->toDateString(),
            'period_end' => $this->period_end?->toDateString(),
            'period_days' => $this->period_days,
            'billed_days' => $this->billed_days,
            'is_prorated' => $this->isProrated(),
            // Saldo awal migrasi (billing_type = opening): nominal asli & dibayar sebelum cut-over; null untuk tagihan lain.
            'opening' => $this->openingInfo(),
            'prorate' => $this->prorate_snapshot,

            'monthly_price' => $this->monthly_price,
            // Dedicated / mitra: rincian harga bulanan (pokok + komponen), null untuk layanan biasa.
            'price_breakdown' => $this->price_breakdown,
            'subscription_amount' => $money($this->subscriptionAmount()),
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

            // Potongan kompensasi yang membentuk "discount".
            'compensations' => $this->whenLoaded('compensationApplications', fn () => $this->compensationApplications->map(fn ($a) => [
                'compensation_id' => $a->customer_compensation_id,
                'compensation_number' => $a->compensation?->compensation_number,
                'method' => $a->compensation?->method,
                'amount' => $a->amount,
            ])->values()),

            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
