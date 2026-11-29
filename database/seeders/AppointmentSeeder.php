<?php

namespace Database\Seeders;

use App\Enums\AppointmentForEnum;
use App\Enums\AppointmentStatusEnum;
use App\Models\Appointment;
use App\Models\Client;
use App\Models\Doctor;
use App\Repositories\AppointmentRepository;
use App\Repositories\DoctorRepository;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

class AppointmentSeeder extends Seeder
{
    public function run(DoctorRepository $doctorRepository, AppointmentRepository $appointmentRepository): void
    {
        $doctors = $doctorRepository->getAppointmentDirectory();
        $clients = Client::query()->whereIn('email', ClientSeeder::emails())->where('is_active', true)->orderBy('id')->get();

        if ($doctors->isEmpty() || $clients->isEmpty()) {
            return;
        }

        $today = CarbonImmutable::today();

        DB::transaction(function () use ($clients, $doctors, $today, $appointmentRepository): void {
            foreach ($clients as $clientIndex => $client) {
                $thirdStatus = $clientIndex % 2 === 0 ? AppointmentStatusEnum::Cancelled : AppointmentStatusEnum::NoShow;
                $visits = [
                    [AppointmentStatusEnum::Confirmed, $today->addDay(), 1],
                    [AppointmentStatusEnum::Completed, $today->subWeek(), -1],
                    [$thirdStatus, $today->subWeeks(2), -1],
                ];

                foreach ($visits as $visitIndex => [$status, $startDate, $direction]) {
                    $uuid = Uuid::uuid5(Uuid::NAMESPACE_URL, "hospital-api/seed/appointments/{$client->email}/{$visitIndex}")->toString();

                    if (Appointment::withTrashed()->where('uuid', $uuid)->exists()) {
                        continue;
                    }

                    $doctor = $doctors[($clientIndex * count($visits) + $visitIndex) % $doctors->count()];
                    $date = $this->consultationDate($doctor, $startDate, $direction);

                    Appointment::query()->create([
                        'uuid' => $uuid,
                        'client_id' => $client->id,
                        'doctor_id' => $doctor->id,
                        'medical_area_id' => $doctor->medicalAreas->first()->id,
                        'appointment_for' => AppointmentForEnum::Self->value,
                        'appointment_date' => $date,
                        'turn_number' => $appointmentRepository->nextTurnNumber($doctor->id, $date),
                        'reason' => 'Consulta de seguimiento.',
                        'status' => $status->value,
                    ]);
                }
            }
        });
    }

    private function consultationDate(Doctor $doctor, CarbonImmutable $date, int $direction): string
    {
        $workingDays = $doctor->schedules->pluck('day_of_week')->all();

        while (! in_array(strtolower($date->format('l')), $workingDays, true)
            || $doctor->unavailabilities->contains(fn ($period): bool => $date->betweenIncluded($period->starts_on, $period->ends_on))) {
            $date = $date->addDays($direction);
        }

        return $date->toDateString();
    }
}
