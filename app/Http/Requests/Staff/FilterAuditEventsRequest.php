<?php

namespace App\Http\Requests\Staff;

use App\Support\AuditLabels;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FilterAuditEventsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'module' => ['nullable', Rule::in(AuditLabels::MODULES)],
            'action' => ['nullable', Rule::in(array_keys(AuditLabels::ACTIONS))],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'until' => ['nullable', 'date_format:Y-m-d', Rule::when($this->filled('from'), ['after_or_equal:from'])],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
