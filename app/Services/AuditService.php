<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Client;
use App\Models\User;
use App\Repositories\AuditEventRepository;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class AuditService
{
    public const DISPLAY_TIMEZONE = 'America/Santo_Domingo';

    public function __construct(private readonly AuditEventRepository $events) {}

    public function list(array $filters): LengthAwarePaginator
    {
        $from = isset($filters['from'])
            ? CarbonImmutable::parse($filters['from'], self::DISPLAY_TIMEZONE)->startOfDay()->timezone(config('app.timezone'))->toDateTimeString()
            : null;
        $until = isset($filters['until'])
            ? CarbonImmutable::parse($filters['until'], self::DISPLAY_TIMEZONE)->addDay()->startOfDay()->timezone(config('app.timezone'))->toDateTimeString()
            : null;

        return $this->events->paginate($filters, $from, $until);
    }

    public function record(
        string $module,
        string $action,
        int $subjectId,
        string $label,
        Client|User|null $actor = null,
        array $details = [],
        bool $system = false,
    ): void {
        $actor ??= $system ? null : Auth::user();

        $this->events->create([
            'module' => $module,
            'action' => $action,
            'actor_type' => match (true) {
                $actor instanceof Client => 'client',
                $actor instanceof User => 'staff',
                $system => 'system',
                default => null,
            },
            'actor_id' => $actor?->id,
            'actor_name' => $actor ? $this->accountName($actor) : null,
            'subject_id' => $subjectId,
            'subject_label' => Str::limit($label, 255, ''),
            'details' => $details ?: null,
            'occurred_at' => now(),
        ]);
    }

    public function account(string $action, Client|User $account, Client|User|null $actor = null): void
    {
        $this->record($account instanceof Client ? 'clients' : 'users', $action, $account->id, $this->accountName($account), $actor);
    }

    public function appointment(string $action, Appointment $appointment, Client|User $actor, ?string $previousDate = null): void
    {
        $doctor = $this->events->doctorName($appointment->doctor_id);
        $label = "Cita #{$appointment->id}".($doctor ? " · {$doctor}" : '');
        $this->record('appointments', $action, $appointment->id, $label, $actor, array_filter([
            'doctor' => $doctor,
            'previous_date' => $previousDate,
            'appointment_date' => $appointment->appointment_date->toDateString(),
            'turn' => $appointment->turn_number,
        ], fn ($value) => $value !== null));
    }

    public function doctor(string $module, string $action, int $id, int $doctorId, ?User $actor = null, array $details = []): void
    {
        $doctor = $this->events->doctorName($doctorId);
        $this->record($module, $action, $id, $doctor ?? "Doctor #{$doctorId}", $actor, $details);
    }

    public function accountName(Client|User $account): string
    {
        return Str::limit(trim($account->first_name.' '.$account->last_name), 255, '');
    }
}
