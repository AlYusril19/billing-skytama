<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Representasi Customer untuk API eksternal.
 *
 * NIK dan NPWP sengaja TIDAK dikirim.
 */
class CustomerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'customer_code' => $this->customer_code,

            'name' => $this->name,
            'alias' => $this->alias,
            'company' => $this->company,
            'pic' => $this->pic,

            'email' => $this->email,
            'phone' => $this->phone,

            'village' => $this->village,
            'address' => $this->address,

            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'google_maps_url' => $this->google_maps_url,

            'installation_location' => $this->installation_location,
            'installation_date' => $this->installation_date?->format('Y-m-d'),

            'status' => $this->status,
            'notes' => $this->notes,

            'is_archived' => $this->deleted_at !== null,
            'archived_at' => $this->deleted_at?->toIso8601String(),

            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),

            'services' => CustomerServiceResource::collection(
                $this->whenLoaded('services')
            ),
        ];
    }
}
