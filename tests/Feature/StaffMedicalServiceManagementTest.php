<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\MedicalService;
use App\Models\MedicalServiceCategory;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StaffMedicalServiceManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);
    }

    public function test_staff_can_filter_and_sort_services_and_viewers_cannot_change_them(): void
    {
        $viewer = User::factory()->create()->assignRole('viewer');
        $category = MedicalServiceCategory::factory()->create();
        $category->translations()->create(['locale' => 'es', 'name' => 'Imágenes diagnósticas']);
        $ultrasound = MedicalService::factory()->for($category, 'category')->create(['is_active' => false, 'sort_order' => 2]);
        $ultrasound->translations()->createMany([
            ['locale' => 'es', 'name' => 'Ecografía'],
            ['locale' => 'en', 'name' => 'Ultrasound'],
        ]);
        $scan = MedicalService::factory()->for($category, 'category')->create(['sort_order' => 1]);
        $scan->translations()->create(['locale' => 'es', 'name' => 'Tomografía']);
        MedicalService::factory()->create();

        $index = route('staff.medical-services.index');
        $this->get($index)->assertRedirect(route('public.login'));
        $this->actingAs(User::factory()->create(), 'staff')->get($index)->assertForbidden();

        $this->actingAs($viewer, 'staff')->get(route('staff.medical-services.index', [
            'category' => $category->id,
            'sort' => 'name',
            'direction' => 'asc',
        ]))->assertInertia(fn (Assert $page) => $page
            ->component('Staff/MedicalServices/Index')
            ->where('auth.can_view_medical_services', true)
            ->where('canCreate', false)
            ->where('services.meta.total', 2)
            ->where('services.data.0.name', 'Ecografía')
            ->where('services.data.0.category.name', 'Imágenes diagnósticas')
            ->where('services.data.1.name', 'Tomografía')
            ->missing('services.data.0.translations'));

        $this->get(route('staff.medical-services.index', ['search' => 'Ultrasound', 'status' => 'inactive']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('services.meta.total', 1)
                ->where('viewableServices.0', $ultrasound->id));
        $this->get(route('staff.medical-services.show', $ultrasound))->assertOk();
        $this->get(route('staff.medical-services.create'))->assertForbidden();
        $this->get(route('staff.medical-services.edit', $ultrasound))->assertForbidden();
        $this->patch(route('staff.medical-services.status.update', $ultrasound), ['is_active' => true])->assertForbidden();
    }

    public function test_an_administrator_can_create_edit_activate_and_deactivate_a_service(): void
    {
        $staff = User::factory()->create()->assignRole('administrator');
        $category = MedicalServiceCategory::factory()->create();
        $otherCategory = MedicalServiceCategory::factory()->create();
        $store = route('staff.medical-services.store');
        $payload = [
            'category_id' => $category->id,
            'sort_order' => 3,
            'translations' => [
                'es' => ['name' => 'Espirometría', 'description' => 'Descripción del estudio.'],
                'en' => ['name' => 'Spirometry', 'short_description' => 'Respiratory study.'],
            ],
        ];

        $this->actingAs($staff, 'staff')->get(route('staff.medical-services.create'))
            ->assertInertia(fn (Assert $page) => $page->component('Staff/MedicalServices/Form')->has('categories', 2));
        $this->post($store, $payload)->assertSessionHasNoErrors();
        $service = MedicalService::query()->sole();
        $this->assertSame('espirometria', $service->slug);
        $this->assertFalse($service->is_active);
        $this->post($store, $payload)->assertSessionHasErrors('translations.es.name');
        $this->assertDatabaseCount('medical_services', 1);
        $this->assertDatabaseCount('medical_service_translations', 2);

        $show = route('staff.medical-services.show', $service);
        $status = route('staff.medical-services.status.update', $service);
        $publicDetail = route('public.services.show', $service->slug);
        $this->get($publicDetail)->assertNotFound();
        $this->get(route('staff.medical-services.edit', $service))->assertInertia(fn (Assert $page) => $page
            ->where('service.translations.en.name', 'Spirometry')
            ->where('service.translations.es.description', 'Descripción del estudio.'));

        $this->put(route('staff.medical-services.update', $service), [
            'category_id' => $otherCategory->id,
            'sort_order' => 1,
            'translations' => ['es' => ['name' => 'Espirometría basal'], 'en' => ['name' => null]],
        ])->assertSessionHasNoErrors()->assertRedirect($show);
        $this->assertSame('espirometria', $service->refresh()->slug);
        $this->assertDatabaseCount('medical_service_translations', 1);
        $this->get($show)->assertInertia(fn (Assert $page) => $page
            ->component('Staff/MedicalServices/Show')
            ->where('service.category.id', $otherCategory->id)
            ->where('service.sortOrder', 1)
            ->where('service.translations.es.description', 'Descripción del estudio.'));

        $this->patch($status, ['is_active' => true])->assertRedirect($show);
        $this->get($publicDetail)->assertInertia(fn (Assert $page) => $page->where('medicalService.translations.es.name', 'Espirometría basal'));
        $this->get(route('public.services.index'))->assertInertia(fn (Assert $page) => $page
            ->where('medicalServiceCategories.0.medicalServices.0.slug', 'espirometria'));

        $this->patch($status, ['is_active' => false])->assertRedirect($show);
        $this->get($publicDetail)->assertNotFound();
        $this->get(route('public.services.index'))->assertInertia(fn (Assert $page) => $page->has('medicalServiceCategories', 0));
        $this->actingAs(Client::factory()->create(), 'client')->get(route('client.services.show', $service->slug))->assertNotFound();
    }

    public function test_invalid_service_data_does_not_change_the_catalog(): void
    {
        $staff = User::factory()->create()->assignRole('administrator');
        $category = MedicalServiceCategory::factory()->create();
        $category->delete();

        $this->actingAs($staff, 'staff')->post(route('staff.medical-services.store'), [
            'category_id' => $category->id,
            'sort_order' => -1,
            'translations' => ['es' => ['name' => ''], 'en' => ['description' => 'Text without a name.']],
        ])->assertSessionHasErrors(['category_id', 'sort_order', 'translations.es.name', 'translations.en.name']);

        $this->assertDatabaseCount('medical_services', 0);
        $this->assertDatabaseCount('medical_service_translations', 0);
    }
}
