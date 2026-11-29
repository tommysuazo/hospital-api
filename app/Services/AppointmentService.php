<?php

namespace App\Services;

use App\Enums\AppointmentStatusEnum;
use App\Enums\DayOfWeekEnum;
use App\Exceptions\KnownException;
use App\Models\Appointment;
use App\Models\Client;
use App\Models\Doctor;
use App\Models\MedicalArea;
use App\Models\User;
use App\Repositories\AppointmentRepository;
use App\Repositories\ClientRepository;
use App\Repositories\DoctorRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class AppointmentService
{
    public function __construct(
        private readonly AppointmentRepository $appointmentRepository,
        private readonly DoctorRepository $doctorRepository,
        private readonly ClientRepository $clientRepository,
    ) {}

    /**
     * @return Collection<int, Doctor>
     */
    public function getCreationDoctors(): Collection
    {
        return $this->doctorRepository->getAppointmentDirectory();
    }

    public function getReschedulingDoctor(Appointment $appointment): ?Doctor
    {
        $doctor = $this->doctorRepository->getAppointmentDirectory($appointment->doctor_id)->first();

        return $doctor?->medicalAreas->contains('id', $appointment->medical_area_id) ? $doctor : null;
    }

    public function getClientAppointment(Appointment $appointment): Appointment
    {
        return $this->appointmentRepository->loadCreationRelations($appointment);
    }

    public function getClientHistory(Client $client, array $filters): LengthAwarePaginator
    {
        return $this->appointmentRepository->paginateForClient($client, $filters);
    }

    public function getClientHistoryDoctors(Client $client): Collection
    {
        return $this->appointmentRepository->getDoctorsForClientHistory($client);
    }

    public function getStaffAppointments(array $filters): LengthAwarePaginator
    {
        return $this->appointmentRepository->paginateForStaff($filters);
    }

    public function getStaffAppointment(Appointment $appointment): Appointment
    {
        return $this->appointmentRepository->loadStaffRelations($appointment);
    }

    public function getStaffClients(): Collection
    {
        return $this->clientRepository->getActiveAppointmentDirectory();
    }

    public function create(Client $client, array $data): Appointment
    {
        return DB::transaction(function () use ($client, $data): Appointment {
            [$doctor, $medicalArea, $appointmentDate] = $this->resolveSelection($client, $data);

            $appointment = $this->appointmentRepository->create([
                'client_id' => $client->id,
                'doctor_id' => $doctor->id,
                'medical_area_id' => $medicalArea->id,
                'appointment_for' => $data['appointment_for'],
                'appointment_date' => $appointmentDate->toDateString(),
                'turn_number' => $this->appointmentRepository->nextTurnNumber(
                    $doctor->id,
                    $appointmentDate->toDateString()
                ),
                'reason' => $data['reason'] ?? null,
                'status' => AppointmentStatusEnum::Confirmed->value,
            ]);

            $this->appointmentRepository->recordCreatedHistory($appointment, $client);

            return $this->appointmentRepository->loadCreationRelations($appointment);
        });
    }

    public function createForStaff(User $actor, array $data): Appointment
    {
        return DB::transaction(function () use ($actor, $data): Appointment {
            $client = $this->clientRepository->findActiveByUuid($data['client_uuid']);

            if (! $client) {
                throw new KnownException('El paciente seleccionado no está activo o no existe.');
            }

            [$doctor, $medicalArea, $appointmentDate] = $this->resolveSelection($client, $data);
            $appointment = $this->appointmentRepository->create([
                'client_id' => $client->id,
                'doctor_id' => $doctor->id,
                'medical_area_id' => $medicalArea->id,
                'appointment_for' => $data['appointment_for'],
                'appointment_date' => $appointmentDate->toDateString(),
                'turn_number' => $this->appointmentRepository->nextTurnNumber(
                    $doctor->id,
                    $appointmentDate->toDateString()
                ),
                'reason' => $data['reason'] ?? null,
                'status' => AppointmentStatusEnum::Confirmed->value,
            ]);

            $this->appointmentRepository->recordCreatedHistory($appointment, $actor);

            return $this->appointmentRepository->loadStaffRelations($appointment);
        });
    }

    public function update(Client $client, Appointment $appointment, array $data): Appointment
    {
        return $this->reschedule($client, $appointment, $data['appointment_date']);
    }

    public function updateForStaff(User $actor, Appointment $appointment, array $data): Appointment
    {
        return $this->reschedule($actor, $appointment, $data['appointment_date']);
    }

    public function changeStatus(
        User $actor,
        Appointment $appointment,
        AppointmentStatusEnum $status,
        ?string $note = null,
    ): Appointment {
        return DB::transaction(function () use ($actor, $appointment, $status, $note): Appointment {
            $appointment = $this->appointmentRepository->lockForUpdate($appointment);

            if ($appointment->status !== AppointmentStatusEnum::Confirmed->value) {
                throw new KnownException('Esta cita ya fue cerrada y no admite más cambios de estado.');
            }

            if (in_array($status, [AppointmentStatusEnum::Completed, AppointmentStatusEnum::NoShow], true)
                && $appointment->appointment_date->isAfter(today())) {
                throw new KnownException('Una cita futura no puede marcarse como completada o no asistida.');
            }

            $oldStatus = $appointment->status;
            $appointment = $this->appointmentRepository->updateStatus($appointment, $status->value);
            $this->appointmentRepository->recordStatusHistory(
                $appointment,
                $actor,
                $status->value,
                $oldStatus,
                $note,
            );

            return $this->appointmentRepository->loadStaffRelations($appointment);
        });
    }

    private function reschedule(
        Client|User $actor,
        Appointment $appointment,
        string $date,
    ): Appointment {
        return DB::transaction(function () use ($actor, $appointment, $date): Appointment {
            $appointment = $this->appointmentRepository->lockForUpdate($appointment);

            if ($appointment->status !== AppointmentStatusEnum::Confirmed->value) {
                throw new KnownException('Solo las citas confirmadas admiten cambios.');
            }

            $doctor = $this->doctorRepository->findActiveByIdForAppointment($appointment->doctor_id);

            if (! $doctor) {
                throw new KnownException('El doctor de esta cita no está disponible para reprogramarla.');
            }

            if (! $doctor->medicalAreas->contains('id', $appointment->medical_area_id)) {
                throw new KnownException('El área médica de esta cita no está disponible con este doctor.');
            }

            $appointmentDate = Carbon::createFromFormat('Y-m-d', $date)->startOfDay();
            $this->ensureDateIsAvailable(
                $doctor,
                $appointmentDate,
                $appointment->client_id,
                $appointment->id,
            );

            $oldValues = [
                'doctor_id' => $appointment->doctor_id,
                'medical_area_id' => $appointment->medical_area_id,
                'appointment_date' => $appointment->appointment_date->toDateString(),
                'turn_number' => $appointment->turn_number,
                'appointment_for' => $appointment->appointment_for,
                'reason' => $appointment->reason,
            ];

            $turnNumber = $appointment->appointment_date->isSameDay($appointmentDate)
                ? $appointment->turn_number
                : $this->appointmentRepository->nextTurnNumber($doctor->id, $date);
            $appointment = $this->appointmentRepository->reschedule($appointment, $date, $turnNumber);

            $this->appointmentRepository->recordRescheduledHistory($appointment, $actor, $oldValues);

            return $this->appointmentRepository->loadCreationRelations($appointment);
        });
    }

    /** @return array{Doctor, MedicalArea, Carbon} */
    private function resolveSelection(Client $client, array $data): array
    {
        $doctor = $this->doctorRepository->findActiveForAppointment($data['doctor_uuid']);
        $appointmentDate = Carbon::createFromFormat('Y-m-d', $data['appointment_date'])->startOfDay();

        if (! $doctor) {
            throw new KnownException('El doctor seleccionado no está disponible para citas.');
        }

        $medicalArea = $doctor->medicalAreas->firstWhere('slug', $data['medical_area_slug']);

        if (! $medicalArea) {
            throw new KnownException('El área médica seleccionada no está disponible con este doctor.');
        }

        $this->ensureDateIsAvailable($doctor, $appointmentDate, $client->id);

        return [$doctor, $medicalArea, $appointmentDate];
    }

    private function ensureDateIsAvailable(
        Doctor $doctor,
        Carbon $appointmentDate,
        int $clientId,
        ?int $excludeAppointmentId = null,
    ): void {
        if (! $doctor->schedules->contains('day_of_week', $this->dayOfWeek($appointmentDate)->value)) {
            throw new KnownException('El doctor no ofrece consultas en la fecha seleccionada.');
        }

        if ($doctor->unavailabilities->contains(
            fn ($period): bool => $appointmentDate->betweenIncluded($period->starts_on, $period->ends_on)
        )) {
            throw new KnownException('El doctor no está disponible en la fecha seleccionada.');
        }

        if ($this->appointmentRepository->clientHasConfirmedAppointment(
            $clientId,
            $doctor->id,
            $appointmentDate->toDateString(),
            $excludeAppointmentId,
        )) {
            throw new KnownException('El paciente ya tiene una cita confirmada con este doctor para esa fecha.');
        }
    }

    private function dayOfWeek(Carbon $date): DayOfWeekEnum
    {
        return match ($date->dayOfWeekIso) {
            1 => DayOfWeekEnum::Monday,
            2 => DayOfWeekEnum::Tuesday,
            3 => DayOfWeekEnum::Wednesday,
            4 => DayOfWeekEnum::Thursday,
            5 => DayOfWeekEnum::Friday,
            6 => DayOfWeekEnum::Saturday,
            7 => DayOfWeekEnum::Sunday,
        };
    }
}
