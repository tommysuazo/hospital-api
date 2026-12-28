<?php

namespace App\Http\Requests\Client;

use Illuminate\Foundation\Http\FormRequest;

class UpdateWhatsAppPreferencesRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'enabled' => ['required', 'boolean'],
            'phone' => ['nullable', 'string', 'max:30'],
        ];
    }
}
