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
        return DoctorUnavailability::query()
            ->with(['doctor' => fn ($query) => $query->withTrashed()->with('user')])
            ->when(isset($filters['doctor']), fn (Builder $query) => $query->whereHas('doctor', fn (Builder $doctor) => $doctor
                ->withTrashed()->where('uuid', $filters['doctor'])))
            ->when(isset($filters['date_from']), fn (Builder $query) => $query->where('ends_on', '>=', $filters['date_from']))
            ->when(isset($filters['date_to']), fn (Builder $query) => $query->where('starts_on', '<=', $filters['date_to']))
            ->when(isset($filters['status']), fn (Builder $query) => match ($filters['status']) {
                'scheduled' => $query->where('starts_on', '>', $today),
                'ongoing' => $query->where('starts_on', '<=', $today)->where('ends_on', '>=', $today),
                'finished' => $query->where('ends_on', '<', $today),
            })
            ->orderByDesc('starts_on')->orderByDesc('id')->paginate(12)->withQueryString();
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
