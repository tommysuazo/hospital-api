<?php

namespace App\Http\Resources;

use App\Models\DoctorUnavailability;
use App\Services\DoctorAvailabilityService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin DoctorUnavailability */
class StaffDoctorAbsenceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $today = DoctorAvailabilityService::now()->toDateString();
        $doctor = $this->doctor;
        $user = $doctor?->user;
        $start = $this->starts_on->toDateString();
        $end = $this->ends_on->toDateString();
        $detail = $request->routeIs('staff.schedules.absences.show', 'staff.schedules.absences.edit');

        return [
            'id' => $this->id,
            'doctor' => [
                'name' => $user ? trim("{$user->first_name} {$user->last_name}") : null,
                'photo' => $user?->profile_photo,
                'email' => $user?->email,
            ],
            'room' => $this->when($detail, $doctor?->consulting_room),
            'type' => $this->start_time !== null ? 'partial' : ($start === $end ? 'day' : 'period'),
            'startsOn' => $start,
            'endsOn' => $end,
            'startTime' => $this->start_time === null ? null : substr($this->start_time, 0, 5),
            'endTime' => $this->end_time === null ? null : substr($this->end_time, 0, 5),
            'reason' => $this->when($detail, fn () => $this->reason),
            'status' => $start > $today ? 'scheduled' : ($end < $today ? 'finished' : 'ongoing'),
        ];
    }
}
