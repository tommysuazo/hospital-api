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
            ->component('Staff/Schedules/Index')->missing('tab')->missing('absences')->where('calendar.selected', '2026-12-07')
            ->where('doctorOptions', fn ($options) => $options->firstWhere('uuid', $doctor->uuid)['email'] === $doctor->user->email
                && $options->firstWhere('uuid', $inactive->uuid) === null)
            ->missing('doctorOptions.0.document')->missing('calendar.doctors.0.email')
            ->where('calendar.days.2026-12-07.consulting', 1)->where('calendar.days.2026-12-07.absent', 2)
            ->where('calendar.days.2026-12-07.hasPartialAbsence', true)
            ->where('calendar.days.2026-12-14.consulting', 2)->where('calendar.days.2026-12-14.absent', 0)
            ->where('calendar.days.2026-12-14.hasPartialAbsence', false)
            ->where('calendar.consulting.0.id', $doctor->uuid)
            ->where('calendar.consulting.0.hasPartialAbsence', true)
            ->where('calendar.consulting.0.ranges.1', ['start' => '11:30', 'end' => '12:00'])
            ->has('calendar.consulting.0.ranges', 3));

        $this->get(route('staff.schedules.index', ['month' => '2027-01', 'date' => '2027-01-04', 'doctor' => $doctor->uuid, 'medical_area' => $area->slug]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('calendar.month', '2027-01')->where('calendar.selected', '2027-01-04')
                ->where('calendar.days.2027-01-04.consulting', 1)
                ->where('calendar.days.2027-01-04.hasPartialAbsence', false)->has('calendar.doctors', 1));
        $this->get(route('staff.schedules.index', ['doctor' => $doctor->uuid, 'medical_area' => $otherArea->slug]))
            ->assertInertia(fn (Assert $page) => $page->has('calendar.doctors', 0));
    }

    public function test_calendar_prioritizes_doctors_with_partially_reduced_consultation_hours(): void
    {
        $staff = User::factory()->create()->assignRole('administrator');
        [$regular] = $this->doctor();
        [$partial] = $this->doctor();
        [$fullyAbsent] = $this->doctor();
        $date = '2026-12-07';

        $absence = DoctorUnavailability::factory()->for($partial)->create([
            'starts_on' => $date, 'ends_on' => $date, 'start_time' => '08:00:00', 'end_time' => '10:00:00',
        ]);
        DoctorUnavailability::factory()->for($fullyAbsent)->create([
            'starts_on' => $date, 'ends_on' => $date, 'start_time' => '08:00:00', 'end_time' => '12:00:00',
        ]);
        DoctorUnavailability::factory()->for($regular)->create([
            'starts_on' => $date, 'ends_on' => $date, 'start_time' => '13:00:00', 'end_time' => '14:00:00',
        ]);

        $this->actingAs($staff, 'staff')->get(route('staff.schedules.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where("calendar.days.{$date}.hasPartialAbsence", true)
                ->where("calendar.days.{$date}.consulting", 2)
                ->where("calendar.days.{$date}.absent", 2)
                ->has('calendar.consulting', 2)
                ->where('calendar.consulting.0.id', $partial->uuid)
                ->where('calendar.consulting.0.hasPartialAbsence', true)
                ->where('calendar.consulting.0.ranges', [['start' => '10:00', 'end' => '12:00']])
                ->where('calendar.consulting.1.id', $regular->uuid)
                ->where('calendar.consulting.1.hasPartialAbsence', false));

        $this->get(route('staff.schedules.index', ['doctor' => $fullyAbsent->uuid]))
            ->assertInertia(fn (Assert $page) => $page
                ->where("calendar.days.{$date}.hasPartialAbsence", false)
                ->has('calendar.consulting', 0)->where('calendar.absent.0.total', true));

        $this->delete(route('staff.schedules.absences.destroy', $absence))->assertRedirect();
        $this->get(route('staff.schedules.index'))->assertInertia(fn (Assert $page) => $page
            ->where("calendar.days.{$date}.hasPartialAbsence", false)
            ->where("calendar.days.{$date}.consulting", 2)
            ->where("calendar.days.{$date}.absent", 1)
            ->where('calendar.consulting.0.hasPartialAbsence', false)
            ->where('calendar.consulting.1.hasPartialAbsence', false));
    }

    public function test_weekly_configuration_validates_ranges_and_reviews_affected_bookings(): void
    {
        $manager = User::factory()->create()->assignRole('administrator');
        [$doctor] = $this->doctor();
        $appointment = Appointment::factory()->for($doctor)->create(['appointment_date' => '2026-12-14']);
        $url = route('staff.schedules.weekly.update', $doctor->uuid);
        $preview = route('staff.schedules.weekly.preview', $doctor->uuid);
        $edit = route('staff.doctors.schedule.edit', $doctor->uuid);
        $detail = route('staff.doctors.show', $doctor->uuid).'#doctor-schedule';
        $this->actingAs(User::factory()->create()->assignRole('viewer'), 'staff')->get($edit)->assertForbidden();
        $this->actingAs($manager, 'staff')->get($edit)->assertInertia(fn (Assert $page) => $page
            ->component('Staff/Schedules/WeeklySchedule')->where('doctor.uuid', $doctor->uuid)
            ->where('doctor.schedule.0.startTime', '08:00')->where('backUrl', $detail));

        $days = array_map(fn (DayOfWeekEnum $day) => ['day' => $day->value, 'enabled' => false, 'ranges' => []], DayOfWeekEnum::cases());
        $days[0]['enabled'] = true;
        $this->actingAs($manager, 'staff')->postJson($preview, ['days' => $days])->assertUnprocessable()
            ->assertJsonValidationErrors('days.0.ranges');

        $days[0]['ranges'] = [['start_time' => '09:00', 'end_time' => '12:00'], ['start_time' => '08:00', 'end_time' => '10:00']];
        $this->postJson($preview, ['days' => $days])->assertUnprocessable()
            ->assertJsonValidationErrors('days.0.ranges.1.start_time')->assertJsonMissingValidationErrors('days.0.ranges.0.start_time');
        $this->put($url, ['days' => $days])->assertSessionHasErrors('days.0.ranges.1.start_time');
        $days[0]['ranges'][1]['end_time'] = '08:00';
        $this->postJson($preview, ['days' => $days])->assertUnprocessable()->assertJsonValidationErrors('days.0.ranges.1.end_time');

        $days[0]['ranges'][1]['start_time'] = '14:00';
        $days[0]['ranges'][1]['end_time'] = '14:30';
        $data = ['days' => $days];
        $result = $this->postJson($preview, $data)->assertOk()->assertJsonPath('appointments.0.uuid', $appointment->uuid);
        $this->put($url, $data)->assertSessionHasErrors('schedule');
        $this->put($url, [...$data, 'confirmation' => $result->json('confirmation')])->assertSessionHasNoErrors()->assertRedirect($detail);
        $this->assertSame(2, $doctor->schedules()->where('is_active', true)->count());
        $this->assertSame('confirmed', $appointment->refresh()->status);
    }

    public function test_same_day_turns_use_daily_capacity_and_cancelling_an_absence_restores_capacity(): void
    {
        $staff = User::factory()->create()->assignRole('administrator');
        [$doctor, $area] = $this->doctor();
        $existing = Appointment::factory()->count(5)->for($doctor)->for($area)->sequence(
            fn ($sequence) => ['appointment_date' => '2026-12-07', 'turn_number' => $sequence->index + 1],
        )->create();
        $data = ['doctor_uuid' => $doctor->uuid, 'type' => 'partial', 'starts_on' => '2026-12-07', 'start_time' => '10:00', 'end_time' => '11:00', 'reason' => 'Reunión'];
        $this->actingAs($staff, 'staff');
        $preview = $this->postJson(route('staff.schedules.absences.preview'), $data)->assertOk()->assertJsonCount(5, 'appointments')
            ->assertJsonPath('appointments.0.uuid', $existing->first()->uuid)->assertJsonMissingPath('appointments.0.time');
        $this->post(route('staff.schedules.absences.store'), [...$data, 'confirmation' => $preview->json('confirmation')])->assertSessionHasNoErrors();
        $absence = DoctorUnavailability::query()->sole();
        $this->get(route('staff.schedules.absences.index', ['status' => 'ongoing', 'doctor' => $doctor->uuid]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('absences.data.0.type', 'partial')->where('absences.data.0.doctor.email', $doctor->user->email)
                ->missing('absences.data.0.reason')->missing('absences.data.0.room'));
        $this->get(route('staff.schedules.absences.show', $absence))->assertInertia(fn (Assert $page) => $page
            ->component('Staff/Schedules/AbsenceShow')->where('absence.reason', 'Reunión')
            ->where('absence.room', $doctor->consulting_room)->where('canManage', true));

        $availability = route('public.doctors.availability', ['doctor' => $doctor->uuid, 'month' => '2026-12']);
        $this->assertSame(['confirmed'], $existing->fresh()->pluck('status')->unique()->values()->all());
        $client = Client::factory()->create(['email_verified_at' => now()]);
        $booking = [
            'doctor_uuid' => $doctor->uuid, 'medical_area_slug' => $area->slug, 'appointment_for' => 'self', 'appointment_date' => '2026-12-07',
        ];
        $this->travelTo(Carbon::parse('2026-12-07 09:00:00', 'America/Santo_Domingo'));
        $this->getJson($availability)->assertOk()->assertJsonPath('days.2026-12-07', ['status' => 'available']);
        $this->actingAs($client, 'client')->post(route('client.appointments.store'), $booking)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('appointments', [
            'client_id' => $client->id, 'doctor_id' => $doctor->id, 'appointment_date' => '2026-12-07', 'turn_number' => 6, 'status' => 'confirmed',
        ]);

        $nextClient = Client::factory()->create(['email_verified_at' => now()]);
        $this->getJson($availability)->assertJsonPath('days.2026-12-07.status', 'no-slots');
        $this->actingAs($nextClient, 'client')->post(route('client.appointments.store'), $booking)->assertSessionHasErrors('appointment');

        $this->actingAs($staff, 'staff')->delete(route('staff.schedules.absences.destroy', $absence))->assertRedirect();
        $this->assertSoftDeleted($absence);
        $this->getJson($availability)->assertJsonPath('days.2026-12-07.status', 'available');
        $this->actingAs($nextClient, 'client')->post(route('client.appointments.store'), $booking)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('appointments', [
            'client_id' => $nextClient->id, 'doctor_id' => $doctor->id, 'appointment_date' => '2026-12-07', 'turn_number' => 7, 'status' => 'confirmed',
        ]);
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
        $detail = route('staff.schedules.absences.show', $absence);
        $this->put(route('staff.schedules.absences.update', $absence), $data)->assertSessionHasNoErrors()->assertRedirect($detail);
        $this->getJson(route('public.doctors.availability.date', ['date' => '2026-12-21']))->assertExactJson(['doctors' => []]);
        $this->getJson(route('public.doctors.availability.date', ['date' => '2026-12-28']))->assertExactJson(['doctors' => [$doctor->uuid]]);

        $this->travelTo(Carbon::parse('2026-12-22', 'America/Santo_Domingo'));
        $this->get(route('staff.schedules.absences.index', ['status' => 'finished', 'date_from' => '2026-12-20', 'date_to' => '2026-12-22']))
            ->assertInertia(fn (Assert $page) => $page->where('absences.meta.total', 1)->where('absences.data.0.type', 'period'));

        $this->actingAs($reader, 'staff')->get($detail)->assertInertia(fn (Assert $page) => $page->where('canManage', false));
        $this->actingAs(User::factory()->create(), 'staff')->get($detail)->assertForbidden();
    }

    public function test_absence_sorting_uses_visible_values_across_pages_and_keeps_applied_filters(): void
    {
        $staff = User::factory()->create()->assignRole('viewer');
        $alice = Doctor::factory()->for(User::factory()->state(['first_name' => 'Ana']))->create();
        $zoe = Doctor::factory()->for(User::factory()->state(['first_name' => 'Zoe']))->create();
        DoctorUnavailability::factory()->count(12)->for($zoe)->create(['starts_on' => '2026-12-10', 'ends_on' => '2026-12-11']);
        $first = DoctorUnavailability::factory()->for($alice)->create(['starts_on' => '2026-12-05', 'ends_on' => '2026-12-05']);
        $partial = DoctorUnavailability::factory()->for($zoe)->create([
            'starts_on' => '2026-12-07', 'ends_on' => '2026-12-07', 'start_time' => '09:00', 'end_time' => '10:00',
        ]);
        $this->actingAs($staff, 'staff');

        foreach (['doctor' => $first, 'startsOn' => $first, 'endsOn' => $first, 'type' => $partial, 'time' => $partial, 'status' => $partial] as $column => $expected) {
            $this->get(route('staff.schedules.absences.index', ['sort' => $column, 'direction' => 'asc']))
                ->assertInertia(fn (Assert $page) => $page
                    ->where('filters.sort', $column)->where('filters.direction', 'asc')
                    ->where('absences.meta.total', 14)->has('absences.data', 10)
                    ->where('absences.data.0.id', $expected->id));
        }

        $this->get(route('staff.schedules.absences.index', ['sort' => 'doctor', 'direction' => 'desc', 'page' => 2]))
            ->assertInertia(fn (Assert $page) => $page->has('absences.data', 4)->where('absences.data.3.id', $first->id));
        $this->get(route('staff.schedules.absences.index', ['sort' => 'doctor', 'direction' => 'asc', 'status' => 'scheduled']))
            ->assertInertia(fn (Assert $page) => $page->where('absences.meta.total', 12)->where('absences.data.0.doctor.email', $zoe->user->email));

        foreach (['day' => $first, 'partial' => $partial] as $type => $expected) {
            $this->get(route('staff.schedules.absences.index', ['type' => $type]))
                ->assertInertia(fn (Assert $page) => $page
                    ->where('filters.type', $type)
                    ->where('absences.meta.total', 1)->where('absences.data.0.id', $expected->id));
        }

        DoctorUnavailability::factory()->for($zoe)->create(['starts_on' => '2026-12-12', 'ends_on' => '2026-12-13']);
        $this->get(route('staff.schedules.absences.index', [
            'type' => 'period', 'doctor' => $zoe->uuid, 'status' => 'scheduled', 'sort' => 'doctor', 'direction' => 'asc', 'page' => 2,
        ]))->assertInertia(fn (Assert $page) => $page
            ->where('filters.type', 'period')->where('filters.sort', 'doctor')
            ->where('absences.meta.total', 13)->where('absences.meta.current_page', 2)
            ->has('absences.data', 3)->where('absences.data.0.type', 'period'));

        $this->getJson(route('staff.schedules.absences.index', ['type' => 'unknown']))->assertJsonValidationErrors('type');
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

    public function test_absence_pages_and_calendar_edits_keep_the_doctor_and_return_to_the_expected_view(): void
    {
        $manager = User::factory()->create()->assignRole('administrator');
        [$doctor, $area] = $this->doctor();
        [$other] = $this->doctor();
        $absenceList = route('staff.schedules.absences.index');
        $create = route('staff.schedules.absences.create');
        $context = ['month' => '2026-12', 'date' => '2026-12-14', 'doctor' => $doctor->uuid, 'medical_area' => $area->slug];
        $calendar = route('staff.schedules.index', $context);

        $this->actingAs($manager, 'staff')->get($create)->assertInertia(fn (Assert $page) => $page
            ->component('Staff/Schedules/AbsenceEdit')->where('backUrl', $absenceList)->missing('absence'));
        $this->post(route('staff.schedules.absences.store'), [
            'doctor_uuid' => $doctor->uuid, 'type' => 'day', 'starts_on' => '2026-12-14', 'reason' => 'Reunión',
            'calendar' => $context,
        ])->assertSessionHasNoErrors()->assertRedirect($calendar);

        $absence = DoctorUnavailability::query()->sole();
        $detail = route('staff.schedules.absences.show', $absence);
        $edit = route('staff.schedules.absences.edit', $absence);
        $this->get($calendar)->assertInertia(fn (Assert $page) => $page
            ->where('calendar.absent.0.periods.0.id', $absence->id)->where('canManageAbsences', true));
        $this->get($edit)->assertInertia(fn (Assert $page) => $page
            ->component('Staff/Schedules/AbsenceEdit')->where('absence.id', $absence->id)
            ->where('absence.reason', 'Reunión')->where('backUrl', $detail)->missing('doctorOptions'));
        $this->getJson($edit)->assertOk()->assertJsonPath('absence.reason', 'Reunión');
        $this->getJson($detail)->assertOk()
            ->assertJsonPath('absence.id', $absence->id)
            ->assertJsonPath('absence.doctor.email', $doctor->user->email)
            ->assertJsonPath('absence.type', 'day')
            ->assertJsonPath('absence.startsOn', '2026-12-14')
            ->assertJsonPath('absence.reason', 'Reunión');

        $update = route('staff.schedules.absences.update', $absence);
        $data = ['type' => 'day', 'starts_on' => '2026-12-14', 'reason' => 'Motivo corregido', 'calendar' => $context];
        $this->put($update, [...$data, 'doctor_uuid' => $other->uuid])->assertSessionHasErrors('doctor_uuid');
        $this->put($update, $data)->assertSessionHasNoErrors()->assertRedirect($calendar);
        $this->assertEquals($doctor->id, $absence->refresh()->doctor_id);
        $this->assertSame('Motivo corregido', $absence->reason);

        $this->delete(route('staff.schedules.absences.destroy', $absence), ['calendar' => $context])->assertRedirect($calendar);
        $this->assertSoftDeleted($absence);
    }

    public function test_calendar_and_absence_permissions_are_independent(): void
    {
        $calendarReader = User::factory()->create()->givePermissionTo('doctors.view', 'doctor-schedules.view');
        $absenceReader = User::factory()->create()->givePermissionTo('doctors.view', 'doctor-unavailabilities.view');
        [$doctor] = $this->doctor();
        $absence = DoctorUnavailability::factory()->for($doctor)->create(['starts_on' => '2026-12-07', 'ends_on' => '2026-12-07']);
        $calendar = route('staff.schedules.index');
        $list = route('staff.schedules.absences.index');

        $this->actingAs($calendarReader, 'staff')->get($calendar)->assertInertia(fn (Assert $page) => $page
            ->where('auth.can_view_schedules', true)->where('auth.can_view_absences', false)
            ->where('canManageAbsences', false)->where('calendar.days.2026-12-07.absent', 1)
            ->missing('calendar.absent.0.periods.0.id')->missing('calendar.absent.0.periods.0.reason'));
        $this->get($list)->assertForbidden();
        $this->getJson(route('staff.schedules.absences.show', $absence))->assertForbidden();

        $this->actingAs($absenceReader, 'staff')->get($list)->assertInertia(fn (Assert $page) => $page
            ->component('Staff/Schedules/ScheduleAbsences')->where('auth.can_view_schedules', false)
            ->where('auth.can_view_absences', true)->where('canManage', false));
        $this->get($calendar)->assertForbidden();
        $this->getJson(route('staff.schedules.absences.show', $absence))->assertOk()
            ->assertJsonPath('absence.id', $absence->id);
        $this->get(route('staff.schedules.absences.create'))->assertForbidden();
        $this->getJson(route('staff.schedules.absences.edit', $absence))->assertForbidden();
    }
}
