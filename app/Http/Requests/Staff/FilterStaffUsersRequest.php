<?php

namespace App\Http\Requests\Staff;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FilterStaffUsersRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', Rule::in(['active', 'suspended'])],
            'sort' => ['nullable', Rule::in(['name', 'email', 'phone', 'registeredAt', 'isActive'])],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
        ];
    }
}
