<?php

namespace App\Http\Requests\Staff;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Permission;

class CreateStaffPermissionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('create', Permission::class);
    }

    public function rules(): array
    {
        return [
            'key' => ['required', 'string', 'max:120', 'regex:/^[a-z][a-z0-9-]*(?:\.[a-z][a-zA-Z0-9-]*)+$/D', Rule::unique('permissions', 'name')->where('guard_name', 'web')],
            'label' => ['required', 'string', 'max:100'],
            'module' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'key.regex' => 'Escribe una clave como citas.exportar, sin espacios ni tildes.',
            'key.unique' => 'Ya existe un permiso con esa clave.',
        ];
    }
}
