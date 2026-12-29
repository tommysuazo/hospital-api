<?php

namespace Tests\Feature;

use App\Enums\AppointmentForEnum;
use App\Enums\AppointmentHistoryEventEnum;
use App\Enums\AppointmentStatusEnum;
use App\Enums\DayOfWeekEnum;
use App\Models\Appointment;
use App\Models\Client;
use App\Models\Doctor;
use App\Models\DoctorSchedule;
use App\Models\MedicalArea;
use App\Models\MedicalAreaTranslation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class StaffAppointmentManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-18 09:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_only_authenticated_staff_can_access_appointment_management(): void
    {
        $this->get('/staff/appointments')->assertRedirect(route('public.login'));
        $this->post('/staff/appointments')->assertRedirect(route('public.login'));

        $client = Client::factory()->create(['email_verified_at' => now()]);

        $this->actingAs($client, 'client')
            ->get('/staff/appointments')
            ->assertRedirect(route('public.login'));
    }

    public function test_staff_without_a_role_can_filter_and_view_all_appointments(): void
    {
        [$doctor, $area] = $this->createAvailableDoctor();
        $doctor->user->forceFill(['profile_photo' => '/storage/doctor-photos/elena.webp'])->save();
        $doctor->update(['consulting_room' => '203']);
        $staff = User::factory()->create();
        $tommy = Client::factory()->create(['first_name' => 'Tommy', 'last_name' => 'Suazo']);
        $otherClient = Client::factory()->create();

        $appointment = Appointment::factory()->for($tommy)->create([
            'doctor_id' => $doctor->id,
            'medical_area_id' => $area->id,
            'appointment_date' => '2026-11-19',
            'status' => AppointmentStatusEnum::Confirmed->value,
        ]);
        Appointment::factory()->for($otherClient)->create([
            'doctor_id' => $doctor->id,
            'medical_area_id' => $area->id,
            'appointment_date' => '2026-11-26',
            'status' => AppointmentStatusEnum::Completed->value,
        ]);

        $index = route('staff.appointments.index', [
            'search' => 'Tommy',
            'doctor' => $doctor->uuid,
            'medical_area' => $area->slug,
            'status' => AppointmentStatusEnum::Confirmed->value,
            'date_from' => '2026-11-19',
            'date_to' => '2026-11-19',
        ]);
        $profile = route('staff.doctors.show', $doctor->uuid);

        $this->actingAs($staff, 'staff')->get($index)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Staff/Appointments/Index')
                ->where('appointments.total', 1)
                ->where('appointments.data.0.uuid', $appointment->uuid)
                ->where('appointments.data.0.client.name', 'Tommy Suazo')
                ->where('appointments.data.0.doctor.name', 'Elena Pérez')
                ->where('appointments.data.0.doctor.photo', '/storage/doctor-photos/elena.webp')
                ->where('appointments.data.0.doctor.room', '203')
                ->missing('appointments.data.0.doctor.email')
                ->missing('doctorProfileUrls.'.$doctor->uuid)
                ->where('filters.status', AppointmentStatusEnum::Confirmed->value));

        $this->get($profile)->assertForbidden();
        $staff->givePermissionTo(Permission::findOrCreate('doctors.view', 'web'));
        $this->get($index)->assertInertia(fn (Assert $page) => $page
            ->where('doctorProfileUrls.'.$doctor->uuid, $profile));
        $this->get($profile)->assertOk();

        $this->actingAs($staff, 'staff')
            ->get(route('staff.appointments.show', ['appointment' => $appointment->uuid]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Staff/Appointments/Show')
                ->where('appointment.uuid', $appointment->uuid)
                ->where('appointment.canManage', true));
    }

    public function test_staff_can_create_an_appointment_with_server_assigned_turn_and_history(): void
    {
        [$doctor, $area] = $this->createAvailableDoctor();
        $staff = User::factory()->create();
        $client = Client::factory()->create();

        Appointment::factory()->create([
            'doctor_id' => $doctor->id,
            'medical_area_id' => $area->id,
            'appointment_date' => '2026-11-19',
            'turn_number' => 4,
        ]);

        $response = $this->actingAs($staff, 'staff')->post(route('staff.appointments.store'), [
            'client_uuid' => $client->uuid,
            'doctor_uuid' => $doctor->uuid,
            'medical_area_slug' => $area->slug,
            'appointment_for' => AppointmentForEnum::Self->value,
            'appointment_date' => '2026-11-19',
            'reason' => 'Control administrativo.',
            'turn_number' => 99,
            'status' => AppointmentStatusEnum::Completed->value,
        ]);

        $appointment = Appointment::query()->where('client_id', $client->id)->sole();

        $response
            ->assertRedirect(route('staff.appointments.show', ['appointment' => $appointment->uuid]))
            ->assertSessionHas('status');
        $this->assertSame(5, $appointment->turn_number);
        $this->assertSame(AppointmentStatusEnum::Confirmed->value, $appointment->status);
        $this->assertDatabaseHas('appointment_histories', [
            'appointment_id' => $appointment->id,
            'event' => AppointmentHistoryEventEnum::Created->value,
            'actor_type' => $staff->getMorphClass(),
            'actor_id' => $staff->id,
        ]);
    }

    public function test_staff_can_sort_filtered_appointments_across_pages(): void
    {
        [$doctor, $area] = $this->createAvailableDoctor();
        $staff = User::factory()->create();
        $date = '2026-11-19';

        foreach (range(1, 13) as $turn) {
            $client = Client::factory()->create([
                'first_name' => sprintf('Paciente %02d', 14 - $turn),
                'last_name' => 'Santos',
            ]);
            Appointment::factory()->for($client)->for($doctor)->for($area)->create([
                'appointment_date' => $date,
                'turn_number' => $turn,
            ]);
        }
        Appointment::factory()->for($doctor)->for($area)->create([
            'appointment_date' => '2026-11-20',
            'turn_number' => 1,
        ]);

        $filters = ['search' => 'Santos', 'date_from' => $date, 'date_to' => $date];

        $this->actingAs($staff, 'staff')->get(route('staff.appointments.index', $filters))
            ->assertInertia(fn (Assert $page) => $page
                ->missing('filters.sort')
                ->where('appointments.data.0.turnNumber', 13));

        $sort = [...$filters, 'sort' => 'client', 'direction' => 'desc'];
        $this->get(route('staff.appointments.index', $sort))->assertInertia(fn (Assert $page) => $page
            ->where('filters.sort', 'client')
            ->where('filters.direction', 'desc')
            ->where('appointments.total', 13)
            ->where('appointments.lastPage', 2)
            ->has('appointments.data', 10)
            ->where('appointments.data.0.client.name', 'Paciente 13 Santos'));
        $this->get(route('staff.appointments.index', [...$sort, 'page' => 2]))->assertInertia(fn (Assert $page) => $page
            ->has('appointments.data', 3)
            ->where('appointments.data.0.client.name', 'Paciente 03 Santos')
            ->where('appointments.data.2.client.name', 'Paciente 01 Santos'));
        $this->get(route('staff.appointments.index', [...$sort, 'direction' => 'asc']))->assertInertia(fn (Assert $page) => $page
            ->where('appointments.data.0.client.name', 'Paciente 01 Santos'));
        $this->get(route('staff.appointments.index', [...$filters, 'sort' => 'date', 'direction' => 'asc']))
            ->assertInertia(fn (Assert $page) => $page->where('appointments.data.0.turnNumber', 1));
        $this->get(route('staff.appointments.index', ['sort' => 'actions', 'direction' => 'invalid']))
            ->assertSessionHasErrors(['sort', 'direction']);
    }

    public function test_staff_can_sort_appointments_by_doctor_area_and_status_labels(): void
    {
        [$doctor, $area] = $this->createAvailableDoctor();
        $staff = User::factory()->create();
        $otherDoctor = Doctor::factory()->for(User::factory()->state(['first_name' => 'Alba']))->create();
        $otherArea = MedicalArea::factory()->create(['slug' => 'a-radiologia']);
        MedicalAreaTranslation::factory()->for($otherArea)->create(['locale' => 'es', 'name' => 'Radiología']);

        $confirmed = Appointment::factory()->for($doctor)->for($area)->create([
            'status' => AppointmentStatusEnum::Confirmed->value,
        ]);
        $cancelled = Appointment::factory()->for($otherDoctor)->for($otherArea)->create([
            'status' => AppointmentStatusEnum::Cancelled->value,
        ]);

        $this->actingAs($staff, 'staff');
        foreach (['doctor' => $cancelled, 'medicalArea' => $confirmed, 'status' => $cancelled] as $sort => $first) {
            $this->get(route('staff.appointments.index', ['sort' => $sort, 'direction' => 'asc']))
                ->assertInertia(fn (Assert $page) => $page
                    ->where('appointments.total', 2)
                    ->where('appointments.data.0.uuid', $first->uuid));
        }
    }

    public function test_staff_can_only_reschedule_the_date_of_a_confirmed_appointment(): void
    {
        [$doctor, $area] = $this->createAvailableDoctor();
        $staff = User::factory()->create();
        $client = Client::factory()->create();
        $appointment = Appointment::factory()->for($client)->create([
            'doctor_id' => $doctor->id,
            'medical_area_id' => $area->id,
            'appointment_date' => '2026-11-19',
            'turn_number' => 2,
            'appointment_for' => AppointmentForEnum::Self->value,
            'reason' => 'Motivo original.',
        ]);
        Appointment::factory()->create([
            'doctor_id' => $doctor->id,
            'medical_area_id' => $area->id,
            'appointment_date' => '2026-11-26',
            'turn_number' => 4,
        ]);
        $otherDoctor = Doctor::factory()->for(User::factory())->create();
        $updateUrl = route('staff.appointments.update', ['appointment' => $appointment->uuid]);

        $this->actingAs($staff, 'staff')
            ->get(route('staff.appointments.edit', ['appointment' => $appointment->uuid]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Staff/Appointments/Form')
                ->where('appointment.doctor.uuid', $doctor->uuid)
                ->where('reschedulingDoctor.uuid', $doctor->uuid)
                ->missing('doctors'));

        $this->putJson($updateUrl, [
            'doctor_uuid' => $otherDoctor->uuid,
            'medical_area_slug' => 'another-area',
            'appointment_for' => AppointmentForEnum::Dependent->value,
            'reason' => 'Motivo distinto.',
            'appointment_date' => '2026-11-26',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['doctor_uuid', 'medical_area_slug', 'appointment_for', 'reason']);

        $this->put($updateUrl, ['appointment_date' => '2026-11-25'])
            ->assertSessionHasErrors(['appointment' => 'El doctor no ofrece consultas en la fecha seleccionada.']);
        $this->assertSame('2026-11-19', $appointment->refresh()->appointment_date->toDateString());
        $this->assertDatabaseCount('appointment_histories', 0);

        $this->put($updateUrl, ['appointment_date' => '2026-11-26'])
            ->assertRedirect(route('staff.appointments.show', ['appointment' => $appointment->uuid]));

        $appointment->refresh();
        $this->assertSame('2026-11-26', $appointment->appointment_date->toDateString());
        $this->assertSame(5, $appointment->turn_number);
        $this->assertSame($doctor->id, $appointment->doctor_id);
        $this->assertSame($area->id, $appointment->medical_area_id);
        $this->assertSame(AppointmentForEnum::Self->value, $appointment->appointment_for);
        $this->assertSame('Motivo original.', $appointment->reason);
        $this->assertDatabaseHas('appointment_histories', [
            'appointment_id' => $appointment->id,
            'event' => AppointmentHistoryEventEnum::Rescheduled->value,
            'actor_id' => $staff->id,
        ]);
    }

    public function test_staff_can_cancel_complete_or_mark_no_show_and_history_keeps_the_actor(): void
    {
        [$doctor, $area] = $this->createAvailableDoctor(DayOfWeekEnum::Wednesday);
        $staff = User::factory()->create();
        $appointments = collect([
            AppointmentStatusEnum::Cancelled,
            AppointmentStatusEnum::Completed,
            AppointmentStatusEnum::NoShow,
        ])->map(fn ($target, int $index) => Appointment::factory()->create([
            'doctor_id' => $doctor->id,
            'medical_area_id' => $area->id,
            'appointment_date' => '2026-11-18',
            'turn_number' => $index + 1,
            'status' => AppointmentStatusEnum::Confirmed->value,
        ]));

        $routes = ['cancel', 'complete', 'no-show'];

        foreach ($appointments as $index => $appointment) {
            $target = [AppointmentStatusEnum::Cancelled, AppointmentStatusEnum::Completed, AppointmentStatusEnum::NoShow][$index];
            $payload = $target === AppointmentStatusEnum::Cancelled ? ['note' => 'Paciente solicitó cancelación.'] : [];

            $this->actingAs($staff, 'staff')
                ->patch(route("staff.appointments.{$routes[$index]}", ['appointment' => $appointment->uuid]), $payload)
                ->assertRedirect(route('staff.appointments.show', ['appointment' => $appointment->uuid]));

            $this->assertDatabaseHas('appointments', ['id' => $appointment->id, 'status' => $target->value]);
            $this->assertDatabaseHas('appointment_histories', [
                'appointment_id' => $appointment->id,
                'event' => $target->value,
                'actor_id' => $staff->id,
            ]);
            $this->assertDatabaseHas('audit_events', [
                'module' => 'appointments',
                'action' => $target->value,
                'actor_type' => 'staff',
                'actor_id' => $staff->id,
                'subject_id' => $appointment->id,
                'subject_label' => "Cita #{$appointment->id} · {$doctor->user->first_name} {$doctor->user->last_name}",
            ]);
        }
    }

    public function test_future_appointments_cannot_be_completed_and_cancel_requires_a_reason(): void
    {
        $staff = User::factory()->create();
        $appointment = Appointment::factory()->create([
            'appointment_date' => '2026-11-19',
            'status' => AppointmentStatusEnum::Confirmed->value,
        ]);

        $this->actingAs($staff, 'staff')
            ->from(route('staff.appointments.show', ['appointment' => $appointment->uuid]))
            ->patch(route('staff.appointments.complete', ['appointment' => $appointment->uuid]))
            ->assertSessionHasErrors('appointment');

        $this->actingAs($staff, 'staff')
            ->from(route('staff.appointments.show', ['appointment' => $appointment->uuid]))
            ->patch(route('staff.appointments.cancel', ['appointment' => $appointment->uuid]))
            ->assertSessionHasErrors('note');

        $this->assertSame(AppointmentStatusEnum::Confirmed->value, $appointment->refresh()->status);
    }

    /** @return array{Doctor, MedicalArea} */
    private function createAvailableDoctor(DayOfWeekEnum $day = DayOfWeekEnum::Thursday): array
    {
        $doctorUser = User::factory()->create(['first_name' => 'Elena', 'last_name' => 'Pérez', 'is_active' => true]);
        $doctor = Doctor::factory()->for($doctorUser)->create(['is_active' => true]);
        $area = MedicalArea::factory()->create(['slug' => 'cardiologia', 'is_active' => true]);
        MedicalAreaTranslation::factory()->for($area, 'medicalArea')->create(['locale' => 'es', 'name' => 'Cardiología']);
        $doctor->medicalAreas()->attach($area);
        DoctorSchedule::factory()->for($doctor)->create([
            'day_of_week' => $day->value,
            'start_time' => '08:00:00',
            'end_time' => '12:00:00',
            'is_active' => true,
        ]);

        return [$doctor, $area];
    }
}
