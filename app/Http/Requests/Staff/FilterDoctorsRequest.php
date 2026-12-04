<?php

namespace App\Http\Requests\Staff;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FilterDoctorsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['active', 'suspended'])],
            'medical_area' => ['nullable', 'string', 'max:255'],
            'available_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'sort' => ['nullable', Rule::in(['name', 'medicalAreas', 'room', 'extension', 'isActive'])],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
        ];
    }
}
