<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatusEnum;
use App\Models\Appointment;
use App\Models\Client;
use Database\Seeders\AppointmentSeeder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AppointmentSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeded_clients_receive_three_appointments_with_valid_doctors_and_dates(): void
    {
        Storage::fake('local');
        $this->travelTo(now()->setDate(2026, 11, 29));
        config([
            'seeding.doctor_count' => 40,
            'seeding.super_admin' => [
                'first_name' => 'Super',
                'last_name' => 'Admin',
                'phone' => '8095564979',
                'email' => 'tommysuazoxd@gmail.com',
                'password' => 'password',
            ],
        ]);

        $this->seed(DatabaseSeeder::class);
        $this->seed(AppointmentSeeder::class);

        $this->assertDatabaseCount('clients', 10);
        $this->assertDatabaseCount('doctors', 40);
        $this->assertDatabaseCount('appointments', 30);

        foreach (AppointmentStatusEnum::cases() as $status) {
            $this->assertDatabaseHas('appointments', ['status' => $status->value]);
        }

        $clients = Client::query()->with([
            'appointments.doctor.medicalAreas',
            'appointments.doctor.schedules',
            'appointments.doctor.unavailabilities',
        ])->get();

        foreach ($clients as $client) {
            $this->assertCount(3, $client->appointments);
            $this->assertCount(3, $client->appointments->pluck('status')->unique());

            foreach ($client->appointments as $appointment) {
                $this->assertValidAppointment($appointment);
            }
        }
    }

    private function assertValidAppointment(Appointment $appointment): void
    {
        $doctor = $appointment->doctor;
        $date = $appointment->appointment_date;

        $this->assertContains($appointment->medical_area_id, $doctor->medicalAreas->modelKeys());
        $this->assertContains(strtolower($date->format('l')), $doctor->schedules->where('is_active', true)->pluck('day_of_week')->all());
        $this->assertFalse($doctor->unavailabilities->contains(fn ($period): bool => $date->betweenIncluded($period->starts_on, $period->ends_on)));
        $this->assertSame($appointment->status === AppointmentStatusEnum::Confirmed->value, $date->isAfter(today()));
    }
}
