<?php

namespace App\Http\Requests\Staff;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveInsuranceRequest extends FormRequest
{
    public function rules(): array
    {
        $insurance = $this->route('insurance');
        $uniqueName = Rule::unique('insurances', 'name');

        return [
            'name' => ['required', 'string', 'max:255', $insurance ? $uniqueName->ignore($insurance) : $uniqueName],
            'sort_order' => ['required', 'integer', 'between:0,65535'],
            'logo' => [$insurance ? 'nullable' : 'required', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:5120'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Escribe el nombre de la aseguradora.',
            'name.unique' => 'Ya existe un seguro con ese nombre.',
            'name.max' => 'El nombre admite hasta 255 caracteres.',
            'sort_order.*' => 'Escribe un número entero entre 0 y 65535 para el orden.',
            'logo.required' => 'Selecciona el logo de la aseguradora.',
            'logo.mimetypes' => 'El logo debe ser una imagen JPG, PNG o WebP.',
            'logo.max' => 'El logo debe pesar 5 MB o menos.',
        ];
    }
}
