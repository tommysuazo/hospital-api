<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatusEnum;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\DoctorSchedule;
use App\Models\DoctorUnavailability;
use App\Models\MedicalArea;
use App\Models\MedicalAreaTranslation;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StaffDoctorManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);
    }

    public function test_staff_can_view_the_schedule_and_only_schedule_managers_can_change_it(): void
    {
        $doctor = Doctor::factory()->for(User::factory())->create();
        $monday = DoctorSchedule::factory()->for($doctor)->create(['day_of_week' => 'monday', 'start_time' => '08:00:00', 'end_time' => '12:00:00']);
        $wednesday = DoctorSchedule::factory()->for($doctor)->create(['day_of_week' => 'wednesday']);
        $oldRange = DoctorSchedule::factory()->for($doctor)->create(['day_of_week' => 'monday', 'start_time' => '14:00:00', 'end_time' => '18:00:00']);
        $oldRange->delete();
        $period = DoctorUnavailability::factory()->for($doctor)->create([
            'starts_on' => today()->addDay(), 'ends_on' => today()->addDays(2), 'reason' => 'Motivo privado',
        ]);
        $show = route('staff.doctors.show', $doctor->uuid);
        $update = route('staff.doctors.schedule.update', $doctor->uuid);
        $ranges = [['start_time' => '09:00', 'end_time' => '12:00'], ['start_time' => '14:00', 'end_time' => '18:00']];

        $viewer = User::factory()->create()->assignRole('viewer');
        $doctorViewer = User::factory()->create()->givePermissionTo('doctors.view');
        $manager = User::factory()->create()->assignRole('administrator');

        $this->actingAs($doctorViewer, 'staff')->get($show)->assertInertia(fn (Assert $page) => $page->where('schedule', null));
        $this->actingAs($viewer, 'staff')->get($show)->assertInertia(fn (Assert $page) => $page
            ->where('canManageSchedule', false)->has('schedule.ranges', 2)
            ->where('schedule.ranges.0.startTime', '08:00')
            ->where('schedule.unavailabilities.0.startsOn', $period->starts_on->toDateString())
            ->missing('schedule.unavailabilities.0.reason'));
        $this->put($update, ['day' => 'monday', 'ranges' => $ranges])->assertForbidden();

        $this->actingAs($manager, 'staff')->put($update, ['day' => 'monday', 'ranges' => $ranges])
            ->assertSessionHasNoErrors()->assertRedirect($show);
        $this->get($show)->assertInertia(fn (Assert $page) => $page
            ->where('canManageSchedule', true)->has('schedule.ranges', 3)
            ->where('schedule.ranges.0.startTime', '09:00')->where('schedule.ranges.1.startTime', '14:00'));
        $this->assertFalse($monday->refresh()->is_active);
        $this->assertTrue($wednesday->refresh()->is_active);
        $this->assertDatabaseHas('doctor_schedules', ['id' => $oldRange->id, 'deleted_at' => null, 'is_active' => true]);
        $this->put($update, ['day' => 'monday', 'ranges' => $ranges])->assertSessionHasNoErrors();
        $this->assertSame(4, $doctor->schedules()->withTrashed()->count());
    }

    public function test_overlapping_ranges_and_removing_a_day_with_confirmed_appointments_are_rejected(): void
    {
        $admin = User::factory()->create()->assignRole('administrator');
        $doctor = Doctor::factory()->for(User::factory())->create();
        $schedule = DoctorSchedule::factory()->for($doctor)->create(['day_of_week' => 'monday']);
        $appointment = Appointment::factory()->for($doctor)->create(['appointment_date' => today()->next('Monday')]);
        $url = route('staff.doctors.schedule.update', $doctor->uuid);

        $this->actingAs($admin, 'staff')->put($url, ['day' => 'monday', 'ranges' => [['start_time' => '25:00', 'end_time' => '12:00']]])
            ->assertSessionHasErrors('ranges.0.start_time');
        $this->put($url, ['day' => 'monday', 'ranges' => [['start_time' => '12:00', 'end_time' => '10:00']]])
            ->assertSessionHasErrors('schedule');
        $this->put($url, ['day' => 'monday', 'ranges' => [
            ['start_time' => '08:00', 'end_time' => '12:00'], ['start_time' => '11:00', 'end_time' => '14:00'],
        ]])->assertSessionHasErrors('schedule');
        $this->put($url, ['day' => 'monday', 'ranges' => []])->assertSessionHasErrors('schedule');
        $this->assertTrue($schedule->refresh()->is_active);
        $this->assertSame(AppointmentStatusEnum::Confirmed->value, $appointment->refresh()->status);

        $appointment->update(['status' => AppointmentStatusEnum::Cancelled->value]);
        $this->put($url, ['day' => 'monday', 'ranges' => []])->assertSessionHasNoErrors();
        $this->assertFalse($schedule->refresh()->is_active);
    }

    public function test_staff_can_search_a_doctor_by_full_name_and_view_a_suspended_profile(): void
    {
        $viewer = User::factory()->create()->assignRole('viewer');
        $doctor = Doctor::factory()->for(User::factory()->state([
            'first_name' => 'María', 'last_name' => 'Rodríguez',
        ]))->create(['is_active' => false]);
        Doctor::factory()->for(User::factory())->create();
        Doctor::factory()->create();

        $this->actingAs(User::factory()->create(), 'staff')->get(route('staff.doctors.index'))->assertForbidden();
        $this->actingAs($viewer, 'staff')->get(route('staff.doctors.index', [
            'search' => 'María Rodríguez', 'status' => 'suspended',
        ]))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Staff/Doctors/Index')
            ->where('auth.can_view_doctors', true)
            ->where('canCreate', false)
            ->where('actions.'.$doctor->uuid.'.canView', true)
            ->where('doctors.meta.total', 1)
            ->where('doctors.data.0.name', 'María Rodríguez')
            ->where('doctors.data.0.isActive', false)
            ->missing('doctors.data.0.password'));

        $this->get(route('staff.doctors.show', $doctor->uuid))->assertInertia(fn (Assert $page) => $page
            ->component('Staff/Doctors/Show')
            ->where('doctor.isActive', false)
            ->where('canEdit', false));
        $this->get(route('staff.doctors.create'))->assertForbidden();
        $this->get(route('staff.doctors.edit', $doctor->uuid))->assertForbidden();
        $this->put(route('staff.doctors.update', $doctor->uuid), ['consulting_room' => 'B-03'])->assertForbidden();
        $this->patch(route('staff.doctors.status.update', $doctor->uuid), ['is_active' => true])->assertForbidden();
    }

    public function test_administrator_can_create_and_edit_a_doctor_without_changing_the_linked_credentials(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create()->assignRole('administrator');
        $area = MedicalArea::factory()->create();
        $replacementArea = MedicalArea::factory()->create();
        $inactiveArea = MedicalArea::factory()->create(['is_active' => false]);
        $data = [
            'first_name' => 'Julia',
            'last_name' => 'Ramos',
            'gender' => 'female',
            'email' => 'JULIA@example.test',
            'password' => 'initial-password',
            'password_confirmation' => 'initial-password',
            'consulting_room' => 'A-12',
            'phone_extension' => '152',
            'medical_area_ids' => [$area->id],
            'titles' => ['es' => 'Especialista en medicina interna', 'en' => 'Internal medicine specialist'],
            'summaries' => ['es' => 'Resumen en español'],
        ];

        $this->actingAs($admin, 'staff')->get(route('staff.doctors.create'))
            ->assertInertia(fn (Assert $page) => $page->component('Staff/Users/Form')->has('medicalAreas', 2)
                ->where('fixedRoleId', Role::findByName('doctor', 'web')->id)
                ->has('roles', 1)->where('roles.0.label', 'Doctor')
                ->where('canEditDoctorProfile', true)
                ->where('submitUrl', route('staff.doctors.store'))
                ->where('backUrl', route('staff.doctors.index')));
        $this->post(route('staff.doctors.store'), [...$data, 'password_confirmation' => 'wrong'])
            ->assertSessionHasErrors('password');
        $this->assertDatabaseCount('doctors', 0);

        $this->post(route('staff.doctors.store'), [...$data, 'photo' => $this->photo()])
            ->assertSessionHasNoErrors()->assertRedirect();

        $doctor = Doctor::query()->sole();
        $url = route('staff.doctors.show', $doctor->uuid);
        $oldPhoto = substr($doctor->user->profile_photo, strlen('/storage/'));
        Storage::disk('public')->assertExists($oldPhoto);
        $this->assertSame('julia@example.test', $doctor->user->email);
        $this->assertTrue(Hash::check('initial-password', $doctor->user->password));
        $this->assertTrue($doctor->user->hasRole('doctor'));
        $this->assertSame([$area->id], $doctor->medicalAreas()->pluck('medical_areas.id')->all());

        $doctor->medicalAreas()->attach($inactiveArea);
        $this->post(route('staff.doctors.store'), $data)->assertSessionHasErrors('email');
        $this->get(route('staff.doctors.edit', $doctor->uuid))->assertInertia(fn (Assert $page) => $page
            ->component('Staff/Doctors/Form')
            ->has('medicalAreas', 2)
            ->where('medicalAreas', fn ($areas) => $areas->every('isActive'))
            ->where('doctor.titles.es', 'Especialista en medicina interna')
            ->where('doctor.summaries.es', 'Resumen en español'));
        $this->put(route('staff.doctors.update', $doctor->uuid), ['medical_area_ids' => [$inactiveArea->id]])
            ->assertSessionHasErrors('medical_area_ids.0');

        $this->post(route('staff.doctors.update', $doctor->uuid), [
            '_method' => 'put',
            'first_name' => 'Juliana',
            'email' => 'edited@example.test',
            'password' => 'other-password',
            'consulting_room' => 'B-22',
            'medical_area_ids' => [$replacementArea->id],
            'titles' => ['es' => 'Medicina interna'],
            'photo' => $this->photo(),
        ])->assertSessionHasNoErrors()->assertRedirect($url);

        $doctor->refresh();
        Storage::disk('public')->assertMissing($oldPhoto);
        Storage::disk('public')->assertExists(substr($doctor->user->profile_photo, strlen('/storage/')));
        $this->assertSame('julia@example.test', $doctor->user->email);
        $this->assertTrue(Hash::check('initial-password', $doctor->user->password));
        $this->assertEqualsCanonicalizing([$replacementArea->id, $inactiveArea->id], $doctor->medicalAreas()->pluck('medical_areas.id')->all());
        $this->get($url)->assertInertia(fn (Assert $page) => $page
            ->where('doctor.name', 'Juliana Ramos')
            ->where('doctor.photo', $doctor->user->profile_photo)
            ->where('doctor.room', 'B-22')
            ->where('doctor.titles.es', 'Medicina interna')
            ->where('doctor.titles.en', 'Internal medicine specialist'));
        $this->get(route('public.doctors.show', $doctor->uuid))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('doctor.photo', $doctor->user->profile_photo));
    }

    public function test_doctor_creation_keeps_the_fixed_role_and_the_existing_create_permission(): void
    {
        $creator = User::factory()->create()->givePermissionTo('doctors.create');
        $superAdminRole = Role::findByName('super-admin', 'web');
        $area = MedicalArea::factory()->create();

        $this->actingAs($creator, 'staff')->get(route('staff.users.create'))->assertForbidden();
        $this->get(route('staff.doctors.create'))->assertOk();
        $this->post(route('staff.doctors.store'), [
            'first_name' => 'Paola',
            'last_name' => 'López',
            'gender' => 'female',
            'email' => 'paola@example.test',
            'password' => 'initial-password',
            'password_confirmation' => 'initial-password',
            'role_id' => $superAdminRole->id,
            'doctor_profile' => [
                'consulting_room' => 'A-12',
                'medical_area_ids' => [$area->id],
            ],
        ])->assertSessionHasNoErrors()->assertRedirect(route('staff.dashboard'));

        $doctor = Doctor::query()->sole();
        $this->assertSame(['doctor'], $doctor->user->getRoleNames()->all());
        $this->assertSame('A-12', $doctor->consulting_room);
        $this->assertSame([$area->id], $doctor->medicalAreas()->pluck('medical_areas.id')->all());
    }

    public function test_staff_can_filter_doctors_by_area_and_availability_on_a_date(): void
    {
        $staff = User::factory()->create()->assignRole('viewer');
        $area = MedicalArea::factory()->create();
        $otherArea = MedicalArea::factory()->create();
        $date = now()->addWeek()->startOfWeek();
        $schedule = ['day_of_week' => 'monday', 'is_active' => true];

        $available = Doctor::factory()->for(User::factory())->hasAttached($area)->create();
        DoctorSchedule::factory()->for($available)->create($schedule);

        $onLeave = Doctor::factory()->for(User::factory())->hasAttached($area)->create();
        DoctorSchedule::factory()->for($onLeave)->create($schedule);
        DoctorUnavailability::factory()->for($onLeave)->create([
            'starts_on' => $date->toDateString(),
            'ends_on' => $date->copy()->addDay()->toDateString(),
        ]);

        $withoutSchedule = Doctor::factory()->for(User::factory())->hasAttached($area)->create();
        DoctorSchedule::factory()->for($withoutSchedule)->create([...$schedule, 'is_active' => false]);
        DoctorSchedule::factory()->for($withoutSchedule)->create(['day_of_week' => 'tuesday', 'is_active' => true]);

        $suspended = Doctor::factory()->for(User::factory())->hasAttached($area)->create(['is_active' => false]);
        DoctorSchedule::factory()->for($suspended)->create($schedule);

        $otherDoctor = Doctor::factory()->for(User::factory())->hasAttached($otherArea)->create();
        DoctorSchedule::factory()->for($otherDoctor)->create($schedule);

        $this->actingAs($staff, 'staff')->get(route('staff.doctors.index', ['medical_area' => $area->slug]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.medical_area', $area->slug)
                ->has('medicalAreas', 2)
                ->where('doctors.meta.total', 4));

        $this->get(route('staff.doctors.index', ['available_on' => $date->toDateString()]))
            ->assertInertia(fn (Assert $page) => $page->where('doctors.meta.total', 2));

        $this->get(route('staff.doctors.index', [
            'medical_area' => $area->slug,
            'available_on' => $date->toDateString(),
        ]))->assertInertia(fn (Assert $page) => $page
            ->where('filters.available_on', $date->toDateString())
            ->where('doctors.meta.total', 1)
            ->where('doctors.data.0.uuid', $available->uuid));

        $this->get(route('staff.doctors.index', ['available_on' => now()->subDay()->toDateString()]))
            ->assertSessionHasErrors('available_on');
    }

    public function test_staff_doctor_sorting_applies_before_pagination_and_keeps_the_filters(): void
    {
        $staff = User::factory()->create()->assignRole('viewer');
        foreach (range(1, 13) as $number) {
            Doctor::factory()->for(User::factory()->state([
                'first_name' => sprintf('Doctor %02d', $number),
                'last_name' => 'Pérez',
            ]))->create();
        }

        $this->actingAs($staff, 'staff')->get(route('staff.doctors.index'))->assertInertia(fn (Assert $page) => $page
            ->missing('filters.sort')->where('doctors.data.0.name', 'Doctor 01 Pérez'));

        $filters = ['search' => 'Pérez', 'sort' => 'name', 'direction' => 'desc'];
        $this->get(route('staff.doctors.index', $filters))->assertInertia(fn (Assert $page) => $page
            ->where('filters.sort', 'name')
            ->where('filters.direction', 'desc')
            ->has('doctors.data', 10)
            ->where('doctors.meta.total', 13)
            ->where('doctors.data.0.name', 'Doctor 13 Pérez')
            ->where('doctors.links.next', route('staff.doctors.index', [...$filters, 'page' => 2])));
        $this->get(route('staff.doctors.index', [...$filters, 'page' => 2]))->assertInertia(fn (Assert $page) => $page
            ->has('doctors.data', 3)
            ->where('doctors.data.0.name', 'Doctor 03 Pérez')
            ->where('doctors.data.2.name', 'Doctor 01 Pérez'));
        $this->get(route('staff.doctors.index', [...$filters, 'direction' => 'asc']))->assertInertia(fn (Assert $page) => $page
            ->where('doctors.data.0.name', 'Doctor 01 Pérez'));
        $this->get(route('staff.doctors.index', ['sort' => 'actions']))->assertSessionHasErrors('sort');
    }

    public function test_staff_can_sort_doctors_by_the_first_displayed_medical_area(): void
    {
        $staff = User::factory()->create()->assignRole('viewer');
        $radiology = MedicalArea::factory()->create(['slug' => 'a-radiologia']);
        MedicalAreaTranslation::factory()->for($radiology)->create(['locale' => 'es', 'name' => 'Radiología']);
        $cardiology = MedicalArea::factory()->create(['slug' => 'z-cardiologia']);
        MedicalAreaTranslation::factory()->for($cardiology)->create(['locale' => 'es', 'name' => 'Cardiología']);

        $first = Doctor::factory()->for(User::factory())->hasAttached($cardiology)->create();
        $second = Doctor::factory()->for(User::factory())->hasAttached(collect([$cardiology, $radiology]))->create();

        $this->actingAs($staff, 'staff')->get(route('staff.doctors.index', [
            'sort' => 'medicalAreas', 'direction' => 'asc',
        ]))->assertInertia(fn (Assert $page) => $page
            ->where('doctors.data.0.uuid', $first->uuid)
            ->where('doctors.data.0.medicalAreas.0.name', 'Cardiología')
            ->where('doctors.data.1.uuid', $second->uuid)
            ->where('doctors.data.1.medicalAreas.0.name', 'Radiología'));
    }

    public function test_suspension_blocks_new_appointments_and_directory_access_and_can_be_reversed(): void
    {
        $admin = User::factory()->create()->assignRole('administrator');
        $doctor = Doctor::factory()->for(User::factory())->create();
        $area = MedicalArea::factory()->create();
        $doctor->medicalAreas()->attach($area);
        $date = now()->addDays(2);
        $schedule = DoctorSchedule::factory()->for($doctor)->create(['day_of_week' => strtolower($date->format('l'))]);
        $existing = Appointment::factory()->for($doctor)->for($area)->create(['appointment_date' => now()->toDateString()]);
        $profile = route('public.doctors.show', $doctor->uuid);
        $status = route('staff.doctors.status.update', $doctor->uuid);
        $staffProfile = route('staff.doctors.show', $doctor->uuid);
        $staffBooking = route('staff.appointments.create');

        $this->actingAs($admin, 'staff')->get($profile)->assertOk();
        $this->get($staffBooking)->assertInertia(fn (Assert $page) => $page->has('doctors', 1));
        $this->patch($status, ['is_active' => false])->assertRedirect($staffProfile);
        $this->assertFalse($doctor->refresh()->is_active);
        $this->assertTrue($doctor->user->is_active);
        $this->get($profile)->assertNotFound();
        $this->get($staffBooking)->assertInertia(fn (Assert $page) => $page->has('doctors', 0));
        $this->post(route('staff.appointments.store'), [
            'client_uuid' => $existing->client->uuid,
            'doctor_uuid' => $doctor->uuid,
            'medical_area_slug' => $area->slug,
            'appointment_for' => 'self',
            'appointment_date' => $date->toDateString(),
        ])->assertSessionHasErrors('appointment');
        $this->get(route('staff.appointments.show', $existing->uuid))->assertOk();
        $this->assertModelExists($schedule);
        $this->assertDatabaseCount('appointments', 1);

        $this->patch($status, ['is_active' => true])->assertRedirect($staffProfile);
        $this->get($profile)->assertOk();
        $this->get($staffBooking)->assertInertia(fn (Assert $page) => $page->has('doctors', 1));
    }

    private function photo(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            'doctor.png',
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jv6sAAAAASUVORK5CYII=')
        );
    }
}
