<?php

namespace App\Http\Resources;

use App\Models\Insurance;
use Illuminate\Http\Request;

/** @mixin Insurance */
class StaffInsuranceResource extends PublicInsuranceResource
{
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'id' => $this->id,
            'sortOrder' => $this->sort_order,
            'isActive' => $this->is_active,
        ];
    }
}
