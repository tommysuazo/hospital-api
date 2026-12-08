<?php

namespace App\Http\Requests\Staff;

use Illuminate\Foundation\Http\FormRequest;

class FilterStaffAccessRequest extends FormRequest
{
    public function rules(): array
    {
        return ['search' => ['nullable', 'string', 'max:100']];
    }
}
