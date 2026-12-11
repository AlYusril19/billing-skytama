<?php

namespace App\Http\Resources;

use App\Models\OnlinePayment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin OnlinePayment */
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
            // Uang bersih diterima perusahaan (null selama biaya admin belum diketahui).
            'net_amount' => $this->fee !== null && $this->net_amount !== null ? (float) $this->net_amount : null,
            'fee_source' => $this->fee_source,
            'settlement_date' => $this->settlement_date?->toDateString(),
            'expires_at' => $this->expires_at?->toIso8601String(),
            'paid_at' => $this->paid_at?->toIso8601String(),
            'needs_review' => $this->needs_review,
            'review_note' => $this->review_note,
            // billing = bayar tagihan; deposit = isi saldo (billing_id null).
            'purpose' => $this->purpose,
            'billing_id' => $this->billing_id,
            'invoice_number' => $this->billing?->invoice_number,
            'customer_id' => $this->customer_id,
            'customer_service_id' => $this->customer_service_id,
            'customer_name' => $this->billing?->customer_name ?? $this->customer?->name,
            'deposit_number' => $this->whenLoaded('deposit', fn () => $this->deposit?->deposit_number),
            'payment_id' => $this->payment_id,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
