<?php

namespace App\Http\Requests\Staff;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class UpdateStaffUserStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('deactivate', $this->route('user'));
    }

    public function rules(): array
    {
        return ['is_active' => ['required', 'boolean']];
    }
}
