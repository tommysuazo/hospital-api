<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            $this->importClientAccounts();
            $this->importAppointmentHistory();
            $this->importMedicalResultHistory();
        });
    }

    public function down(): void
    {
        DB::table('audit_events')->where('historical', true)->delete();
    }

    private function importClientAccounts(): void
    {
        DB::table('clients')->select('id', 'first_name', 'last_name', 'created_at')
            ->whereNotNull('created_at')->chunkById(250, function ($clients): void {
                DB::table('audit_events')->insert($clients->map(fn ($client) => $this->event(
                    'clients', 'created', $client->id, $this->name($client->first_name, $client->last_name) ?? "Cliente #{$client->id}", $client->created_at,
                ))->all());
            });
    }

    private function importAppointmentHistory(): void
    {
        DB::table('appointment_histories as history')
            ->join('appointments as appointment', 'appointment.id', '=', 'history.appointment_id')
            ->leftJoin('doctors as doctor', 'doctor.id', '=', 'appointment.doctor_id')
            ->leftJoin('users as doctor_user', 'doctor_user.id', '=', 'doctor.user_id')
            ->leftJoin('users as staff', fn ($join) => $join->on('staff.id', '=', 'history.actor_id')->where('history.actor_type', 'App\\Models\\User'))
            ->leftJoin('clients as client', fn ($join) => $join->on('client.id', '=', 'history.actor_id')->where('history.actor_type', 'App\\Models\\Client'))
            ->select('history.*', 'doctor_user.first_name as doctor_first', 'doctor_user.last_name as doctor_last',
                'staff.first_name as staff_first', 'staff.last_name as staff_last',
                'client.first_name as client_first', 'client.last_name as client_last')
            ->chunkById(250, function ($histories): void {
                DB::table('audit_events')->insert($histories->map(function ($history) {
                    $doctor = $this->name($history->doctor_first, $history->doctor_last);
                    $staff = $history->actor_type === 'App\\Models\\User';
                    $client = $history->actor_type === 'App\\Models\\Client';
                    $actorType = $staff ? 'staff' : ($client ? 'client' : null);
                    $actor = $staff
                        ? $this->name($history->staff_first, $history->staff_last)
                        : $this->name($history->client_first, $history->client_last);
                    $old = json_decode($history->old_values ?? '{}', true) ?: [];
                    $new = json_decode($history->new_values ?? '{}', true) ?: [];

                    return $this->event('appointments', $history->event, $history->appointment_id,
                        "Cita #{$history->appointment_id}".($doctor ? " · {$doctor}" : ''), $history->created_at,
                        $actorType, $actorType ? $history->actor_id : null, $actor, array_filter([
                            'doctor' => $doctor,
                            'previous_date' => $old['appointment_date'] ?? null,
                            'appointment_date' => $new['appointment_date'] ?? null,
                            'turn' => $new['turn_number'] ?? null,
                        ], fn ($value) => $value !== null));
                })->all());
            }, 'history.id', 'id');
    }

    private function importMedicalResultHistory(): void
    {
        foreach ([
            ['created', 'created_at', 'created_by'],
            ['published', 'published_at', 'published_by'],
            ['withdrawn', 'withdrawn_at', 'withdrawn_by'],
        ] as [$action, $date, $actor]) {
            DB::table('medical_results as result')->leftJoin('users as staff', 'staff.id', '=', "result.{$actor}")
                ->whereNotNull("result.{$date}")
                ->select('result.id', "result.{$date} as occurred_at", "result.{$actor} as actor_id", 'staff.first_name', 'staff.last_name')
                ->chunkById(250, function ($results) use ($action): void {
                    DB::table('audit_events')->insert($results->map(fn ($result) => $this->event(
                        'medical-results', $action, $result->id, "Resultado #{$result->id}", $result->occurred_at,
                        $result->actor_id === null ? null : 'staff', $result->actor_id, $this->name($result->first_name, $result->last_name),
                    ))->all());
                }, 'result.id', 'id');
        }
    }

    private function event(
        string $module, string $action, int $id, string $label, string $date,
        ?string $actorType = null, ?int $actorId = null, ?string $actorName = null, array $details = [],
    ): array {
        return [
            'module' => $module,
            'action' => $action,
            'subject_id' => $id,
            'subject_label' => Str::limit($label, 255, ''),
            'occurred_at' => $date,
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'actor_name' => $actorName,
            'details' => $details ? json_encode($details, JSON_THROW_ON_ERROR) : null,
            'historical' => true,
        ];
    }

    private function name(?string $first, ?string $last): ?string
    {
        return Str::limit(trim($first.' '.$last), 255, '') ?: null;
    }
};
