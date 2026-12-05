<?php

namespace App\Http\Requests\Staff;

use App\Enums\UserDocumentTypeEnum;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePatientRequest extends FormRequest
{
    public function rules(): array
    {
        $documentType = $this->input('document_type');

        return [
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'document_type' => ['required', Rule::enum(UserDocumentTypeEnum::class)],
            'document_number' => [
                'required', 'string', 'max:50',
                Rule::unique('clients')->where('document_type', is_string($documentType) ? $documentType : '')
                    ->ignore($this->route('patient')),
            ],
            'birth_date' => ['required', 'date_format:Y-m-d', 'before:today'],
            'gender' => ['required', Rule::in(['female', 'male', 'other'])],
            'phone' => ['required', 'string', 'max:30'],
        ];
    }

    public function messages(): array
    {
        return [
            'document_number.unique' => 'Ese documento ya está registrado para otro cliente.',
            'birth_date.before' => 'La fecha de nacimiento debe ser anterior a hoy.',
        ];
    }

    public function attributes(): array
    {
        return [
            'first_name' => 'nombre',
            'last_name' => 'apellido',
            'document_type' => 'tipo de documento',
            'document_number' => 'número de documento',
            'birth_date' => 'fecha de nacimiento',
            'gender' => 'género',
            'phone' => 'teléfono',
        ];
    }
}
