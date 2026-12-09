<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class FilterAppointmentAvailabilityRequest extends FormRequest
{
    public function rules(): array
    {
        return ['month' => ['required', 'date_format:Y-m']];
    }
}
