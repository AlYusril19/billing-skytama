<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Deposit / saldo pelanggan beserta alokasi & refund (bila dimuat). */
class CustomerDepositResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $money = fn (float $value) => number_format($value, 2, '.', '');

        return [
            'id' => $this->id,
            'deposit_number' => $this->deposit_number,
            'customer' => $this->whenLoaded('customer', fn () => $this->customer ? [
                'id' => $this->customer->id,
                'customer_code' => $this->customer->customer_code,
                'name' => $this->customer->name,
            ] : null),
            'customer_service_id' => $this->customer_service_id,
            'service_number' => $this->whenLoaded('service', fn () => $this->service?->service_number),
            'amount' => $this->amount,
            'allocated_amount' => $this->allocated_amount,
            'refunded_amount' => $this->refunded_amount,
            'remaining_amount' => $money($this->remainingAmount()),
            'source' => $this->source,
            'source_label' => $this->sourceLabel(),
            // false = bukan uang masuk baru (kelebihan bayar dari penyesuaian tagihan).
            'is_cash' => $this->is_cash,
            'payment_method' => $this->payment_method,
            'reference_number' => $this->reference_number,
            // Rekening perusahaan penerima (transfer); null bila bukan transfer / data lama.
            'destination_account' => $this->destination_account_id ? $this->destinationAccount?->toApiArray() : null,
            'received_date' => $this->received_date?->toDateString(),
            'notes' => $this->notes,
            'billing_id' => $this->billing_id,
            'online_payment_id' => $this->online_payment_id,
            'allocations' => $this->whenLoaded('allocations', fn () => $this->allocations->map(fn ($a) => [
                'id' => $a->id,
                'billing_id' => $a->billing_id,
                'invoice_number' => $a->billing?->invoice_number,
                'payment_id' => $a->payment_id,
                'amount' => $a->amount,
                'automatic' => $a->automatic,
                'created_at' => $a->created_at?->toIso8601String(),
            ])->values()),
            'refunds' => $this->whenLoaded('refunds', fn () => $this->refunds->map(fn ($r) => [
                'id' => $r->id,
                'amount' => $r->amount,
                'refund_date' => $r->refund_date?->toDateString(),
                'payment_method' => $r->payment_method,
                'reference_number' => $r->reference_number,
                'reason' => $r->reason,
                'created_at' => $r->created_at?->toIso8601String(),
            ])->values()),
            'created_by' => $this->whenLoaded('creator', fn () => $this->creator ? ['id' => $this->creator->id, 'name' => $this->creator->name] : null),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
