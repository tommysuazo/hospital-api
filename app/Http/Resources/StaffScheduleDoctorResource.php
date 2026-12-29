<?php

namespace App\Http\Resources;

use App\Models\Doctor;
use App\Models\MedicalArea;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Doctor */
class StaffScheduleDoctorResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $user = $this->user;

        return [
            'uuid' => $this->uuid,
            'name' => $user ? trim("{$user->first_name} {$user->last_name}") : '',
            'lastName' => $user?->last_name,
            'photo' => $user?->profile_photo,
            'room' => $this->consulting_room,
            'medicalAreas' => $this->whenLoaded('medicalAreas', fn () => $this->medicalAreas
                ->map(fn (MedicalArea $area) => StaffDoctorResource::area($area)['name'])->sort()->values()),
            'schedule' => $this->whenLoaded('schedules', fn () => $this->schedules->map(fn ($range) => [
                'day' => $range->day_of_week,
                'startTime' => substr($range->start_time, 0, 5),
                'endTime' => substr($range->end_time, 0, 5),
            ])->values()),
        ];
    }
}
