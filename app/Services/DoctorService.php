<?php

namespace App\Services;

use App\Enums\DayOfWeekEnum;
use App\Enums\LocaleEnum;
use App\Exceptions\KnownException;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\User;
use App\Repositories\DoctorRepository;
use App\Repositories\MedicalAreaRepository;
use App\Repositories\UserRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class DoctorService
{
    private const PHOTO_URL_PREFIX = '/storage/';

    public function __construct(
        private readonly DoctorRepository $doctors,
        private readonly MedicalAreaRepository $medicalAreas,
        private readonly UserRepository $users,
        private readonly AppointmentService $appointments,
        private readonly AuditService $audit,
    ) {}

    public function list(array $filters): LengthAwarePaginator
    {
        return $this->doctors->paginateForStaff($filters, isset($filters['available_on']) ? $this->appointments->availableDoctors($filters['available_on']) : null);
    }

    public function details(Doctor $doctor): Doctor
    {
        return $this->doctors->loadStaffDetails($doctor);
    }

    public function schedule(Doctor $doctor): Doctor
    {
        return $this->doctors->loadSchedule($doctor, DoctorAvailabilityService::now()->toDateString());
    }

    public function scheduleDoctorOptions(): Collection
    {
        return $this->doctors->scheduleDoctorOptions();
    }

    public function updateSchedule(Doctor $doctor, DayOfWeekEnum $day, array $ranges): void
    {
        usort($ranges, fn (array $first, array $second) => $first['start_time'] <=> $second['start_time']);
        $previousEnd = '';
        foreach ($ranges as $range) {
            if ($range['start_time'] >= $range['end_time']) {
                throw new KnownException('La hora de fin debe ser posterior a la hora de inicio.');
            }
            if ($range['start_time'] < $previousEnd) {
                throw new KnownException('Los rangos de un mismo día no pueden superponerse.');
            }
            $previousEnd = $range['end_time'];
        }

        DB::transaction(function () use ($doctor, $day, $ranges): void {
            $doctor = $this->doctors->lockForManagement($doctor);
            if ($ranges === [] && $this->doctors->hasActiveScheduleForDay($doctor, $day)) {
                $appointment = $this->doctors->upcomingConfirmedDates($doctor)->first(fn (Appointment $appointment) => strtolower($appointment->appointment_date->format('l')) === $day->value);
                if ($appointment) {
                    throw new KnownException('Hay una cita confirmada el '.$appointment->appointment_date->format('d/m/Y').'. Reprográmala antes de quitar el horario de ese día.');
                }
            }

            $this->doctors->replaceScheduleForDay($doctor, $day, $ranges);
            $this->audit->doctor('doctor-schedules', 'updated', $doctor->id, $doctor->id,
                details: ['weekday' => $day->value, 'schedule' => array_map(
                    fn (array $range) => $range['start_time'].' – '.$range['end_time'], $ranges
                )]);
        });
    }

    public function medicalAreas(bool $activeOnly = false): Collection
    {
        return $this->medicalAreas->getStaffOptions($activeOnly);
    }

    public function update(Doctor $existing, array $data): Doctor
    {
        return DB::transaction(function () use ($existing, $data): Doctor {
            $user = $existing->user_id ? $this->users->lockAccount($existing->user_id) : null;
            $doctor = $this->doctors->lockForManagement($existing);
            if ($user) {
                $this->users->updateProfile($user, $data);
            }

            $this->writeProfessionalProfile($doctor, $data);

            $this->audit->doctor('doctors', 'updated', $doctor->id, $doctor->id);

            return $doctor;
        });
    }

    public function profileForAccount(User $user): ?Doctor
    {
        return $this->doctors->findForAccount($user);
    }

    public function saveForAccount(User $user, array $data, User $actor): void
    {
        DB::transaction(function () use ($user, $data, $actor): void {
            $doctor = $this->doctors->findForAccount($user, lock: true);
            $action = $doctor ? 'updated' : 'created';
            $gate = Gate::forUser($actor);
            if ($doctor) {
                $gate->authorize('update', $doctor);
                if ($doctor->trashed()) {
                    throw new KnownException('La cuenta está vinculada a un perfil de doctor eliminado.');
                }
            } else {
                $gate->authorize('create', Doctor::class);
                $doctor = $this->doctors->createForStaff($user->id);
            }

            $this->writeProfessionalProfile($doctor, $data);
            $this->audit->doctor('doctors', $action, $doctor->id, $doctor->id, $actor);
        });
    }

    public function setActive(Doctor $doctor, bool $active): void
    {
        DB::transaction(function () use ($doctor, $active): void {
            $doctor = $this->doctors->lockForManagement($doctor);
            if ($doctor->is_active !== $active) {
                $this->doctors->updateStatus($doctor, $active);
                $this->audit->doctor('doctors', $active ? 'activated' : 'deactivated', $doctor->id, $doctor->id);
            }
        });
    }

    private function writeProfessionalProfile(Doctor $doctor, array $data): void
    {
        $profile = $data;
        $photoDirectory = "doctors/{$doctor->uuid}";
        if (isset($data['photo'])) {
            $disk = Storage::disk('public');
            $path = $disk->putFile($photoDirectory, $data['photo']);
            if ($path === false) {
                throw new KnownException('No pudimos guardar la foto del doctor. Inténtalo de nuevo.');
            }

            DB::afterRollBack(fn () => $disk->delete($path));
            $profile['picture'] = self::PHOTO_URL_PREFIX.$path;
        } elseif ($data['remove_photo'] ?? false) {
            $profile['picture'] = null;
        }

        $oldPhoto = $doctor->picture;
        if (array_key_exists('picture', $profile) && $oldPhoto && str_starts_with($oldPhoto, self::PHOTO_URL_PREFIX.$photoDirectory.'/')) {
            $oldPath = substr($oldPhoto, strlen(self::PHOTO_URL_PREFIX));
            DB::afterCommit(fn () => Storage::disk('public')->delete($oldPath));
        }

        $this->doctors->updateProfile($doctor, $profile);
        if (array_key_exists('medical_area_ids', $data)) {
            $this->syncActiveMedicalAreas($doctor, $data['medical_area_ids'] ?? []);
        }
        $this->updateTranslations($doctor, $data);
    }

    private function syncActiveMedicalAreas(Doctor $doctor, array $requestedIds): void
    {
        $assignedIds = $this->doctors->medicalAreaIds($doctor);
        $activeIds = $this->medicalAreas->lockActiveIds([...$assignedIds, ...$requestedIds]);
        if (array_diff($requestedIds, $activeIds) !== []) {
            throw new KnownException('Alguna de las áreas médicas seleccionadas ya no está activa.');
        }

        $inactiveAssignments = array_diff($assignedIds, $activeIds);
        $this->doctors->syncMedicalAreas($doctor, [...$requestedIds, ...$inactiveAssignments]);
    }

    private function updateTranslations(Doctor $doctor, array $data): void
    {
        foreach (LocaleEnum::cases() as $locale) {
            $values = [];
            foreach (['titles' => 'title', 'summaries' => 'professional_summary'] as $field => $attribute) {
                if (array_key_exists($locale->value, $data[$field] ?? [])) {
                    $values[$attribute] = $data[$field][$locale->value];
                }
            }

            if ($values !== []) {
                $this->doctors->updateTranslation($doctor, $locale->value, $values);
            }
        }
    }
}
