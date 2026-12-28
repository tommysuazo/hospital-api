<?php

namespace App\Services;

use App\Enums\DayOfWeekEnum;
use App\Exceptions\KnownException;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\DoctorUnavailability;
use App\Repositories\AppointmentRepository;
use App\Repositories\DoctorRepository;
use App\Repositories\DoctorUnavailabilityRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StaffScheduleService
{
    public function __construct(
        private readonly DoctorAvailabilityService $availability,
        private readonly DoctorRepository $doctors,
        private readonly DoctorUnavailabilityRepository $absences,
        private readonly AppointmentRepository $appointments,
        private readonly AuditService $audit,
    ) {}

    public function monthly(array $filters, bool $showReasons): array
    {
        $today = DoctorAvailabilityService::now()->toDateString();
        $month = $filters['month'] ?? substr($filters['date'] ?? $today, 0, 7);
        $calendar = $this->availability->calendar($month);
        $selected = $filters['date'] ?? (str_starts_with($today, $month) ? $today : $month.'-01');
        if ($selected < $calendar['start'] || $selected > $calendar['end']) {
            $selected = $month.'-01';
        }

        $doctors = $this->doctors->calendarDoctors($filters, $calendar['start'], $calendar['end']);
        $consulting = [];
        $absent = [];
        $days = [];

        foreach ($calendar['dates'] as $date) {
            $days[$date] = ['consulting' => 0, 'absent' => 0, 'hasPartialAbsence' => false];
            foreach ($doctors as $doctor) {
                $availability = $this->availability->forDate($date, $doctor->schedules, $doctor->unavailabilities);
                if ($availability['consultations'] !== []) {
                    $hasPartialAbsence = $availability['absences'] !== [];
                    $days[$date]['consulting']++;
                    $days[$date]['hasPartialAbsence'] = $days[$date]['hasPartialAbsence'] || $hasPartialAbsence;
                    if ($date === $selected) {
                        $consulting[] = [
                            'id' => $doctor->uuid,
                            'ranges' => $availability['consultations'],
                            'hasPartialAbsence' => $hasPartialAbsence,
                        ];
                    }
                }
                if ($availability['absences'] !== []) {
                    $days[$date]['absent']++;
                    if ($date === $selected) {
                        $absent[] = [
                            'id' => $doctor->uuid,
                            'total' => $availability['consultations'] === [],
                            'periods' => array_map(function (array $item) use ($showReasons): array {
                                if (! $showReasons) {
                                    unset($item['id'], $item['reason']);
                                }

                                return $item;
                            }, $availability['absences']),
                        ];
                    }
                }
            }
        }

        usort($consulting, fn (array $a, array $b) => ($b['hasPartialAbsence'] <=> $a['hasPartialAbsence'])
            ?: ($a['ranges'][0]['start'] <=> $b['ranges'][0]['start']));

        return [
            'month' => $month,
            'today' => $today,
            'selected' => $selected,
            'days' => $days,
            'consulting' => $consulting,
            'absent' => $absent,
            'doctors' => $doctors->whereIn('uuid', [...array_column($consulting, 'id'), ...array_column($absent, 'id')])->values(),
        ];
    }

    public function selectedDoctor(?string $uuid): ?Doctor
    {
        return $uuid === null ? null : $this->doctors->findScheduleDoctor($uuid);
    }

    public function doctorCalendar(Doctor $doctor, string $month): array
    {
        $calendar = $this->availability->calendar($month);
        $doctor = $this->doctors->loadScheduleBetween($doctor, $calendar['start'], $calendar['end']);
        $days = [];
        foreach ($calendar['dates'] as $date) {
            $day = $this->availability->forDate($date, $doctor->schedules, $doctor->unavailabilities);
            $days[$date] = [
                'status' => $day['consultations'] !== [] ? 'available' : 'no-schedule',
                'absence' => $day['absences'] !== [],
            ];
        }

        return $days;
    }

    public function absences(array $filters): LengthAwarePaginator
    {
        return $this->absences->paginate($filters, DoctorAvailabilityService::now()->toDateString());
    }

    public function absenceDetails(DoctorUnavailability $absence): DoctorUnavailability
    {
        return $this->absences->loadStaffDetails($absence);
    }

    public function absenceDoctor(DoctorUnavailability $absence): ?Doctor
    {
        return $this->absences->doctor($absence);
    }

    public function previewWeekly(Doctor $doctor, array $days): array
    {
        $weekly = $this->weeklyRanges($days);
        $doctor = $this->doctors->loadSchedule($doctor, DoctorAvailabilityService::now()->toDateString());

        return $this->impact($doctor, $weekly, $doctor->unavailabilities, $weekly);
    }

    public function saveWeekly(Doctor $doctor, array $data): void
    {
        $weekly = $this->weeklyRanges($data['days']);
        DB::transaction(function () use ($doctor, $weekly, $data): void {
            $doctor = $this->doctors->loadSchedule($this->doctors->lockForManagement($doctor), DoctorAvailabilityService::now()->toDateString());
            $this->checkConfirmation(
                $this->impact($doctor, $weekly, $doctor->unavailabilities, $weekly),
                $data['confirmation'] ?? null,
            );

            $byDay = collect($weekly)->groupBy('day_of_week');
            foreach (DayOfWeekEnum::cases() as $day) {
                $this->doctors->replaceScheduleForDay($doctor, $day, $byDay->get($day->value, collect())->all());
            }
            $this->audit->doctor('doctor-schedules', 'updated', $doctor->id, $doctor->id, details: [
                'schedule' => array_map(fn (array $range) => implode(' ', [
                    $range['day_of_week'], $range['start_time'], '–', $range['end_time'],
                ]), $weekly),
            ]);
        });
    }

    public function previewAbsence(Doctor $doctor, array $data, ?DoctorUnavailability $existing = null): array
    {
        $doctor = $this->doctors->loadSchedule($doctor, DoctorAvailabilityService::now()->toDateString());

        return $this->absenceImpact($doctor, $this->absenceAttributes($data), $existing);
    }

    public function saveAbsence(Doctor $doctor, array $data, ?DoctorUnavailability $existing = null): void
    {
        $absence = $this->absenceAttributes($data);
        DB::transaction(function () use ($doctor, $data, $absence, $existing): void {
            $doctor = $this->doctors->loadSchedule($this->doctors->lockForManagement($doctor), DoctorAvailabilityService::now()->toDateString());
            $existing = $existing ? $this->absences->lock($existing) : null;
            $this->checkConfirmation($this->absenceImpact($doctor, $absence, $existing), $data['confirmation'] ?? null);

            if ($existing) {
                $this->absences->update($existing, $absence);
                $record = $existing;
            } else {
                $record = $this->absences->create($doctor, $absence);
            }

            $this->audit->doctor('doctor-unavailabilities', $existing ? 'updated' : 'created', $record->id, $doctor->id,
                details: array_intersect_key($absence, array_flip(['starts_on', 'ends_on', 'start_time', 'end_time'])));
        });
    }

    public function cancelAbsence(DoctorUnavailability $absence): void
    {
        DB::transaction(function () use ($absence): void {
            if ($doctor = $this->absenceDoctor($absence)) {
                $this->doctors->lockForManagement($doctor);
            }
            $absence = $this->absences->lock($absence);
            $this->absences->cancel($absence);
            $this->audit->doctor('doctor-unavailabilities', 'cancelled', $absence->id, $absence->doctor_id, details: [
                'starts_on' => $absence->starts_on->toDateString(),
                'ends_on' => $absence->ends_on->toDateString(),
                'start_time' => $absence->start_time,
                'end_time' => $absence->end_time,
            ]);
        });
    }

    private function absenceAttributes(array $data): array
    {
        return [
            'starts_on' => $data['starts_on'],
            'ends_on' => $data['type'] === 'period' ? $data['ends_on'] : $data['starts_on'],
            'start_time' => $data['type'] === 'partial' ? $data['start_time'] : null,
            'end_time' => $data['type'] === 'partial' ? $data['end_time'] : null,
            'reason' => $data['reason'],
        ];
    }

    private function absenceImpact(Doctor $doctor, array $absence, ?DoctorUnavailability $existing): array
    {
        $periods = $doctor->unavailabilities->reject(fn (DoctorUnavailability $period) => $period->is($existing))->all();
        $periods[] = $absence;

        return $this->impact($doctor, $doctor->schedules, $periods, [$existing?->id, $absence], $absence['ends_on']);
    }

    private function weeklyRanges(array $days): array
    {
        $rows = [];
        foreach ($days as $dayIndex => $day) {
            if (! $day['enabled']) {
                continue;
            }
            $ranges = $day['ranges'];
            $field = 'days.'.$dayIndex.'.ranges';
            if ($ranges === []) {
                throw ValidationException::withMessages([$field => __('schedules.validation.required_if', [], 'es')]);
            }
            uasort($ranges, fn (array $a, array $b) => $a['start_time'] <=> $b['start_time']);
            $lastEnd = '';
            $lastIndex = 0;
            foreach ($ranges as $rangeIndex => $range) {
                if ($range['start_time'] >= $range['end_time']) {
                    throw ValidationException::withMessages([$field.'.'.$rangeIndex.'.end_time' => __('schedules.range_end', [], 'es')]);
                }
                if ($range['start_time'] < $lastEnd) {
                    $conflictIndex = max($rangeIndex, $lastIndex);
                    throw ValidationException::withMessages([$field.'.'.$conflictIndex.'.start_time' => __('schedules.range_overlap', [], 'es')]);
                }
                $rows[] = ['day_of_week' => $day['day'], ...$range];
                $lastEnd = $range['end_time'];
                $lastIndex = $rangeIndex;
            }
        }

        return $rows;
    }

    private function impact(Doctor $doctor, iterable $schedules, iterable $absences, array $change, ?string $end = null): array
    {
        $appointments = $this->appointments->confirmedBetween($doctor->id, DoctorAvailabilityService::now()->toDateString(), $end);
        $affected = $appointments->groupBy(fn (Appointment $appointment) => $appointment->appointment_date->toDateString())
            ->flatMap(function (Collection $appointments, string $date) use ($doctor, $schedules, $absences): Collection {
                $old = $this->availability->forDate($date, $doctor->schedules, $doctor->unavailabilities);
                $new = $this->availability->forDate($date, $schedules, $absences);

                return $this->availability->dailyCapacity($new['consultations']) < $this->availability->dailyCapacity($old['consultations'])
                    ? $appointments
                    : collect();
            })->values();

        return [
            'appointments' => $affected,
            'confirmation' => $affected->isEmpty() ? null
                : hash_hmac('sha256', json_encode([$doctor->id, $change, $affected->pluck('uuid')], JSON_THROW_ON_ERROR), config('app.key')),
        ];
    }

    private function checkConfirmation(array $impact, ?string $confirmation): void
    {
        if ($impact['confirmation'] !== null && ! hash_equals($impact['confirmation'], $confirmation ?? '')) {
            throw new KnownException(__('schedules.review_affected', [], 'es'));
        }
    }
}
