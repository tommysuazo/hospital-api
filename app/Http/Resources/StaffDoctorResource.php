<?php

namespace App\Http\Resources;

use App\Models\Doctor;
use App\Models\MedicalArea;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Doctor */
class StaffDoctorResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $user = $this->user;
        $detail = $request->routeIs('staff.doctors.show', 'staff.doctors.edit', 'staff.users.edit');

        return [
            'uuid' => $this->uuid,
            'name' => $user ? trim("{$user->first_name} {$user->last_name}") : null,
            'email' => $user?->email,
            'hasActiveAccount' => $user?->is_active ?? false,
            'isActive' => $this->is_active,
            'photo' => $user?->profile_photo,
            'room' => $this->consulting_room,
            'extension' => $this->phone_extension,
            'medicalAreas' => $this->medicalAreas->map(fn (MedicalArea $area) => self::area($area))->values(),
            'titles' => $this->translations->pluck('title', 'locale')->all(),
            'firstName' => $this->when($detail, $user?->first_name),
            'lastName' => $this->when($detail, $user?->last_name),
            'gender' => $this->when($detail, $user?->gender),
            'phone' => $this->when($detail, $user?->phone),
            'summaries' => $this->when($detail, fn () => $this->translations->pluck('professional_summary', 'locale')->all()),
            'activeSchedulesCount' => $this->when($detail, fn () => $this->active_schedules_count),
        ];
    }

    public static function area(MedicalArea $area): array
    {
        return [
            'id' => $area->id,
            'slug' => $area->slug,
            'name' => $area->translations->firstWhere('locale', 'es')?->name
                ?? $area->translations->first()?->name
                ?? $area->slug,
            'isActive' => $area->is_active,
        ];
    }
}
