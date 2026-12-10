<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class UpdateProfilePhoneRequest extends FormRequest
{
    public function rules(): array
    {
        return ['phone' => ['present', 'nullable', 'string', 'max:30']];
    }

    public function messages(): array
    {
        return ['phone.*' => 'Escribe un teléfono de hasta 30 caracteres.'];
    }
}
