<?php

namespace App\Http\Requests\Staff;

use App\Enums\DayOfWeekEnum;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class SaveWeeklyDoctorScheduleRequest extends ScheduleRequest
{
    public function authorize(): bool
    {
        return Gate::allows('manageSchedule', $this->route('doctor'));
    }

    public function rules(): array
    {
        return [
            'days' => ['required', 'array', 'list', 'size:7'],
            'days.*' => ['required', 'array:day,enabled,ranges'],
            'days.*.day' => ['required', 'distinct', Rule::enum(DayOfWeekEnum::class)],
            'days.*.enabled' => ['required', 'boolean'],
            'days.*.ranges' => ['present', 'array', 'list', 'required_if:days.*.enabled,true'],
            'days.*.ranges.*' => ['required', 'array:start_time,end_time'],
            'days.*.ranges.*.start_time' => ['required', 'regex:/^(?:[01]\d|2[0-3]):(?:00|30)$/D'],
            'days.*.ranges.*.end_time' => ['required', 'regex:/^(?:(?:[01]\d|2[0-3]):(?:00|30)|24:00)$/D'],
            'confirmation' => ['nullable', 'string', 'size:64'],
        ];
    }
}
