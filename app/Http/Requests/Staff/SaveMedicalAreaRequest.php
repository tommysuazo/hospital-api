<?php

namespace App\Http\Requests\Staff;

use Illuminate\Foundation\Http\FormRequest;

class SaveMedicalAreaRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name_es' => ['required', 'string', 'max:255'],
            'name_en' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function attributes(): array
    {
        return ['name_es' => 'nombre en español', 'name_en' => 'nombre en inglés'];
    }
}
