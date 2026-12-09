<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'access_scope' => $this->access_scope,
            'is_active' => $this->is_active,
            'must_change_password' => $this->must_change_password,
            'last_login_at' => $this->last_login_at,
            'roles' => $this->roles->map(fn ($role) => [
                'id' => $role->id,
                'name' => $role->name,
                'slug' => $role->slug,
            ])->values(),
            'permissions' => $this->permissionNames(),
            'is_super_admin' => $this->isSuperAdmin(),
            'location_ids' => $this->whenLoaded('locations', fn () => $this->locations->pluck('id')->values()),
            'project_ids' => $this->whenLoaded('projects', fn () => $this->projects->pluck('id')->values()),
        ];
    }
}
