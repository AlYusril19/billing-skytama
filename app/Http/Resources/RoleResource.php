<?php

namespace App\Http\Resources;

use App\Support\Permissions;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \Spatie\Permission\Models\Role */
class RoleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'is_system' => in_array($this->name, Permissions::SYSTEM_ROLES, true),
            'editable' => $this->name !== Permissions::SUPERADMIN,
            'deletable' => ! in_array($this->name, Permissions::SYSTEM_ROLES, true),
            'permissions' => $this->name === Permissions::SUPERADMIN
                ? Permissions::all()
                : $this->whenLoaded('permissions', fn () => $this->permissions->pluck('name')->sort()->values()),
            'users_count' => $this->whenCounted('users'),
        ];
    }
}
