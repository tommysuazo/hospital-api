<?php

namespace App\Services;

use App\Enums\AppointmentStatusEnum;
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
use Illuminate\Support\Facades\DB;

class AppointmentService
{
    public function __construct(
        private readonly AppointmentRepository $appointmentRepository,
        private readonly DoctorRepository $doctorRepository,
        private readonly ClientRepository $clientRepository,
        private readonly DoctorAvailabilityService $availability,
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
            [$doctor, $medicalArea, $appointmentDate, $time] = $this->resolveSelection($client, $data);

            $appointment = $this->appointmentRepository->create([
                'client_id' => $client->id,
                'doctor_id' => $doctor->id,
                'medical_area_id' => $medicalArea->id,
                'appointment_for' => $data['appointment_for'],
                'appointment_date' => $appointmentDate,
                'appointment_time' => $time,
                'turn_number' => $this->appointmentRepository->nextTurnNumber(
                    $doctor->id,
                    $appointmentDate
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
                throw new KnownException('El cliente seleccionado no está activo o no existe.');
            }

            [$doctor, $medicalArea, $appointmentDate, $time] = $this->resolveSelection($client, $data);
            $appointment = $this->appointmentRepository->create([
                'client_id' => $client->id,
                'doctor_id' => $doctor->id,
                'medical_area_id' => $medicalArea->id,
                'appointment_for' => $data['appointment_for'],
                'appointment_date' => $appointmentDate,
                'appointment_time' => $time,
                'turn_number' => $this->appointmentRepository->nextTurnNumber(
                    $doctor->id,
                    $appointmentDate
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
        return $this->reschedule($client, $appointment, $data['appointment_date'], $data['appointment_time'] ?? null);
    }

    public function updateForStaff(User $actor, Appointment $appointment, array $data): Appointment
    {
        return $this->reschedule($actor, $appointment, $data['appointment_date'], $data['appointment_time'] ?? null);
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
        ?string $requestedTime,
    ): Appointment {
        return DB::transaction(function () use ($actor, $appointment, $date, $requestedTime): Appointment {
            $doctor = $this->doctorRepository->findActiveByIdForAppointment($appointment->doctor_id);
            $appointment = $this->appointmentRepository->lockForUpdate($appointment);

            if ($appointment->status !== AppointmentStatusEnum::Confirmed->value) {
                throw new KnownException('Solo las citas confirmadas admiten cambios.');
            }

            if (! $doctor) {
                throw new KnownException('El doctor de esta cita no está disponible para reprogramarla.');
            }

            if (! $doctor->medicalAreas->contains('id', $appointment->medical_area_id)) {
                throw new KnownException('El área médica de esta cita no está disponible con este doctor.');
            }

            $sameDate = $appointment->appointment_date->toDateString() === $date;
            $currentTime = $appointment->appointment_time === null ? null : substr($appointment->appointment_time, 0, 5);
            if ($sameDate && ($requestedTime === null || $requestedTime === $currentTime)) {
                return $this->appointmentRepository->loadCreationRelations($appointment);
            }

            $time = $this->selectTime($doctor, $date, $appointment->client_id, $requestedTime, $appointment->id);

            $oldValues = [
                'doctor_id' => $appointment->doctor_id,
                'medical_area_id' => $appointment->medical_area_id,
                'appointment_date' => $appointment->appointment_date->toDateString(),
                'appointment_time' => $appointment->appointment_time,
                'turn_number' => $appointment->turn_number,
                'appointment_for' => $appointment->appointment_for,
                'reason' => $appointment->reason,
            ];

            $turnNumber = $sameDate
                ? $appointment->turn_number
                : $this->appointmentRepository->nextTurnNumber($doctor->id, $date);
            $appointment = $this->appointmentRepository->reschedule($appointment, $date, $turnNumber, $time);

            $this->appointmentRepository->recordRescheduledHistory($appointment, $actor, $oldValues);

            return $this->appointmentRepository->loadCreationRelations($appointment);
        });
    }

    public function availabilityCalendar(string $uuid, string $month, ?Appointment $exclude = null): array
    {
        $calendar = $this->availability->calendar($month);
        $doctor = $this->doctorRepository->findForAvailability($uuid, $calendar['start'], $calendar['end']);
        $bookings = $doctor
            ? $this->appointmentRepository->bookingsBetween($doctor->id, $calendar['start'], $calendar['end'], $exclude?->id)
                ->groupBy(fn (Appointment $booking) => $booking->appointment_date->toDateString())
            : collect();
        $now = DoctorAvailabilityService::now();
        $earliest = $now->addHours(4);
        $dates = [];

        foreach ($calendar['dates'] as $date) {
            $day = $this->availability->forDate($date, $doctor?->schedules ?? [], $doctor?->unavailabilities ?? []);
            $slots = $doctor && $doctor->medicalAreas->isNotEmpty()
                ? $this->availability->bookableSlots($date, $day['consultations'], $bookings->get($date, []), $earliest)
                : [];
            $dates[$date] = [
                'slots' => $slots,
                'status' => match (true) {
                    $date < $now->toDateString() => 'past',
                    $slots !== [] => 'available',
                    $day['habitual'] === [] => 'no-schedule',
                    $day['consultations'] === [] => 'absence',
                    default => 'no-slots',
                },
            ];
        }

        return $dates;
    }

    public function availableDoctors(string $date): array
    {
        $now = DoctorAvailabilityService::now();
        if ($date < $now->toDateString()) {
            return [];
        }

        $doctors = $this->doctorRepository->calendarDoctors([], $date, $date);
        $bookings = $this->appointmentRepository->bookingsBetween($doctors->modelKeys(), $date, $date)->groupBy('doctor_id');
        $earliest = $now->addHours(4);

        return $doctors->filter(function (Doctor $doctor) use ($date, $bookings, $earliest): bool {
            $day = $this->availability->forDate($date, $doctor->schedules, $doctor->unavailabilities);

            return $doctor->medicalAreas->isNotEmpty()
                && $this->availability->bookableSlots($date, $day['consultations'], $bookings->get($doctor->id, []), $earliest) !== [];
        })->pluck('uuid')->all();
    }

    /** @return array{Doctor, MedicalArea, string, string} */
    private function resolveSelection(Client $client, array $data): array
    {
        $doctor = $this->doctorRepository->findActiveForAppointment($data['doctor_uuid']);
        $date = $data['appointment_date'];

        if (! $doctor) {
            throw new KnownException('El doctor seleccionado no está disponible para citas.');
        }

        $medicalArea = $doctor->medicalAreas->firstWhere('slug', $data['medical_area_slug']);

        if (! $medicalArea) {
            throw new KnownException('El área médica seleccionada no está disponible con este doctor.');
        }

        return [$doctor, $medicalArea, $date, $this->selectTime($doctor, $date, $client->id, $data['appointment_time'] ?? null)];
    }

    private function selectTime(Doctor $doctor, string $date, int $clientId, ?string $requestedTime, ?int $exclude = null): string
    {
        $day = $this->availability->forDate($date, $doctor->schedules, $doctor->unavailabilities);
        if ($day['habitual'] === []) {
            throw new KnownException('El doctor no ofrece consultas en la fecha seleccionada.');
        }
        if ($day['consultations'] === []) {
            throw new KnownException('El doctor no está disponible en la fecha seleccionada.');
        }
        $bookings = $this->appointmentRepository->bookingsBetween($doctor->id, $date, $date, $exclude, lock: true);
        if ($bookings->contains(fn (Appointment $appointment) => $appointment->client_id === $clientId
            && $appointment->status === AppointmentStatusEnum::Confirmed->value)) {
            throw new KnownException('Ya existe una cita confirmada con este doctor para esa fecha.');
        }

        $slots = $this->availability->bookableSlots(
            $date,
            $day['consultations'],
            $bookings,
            DoctorAvailabilityService::now()->addHours(4),
        );
        $time = $requestedTime ?? ($slots[0] ?? null);
        if ($time === null || ! in_array($time, $slots, true)) {
            throw new KnownException(__('schedules.slot_unavailable'));
        }

        return $time;
    }
}
