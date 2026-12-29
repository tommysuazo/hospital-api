<?php

namespace App\Repositories;

use App\Models\Doctor;
use App\Models\DoctorUnavailability;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class DoctorUnavailabilityRepository
{
    public function paginate(array $filters, string $today): LengthAwarePaginator
    {
        $query = DoctorUnavailability::query()
            ->select('doctor_unavailabilities.*')
            ->with(['doctor' => fn ($query) => $query->withTrashed()->with('user:id,first_name,last_name,email,profile_photo')])
            ->when(isset($filters['doctor']), fn (Builder $query) => $query->whereHas('doctor', fn (Builder $doctor) => $doctor
                ->withTrashed()->where('uuid', $filters['doctor'])))
            ->when(isset($filters['type']), fn (Builder $query) => match ($filters['type']) {
                'day' => $query->whereNull('start_time')->whereColumn('starts_on', 'ends_on'),
                'period' => $query->whereNull('start_time')->whereColumn('starts_on', '<>', 'ends_on'),
                'partial' => $query->whereNotNull('start_time'),
            })
            ->when(isset($filters['date_from']), fn (Builder $query) => $query->where('ends_on', '>=', $filters['date_from']))
            ->when(isset($filters['date_to']), fn (Builder $query) => $query->where('starts_on', '<=', $filters['date_to']))
            ->when(isset($filters['status']), fn (Builder $query) => match ($filters['status']) {
                'scheduled' => $query->where('starts_on', '>', $today),
                'ongoing' => $query->where('starts_on', '<=', $today)->where('ends_on', '>=', $today),
                'finished' => $query->where('ends_on', '<', $today),
            });

        $direction = ($filters['direction'] ?? null) === 'desc' ? 'desc' : 'asc';
        match ($filters['sort'] ?? null) {
            'doctor' => $query->leftJoin('doctors', 'doctors.id', '=', 'doctor_unavailabilities.doctor_id')
                ->leftJoin('users', fn ($join) => $join->on('users.id', '=', 'doctors.user_id')->whereNull('users.deleted_at'))
                ->orderBy('users.first_name', $direction)->orderBy('users.last_name', $direction),
            'type' => $query->orderByRaw('CASE WHEN start_time IS NOT NULL THEN 1 WHEN starts_on = ends_on THEN 2 ELSE 3 END '.$direction),
            'startsOn' => $query->orderBy('starts_on', $direction),
            'endsOn' => $query->orderBy('ends_on', $direction),
            'time' => $query->orderByRaw('CASE WHEN start_time IS NULL THEN 1 ELSE 0 END')
                ->orderBy('start_time', $direction)->orderBy('end_time', $direction),
            'status' => $query->orderByRaw('CASE WHEN starts_on > ? THEN 3 WHEN ends_on < ? THEN 2 ELSE 1 END '.$direction, [$today, $today]),
            default => $query->orderByDesc('starts_on'),
        };

        return $query->orderByDesc('doctor_unavailabilities.id')->paginate(10)->withQueryString();
    }

    public function loadStaffDetails(DoctorUnavailability $absence): DoctorUnavailability
    {
        return $absence->load(['doctor' => fn ($query) => $query->withTrashed()->with('user:id,first_name,last_name,email,profile_photo')]);
    }

    public function create(Doctor $doctor, array $data): DoctorUnavailability
    {
        return $doctor->unavailabilities()->create($this->attributes($data));
    }

    public function update(DoctorUnavailability $absence, array $data): void
    {
        $absence->update($this->attributes($data));
    }

    public function lock(DoctorUnavailability $absence): DoctorUnavailability
    {
        return DoctorUnavailability::query()->lockForUpdate()->findOrFail($absence->id);
    }

    public function doctor(DoctorUnavailability $absence): ?Doctor
    {
        return $absence->doctor()->first();
    }

    public function cancel(DoctorUnavailability $absence): void
    {
        $absence->delete();
    }

    private function attributes(array $data): array
    {
        return [
            'starts_on' => $data['starts_on'],
            'ends_on' => $data['ends_on'],
            'start_time' => $data['start_time'],
            'end_time' => $data['end_time'],
            'reason' => $data['reason'],
        ];
    }
}
