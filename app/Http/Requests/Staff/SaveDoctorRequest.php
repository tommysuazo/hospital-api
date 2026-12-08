<?php

namespace App\Http\Requests\Staff;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveDoctorRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'first_name' => ['sometimes', 'required', 'string', 'max:255'],
            'last_name' => ['sometimes', 'required', 'string', 'max:255'],
            'gender' => ['sometimes', 'required', Rule::in(['female', 'male', 'other'])],
            'phone' => ['nullable', 'string', 'max:30'],
            ...self::profileRules(),
        ];
    }

    public static function profileRules(): array
    {
        return [
            'consulting_room' => ['nullable', 'string', 'max:255'],
            'phone_extension' => ['nullable', 'string', 'max:255'],
            'medical_area_ids' => ['nullable', 'array', 'list'],
            'medical_area_ids.*' => ['required', 'integer', 'distinct', Rule::exists('medical_areas', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'titles' => ['sometimes', 'array:es,en'],
            'titles.*' => ['nullable', 'string', 'max:255'],
            'summaries' => ['sometimes', 'array:es,en'],
            'summaries.*' => ['nullable', 'string', 'max:5000'],
            'photo' => ['nullable', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:5120'],
            'remove_photo' => ['sometimes', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return [
            'first_name' => 'nombre',
            'last_name' => 'apellido',
            'gender' => 'género',
            'phone' => 'teléfono',
            ...self::profileAttributes(),
        ];
    }

    public static function profileAttributes(): array
    {
        return [
            'consulting_room' => 'consultorio',
            'phone_extension' => 'extensión',
            'medical_area_ids' => 'áreas médicas',
            'medical_area_ids.*' => 'área médica',
            'titles.*' => 'título profesional',
            'summaries.*' => 'resumen profesional',
            'photo' => 'foto',
        ];
    }
}
