<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'master_user_id' => $this->master_user_id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role,
            'status' => $this->status,
            'photo' => $this->photo,
            'photo_url' => $this->resource->photoUrl(),
            'initials' => $this->resource->initials(),
            'nohp' => $this->nohp,
            // Phase 10: role Billing & permission efektif (untuk menu frontend).
            'is_superadmin' => $this->resource->isSuperAdmin(),
            'billing_roles' => $this->resource->getRoleNames()->values(),
            'permissions' => $this->resource->isSuperAdmin()
                ? \App\Support\Permissions::all()
                : $this->resource->getAllPermissions()->pluck('name')->sort()->values(),
            'last_sync_at' => $this->last_sync_at,
        ];
    }
}
