<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class NotificationLogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'channel' => $this->channel,
            'type' => $this->type,
            'type_label' => $this->typeLabel(),
            'recipient' => $this->recipient,
            'recipient_name' => $this->recipient_name,
            'message' => $this->message,
            'status' => $this->status,
            'status_label' => $this->statusLabel(),
            'attempts' => $this->attempts,
            'last_error' => $this->last_error,
            'driver' => $this->driver,
            'sent_at' => $this->sent_at?->toIso8601String(),
            'customer_id' => $this->customer_id,
            'billing_id' => $this->billing_id,
            'payment_id' => $this->payment_id,
            'invoice_number' => $this->whenLoaded('billing', fn () => $this->billing?->invoice_number),
            'created_by' => $this->whenLoaded('creator', fn () => $this->creator ? [
                'id' => $this->creator->id,
                'name' => $this->creator->name,
            ] : null),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
