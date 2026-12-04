<?php

namespace App\Http\Requests\Staff;

use App\Enums\AppointmentStatusEnum;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FilterAppointmentsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        foreach (['search', 'doctor', 'medical_area', 'status', 'date_from', 'date_to'] as $field) {
            $this->merge([
                $field => $this->filled($field) ? trim((string) $this->input($field)) : null,
            ]);
        }
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'doctor' => ['nullable', 'uuid'],
            'medical_area' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', Rule::enum(AppointmentStatusEnum::class)],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'sort' => ['nullable', Rule::in(['date', 'client', 'doctor', 'medicalArea', 'status'])],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
