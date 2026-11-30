<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Router MikroTik. Password tidak pernah dikirim. */
class NetworkRouterResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'host' => $this->host,
            'port' => $this->port,
            'use_ssl' => $this->use_ssl,
            'username' => $this->username,
            'timeout' => $this->timeout,
            'isolation_profile' => $this->isolation_profile,
            'suspend_method' => $this->resource->suspendMethod(),
            'location' => $this->location,
            'notes' => $this->notes,
            'is_active' => $this->is_active,
            'identity' => $this->identity,
            'routeros_version' => $this->routeros_version,
            'last_status' => $this->last_status,
            'last_seen_at' => $this->last_seen_at,
            'last_checked_at' => $this->last_checked_at,
            'last_synced_at' => $this->last_synced_at,
            'last_error' => $this->last_error,
            'health' => $this->health,
            'active_sessions' => $this->active_sessions,
            'connections_count' => $this->whenCounted('connections'),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
