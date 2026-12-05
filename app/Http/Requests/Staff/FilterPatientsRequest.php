<?php

namespace App\Http\Requests\Staff;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FilterPatientsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['active', 'suspended'])],
            'sort' => ['nullable', Rule::in(['name', 'documentNumber', 'email', 'phone', 'registeredAt', 'isActive'])],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
        ];
    }
}
