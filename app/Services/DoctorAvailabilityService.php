<?php

namespace App\Services;

use App\Models\Appointment;
use Carbon\CarbonImmutable;

class DoctorAvailabilityService
{
    public const TIMEZONE = 'America/Santo_Domingo';

    public const SLOT_MINUTES = 30;

    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(self::TIMEZONE);
    }

    public function calendar(string $month): array
    {
        $first = CarbonImmutable::parse($month.'-01', self::TIMEZONE);
        $last = $first->endOfMonth();
        $start = $first->startOfWeek(CarbonImmutable::MONDAY);
        $end = $last->endOfWeek(CarbonImmutable::SUNDAY);
        $dates = [];

        for ($date = $start; $date->lte($end); $date = $date->addDay()) {
            $dates[] = $date->toDateString();
        }

        return ['month' => $month, 'start' => $start->toDateString(), 'end' => $end->toDateString(), 'dates' => $dates];
    }

    public function forDate(string $date, iterable $schedules, iterable $absences): array
    {
        $weekday = strtolower(CarbonImmutable::parse($date, self::TIMEZONE)->format('l'));
        $habitual = [];
        foreach ($schedules as $schedule) {
            if ($schedule['day_of_week'] === $weekday) {
                $start = $this->minutes($schedule['start_time']);
                $end = $this->minutes($schedule['end_time']);
                if ($start < $end) {
                    $habitual[] = [$start, $end];
                }
            }
        }
        $habitual = $this->merge($habitual);
        $blocked = [];
        $affected = [];

        foreach ($absences as $absence) {
            if ($date < (string) $this->dateValue($absence['starts_on']) || $date > (string) $this->dateValue($absence['ends_on'])) {
                continue;
            }
            $from = $absence['start_time'] ? $this->minutes($absence['start_time']) : 0;
            $to = $absence['end_time'] ? $this->minutes($absence['end_time']) : 1440;
            $affectedRanges = [];

            foreach ($habitual as [$start, $end]) {
                $intersection = [max($start, $from), min($end, $to)];
                if ($intersection[0] < $intersection[1]) {
                    $affectedRanges[] = $intersection;
                    $blocked[] = $intersection;
                }
            }

            if ($affectedRanges !== []) {
                $affected[] = [
                    'ranges' => $this->formatRanges($affectedRanges),
                    'time' => $absence['start_time'] ? $this->formatRanges([[$from, $to]])[0] : null,
                    'reason' => $absence['reason'],
                ];
            }
        }

        $blocked = $this->merge($blocked);
        $consultations = [];
        foreach ($habitual as [$start, $end]) {
            foreach ($blocked as [$from, $to]) {
                if ($from >= $end) {
                    break;
                }
                if ($to <= $start) {
                    continue;
                }
                if ($from > $start) {
                    $consultations[] = [$start, $from];
                }
                $start = max($start, $to);
            }
            if ($start < $end) {
                $consultations[] = [$start, $end];
            }
        }

        return [
            'habitual' => $this->formatRanges($habitual),
            'consultations' => $this->formatRanges($consultations),
            'absences' => $affected,
        ];
    }

    public function slots(array $ranges): array
    {
        $slots = [];
        foreach ($ranges as $range) {
            $start = (int) ceil($this->minutes($range['start']) / self::SLOT_MINUTES) * self::SLOT_MINUTES;
            $end = $this->minutes($range['end']);
            for ($time = $start; $time + self::SLOT_MINUTES <= $end; $time += self::SLOT_MINUTES) {
                $slots[] = $this->time($time);
            }
        }

        return $slots;
    }

    /** @param iterable<Appointment> $bookings */
    public function bookableSlots(string $date, array $ranges, iterable $bookings, CarbonImmutable $earliest): array
    {
        $occupied = [];
        $untimed = 0;
        foreach ($bookings as $booking) {
            if ($booking->appointment_time === null) {
                $untimed++;
            } else {
                $occupied[substr($booking->appointment_time, 0, 5)] = true;
            }
        }

        $unoccupied = array_values(array_filter($this->slots($ranges), fn (string $slot) => ! isset($occupied[$slot])));

        return array_values(array_filter(array_slice($unoccupied, $untimed), fn (string $slot) => CarbonImmutable::parse($date.' '.$slot, self::TIMEZONE)->gte($earliest)));
    }

    private function dateValue(mixed $date): string
    {
        return $date instanceof \DateTimeInterface ? $date->format('Y-m-d') : (string) $date;
    }

    private function minutes(string $time): int
    {
        return ((int) substr($time, 0, 2)) * 60 + (int) substr($time, 3, 2);
    }

    private function time(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    private function merge(array $ranges): array
    {
        sort($ranges);
        $merged = [];
        foreach ($ranges as [$start, $end]) {
            $last = array_key_last($merged);
            if ($last !== null && $start <= $merged[$last][1]) {
                $merged[$last][1] = max($merged[$last][1], $end);
            } else {
                $merged[] = [$start, $end];
            }
        }

        return $merged;
    }

    private function formatRanges(array $ranges): array
    {
        return array_map(fn (array $range) => ['start' => $this->time($range[0]), 'end' => $this->time($range[1])], $ranges);
    }
}
