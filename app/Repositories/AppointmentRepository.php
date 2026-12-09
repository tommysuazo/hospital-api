<?php

namespace App\Repositories;

use App\Enums\AppointmentHistoryEventEnum;
use App\Enums\AppointmentStatusEnum;
use App\Models\Appointment;
use App\Models\AppointmentHistory;
use App\Models\Client;
use App\Models\Doctor;
use App\Models\MedicalArea;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class AppointmentRepository
{
    public function lockForUpdate(Appointment $appointment): Appointment
    {
        return Appointment::query()->lockForUpdate()->findOrFail($appointment->id);
    }

    public function paginateForStaff(array $filters): LengthAwarePaginator
    {
        $query = Appointment::query()
            ->select('appointments.*')
            ->with([
                'client:id,uuid,first_name,last_name,email,phone,document_number',
                'doctor:id,uuid,user_id,picture,consulting_room',
                'doctor.user:id,first_name,last_name',
                'medicalArea:id,slug',
                'medicalArea.translations:id,medical_area_id,locale,name',
            ])
            ->when($filters['search'] ?? null, function ($query, string $search): void {
                $query->where(function ($searchQuery) use ($search): void {
                    $searchQuery
                        ->where('appointments.uuid', 'like', "%{$search}%")
                        ->orWhereHas('client', fn ($clientQuery) => $clientQuery
                            ->where('first_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%")
                            ->orWhere('document_number', 'like', "%{$search}%"))
                        ->orWhereHas('doctor.user', fn ($userQuery) => $userQuery
                            ->where('first_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%"));
                });
            })
            ->when($filters['doctor'] ?? null, fn ($query, string $uuid) => $query
                ->whereHas('doctor', fn ($doctorQuery) => $doctorQuery->where('uuid', $uuid)))
            ->when($filters['medical_area'] ?? null, fn ($query, string $slug) => $query
                ->whereHas('medicalArea', fn ($areaQuery) => $areaQuery->where('slug', $slug)))
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('appointments.status', $status))
            ->when($filters['date_from'] ?? null, fn ($query, string $date) => $query->whereDate('appointments.appointment_date', '>=', $date))
            ->when($filters['date_to'] ?? null, fn ($query, string $date) => $query->whereDate('appointments.appointment_date', '<=', $date));

        $sort = $filters['sort'] ?? null;
        $direction = ($filters['direction'] ?? null) === 'desc' ? 'desc' : 'asc';

        match ($sort) {
            'client' => $query->leftJoin('clients', 'clients.id', '=', 'appointments.client_id')
                ->orderBy('clients.first_name', $direction)
                ->orderBy('clients.last_name', $direction),
            'doctor' => $query->leftJoin('doctors', fn ($join) => $join
                ->on('doctors.id', '=', 'appointments.doctor_id')->whereNull('doctors.deleted_at'))
                ->leftJoin('users', fn ($join) => $join
                    ->on('users.id', '=', 'doctors.user_id')->whereNull('users.deleted_at'))
                ->orderBy('users.first_name', $direction)
                ->orderBy('users.last_name', $direction),
            'medicalArea' => $query->orderBy($this->staffMedicalAreaName(), $direction),
            'status' => $query->orderByRaw('CASE appointments.status WHEN ? THEN 1 WHEN ? THEN 2 WHEN ? THEN 3 WHEN ? THEN 4 END '.$direction, [
                AppointmentStatusEnum::Cancelled->value,
                AppointmentStatusEnum::Completed->value,
                AppointmentStatusEnum::Confirmed->value,
                AppointmentStatusEnum::NoShow->value,
            ]),
            default => $query,
        };

        $dateDirection = $sort === 'date' ? $direction : 'desc';

        return $query->orderBy('appointments.appointment_date', $dateDirection)
            ->orderBy('appointments.turn_number', $dateDirection)
            ->orderByDesc('appointments.id')
            ->paginate(12)
            ->withQueryString();
    }

    private function staffMedicalAreaName(): Builder
    {
        return MedicalArea::query()
            ->leftJoin('medical_area_translations as spanish', fn ($join) => $join
                ->on('spanish.medical_area_id', '=', 'medical_areas.id')->where('spanish.locale', 'es'))
            ->leftJoin('medical_area_translations as english', fn ($join) => $join
                ->on('english.medical_area_id', '=', 'medical_areas.id')->where('english.locale', 'en'))
            ->whereColumn('medical_areas.id', 'appointments.medical_area_id')
            ->selectRaw('COALESCE(spanish.name, english.name, medical_areas.slug)');
    }

    public function paginateForClient(Client $client, array $filters): LengthAwarePaginator
    {
        return Appointment::query()
            ->with([
                'doctor:id,uuid,user_id,picture,consulting_room',
                'doctor.user:id,first_name,last_name',
                'medicalArea:id,slug',
                'medicalArea.translations:id,medical_area_id,locale,name',
            ])
            ->where('client_id', $client->id)
            ->when($filters['date'] ?? null, fn ($query, $date) => $query->whereDate('appointment_date', $date))
            ->when($filters['doctor'] ?? null, fn ($query, $uuid) => $query->whereHas('doctor', fn ($doctorQuery) => $doctorQuery->where('uuid', $uuid)))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->orderByDesc('appointment_date')
            ->orderByDesc('id')
            ->paginate(8)
            ->withQueryString();
    }

    public function getDoctorsForClientHistory(Client $client): Collection
    {
        return Doctor::query()
            ->select(['doctors.id', 'doctors.uuid', 'doctors.user_id'])
            ->with('user:id,first_name,last_name')
            ->whereHas('appointments', fn ($query) => $query->where('client_id', $client->id))
            ->orderBy('id')
            ->get();
    }

    public function nextTurnNumber(int $doctorId, string $appointmentDate): int
    {
        return ((int) Appointment::withTrashed()
            ->where('doctor_id', $doctorId)
            ->whereDate('appointment_date', $appointmentDate)
            ->orderByDesc('turn_number')->lockForUpdate()->value('turn_number')) + 1;
    }

    public function bookingsBetween(int|array $doctorIds, string $start, string $end, ?int $exclude = null, bool $lock = false): Collection
    {
        return Appointment::query()->whereIn('doctor_id', (array) $doctorIds)
            ->whereBetween('appointment_date', [$start, $end])
            ->where('status', '!=', AppointmentStatusEnum::Cancelled->value)
            ->when($exclude !== null, fn (Builder $query) => $query->whereKeyNot($exclude))
            ->when($lock, fn (Builder $query) => $query->lockForUpdate())
            ->orderBy('appointment_date')->orderBy('turn_number')->get();
    }

    public function confirmedBetween(int $doctorId, string $start, ?string $end = null): Collection
    {
        return Appointment::query()->where('doctor_id', $doctorId)
            ->where('status', AppointmentStatusEnum::Confirmed->value)
            ->where('appointment_date', '>=', $start)
            ->when($end !== null, fn (Builder $query) => $query->where('appointment_date', '<=', $end))
            ->orderBy('appointment_date')->orderBy('turn_number')->get();
    }

    public function create(array $data): Appointment
    {
        return Appointment::query()->create([
            'client_id' => $data['client_id'],
            'doctor_id' => $data['doctor_id'],
            'medical_area_id' => $data['medical_area_id'],
            'appointment_for' => $data['appointment_for'],
            'appointment_date' => $data['appointment_date'],
            'appointment_time' => $data['appointment_time'] ?? null,
            'turn_number' => $data['turn_number'],
            'reason' => $data['reason'] ?? null,
            'status' => $data['status'],
        ]);
    }

    public function reschedule(Appointment $appointment, string $date, int $turnNumber, ?string $time): Appointment
    {
        $appointment->update([
            'appointment_date' => $date,
            'appointment_time' => $time,
            'turn_number' => $turnNumber,
        ]);

        return $appointment->refresh();
    }

    public function updateStatus(Appointment $appointment, string $status): Appointment
    {
        $appointment->update(['status' => $status]);

        return $appointment->refresh();
    }

    public function recordRescheduledHistory(Appointment $appointment, Client|User $actor, array $oldValues): void
    {
        AppointmentHistory::query()->create([
            'appointment_id' => $appointment->id,
            'event' => AppointmentHistoryEventEnum::Rescheduled->value,
            'actor_type' => $actor->getMorphClass(),
            'actor_id' => $actor->id,
            'old_values' => $oldValues,
            'new_values' => [
                'doctor_id' => $appointment->doctor_id,
                'medical_area_id' => $appointment->medical_area_id,
                'appointment_for' => $appointment->appointment_for,
                'appointment_date' => $appointment->appointment_date->toDateString(),
                'appointment_time' => $appointment->appointment_time,
                'turn_number' => $appointment->turn_number,
                'reason' => $appointment->reason,
            ],
        ]);
    }

    public function recordCreatedHistory(Appointment $appointment, Client|User $actor): void
    {
        AppointmentHistory::query()->create([
            'appointment_id' => $appointment->id,
            'event' => AppointmentHistoryEventEnum::Created->value,
            'actor_type' => $actor->getMorphClass(),
            'actor_id' => $actor->id,
            'old_values' => null,
            'new_values' => [
                'doctor_id' => $appointment->doctor_id,
                'medical_area_id' => $appointment->medical_area_id,
                'appointment_for' => $appointment->appointment_for,
                'appointment_date' => $appointment->appointment_date->toDateString(),
                'appointment_time' => $appointment->appointment_time,
                'turn_number' => $appointment->turn_number,
                'status' => $appointment->status,
            ],
        ]);
    }

    public function recordStatusHistory(
        Appointment $appointment,
        User $actor,
        string $event,
        string $oldStatus,
        ?string $note,
    ): void {
        AppointmentHistory::query()->create([
            'appointment_id' => $appointment->id,
            'event' => $event,
            'actor_type' => $actor->getMorphClass(),
            'actor_id' => $actor->id,
            'old_values' => ['status' => $oldStatus],
            'new_values' => array_filter([
                'status' => $appointment->status,
                'note' => $note,
            ], fn ($value): bool => $value !== null),
        ]);
    }

    public function loadCreationRelations(Appointment $appointment): Appointment
    {
        return $appointment->load([
            'doctor.user:id,first_name,last_name',
            'medicalArea.translations:id,medical_area_id,locale,name',
        ]);
    }

    public function loadStaffRelations(Appointment $appointment): Appointment
    {
        return $appointment->load([
            'client:id,uuid,first_name,last_name,email,phone,document_number',
            'doctor:id,uuid,user_id,picture,consulting_room',
            'doctor.user:id,first_name,last_name',
            'medicalArea:id,slug',
            'medicalArea.translations:id,medical_area_id,locale,name',
            'histories' => fn ($query) => $query->with('actor')->latest('created_at'),
        ]);
    }
}
