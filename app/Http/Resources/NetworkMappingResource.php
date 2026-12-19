<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Layanan + pemetaan PPPoE + status jaringan (resource: CustomerService). */
class NetworkMappingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $connection = $this->connection;

        return [
            'service_id' => $this->id,
            'service_number' => $this->service_number,
            'service_status' => $this->status,
            'customer' => $this->customer ? [
                'id' => $this->customer->id,
                'name' => $this->customer->name,
                'customer_code' => $this->customer->customer_code,
            ] : null,
            'package' => $this->package?->name,
            'mapped' => (bool) $connection?->isMapped(),
            'network_state' => $connection ? $connection->networkState() : 'unmapped',
            'router' => $connection?->router ? ['id' => $connection->router->id, 'name' => $connection->router->name] : null,
            'pppoe_username' => $connection?->isMapped() ? $connection->pppoe_username : null,
            'secret_exists' => $connection?->secret_exists,
            'secret_disabled' => $connection?->secret_disabled,
            'secret_profile' => $connection?->secret_profile,
            'original_profile' => $connection?->original_profile,
            'ppp_online' => (bool) $connection?->ppp_online,
            'ppp_address' => $connection?->ppp_address,
            'ppp_uptime' => \App\Support\RouterOsUptime::days($connection?->ppp_uptime),
            'online_checked_at' => $connection?->isMapped() ? $connection->router?->last_checked_at : null,
            'online_status_stale' => (bool) $connection?->onlineStatusStale(),
            'mapped_at' => $connection?->mapped_at,
            'last_synced_at' => $connection?->last_synced_at,
        ];
    }
}
