<?php

namespace App\Http\Resources;

use App\Enums\AppointmentStatusEnum;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StaffAppointmentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $translation = $this->medicalArea->translations->firstWhere('locale', 'es')
            ?? $this->medicalArea->translations->first();
        $doctor = $this->doctor;
        $doctorUser = $doctor?->user;

        return [
            'uuid' => $this->uuid,
            'date' => $this->appointment_date->toDateString(),
            'time' => $this->appointment_time === null ? null : substr($this->appointment_time, 0, 5),
            'dateLabel' => ucfirst($this->appointment_date->locale('es')->isoFormat('dddd D [de] MMMM [de] YYYY')),
            'turnNumber' => $this->turn_number,
            'appointmentFor' => $this->appointment_for,
            'reason' => $this->reason,
            'status' => $this->status,
            'canManage' => $this->status === AppointmentStatusEnum::Confirmed->value,
            'canClose' => $this->status === AppointmentStatusEnum::Confirmed->value
                && $this->appointment_date->isBefore(now()->addDay()->startOfDay()),
            'client' => [
                'uuid' => $this->client->uuid,
                'name' => trim("{$this->client->first_name} {$this->client->last_name}"),
                'email' => $this->client->email,
                'phone' => $this->client->phone,
                'document' => $this->client->document_number,
            ],
            'doctor' => [
                'uuid' => $doctor?->uuid,
                'name' => $doctorUser ? trim("{$doctorUser->first_name} {$doctorUser->last_name}") : 'Doctor no disponible',
                'photo' => $doctor?->picture,
                'room' => $doctor?->consulting_room,
            ],
            'medicalArea' => [
                'slug' => $this->medicalArea->slug,
                'name' => $translation?->name ?? $this->medicalArea->slug,
            ],
            'histories' => $this->whenLoaded('histories', fn (): array => $this->histories->map(fn ($history): array => [
                'event' => $history->event,
                'actor' => $history->actor
                    ? trim("{$history->actor->first_name} {$history->actor->last_name}")
                    : 'Sistema',
                'note' => $history->new_values['note'] ?? null,
                'oldValues' => $history->old_values,
                'newValues' => $history->new_values,
                'createdAt' => $history->created_at?->toIso8601String(),
                'createdAtLabel' => $history->created_at?->locale('es')->isoFormat('D MMM YYYY, h:mm a'),
            ])->values()->all()),
        ];
    }
}
