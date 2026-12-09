<?php

namespace Tests\Feature;

use App\Models\Insurance;
use App\Models\User;
use Database\Seeders\InsuranceSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StaffInsuranceManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_seeder_copies_the_eleven_logos_and_preserves_staff_changes(): void
    {
        $disk = Storage::fake('public');
        $this->seed(InsuranceSeeder::class);

        $this->assertDatabaseCount('insurances', 11);
        $this->assertCount(11, $disk->files('insurances'));
        $disk->assertExists(['insurances/ars-universal.png', 'insurances/mapfre.webp']);
        $this->get(route('public.home'))->assertInertia(fn (Assert $page) => $page
            ->has('insurances', 11)
            ->where('insurances.0', ['name' => 'ARS Universal', 'logo' => '/storage/insurances/ars-universal.png'])
            ->where('insurances.10.name', 'MAPFRE Salud ARS'));

        $universal = Insurance::query()->where('slug', 'ars-universal')->sole();
        $universal->update(['name' => 'Universal', 'is_active' => false, 'logo_path' => 'insurances/edited.png']);
        $disk->put('insurances/edited.png', 'edited logo');
        $disk->delete(['insurances/ars-universal.png', 'insurances/mapfre.webp']);
        $this->seed(InsuranceSeeder::class);

        $this->assertDatabaseCount('insurances', 11);
        $this->assertSame('Universal', $universal->refresh()->name);
        $this->assertSame('insurances/edited.png', $universal->logo_path);
        $this->assertFalse($universal->is_active);
        $disk->assertMissing('insurances/ars-universal.png');
        $disk->assertExists('insurances/mapfre.webp');
        $this->get(route('public.home'))->assertInertia(fn (Assert $page) => $page
            ->has('insurances', 10)->where('insurances.0.name', 'Humano'));
    }

    public function test_staff_can_upload_and_replace_a_logo_and_control_its_public_visibility(): void
    {
        $this->seed(RoleAndPermissionSeeder::class);
        $disk = Storage::fake('public');
        $admin = User::factory()->create()->assignRole('administrator');
        $form = ['name' => 'Aseguradora de prueba', 'sort_order' => 12];
        $store = route('staff.insurance.store');

        $this->actingAs($admin, 'staff')->get(route('staff.insurance.create'))->assertInertia(fn (Assert $page) => $page->component('Staff/Insurance/Form'));
        $this->post($store, $form)->assertSessionHasErrors('logo');
        $this->post($store, [...$form, 'logo' => UploadedFile::fake()->createWithContent('logo.pdf', '%PDF-1.4')])
            ->assertSessionHasErrors('logo');
        $this->post($store, [...$form, 'logo' => $this->logo('ars-universal.png')])->assertSessionHasNoErrors();

        $insurance = Insurance::query()->sole();
        $this->assertFalse($insurance->is_active);
        $this->assertStringStartsWith('insurances/', $insurance->logo_path);
        $oldLogo = $insurance->logo_path;
        $disk->assertExists($oldLogo);
        $this->get(route('public.home'))->assertInertia(fn (Assert $page) => $page->has('insurances', 0));

        $detail = route('staff.insurance.show', $insurance);
        $update = route('staff.insurance.update', $insurance);
        $this->get(route('staff.insurance.edit', $insurance))->assertInertia(fn (Assert $page) => $page
            ->component('Staff/Insurance/Form')->where('insurance.logo', '/storage/'.$oldLogo));
        $this->put($update, [...$form, 'sort_order' => 9])->assertSessionHasNoErrors()->assertRedirect($detail);
        $this->assertSame($oldLogo, $insurance->refresh()->logo_path);
        $this->post($update, [...$form, 'logo' => $this->logo('mapfre.webp'), '_method' => 'put'])
            ->assertSessionHasNoErrors()->assertRedirect($detail);
        $disk->assertExists($insurance->refresh()->logo_path);
        $disk->assertMissing($oldLogo);

        $status = route('staff.insurance.status.update', $insurance);
        $this->patch($status, ['is_active' => true])->assertRedirect($detail);
        $this->get(route('public.home'))->assertInertia(fn (Assert $page) => $page
            ->has('insurances', 1)->where('insurances.0.logo', '/storage/'.$insurance->logo_path));
        $this->patch($status, ['is_active' => false])->assertRedirect($detail);
        $this->get(route('public.home'))->assertInertia(fn (Assert $page) => $page->has('insurances', 0));
    }

    public function test_the_catalog_requires_permissions_and_viewers_cannot_manage_it(): void
    {
        $this->seed(RoleAndPermissionSeeder::class);
        Storage::fake('public');
        $this->seed(InsuranceSeeder::class);
        $insurance = Insurance::query()->where('slug', 'senasa')->sole();
        $index = route('staff.insurance.index');

        $this->actingAs(User::factory()->create(), 'staff')->get($index)->assertForbidden();
        $this->actingAs(User::factory()->create()->assignRole('viewer'), 'staff')
            ->get(route('staff.insurance.index', ['search' => 'senasa', 'status' => 'active']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Staff/Insurance/Index')
                ->where('auth.can_view_insurances', true)->where('canCreate', false)
                ->has('insurances.data', 1)->where('insurances.data.0.id', $insurance->id));
        $this->get(route('staff.insurance.show', $insurance))->assertOk();
        $this->get(route('staff.insurance.create'))->assertForbidden();
        $this->get(route('staff.insurance.edit', $insurance))->assertForbidden();
        $this->patch(route('staff.insurance.status.update', $insurance), ['is_active' => false])->assertForbidden();
    }

    private function logo(string $filename): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($filename, file_get_contents(resource_path('js/Assets/images/insurance/'.$filename)));
    }
}
