<?php

namespace App\Http\Requests\Staff;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UpdateStaffPermissionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('assignPermissions', $this->route('user'));
    }

    public function rules(): array
    {
        return self::permissionRules('present');
    }

    public static function permissionRules(string $presence = 'sometimes'): array
    {
        return [
            'permission_ids' => [$presence, 'array', 'list'],
            'permission_ids.*' => ['required', 'integer', 'distinct', Rule::exists('permissions', 'id')->where('guard_name', 'web')],
        ];
    }
}
