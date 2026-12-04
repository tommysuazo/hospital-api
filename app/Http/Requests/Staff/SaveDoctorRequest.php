<?php

namespace App\Http\Requests\Staff;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class SaveDoctorRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->routeIs('staff.doctors.store') && is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower($this->input('email'))]);
        }
    }

    public function rules(): array
    {
        $creating = $this->routeIs('staff.doctors.store');
        $identity = $creating ? ['required'] : ['sometimes', 'required'];

        return [
            'first_name' => [...$identity, 'string', 'max:255'],
            'last_name' => [...$identity, 'string', 'max:255'],
            'gender' => [...$identity, Rule::in(['female', 'male', 'other'])],
            'phone' => ['nullable', 'string', 'max:30'],
            'consulting_room' => ['nullable', 'string', 'max:255'],
            'phone_extension' => ['nullable', 'string', 'max:255'],
            'medical_area_ids' => ['nullable', 'array', 'list'],
            'medical_area_ids.*' => ['required', 'integer', 'distinct', Rule::exists('medical_areas', 'id')->whereNull('deleted_at')],
            'titles' => ['sometimes', 'array:es,en'],
            'titles.*' => ['nullable', 'string', 'max:255'],
            'summaries' => ['sometimes', 'array:es,en'],
            'summaries.*' => ['nullable', 'string', 'max:5000'],
            'photo' => ['nullable', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:5120'],
            'remove_photo' => ['sometimes', 'boolean'],
            ...($creating ? [
                'email' => ['required', 'email:rfc', 'max:255', Rule::unique('users')],
                'password' => ['required', 'string', 'max:72', 'confirmed', Password::min(8)],
            ] : []),
        ];
    }

    public function attributes(): array
    {
        return [
            'first_name' => 'nombre',
            'last_name' => 'apellido',
            'gender' => 'género',
            'phone' => 'teléfono',
            'email' => 'correo',
            'password' => 'contraseña',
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
