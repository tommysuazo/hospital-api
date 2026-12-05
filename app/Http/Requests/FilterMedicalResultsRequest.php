<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FilterMedicalResultsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'client_uuid' => [Rule::excludeIf(! $this->routeIs('staff.medical-results.create')), 'nullable', 'uuid'],
            'status' => [Rule::excludeIf($this->routeIs('client.*')), 'nullable', Rule::in(['draft', 'published', 'withdrawn'])],
            'sort' => [Rule::excludeIf(! $this->routeIs('staff.medical-results.index')), 'nullable', Rule::in(['title', 'client', 'uploadedBy', 'registeredAt', 'status'])],
            'direction' => [Rule::excludeIf(! $this->routeIs('staff.medical-results.index')), 'nullable', Rule::in(['asc', 'desc'])],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
