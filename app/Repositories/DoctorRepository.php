<?php

namespace App\Repositories;

use App\Enums\AppointmentStatusEnum;
use App\Enums\DayOfWeekEnum;
use App\Models\Doctor;
use App\Models\MedicalArea;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;

class DoctorRepository
{
    public function paginateForStaff(array $filters, ?array $availableDoctors = null): LengthAwarePaginator
    {
        $terms = preg_split('/\s+/u', $filters['search'] ?? '', -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $status = $filters['status'] ?? null;
        $area = $filters['medical_area'] ?? null;
        $date = $filters['available_on'] ?? null;

        $query = Doctor::query()
            ->select('doctors.*')
            ->leftJoin('users', fn ($join) => $join->on('users.id', '=', 'doctors.user_id')->whereNull('users.deleted_at'))
            ->with([
                'user',
                'medicalAreas' => fn ($areas) => $areas->orderBy('medical_areas.id')->with('translations'),
                'translations',
            ])
            ->when($status !== null && $status !== '', fn (Builder $query) => $query
                ->where('doctors.is_active', $status === 'active'))
            ->when($area !== null || $date !== null, fn (Builder $query) => $query
                ->whereHas('medicalAreas', fn (Builder $areas) => $areas
                    ->when($area !== null, fn (Builder $areas) => $areas->where('medical_areas.slug', $area))
                    ->when($date !== null, fn (Builder $areas) => $areas->where('medical_areas.is_active', true))))
            ->when($availableDoctors !== null, fn (Builder $query) => $query->whereIn('doctors.uuid', $availableDoctors))
            ->when($terms !== [], function (Builder $query) use ($terms): void {
                foreach ($terms as $term) {
                    $pattern = '%'.$term.'%';
                    $query->where(fn (Builder $query) => $query
                        ->whereLike('users.first_name', $pattern)
                        ->orWhereLike('users.last_name', $pattern)
                        ->orWhereLike('users.email', $pattern)
                        ->orWhereLike('doctors.consulting_room', $pattern));
                }
            });

        $direction = ($filters['direction'] ?? null) === 'desc' ? 'desc' : 'asc';
        match ($filters['sort'] ?? null) {
            'name' => $query->orderBy('users.first_name', $direction)->orderBy('users.last_name', $direction),
            'medicalAreas' => $query->orderBy($this->firstMedicalAreaName(), $direction),
            'room' => $query->orderBy('doctors.consulting_room', $direction),
            'extension' => $query->orderBy('doctors.phone_extension', $direction),
            'isActive' => $query->orderBy('doctors.is_active', $direction === 'asc' ? 'desc' : 'asc'),
            default => $query,
        };

        return $query->orderBy('users.last_name')
            ->orderBy('users.first_name')
            ->orderBy('doctors.id')
            ->paginate(10)
            ->withQueryString();
    }

    private function firstMedicalAreaName(): Builder
    {
        return MedicalArea::query()
            ->join('doctor_medical_area', 'doctor_medical_area.medical_area_id', '=', 'medical_areas.id')
            ->leftJoin('medical_area_translations as spanish', fn ($join) => $join
                ->on('spanish.medical_area_id', '=', 'medical_areas.id')->where('spanish.locale', 'es'))
            ->leftJoin('medical_area_translations as english', fn ($join) => $join
                ->on('english.medical_area_id', '=', 'medical_areas.id')->where('english.locale', 'en'))
            ->whereColumn('doctor_medical_area.doctor_id', 'doctors.id')
            ->selectRaw('COALESCE(spanish.name, english.name, medical_areas.slug)')
            ->orderBy('medical_areas.id')
            ->limit(1);
    }

    public function loadStaffDetails(Doctor $doctor): Doctor
    {
        return $doctor->load(['user', 'medicalAreas.translations', 'translations'])
            ->loadCount(['schedules as active_schedules_count' => fn ($query) => $query->where('is_active', true)]);
    }

    public function loadSchedule(Doctor $doctor, string $from): Doctor
    {
        return $doctor->load([
            'schedules' => fn ($query) => $query->where('is_active', true)->orderBy('day_of_week')->orderBy('start_time'),
            'unavailabilities' => fn ($query) => $query->where('ends_on', '>=', $from)->orderBy('starts_on'),
        ]);
    }

    public function calendarDoctors(array $filters, string $start, string $end): Collection
    {
        return $this->scheduleDoctorsQuery()
            ->with([
                'schedules' => fn ($query) => $query->where('is_active', true)->orderBy('start_time'),
                'unavailabilities' => fn ($query) => $query->where('starts_on', '<=', $end)->where('ends_on', '>=', $start),
            ])
            ->when($filters['doctor'] ?? null, fn (Builder $query, string $uuid) => $query->where('doctors.uuid', $uuid))
            ->when(isset($filters['medical_area']), fn (Builder $query) => $query->whereHas('medicalAreas', fn (Builder $areas) => $areas
                ->where('slug', $filters['medical_area'])->where('is_active', true)))
            ->get();
    }

    public function scheduleDoctorOptions(): Collection
    {
        return $this->scheduleDoctorsQuery()->with('user:id,first_name,last_name,profile_photo,email')->get();
    }

    public function findScheduleDoctor(string $uuid): ?Doctor
    {
        return $this->scheduleDoctorsQuery()->where('doctors.uuid', $uuid)
            ->with(['schedules' => fn ($query) => $query->where('is_active', true)->orderBy('start_time')])->first();
    }

    private function scheduleDoctorsQuery(): Builder
    {
        return Doctor::query()->select('doctors.*')
            ->join('users', fn ($join) => $join->on('users.id', '=', 'doctors.user_id')->whereNull('users.deleted_at'))
            ->where('doctors.is_active', true)->where('users.is_active', true)
            ->with(['user:id,first_name,last_name,profile_photo', 'medicalAreas' => fn ($query) => $query->where('is_active', true)->with('translations')])
            ->orderBy('users.first_name')->orderBy('users.last_name')->orderBy('doctors.id');
    }

    public function hasActiveScheduleForDay(Doctor $doctor, DayOfWeekEnum $day): bool
    {
        return $doctor->schedules()->where('day_of_week', $day->value)->where('is_active', true)->exists();
    }

    public function upcomingConfirmedDates(Doctor $doctor): Collection
    {
        return $doctor->appointments()->where('status', AppointmentStatusEnum::Confirmed->value)
            ->where('appointment_date', '>=', today()->toDateString())->select('appointment_date')->distinct()->orderBy('appointment_date')->get();
    }

    public function replaceScheduleForDay(Doctor $doctor, DayOfWeekEnum $day, array $ranges): void
    {
        $activeIds = [];

        foreach ($ranges as $range) {
            $schedule = $doctor->schedules()->withTrashed()->firstOrNew([
                'day_of_week' => $day->value,
                'start_time' => $range['start_time'].':00',
                'end_time' => $range['end_time'].':00',
            ]);
            $schedule->is_active = true;
            if ($schedule->trashed()) {
                $schedule->restore();
            } else {
                $schedule->save();
            }
            $activeIds[] = $schedule->id;
        }

        $doctor->schedules()->where('day_of_week', $day->value)->where('is_active', true)
            ->whereNotIn('id', $activeIds)->update(['is_active' => false]);
    }

    public function lockForManagement(Doctor $doctor): Doctor
    {
        return Doctor::query()->lockForUpdate()->findOrFail($doctor->id);
    }

    public function findForAccount(User $user, bool $lock = false): ?Doctor
    {
        return Doctor::withTrashed()->where('user_id', $user->id)
            ->when($lock, fn (Builder $query) => $query->lockForUpdate())
            ->first();
    }

    public function createForStaff(int $userId): Doctor
    {
        return Doctor::create(['user_id' => $userId, 'is_active' => true]);
    }

    public function updateProfile(Doctor $doctor, array $data): void
    {
        $doctor->update(Arr::only($data, ['consulting_room', 'phone_extension']));
    }

    public function syncMedicalAreas(Doctor $doctor, array $areaIds): void
    {
        $doctor->medicalAreas()->sync($areaIds);
    }

    public function medicalAreaIds(Doctor $doctor): array
    {
        return $doctor->medicalAreas()->withTrashed()->pluck('medical_areas.id')->all();
    }

    public function updateTranslation(Doctor $doctor, string $locale, array $data): void
    {
        $doctor->translations()->updateOrCreate(['locale' => $locale], $data);
    }

    public function updateStatus(Doctor $doctor, bool $active): void
    {
        $doctor->update(['is_active' => $active]);
    }

    /**
     * @return Builder<Doctor>
     */
    protected function publicQuery(): Builder
    {
        $query = Doctor::query();

        $query->select([
            'id',
            'uuid',
            'user_id',
            'consulting_room',
            'phone_extension',
        ])
            ->with([
                'user:id,first_name,last_name,profile_photo,gender',
                'translations:id,doctor_id,locale,title,professional_summary',
                'medicalAreas' => fn ($query) => $query
                    ->select(['medical_areas.id', 'slug'])
                    ->where('is_active', true)
                    ->with('translations:id,medical_area_id,locale,name'),
                'schedules' => fn ($query) => $query
                    ->select(['id', 'doctor_id', 'day_of_week'])
                    ->where('is_active', true),
            ])
            ->where('is_active', true)
            ->whereHas('user', fn ($query) => $query->where('is_active', true))
            ->orderBy('id');

        return $query;
    }

    /**
     * @return Collection<int, Doctor>
     */
    public function getPublicDirectory(): Collection
    {
        return $this->publicQuery()->get();
    }

    public function findPublicByUuid(string $uuid): Doctor
    {
        return $this->publicQuery()
            ->where('uuid', $uuid)
            ->firstOrFail();
    }

    /**
     * @return Collection<int, Doctor>
     */
    public function getAppointmentDirectory(?int $doctorId = null): Collection
    {
        return Doctor::query()
            ->select([
                'id',
                'uuid',
                'user_id',
                'consulting_room',
            ])
            ->with([
                'user:id,first_name,last_name,profile_photo',
                'medicalAreas' => fn ($query) => $query
                    ->select(['medical_areas.id', 'slug'])
                    ->where('is_active', true)
                    ->with('translations:id,medical_area_id,locale,name'),
                'schedules' => fn ($query) => $query
                    ->select(['id', 'doctor_id', 'day_of_week', 'start_time', 'end_time'])
                    ->where('is_active', true)
                    ->orderBy('start_time'),
                'unavailabilities:id,doctor_id,starts_on,ends_on',
            ])
            ->where('is_active', true)
            ->whereHas('user', fn ($query) => $query->where('is_active', true))
            ->whereHas('medicalAreas', fn ($query) => $query->where('is_active', true))
            ->whereHas('schedules', fn ($query) => $query->where('is_active', true))
            ->when($doctorId !== null, fn (Builder $query) => $query->whereKey($doctorId))
            ->orderBy('id')
            ->get();
    }

    public function findActiveForAppointment(string $uuid): ?Doctor
    {
        return $this->activeAppointmentDoctors(lock: true)->where('uuid', $uuid)->lockForUpdate()->first();
    }

    public function findActiveByIdForAppointment(int $doctorId): ?Doctor
    {
        return $this->activeAppointmentDoctors(lock: true)->whereKey($doctorId)->lockForUpdate()->first();
    }

    public function findForAvailability(string $uuid, string $start, string $end): ?Doctor
    {
        return $this->activeAppointmentDoctors()->where('uuid', $uuid)
            ->with(['unavailabilities' => fn ($query) => $query->where('starts_on', '<=', $end)->where('ends_on', '>=', $start)])
            ->first();
    }

    public function loadScheduleBetween(Doctor $doctor, string $start, string $end): Doctor
    {
        return $doctor->load([
            'schedules' => fn ($query) => $query->where('is_active', true),
            'unavailabilities' => fn ($query) => $query->where('starts_on', '<=', $end)->where('ends_on', '>=', $start),
        ]);
    }

    /** @return Builder<Doctor> */
    private function activeAppointmentDoctors(bool $lock = false): Builder
    {
        return Doctor::query()
            ->with([
                'user:id,first_name,last_name,profile_photo',
                'medicalAreas' => fn ($query) => $query
                    ->where('is_active', true),
                'schedules' => fn ($query) => $query
                    ->where('is_active', true)->when($lock, fn ($rows) => $rows->lockForUpdate()),
                'unavailabilities' => fn ($query) => $query->when($lock, fn ($rows) => $rows->lockForUpdate()),
            ])
            ->where('is_active', true)
            ->whereHas('user', fn ($query) => $query->where('is_active', true));
    }
}
