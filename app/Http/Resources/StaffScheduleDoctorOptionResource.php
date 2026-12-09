<?php

namespace App\Http\Resources;

use App\Models\Doctor;
use Illuminate\Http\Request;

/** @mixin Doctor */
class StaffScheduleDoctorOptionResource extends StaffScheduleDoctorResource
{
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'email' => $this->user?->email,
        ];
    }
}
