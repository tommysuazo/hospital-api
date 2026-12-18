<?php

namespace App\Http\Requests\Staff;

use Illuminate\Validation\Rule;

class FilterDoctorAbsencesRequest extends ScheduleRequest
{
    public function rules(): array
    {
        return [
            'doctor' => ['nullable', 'uuid'],
            'type' => ['nullable', Rule::in(['day', 'period', 'partial'])],
            'status' => ['nullable', Rule::in(['scheduled', 'ongoing', 'finished'])],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', Rule::when($this->filled('date_from'), ['after_or_equal:date_from'])],
            'sort' => ['nullable', Rule::in(['doctor', 'type', 'startsOn', 'endsOn', 'time', 'status'])],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
        ];
    }
}
