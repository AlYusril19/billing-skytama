<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PaymentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'billing_id' => $this->billing_id,
            'amount' => $this->amount,
            'payment_date' => $this->payment_date?->toDateString(),
            'payment_method' => $this->payment_method,
            // true = dibayar dari saldo deposit (bukan uang masuk baru; tidak dihitung target penagihan).
            'is_from_deposit' => $this->isFromDeposit(),
            'reference_number' => $this->reference_number,
            // Info transfer bank (null untuk tunai/QRIS/data lama).
            'bank' => $this->sender_bank ? [
                'code' => $this->sender_bank,
                'name' => $this->bankLabel(),
                'account_number' => $this->sender_account_number,
                'account_name' => $this->sender_account_name,
                'transfer_date' => $this->transfer_date?->toDateString(),
            ] : null,
            // Rekening perusahaan penerima transfer (null untuk non-transfer / data lama).
            'destination_account' => $this->destination_account_id ? $this->destinationAccount?->toApiArray() : null,
            'verification' => [
                'verified' => $this->verified_at !== null,
                'verified_at' => $this->verified_at?->toIso8601String(),
                'verified_by' => $this->whenLoaded('verifier', fn () => $this->verifier ? ['id' => $this->verifier->id, 'name' => $this->verifier->name] : null),
                'note' => $this->verification_note,
            ],
            'invoice_number' => $this->whenLoaded('billing', fn () => $this->billing?->invoice_number),
            'customer_name' => $this->whenLoaded('billing', fn () => $this->billing?->customer_name),
            'service_number' => $this->whenLoaded('billing', fn () => $this->billing?->service_number),
            'notes' => $this->notes,
            'created_by' => $this->whenLoaded('creator', fn () => $this->creator ? [
                'id' => $this->creator->id,
                'name' => $this->creator->name,
            ] : null),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
