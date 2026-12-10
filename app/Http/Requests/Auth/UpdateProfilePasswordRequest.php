<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class UpdateProfilePasswordRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'current_password' => ['required', 'string'],
            'password' => ['bail', 'required', 'string', 'confirmed', 'different:current_password', 'regex:/\A[^\x00]{1,72}\z/', Password::min(8)],
        ];
    }

    public function messages(): array
    {
        return [
            'current_password.required' => 'Escribe tu contraseña actual.',
            'password.required' => 'Escribe la nueva contraseña.',
            'password.confirmed' => 'La confirmación debe coincidir con la nueva contraseña.',
            'password.different' => 'Elige una contraseña diferente de la actual.',
            'password.min' => 'La contraseña debe tener al menos 8 caracteres.',
            'password.regex' => 'La contraseña debe contener texto válido de hasta 72 bytes.',
        ];
    }
}
