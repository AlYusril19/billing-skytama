<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class NetworkActionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'type' => $this->type,
            'type_label' => $this->resource->typeLabel(),
            'method' => $this->method,
            'status' => $this->status,
            'status_label' => $this->resource->statusLabel(),
            'source' => $this->source,
            'reason' => $this->reason,
            'service' => $this->whenLoaded('service', fn () => [
                'id' => $this->service?->id,
                'service_number' => $this->service?->service_number,
                'status' => $this->service?->status,
                'customer' => $this->service?->relationLoaded('customer') && $this->service->customer ? [
                    'id' => $this->service->customer->id,
                    'name' => $this->service->customer->name,
                    'customer_code' => $this->service->customer->customer_code,
                ] : null,
            ]),
            'router' => $this->whenLoaded('router', fn () => $this->router ? ['id' => $this->router->id, 'name' => $this->router->name] : null),
            'pppoe_username' => $this->pppoe_username,
            'billing_snapshot' => $this->billing_snapshot,
            'requested_by' => $this->whenLoaded('requester', fn () => $this->requester?->only(['id', 'name'])),
            'approved_by' => $this->whenLoaded('approver', fn () => $this->approver?->only(['id', 'name'])),
            'approved_at' => $this->approved_at,
            'attempts' => $this->attempts,
            'next_attempt_at' => $this->next_attempt_at,
            'started_at' => $this->started_at,
            'finished_at' => $this->finished_at,
            'verified_at' => $this->verified_at,
            'before_state' => $this->before_state,
            'after_state' => $this->after_state,
            'error' => $this->error,
            'logs' => $this->whenLoaded('logs', fn () => $this->logs->map(fn ($log) => [
                'step' => $log->step,
                'level' => $log->level,
                'message' => $log->message,
                'context' => $log->context,
                'created_at' => $log->created_at,
            ])),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
