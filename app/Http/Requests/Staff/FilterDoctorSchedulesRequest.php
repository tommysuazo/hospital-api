<?php

namespace App\Http\Requests\Staff;

use Illuminate\Validation\Rule;

class FilterDoctorSchedulesRequest extends ScheduleRequest
{
    public function rules(): array
    {
        return [
            'tab' => ['nullable', Rule::in(['calendar', 'weekly', 'absences'])],
            'month' => ['nullable', 'date_format:Y-m'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'doctor' => ['nullable', 'uuid'],
            'medical_area' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', Rule::in(['scheduled', 'ongoing', 'finished'])],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', Rule::when($this->filled('date_from'), ['after_or_equal:date_from'])],
            'sort' => ['nullable', Rule::in(['doctor', 'type', 'startsOn', 'endsOn', 'time', 'status'])],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
        ];
    }
}
