<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\MedicalArea;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StaffUserManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);
    }

    public function test_authorized_staff_can_filter_accounts_and_open_their_details(): void
    {
        $profile = User::factory()->create(['first_name' => 'María', 'last_name' => 'Rodríguez'])->assignRole('laboratory');
        User::factory()->create(['first_name' => 'María', 'last_name' => 'Santos'])->assignRole('laboratory');
        $viewer = User::factory()->create()->assignRole('viewer');
        $index = route('staff.users.index');
        $show = route('staff.users.show', $profile->uuid);

        $this->get($index)->assertRedirect(route('public.login'));
        $this->actingAs(Client::factory()->create(), 'client')->get($index)->assertRedirect(route('public.login'));
        $this->actingAs(User::factory()->create(), 'staff')->get($index)->assertForbidden();
        $this->actingAs($viewer, 'staff')->get(route('staff.users.index', [
            'search' => 'María Rodríguez',
            'role' => Role::findByName('laboratory', 'web')->id,
            'status' => 'active',
        ]))->assertOk()->assertHeaderContains('Cache-Control', 'no-store')
            ->assertInertia(fn (Assert $page) => $page
                ->component('Staff/Users/Index')
                ->where('auth.can_view_users', true)
                ->where('canCreate', false)
                ->where('users.meta.total', 1)
                ->where('users.data.0.name', 'María Rodríguez')
                ->where('users.data.0.roles.0.label', 'Laboratorio')
                ->missing('users.data.0.password')
                ->missing('users.data.0.lastLoginAt'));

        $this->get($show)->assertInertia(fn (Assert $page) => $page
            ->component('Staff/Users/Show')->where('user.uuid', $profile->uuid)->missing('user.password')
            ->where('photo', null)
            ->where('user.roles.0.label', 'Laboratorio')
            ->where('canEdit', false)->where('canChangeStatus', false));
        $this->get(route('staff.users.create'))->assertForbidden();
        $this->post($index, [])->assertForbidden();
        $this->put(route('staff.users.update', $profile->uuid), [])->assertForbidden();
    }

    public function test_creation_requires_an_assignable_role_and_stores_the_password_using_the_existing_hash_cast(): void
    {
        $administrator = User::factory()->create()->assignRole('administrator');
        $role = Role::findByName('receptionist', 'web');
        $super = Role::findByName('super-admin', 'web');
        $privileged = Role::create(['name' => 'privileged', 'guard_name' => 'web']);
        $privileged->givePermissionTo('permissions.assign');
        $store = route('staff.users.store');
        $payload = $this->accountData($role->id);

        $this->actingAs(User::factory()->create()->givePermissionTo('users.create'), 'staff')
            ->post($store, $payload)->assertForbidden();
        $this->actingAs($administrator, 'staff')->get(route('staff.users.create'))->assertInertia(fn (Assert $page) => $page
            ->component('Staff/Users/Form')
            ->where('roles', fn ($roles) => $roles->pluck('id')->contains($role->id)
                && $roles->pluck('id')->intersect([$super->id, $privileged->id])->isEmpty()));

        $this->post($store, [...$payload, 'role_id' => null])->assertSessionHasErrors('role_id');
        $this->post($store, [...$payload, 'role_id' => 9999])->assertSessionHasErrors('role_id');
        $this->post($store, [...$payload, 'password_confirmation' => 'different'])->assertSessionHasErrors('password');
        $this->post($store, [...$payload, 'role_id' => $super->id])->assertForbidden();
        $this->post($store, [...$payload, 'role_id' => $privileged->id])->assertForbidden();
        $this->assertDatabaseMissing('users', ['email' => 'personal@example.test']);

        $this->post($store, $payload)->assertSessionHasNoErrors()->assertRedirect();
        $newUser = User::where('email', 'personal@example.test')->sole();
        $this->assertNull($newUser->profile_photo);
        $this->assertSame(['receptionist'], $newUser->getRoleNames()->all());
        $this->assertTrue(Hash::check($payload['password'], $newUser->password));
        $this->post($store, $payload)->assertSessionHasErrors('email');

        $edit = route('staff.users.edit', $newUser->uuid);
        $update = route('staff.users.update', $newUser->uuid);
        $laboratory = Role::findByName('laboratory', 'web');
        $this->get($edit)->assertInertia(fn (Assert $page) => $page
            ->component('Staff/Users/Form')
            ->where('user.email', 'personal@example.test')
            ->where('user.roles.0.id', $role->id)
            ->missing('user.password')
            ->where('roles', fn ($roles) => $roles->pluck('id')->contains($laboratory->id)
                && $roles->pluck('id')->intersect([$super->id, $privileged->id])->isEmpty()));

        $this->put($update, [
            ...$payload, 'first_name' => 'Eliana', 'email' => 'other@example.test', 'role_id' => $super->id,
        ])->assertForbidden();
        $newUser->refresh();
        $this->assertSame('Elena', $newUser->first_name);
        $this->assertSame('personal@example.test', $newUser->email);
        $this->assertSame(['receptionist'], $newUser->getRoleNames()->all());

        $this->put($update, [...$payload, 'email' => $administrator->email])->assertSessionHasErrors('email');
        $this->put($update, [...$payload, 'password' => '', 'role_id' => null])->assertSessionHasErrors('password');
        $newUser->createToken('staff');
        $this->put($update, [
            ...$payload,
            'first_name' => 'Eliana',
            'email' => 'Nuevo@example.test',
            'password' => 'otra-clave-2026',
            'password_confirmation' => 'otra-clave-2026',
            'role_id' => $laboratory->id,
        ])->assertSessionHasNoErrors()->assertRedirect(route('staff.users.show', $newUser->uuid));

        $newUser->refresh();
        $this->assertSame('Eliana', $newUser->first_name);
        $this->assertSame('nuevo@example.test', $newUser->email);
        $this->assertSame(['laboratory'], $newUser->getRoleNames()->all());
        $this->assertTrue(Hash::check('otra-clave-2026', $newUser->password));
        $this->assertFalse($newUser->tokens()->exists());
    }

    public function test_editing_can_preserve_existing_roles_and_password_and_cannot_change_ones_own_role(): void
    {
        $administrator = User::factory()->create()->assignRole('administrator');
        $worker = User::factory()->create()->assignRole('laboratory', 'receptionist');
        $roleId = Role::findByName('receptionist', 'web')->id;
        $payload = [
            ...$this->accountData($roleId),
            'email' => $worker->email,
            'password' => '',
            'password_confirmation' => '',
            'role_id' => null,
        ];
        $password = $worker->password;

        $this->actingAs($administrator, 'staff')->put(route('staff.users.update', $worker->uuid), $payload)
            ->assertSessionHasNoErrors()->assertRedirect(route('staff.users.show', $worker->uuid));
        $this->assertSame($password, $worker->refresh()->password);
        $this->assertEqualsCanonicalizing(['laboratory', 'receptionist'], $worker->getRoleNames()->all());

        $this->get(route('staff.users.edit', $administrator->uuid))->assertInertia(fn (Assert $page) => $page->has('roles', 0));
        $this->put(route('staff.users.update', $administrator->uuid), [
            ...$payload, 'email' => $administrator->email, 'role_id' => $roleId,
        ])->assertForbidden();
    }

    public function test_staff_suspension_blocks_access_and_protects_the_actor_and_higher_privilege_accounts(): void
    {
        $super = User::factory()->create()->assignRole('super-admin');
        $administrator = User::factory()->create()->assignRole('administrator');
        $worker = User::factory()->create(['remember_token' => 'old-token'])->assignRole('receptionist');
        $worker->createToken('staff');
        $status = route('staff.users.status.update', $worker->uuid);

        $this->actingAs($administrator, 'staff')->patch(route('staff.users.status.update', $super->uuid), ['is_active' => false])
            ->assertForbidden();
        $this->actingAs($super, 'staff')->patch(route('staff.users.status.update', $super->uuid), ['is_active' => false])
            ->assertForbidden();
        $this->actingAs($administrator, 'staff')->patch($status, ['is_active' => false])->assertRedirect();
        $this->assertFalse($worker->refresh()->is_active);
        $this->assertNotSame('old-token', $worker->remember_token);
        $this->assertFalse($worker->tokens()->exists());

        $this->actingAs($worker, 'staff')->get(route('staff.dashboard'))->assertRedirect(route('public.login'));
        $this->assertGuest('staff');
        $this->actingAs($administrator, 'staff')->patch($status, ['is_active' => true])->assertRedirect();
        $this->assertTrue($worker->refresh()->is_active);
        $this->assertTrue($worker->hasRole('receptionist'));
        $this->actingAs($worker, 'staff')->get(route('staff.dashboard'))->assertOk();
    }

    public function test_personnel_can_upload_an_optional_photo_for_a_user_without_a_doctor_profile(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create()->assignRole('administrator');
        $role = Role::findByName('receptionist', 'web');
        $payload = $this->accountData($role->id);
        $photo = UploadedFile::fake()->createWithContent('foto.png', base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jv6sAAAAASUVORK5CYII='
        ));

        $this->actingAs($admin, 'staff')->post(route('staff.users.store'), [...$payload, 'photo' => $photo])
            ->assertSessionHasNoErrors()->assertRedirect();
        $user = User::query()->where('email', $payload['email'])->sole();
        $url = $user->profile_photo;
        $this->assertFalse($user->doctor()->exists());
        $this->assertStringStartsWith("/storage/users/{$user->uuid}/", $url);
        Storage::disk('public')->assertExists(substr($url, strlen('/storage/')));

        $this->get(route('staff.users.edit', $user->uuid))->assertInertia(fn (Assert $page) => $page->where('photo', $url));
        $this->put(route('staff.users.update', $user->uuid), [...$payload, 'role_id' => null])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->get(route('staff.users.show', $user->uuid))->assertInertia(fn (Assert $page) => $page->where('photo', $url));
        $this->assertSame($url, $user->refresh()->profile_photo);
    }

    public function test_saving_the_doctor_role_from_personnel_creates_and_updates_one_professional_profile(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create()->assignRole('administrator');
        $doctorRole = Role::findByName('doctor', 'web');
        $receptionRole = Role::findByName('receptionist', 'web');
        $area = MedicalArea::factory()->create();
        $inactiveArea = MedicalArea::factory()->create(['is_active' => false]);
        $payload = $this->accountData($doctorRole->id);
        $profile = [
            'consulting_room' => 'A-12',
            'phone_extension' => '152',
            'medical_area_ids' => [$area->id],
            'titles' => ['es' => 'Medicina interna', 'en' => 'Internal medicine'],
            'summaries' => ['es' => 'Resumen en español', 'en' => 'Summary in English'],
            'photo' => UploadedFile::fake()->createWithContent('doctor.png', base64_decode(
                'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jv6sAAAAASUVORK5CYII='
            )),
        ];

        $this->actingAs($admin, 'staff')->get(route('staff.users.create'))->assertInertia(fn (Assert $page) => $page
            ->where('canEditDoctorProfile', true)->has('medicalAreas', 1)
            ->where('medicalAreas.0.id', $area->id)
            ->where('roles', fn ($roles) => $roles->firstWhere('isDoctor', true)['id'] === $doctorRole->id));
        $this->post(route('staff.users.store'), [...$payload, 'doctor_profile' => ['medical_area_ids' => [$inactiveArea->id]]])
            ->assertSessionHasErrors('doctor_profile.medical_area_ids.0');
        $this->assertDatabaseCount('doctors', 0);
        $this->post(route('staff.users.store'), [...$payload, 'doctor_profile' => $profile])
            ->assertSessionHasNoErrors()->assertRedirect();

        $worker = User::query()->where('email', 'personal@example.test')->sole();
        $doctor = $worker->doctor()->sole();
        $this->get(route('staff.users.show', $worker->uuid))->assertInertia(fn (Assert $page) => $page->where('photo', $worker->profile_photo));
        $photoPath = substr($worker->profile_photo, strlen('/storage/'));
        Storage::disk('public')->assertExists($photoPath);
        $this->assertTrue($worker->hasRole('doctor'));
        $this->get(route('staff.users.edit', $worker->uuid))->assertInertia(fn (Assert $page) => $page
            ->where('doctorProfile.room', 'A-12')->where('doctorProfile.extension', '152')
            ->where('doctorProfile.medicalAreas.0.id', $area->id)
            ->where('doctorProfile.titles.es', 'Medicina interna')->where('doctorProfile.summaries.en', 'Summary in English'));

        $update = route('staff.users.update', $worker->uuid);
        $this->put($update, [...$payload, 'role_id' => null, 'doctor_profile' => [
            'consulting_room' => 'B-22', 'medical_area_ids' => null, 'remove_photo' => true,
        ]])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('B-22', $doctor->refresh()->consulting_room);
        $this->assertNull($worker->refresh()->profile_photo);
        $this->assertFalse($doctor->medicalAreas()->exists());
        Storage::disk('public')->assertMissing($photoPath);

        $receptionist = User::factory()->create()->assignRole($receptionRole);
        $this->put(route('staff.users.update', $receptionist->uuid), [
            ...$payload, 'email' => $receptionist->email, 'doctor_profile' => ['phone_extension' => '205'],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertTrue($receptionist->refresh()->hasRole('doctor'));
        $this->assertSame('205', $receptionist->doctor()->sole()->phone_extension);

        $this->put($update, [...$payload, 'role_id' => $receptionRole->id])->assertRedirect();
        $this->assertSame($doctor->id, $worker->doctor()->sole()->id);
        $this->assertDatabaseCount('doctors', 2);
    }

    public function test_personnel_permissions_alone_do_not_allow_creating_a_doctor_profile(): void
    {
        $role = Role::findByName('doctor', 'web');
        $actor = User::factory()->create()->givePermissionTo($role->permissions)
            ->givePermissionTo('users.create', 'roles.assign');
        $this->actingAs($actor, 'staff')->get(route('staff.users.create'))->assertInertia(fn (Assert $page) => $page
            ->where('canEditDoctorProfile', false)->where('doctorProfile', null)
            ->where('roles', fn ($roles) => $roles->pluck('id')->doesntContain($role->id)));
        $this->post(route('staff.users.store'), $this->accountData($role->id))->assertForbidden();
        $this->assertDatabaseMissing('users', ['email' => 'personal@example.test']);
        $this->assertDatabaseCount('doctors', 0);
    }

    private function accountData(int $roleId): array
    {
        return [
            'first_name' => 'Elena',
            'last_name' => 'Pérez',
            'gender' => 'female',
            'email' => 'Personal@example.test',
            'password' => 'clave-de-personal-2026',
            'password_confirmation' => 'clave-de-personal-2026',
            'role_id' => $roleId,
        ];
    }
}
