<?php

namespace App\Http\Requests\Staff;

use Illuminate\Foundation\Http\FormRequest;

abstract class ScheduleRequest extends FormRequest
{
    public function messages(): array
    {
        return __('schedules.validation', [], 'es');
    }

    public function attributes(): array
    {
        return __('schedules.fields', [], 'es');
    }
}
