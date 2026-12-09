<?php

namespace Tests\Feature;

use App\Enums\DayOfWeekEnum;
use App\Models\Appointment;
use App\Models\Client;
use App\Models\Doctor;
use App\Models\DoctorSchedule;
use App\Models\DoctorUnavailability;
use App\Models\MedicalArea;
use App\Models\MedicalAreaTranslation;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StaffMonthlyScheduleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
        $this->travelTo(Carbon::parse('2026-12-07 04:00:00', 'America/Santo_Domingo'));
    }

    public function test_calendar_filters_and_counts_effective_availability_by_unique_doctor(): void
    {
        $staff = User::factory()->create()->assignRole('viewer');
        [$doctor, $area] = $this->doctor();
        [$other, $otherArea] = $this->doctor();
        $inactive = Doctor::factory()->for(User::factory())->create(['is_active' => false]);
        DoctorSchedule::factory()->for($inactive)->create(['day_of_week' => 'monday']);
        DoctorSchedule::factory()->for($doctor)->create(['day_of_week' => 'monday', 'start_time' => '14:00:00', 'end_time' => '16:00:00']);
        DoctorUnavailability::factory()->for($doctor)->create([
            'starts_on' => '2026-12-07', 'ends_on' => '2026-12-07', 'start_time' => '10:00:00', 'end_time' => '11:00:00', 'reason' => 'Personal',
        ]);
        DoctorUnavailability::factory()->for($doctor)->create([
            'starts_on' => '2026-12-07', 'ends_on' => '2026-12-07', 'start_time' => '10:30:00', 'end_time' => '11:30:00',
        ]);
        DoctorUnavailability::factory()->for($other)->create(['starts_on' => '2026-12-06', 'ends_on' => '2026-12-08']);

        $this->get(route('staff.schedules.index'))->assertRedirect(route('public.login'));
        $this->actingAs(User::factory()->create()->givePermissionTo('doctors.view'), 'staff')->get(route('staff.schedules.index'))->assertForbidden();
        $this->actingAs($staff, 'staff')->get(route('staff.schedules.index'))->assertInertia(fn (Assert $page) => $page
            ->component('Staff/Schedules/Index')->where('tab', 'calendar')->where('calendar.selected', '2026-12-07')
            ->where('doctorOptions', fn ($options) => $options->firstWhere('uuid', $doctor->uuid)['email'] === $doctor->user->email
                && $options->firstWhere('uuid', $inactive->uuid) === null)
            ->missing('doctorOptions.0.document')->missing('calendar.doctors.0.email')
            ->where('calendar.days.2026-12-07.consulting', 1)->where('calendar.days.2026-12-07.absent', 2)
            ->where('calendar.days.2026-12-14.consulting', 2)->where('calendar.days.2026-12-14.absent', 0)
            ->where('calendar.consulting.0.id', $doctor->uuid)
            ->where('calendar.consulting.0.ranges.1', ['start' => '11:30', 'end' => '12:00'])
            ->has('calendar.consulting.0.ranges', 3));

        $this->get(route('staff.schedules.index', ['month' => '2027-01', 'date' => '2027-01-04', 'doctor' => $doctor->uuid, 'medical_area' => $area->slug]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('calendar.month', '2027-01')->where('calendar.selected', '2027-01-04')
                ->where('calendar.days.2027-01-04.consulting', 1)->has('calendar.doctors', 1));
        $this->get(route('staff.schedules.index', ['doctor' => $doctor->uuid, 'medical_area' => $otherArea->slug]))
            ->assertInertia(fn (Assert $page) => $page->has('calendar.doctors', 0));
    }

    public function test_weekly_configuration_validates_ranges_and_reviews_affected_bookings(): void
    {
        $manager = User::factory()->create()->assignRole('administrator');
        [$doctor] = $this->doctor();
        $appointment = Appointment::factory()->for($doctor)->create(['appointment_date' => '2026-12-14', 'appointment_time' => '08:30']);
        $url = route('staff.schedules.weekly.update', $doctor->uuid);
        $preview = route('staff.schedules.weekly.preview', $doctor->uuid);
        $days = array_map(fn (DayOfWeekEnum $day) => ['day' => $day->value, 'enabled' => false, 'ranges' => []], DayOfWeekEnum::cases());
        $days[0]['enabled'] = true;
        $this->actingAs($manager, 'staff')->postJson($preview, ['days' => $days])->assertUnprocessable();

        $days[0]['ranges'] = [['start_time' => '09:00', 'end_time' => '12:00'], ['start_time' => '11:00', 'end_time' => '15:00']];
        $this->postJson($preview, ['days' => $days])->assertUnprocessable();
        $days[0]['ranges'][1]['start_time'] = '14:00';
        $data = ['days' => $days];
        $result = $this->postJson($preview, $data)->assertOk()->assertJsonPath('appointments.0.uuid', $appointment->uuid);
        $this->put($url, $data)->assertSessionHasErrors('schedule');
        $this->put($url, [...$data, 'confirmation' => $result->json('confirmation')])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(2, $doctor->schedules()->where('is_active', true)->count());
        $this->assertSame('confirmed', $appointment->refresh()->status);
    }

    public function test_absence_preview_preserves_existing_appointments_and_cancellation_restores_slots(): void
    {
        $staff = User::factory()->create()->assignRole('administrator');
        [$doctor, $area] = $this->doctor();
        $occupied = Appointment::factory()->for($doctor)->create(['appointment_date' => '2026-12-07', 'appointment_time' => '10:30']);
        $unaffected = Appointment::factory()->for($doctor)->create(['appointment_date' => '2026-12-07', 'appointment_time' => '11:30']);
        $data = ['doctor_uuid' => $doctor->uuid, 'type' => 'partial', 'starts_on' => '2026-12-07', 'start_time' => '10:00', 'end_time' => '11:00', 'reason' => 'Reunión'];
        $this->actingAs($staff, 'staff');
        $preview = $this->postJson(route('staff.schedules.absences.preview'), $data)->assertOk()->assertJsonCount(1, 'appointments')
            ->assertJsonPath('appointments.0.uuid', $occupied->uuid);
        $this->post(route('staff.schedules.absences.store'), [...$data, 'confirmation' => $preview->json('confirmation')])->assertSessionHasNoErrors();
        $absence = DoctorUnavailability::query()->sole();
        $this->get(route('staff.schedules.index', ['tab' => 'absences', 'status' => 'ongoing', 'doctor' => $doctor->uuid]))
            ->assertInertia(fn (Assert $page) => $page->where('absences.data.0.type', 'partial')->where('absences.data.0.reason', 'Reunión'));

        $availability = route('public.doctors.availability', ['doctor' => $doctor->uuid, 'month' => '2026-12']);
        $slots = $this->getJson($availability)->assertOk()->json('days.2026-12-07.slots');
        $this->assertSame(['08:00', '08:30', '09:00', '09:30', '11:00'], $slots);
        $this->assertSame('confirmed', $occupied->refresh()->status);
        $this->assertSame('confirmed', $unaffected->refresh()->status);

        $this->delete(route('staff.schedules.absences.destroy', $absence))->assertRedirect();
        $this->assertSoftDeleted($absence);
        $this->assertContains('10:00', $this->getJson($availability)->json('days.2026-12-07.slots'));

        $client = Client::factory()->create(['email_verified_at' => now()]);
        $booking = [
            'doctor_uuid' => $doctor->uuid, 'medical_area_slug' => $area->slug, 'appointment_for' => 'self', 'appointment_date' => '2026-12-07',
        ];
        $this->travelTo(Carbon::parse('2026-12-07 04:01:00', 'America/Santo_Domingo'));
        $this->actingAs($client, 'client')->post(route('client.appointments.store'), [...$booking, 'appointment_time' => '08:00'])->assertSessionHasErrors('appointment');
        $this->post(route('client.appointments.store'), [...$booking, 'appointment_time' => '10:30'])->assertSessionHasErrors('appointment');
        $this->post(route('client.appointments.store'), [...$booking, 'appointment_time' => '08:30'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('appointments', ['client_id' => $client->id, 'appointment_time' => '08:30:00']);
    }

    private function doctor(): array
    {
        $area = MedicalArea::factory()->create();
        $doctor = Doctor::factory()->for(User::factory())->hasAttached($area)->create();
        DoctorSchedule::factory()->for($doctor)->create(['day_of_week' => 'monday', 'start_time' => '08:00:00', 'end_time' => '12:00:00']);

        return [$doctor, $area];
    }

    public function test_full_day_absences_can_be_extended_to_a_period_and_found_in_history(): void
    {
        $manager = User::factory()->create()->assignRole('administrator');
        $reader = User::factory()->create()->assignRole('viewer');
        [$doctor] = $this->doctor();
        $store = route('staff.schedules.absences.store');
        $data = ['doctor_uuid' => $doctor->uuid, 'type' => 'day', 'starts_on' => '2026-12-14', 'reason' => 'Vacaciones'];

        $this->actingAs($reader, 'staff')->post($store, $data)->assertForbidden();
        $this->actingAs($manager, 'staff')->post($store, $data)->assertSessionHasNoErrors();
        $absence = DoctorUnavailability::query()->sole();
        $this->assertSame('2026-12-14', $absence->ends_on->toDateString());
        $this->get(route('staff.schedules.index', ['date' => '2026-12-14']))->assertInertia(fn (Assert $page) => $page
            ->where('calendar.days.2026-12-14.consulting', 0)->where('calendar.absent.0.total', true));

        $data = ['type' => 'period', 'starts_on' => '2026-12-14', 'ends_on' => '2026-12-21', 'reason' => 'Vacaciones'];
        $this->postJson(route('staff.schedules.absences.edit-preview', $absence), $data)->assertOk()->assertJsonCount(0, 'appointments');
        $this->put(route('staff.schedules.absences.update', $absence), $data)->assertSessionHasNoErrors();
        $this->getJson(route('public.doctors.availability.date', ['date' => '2026-12-21']))->assertExactJson(['doctors' => []]);
        $this->getJson(route('public.doctors.availability.date', ['date' => '2026-12-28']))->assertExactJson(['doctors' => [$doctor->uuid]]);

        $this->travelTo(Carbon::parse('2026-12-22', 'America/Santo_Domingo'));
        $this->get(route('staff.schedules.index', ['tab' => 'absences', 'status' => 'finished', 'date_from' => '2026-12-20', 'date_to' => '2026-12-22']))
            ->assertInertia(fn (Assert $page) => $page->where('absences.meta.total', 1)->where('absences.data.0.type', 'period'));
    }

    public function test_schedule_uses_spanish_even_when_the_application_uses_english(): void
    {
        app()->setLocale('en');
        $manager = User::factory()->create()->assignRole('administrator');
        [$doctor, $area] = $this->doctor();
        MedicalAreaTranslation::factory()->for($area)->create(['locale' => 'en', 'name' => 'Cardiology']);
        MedicalAreaTranslation::factory()->for($area)->create(['locale' => 'es', 'name' => 'Cardiología']);

        $this->actingAs($manager, 'staff')->get(route('staff.schedules.index'))->assertInertia(fn (Assert $page) => $page
            ->where('medicalAreas.0.name', 'Cardiología')->where('calendar.doctors.0.medicalAreas.0', 'Cardiología'));

        $data = ['doctor_uuid' => $doctor->uuid, 'type' => 'day', 'starts_on' => '2026-12-14'];
        $this->postJson(route('staff.schedules.absences.preview'), $data)
            ->assertUnprocessable()->assertJsonPath('errors.reason.0', 'Completa el campo motivo.');
        $this->post(route('staff.schedules.absences.store'), [...$data, 'reason' => 'Vacaciones'])
            ->assertRedirect()->assertSessionHas('status', 'Ausencia guardada.');
    }
}
