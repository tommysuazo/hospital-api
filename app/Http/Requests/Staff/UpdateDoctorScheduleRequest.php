<?php

namespace App\Http\Requests\Staff;

use App\Enums\DayOfWeekEnum;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UpdateDoctorScheduleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('manageSchedule', $this->route('doctor'));
    }

    public function rules(): array
    {
        return [
            'day' => ['required', Rule::enum(DayOfWeekEnum::class)],
            'ranges' => ['present', 'array', 'list'],
            'ranges.*' => ['required', 'array:start_time,end_time'],
            'ranges.*.start_time' => ['required', 'date_format:H:i'],
            'ranges.*.end_time' => ['required', 'date_format:H:i'],
        ];
    }

    public function attributes(): array
    {
        return [
            'day' => 'día de consulta',
            'ranges.*.start_time' => 'hora de inicio',
            'ranges.*.end_time' => 'hora de fin',
        ];
    }
}
