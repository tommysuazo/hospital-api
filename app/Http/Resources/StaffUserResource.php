<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
class StaffUserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $detail = $request->routeIs('staff.users.show', 'staff.users.edit');

        return [
            'uuid' => $this->uuid,
            'name' => trim("{$this->first_name} {$this->last_name}"),
            'email' => $this->email,
            'phone' => $this->phone,
            'isActive' => $this->is_active,
            'registeredAt' => $this->created_at?->toDateString(),
            'roles' => StaffRoleResource::collection($this->roles)->resolve($request),
            'firstName' => $this->when($detail, fn () => $this->first_name),
            'lastName' => $this->when($detail, fn () => $this->last_name),
            'gender' => $this->when($detail, fn () => $this->gender),
            'lastLoginAt' => $this->when($detail, fn () => $this->last_login_at?->toIso8601String()),
        ];
    }
}
