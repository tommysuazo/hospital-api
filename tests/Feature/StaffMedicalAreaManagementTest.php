<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\DoctorSchedule;
use App\Models\MedicalArea;
use App\Models\MedicalAreaTranslation;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StaffMedicalAreaManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);
    }

    public function test_staff_can_search_and_sort_areas_and_viewers_cannot_change_them(): void
    {
        $viewer = User::factory()->create()->assignRole('viewer');
        $cardiology = MedicalArea::factory()->create(['slug' => 'z-cardiology']);
        $dermatology = MedicalArea::factory()->create(['slug' => 'a-dermatology', 'is_active' => false]);
        $cardiology->translations()->createMany([
            ['locale' => 'es', 'name' => 'Cardiología'],
            ['locale' => 'en', 'name' => 'Cardiology'],
        ]);
        $dermatology->translations()->create(['locale' => 'es', 'name' => 'Dermatología']);
        $index = route('staff.medical-areas.index');
        $edit = route('staff.medical-areas.edit', $cardiology);

        $this->get($index)->assertRedirect(route('public.login'));
        $this->actingAs(User::factory()->create(), 'staff')->get($index)->assertForbidden();
        $this->actingAs($viewer, 'staff')->get(route('staff.medical-areas.index', ['sort' => 'name', 'direction' => 'asc']))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Staff/MedicalAreas/Index')
                ->where('auth.can_view_medical_areas', true)
                ->where('canCreate', false)
                ->where('areas.meta.total', 2)
                ->where('areas.data.0.name', 'Cardiología')
                ->where('areas.data.1.name', 'Dermatología'));
        $this->get(route('staff.medical-areas.index', ['search' => 'Cardiology', 'status' => 'active']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('areas.meta.total', 1)
                ->where('viewableAreas.0', $cardiology->id));
        $this->get($edit)->assertForbidden();
        $this->post($index, ['name_es' => 'Otra área'])->assertForbidden();
        $this->patch(route('staff.medical-areas.status.update', $cardiology), ['is_active' => false])->assertForbidden();
    }

    public function test_an_administrator_can_create_and_rename_an_area_with_a_stable_identifier(): void
    {
        $staff = User::factory()->create()->assignRole('administrator');
        $store = route('staff.medical-areas.store');
        $this->actingAs($staff, 'staff')->get(route('staff.medical-areas.create'))
            ->assertInertia(fn (Assert $page) => $page->component('Staff/MedicalAreas/Form'));
        $this->post($store, ['name_es' => ''])->assertSessionHasErrors('name_es');
        $this->post($store, ['name_es' => 'Cirugía general'])->assertSessionHasNoErrors()->assertRedirect();
        $area = MedicalArea::query()->sole();
        $this->assertSame('cirugia-general', $area->slug);
        $this->assertTrue($area->is_active);
        $this->getJson(route('medical-areas.index'))->assertJsonPath('data.0.name', 'Cirugía general');
        $this->post($store, ['name_es' => 'Cirugia general'])->assertSessionHasErrors('name_es');
        $this->assertDatabaseCount('medical_areas', 1);

        $this->get(route('staff.medical-areas.edit', $area))->assertInertia(fn (Assert $page) => $page
            ->where('area.spanishName', 'Cirugía general')->where('area.englishName', null));
        $update = route('staff.medical-areas.update', $area);
        $this->put($update, ['name_es' => 'Cirugía', 'name_en' => 'Surgery'])->assertSessionHasNoErrors()
            ->assertRedirect(route('staff.medical-areas.show', $area));
        $this->assertSame('cirugia-general', $area->refresh()->slug);
        $this->getJson(route('medical-areas.index'))->assertJsonPath('data.0.name', 'Surgery');
        $this->put($update, ['name_es' => 'Cirugía', 'name_en' => null])->assertSessionHasNoErrors();
        $this->getJson(route('medical-areas.index'))->assertJsonPath('data.0.name', 'Cirugía');
    }

    public function test_creation_rejects_an_existing_spanish_name_regardless_of_accents_case_and_slug(): void
    {
        $staff = User::factory()->create()->assignRole('administrator');
        $area = MedicalArea::factory()->create(['slug' => 'cardiology', 'is_active' => false]);
        $area->translations()->create(['locale' => 'es', 'name' => 'Cardiología']);
        $store = route('staff.medical-areas.store');

        $this->actingAs($staff, 'staff')->post($store, ['name_es' => 'cardiologia'])
            ->assertSessionHasErrors(['name_es' => 'Ya existe un área médica con ese nombre.']);
        $this->post($store, ['name_es' => 'CARDIOLOGÍA'])->assertSessionHasErrors('name_es');
        $this->assertDatabaseCount('medical_areas', 1);
        $this->assertDatabaseCount('medical_area_translations', 1);

        $this->post($store, ['name_es' => 'Cardiología pediátrica'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('medical_areas', 2);
    }

    public function test_deactivation_hides_the_area_from_booking_and_preserves_existing_appointments(): void
    {
        $staff = User::factory()->create()->assignRole('administrator');
        $area = MedicalArea::factory()->create();
        MedicalAreaTranslation::factory()->for($area)->create(['locale' => 'es', 'name' => 'Pediatría']);
        $doctor = Doctor::factory()->for(User::factory())->hasAttached($area)->create();
        DoctorSchedule::factory()->for($doctor)->create();
        $appointment = Appointment::factory()->for($doctor)->for($area)->create();
        $status = route('staff.medical-areas.status.update', $area);
        $show = route('staff.medical-areas.show', $area);
        $booking = route('staff.appointments.create');

        $this->actingAs($staff, 'staff')->get($booking)->assertInertia(fn (Assert $page) => $page->has('doctors', 1));
        $this->patch($status, ['is_active' => false])->assertRedirect($show);
        $this->get($show)->assertInertia(fn (Assert $page) => $page
            ->where('area.isActive', false)->where('area.doctorCount', 1)->where('area.appointmentCount', 1));
        $this->getJson(route('medical-areas.index'))->assertJsonCount(0, 'data');
        $this->get($booking)->assertInertia(fn (Assert $page) => $page->has('doctors', 0));
        $this->get(route('staff.appointments.show', $appointment->uuid))->assertOk();

        $this->patch($status, ['is_active' => true])->assertRedirect($show);
        $this->get($booking)->assertInertia(fn (Assert $page) => $page->has('doctors', 1));
    }
}
