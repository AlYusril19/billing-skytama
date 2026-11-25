<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\OnlinePayment */
class OnlinePaymentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'gateway' => $this->gateway,
            'merchant_order_id' => $this->merchant_order_id,
            'reference' => $this->reference,
            'amount' => (float) $this->amount,
            'status' => $this->status,
            'status_label' => $this->statusLabel(),
            'payment_code' => $this->payment_code,
            'payment_method_label' => $this->paymentCodeLabel(),
            'fee' => $this->fee !== null ? (float) $this->fee : null,
            'expires_at' => $this->expires_at?->toIso8601String(),
            'paid_at' => $this->paid_at?->toIso8601String(),
            'needs_review' => $this->needs_review,
            'review_note' => $this->review_note,
            'billing_id' => $this->billing_id,
            'invoice_number' => $this->billing?->invoice_number,
            'customer_name' => $this->billing?->customer_name,
            'payment_id' => $this->payment_id,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
