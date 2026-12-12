<?php

namespace App\Http\Requests\Staff;

use App\Services\DoctorAvailabilityService;
use Illuminate\Validation\Rule;

class SaveDoctorAbsenceRequest extends ManageDoctorAbsenceRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'doctor_uuid' => [$this->route('absence') ? 'missing' : 'required', 'uuid'],
            'type' => ['required', Rule::in(['day', 'period', 'partial'])],
            'starts_on' => ['required', 'date_format:Y-m-d', Rule::when(! $this->route('absence'), ['after_or_equal:'.DoctorAvailabilityService::now()->toDateString()])],
            'ends_on' => ['exclude_unless:type,period', 'required', 'date_format:Y-m-d', 'after:starts_on'],
            'start_time' => ['exclude_unless:type,partial', 'required', 'date_format:H:i'],
            'end_time' => ['exclude_unless:type,partial', 'required', 'date_format:H:i', 'after:start_time'],
            'reason' => ['required', 'string', 'max:1000'],
            'confirmation' => ['nullable', 'string', 'size:64'],
        ];
    }
}
