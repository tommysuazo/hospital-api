<?php

namespace App\Http\Resources;

use App\Support\StaffAccess;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Spatie\Permission\Models\Role;

/** @mixin Role */
class StaffRoleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'label' => StaffAccess::roleLabel($this->resource),
            'key' => $this->name,
            'isSystem' => isset(StaffAccess::ROLES[$this->name]),
            'permissionCount' => $this->whenCounted('permissions'),
            'userCount' => $this->whenCounted('users'),
            'isDoctor' => $this->name === 'doctor',
        ];
    }
}
