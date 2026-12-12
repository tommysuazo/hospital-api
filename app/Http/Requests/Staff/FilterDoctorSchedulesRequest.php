<?php

namespace App\Http\Requests\Staff;

class FilterDoctorSchedulesRequest extends ScheduleRequest
{
    public function rules(): array
    {
        return [
            'month' => ['nullable', 'date_format:Y-m'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'doctor' => ['nullable', 'uuid'],
            'medical_area' => ['nullable', 'string', 'max:255'],
        ];
    }
}
