<?php

namespace App\Http\Resources;

use App\Models\Doctor;
use App\Models\DoctorSchedule;
use App\Models\DoctorUnavailability;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Doctor */
class StaffDoctorScheduleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'ranges' => $this->schedules->map(fn (DoctorSchedule $schedule) => [
                'day' => $schedule->day_of_week,
                'startTime' => substr($schedule->start_time, 0, 5),
                'endTime' => substr($schedule->end_time, 0, 5),
            ])->all(),
            'unavailabilities' => $this->unavailabilities->map(fn (DoctorUnavailability $period) => [
                'startsOn' => $period->starts_on->toDateString(),
                'endsOn' => $period->ends_on->toDateString(),
            ])->all(),
        ];
    }
}
