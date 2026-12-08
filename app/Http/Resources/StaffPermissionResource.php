<?php

namespace App\Http\Resources;

use App\Support\StaffAccess;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Spatie\Permission\Models\Permission;

/** @mixin Permission */
class StaffPermissionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        [$module, $action] = array_pad(explode('.', $this->name, 2), 2, '');

        return [
            'id' => $this->id,
            'key' => $this->name,
            'label' => $this->label ?? StaffAccess::ACTIONS[$action] ?? $this->name,
            'module' => $this->module ?? StaffAccess::MODULES[$module] ?? $module,
            'description' => $this->description,
        ];
    }
}
