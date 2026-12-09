<?php

namespace App\Http\Requests;

use App\Services\DoctorAvailabilityService;
use Illuminate\Foundation\Http\FormRequest;

class UpdateAppointmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'appointment_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.DoctorAvailabilityService::now()->toDateString()],
            'appointment_time' => ['nullable', 'date_format:H:i'],
            'doctor_uuid' => ['missing'],
            'medical_area_slug' => ['missing'],
            'client_uuid' => ['missing'],
            'appointment_for' => ['missing'],
            'reason' => ['missing'],
        ];
    }

    public function messages(): array
    {
        return [
            'doctor_uuid.missing' => 'Para consultar con otro doctor, crea una cita nueva.',
            '*.missing' => 'Al reprogramar, solo puedes cambiar la fecha de la cita.',
            'appointment_date.required' => 'Selecciona la fecha de la cita.',
            'appointment_date.date_format' => 'La fecha seleccionada no es válida.',
            'appointment_date.after_or_equal' => 'La fecha de la cita no puede estar en el pasado.',
        ];
    }
}
