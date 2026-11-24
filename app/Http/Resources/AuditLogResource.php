<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\AuditLog */
class AuditLogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'created_at' => $this->created_at?->toIso8601String(),
            'actor' => [
                'type' => $this->actor_type,
                'user_id' => $this->user_id,
                'name' => $this->actorLabel(),
            ],
            'event' => $this->event,
            'event_label' => $this->eventLabel(),
            'module' => $this->module,
            'module_label' => $this->moduleLabel(),
            'description' => $this->description,
            'subject' => $this->auditable_type ? [
                'type' => class_basename($this->auditable_type),
                'id' => $this->auditable_id,
            ] : null,
            'old_values' => $this->old_values,
            'new_values' => $this->new_values,
            'meta' => $this->meta,
            'ip_address' => $this->ip_address,
            'user_agent' => $this->user_agent,
            'method' => $this->method,
            'url' => $this->url,
        ];
    }
}
