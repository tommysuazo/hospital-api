<?php

namespace App\Http\Requests\Staff;

use App\Models\Doctor;
use Illuminate\Support\Facades\Gate;

class ManageDoctorAbsenceRequest extends ScheduleRequest
{
    public function authorize(): bool
    {
        return Gate::allows('manageAbsences', Doctor::class);
    }

    public function rules(): array
    {
        return [
            'calendar' => ['sometimes', 'array:month,date,doctor,medical_area'],
            'calendar.month' => ['required_with:calendar', 'date_format:Y-m'],
            'calendar.date' => ['required_with:calendar', 'date_format:Y-m-d'],
            'calendar.doctor' => ['nullable', 'uuid'],
            'calendar.medical_area' => ['nullable', 'string', 'max:255'],
        ];
    }
}
