<?php

namespace App\Http\Requests\Staff;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Role;

class SaveStaffRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->routeIs('staff.roles.store')
            ? Gate::allows('create', Role::class)
            : Gate::allows('update', $this->route('role'));
    }

    public function rules(): array
    {
        return [
            'label' => ['required', 'string', 'max:100'],
            ...UpdateStaffPermissionsRequest::permissionRules(),
        ];
    }
}
