<?php

namespace App\Http\Requests\Staff;

use App\Models\Doctor;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class SaveStaffUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return match (true) {
            $this->routeIs('staff.doctors.store') => Gate::allows('create', Doctor::class),
            $this->routeIs('staff.users.store') => Gate::allows('create', User::class),
            default => Gate::allows('update', $this->route('user')),
        };
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower($this->input('email'))]);
        }

        if ($this->routeIs('staff.doctors.store') && ! $this->has('doctor_profile')) {
            $this->merge(['doctor_profile' => Arr::only($this->all(), $this->doctorProfileFields())]);
        }
    }

    public function rules(): array
    {
        $creating = $this->routeIs('staff.users.store', 'staff.doctors.store');

        return [
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'gender' => ['required', Rule::in(['female', 'male', 'other'])],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => [...($creating ? [] : ['sometimes']), 'required', 'email:rfc', 'max:255', Rule::unique('users')->ignore($this->route('user'))],
            'password' => [$creating ? 'required' : 'nullable', 'required_with:password_confirmation', 'string', 'max:72', 'confirmed', Password::min(8)],
            ...Arr::only(SaveDoctorRequest::profileRules(), ['photo', 'remove_photo']),
            'role_id' => $this->routeIs('staff.doctors.store')
                ? ['exclude']
                : ['bail', $creating ? 'required' : 'nullable', 'integer', Rule::exists('roles', 'id')->where('guard_name', 'web')],
            'doctor_profile' => ['sometimes', 'array:'.implode(',', $this->doctorProfileFields())],
            ...$this->prefixDoctorFields(SaveDoctorRequest::profileRules()),
        ];
    }

    public function messages(): array
    {
        return [
            'email.unique' => 'Ese correo ya está registrado para otra cuenta de staff.',
            'role_id.required' => 'Selecciona un rol para la cuenta.',
            'role_id.exists' => 'El rol seleccionado no está disponible.',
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
            'photo' => 'foto de perfil',
            'role_id' => 'rol',
            ...$this->prefixDoctorFields(SaveDoctorRequest::profileAttributes()),
        ];
    }

    private function prefixDoctorFields(array $fields): array
    {
        return collect($fields)->mapWithKeys(fn ($value, $field) => ['doctor_profile.'.$field => $value])->all();
    }

    private function doctorProfileFields(): array
    {
        return array_filter(array_keys(SaveDoctorRequest::profileRules()), fn (string $field) => ! str_contains($field, '.'));
    }
}
