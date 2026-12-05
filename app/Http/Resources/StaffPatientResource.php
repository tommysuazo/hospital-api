<?php

namespace App\Http\Resources;

use App\Models\Appointment;
use App\Models\Client;
use App\Models\MedicalResult;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Client */
class StaffPatientResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $detail = $request->routeIs('staff.clients.show', 'staff.clients.edit');

        return [
            'uuid' => $this->uuid,
            'name' => trim("{$this->first_name} {$this->last_name}"),
            'documentType' => $this->document_type,
            'documentNumber' => $this->document_number,
            'email' => $this->email,
            'phone' => $this->phone,
            'isActive' => $this->is_active,
            'registeredAt' => $this->created_at?->toDateString(),
            'firstName' => $this->when($detail, fn () => $this->first_name),
            'lastName' => $this->when($detail, fn () => $this->last_name),
            'birthDate' => $this->when($detail, fn () => $this->birth_date?->toDateString()),
            'gender' => $this->when($detail, fn () => $this->gender),
            'emailVerified' => $this->when($detail, fn () => $this->email_verified_at !== null),
        ];
    }

    public static function appointmentSummary(Appointment $appointment): array
    {
        $doctor = $appointment->doctor?->user;

        return [
            'uuid' => $appointment->uuid,
            'date' => $appointment->appointment_date->toDateString(),
            'turnNumber' => $appointment->turn_number,
            'doctor' => $doctor ? trim("{$doctor->first_name} {$doctor->last_name}") : null,
            'status' => $appointment->status,
        ];
    }

    public static function resultSummary(MedicalResult $result): array
    {
        $translation = $result->translations->firstWhere('locale', 'es') ?? $result->translations->first();

        return [
            'uuid' => $result->uuid,
            'title' => $translation?->title ?? 'Resultado médico',
            'registeredAt' => $result->created_at?->toDateString(),
            'status' => $result->displayStatus(),
        ];
    }
}
