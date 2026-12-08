<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StaffAccessManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    public function test_catalog_and_role_actions_obey_separate_permissions(): void
    {
        $administrator = User::factory()->create()->assignRole('administrator');
        $super = User::factory()->create()->assignRole('super-admin');
        $catalogReader = User::factory()->create()->givePermissionTo('permissions.viewAny');
        $data = ['key' => 'appointments.export', 'label' => 'Exportar citas', 'module' => 'Citas', 'description' => 'Descargar el listado.'];

        $this->get(route('staff.roles.index'))->assertRedirect(route('public.login'));
        $this->actingAs($catalogReader, 'staff')->get(route('staff.roles.index'))->assertRedirect(route('staff.permissions.index'));
        $this->actingAs($administrator, 'staff')->get(route('staff.permissions.index'))->assertInertia(fn (Assert $page) => $page
            ->component('Staff/Access/Index')->where('auth.can_view_permissions', true)->where('section', 'permissions')->where('canCreate', false));
        $this->post(route('staff.permissions.store'), $data)->assertForbidden();
        $this->post(route('staff.roles.store'), ['label' => 'Prueba', 'permission_ids' => []])->assertForbidden();

        $this->actingAs($super, 'staff')->get(route('staff.permissions.create'))->assertOk();
        $this->post(route('staff.permissions.store'), [...$data, 'key' => 'appointments.*'])->assertSessionHasErrors('key');
        $this->post(route('staff.permissions.store'), $data)->assertSessionHasNoErrors()->assertRedirect(route('staff.permissions.index'));
        $this->post(route('staff.permissions.store'), $data)->assertSessionHasErrors('key');
        $permission = Permission::findByName('appointments.export', 'web');
        $this->get(route('staff.permissions.index', ['search' => 'Exportar citas']))->assertInertia(fn (Assert $page) => $page
            ->where('rows.meta.total', 1)->where('rows.data.0.key', $permission->name)->where('rows.data.0.module', 'Citas'));

        $this->get(route('staff.roles.create'))->assertInertia(fn (Assert $page) => $page->where('canAssign', true));
        $this->post(route('staff.roles.store'), ['label' => 'Coordinación', 'permission_ids' => [$permission->id]])
            ->assertSessionHasNoErrors();
        $role = Role::findByName('coordinacion', 'web');
        $worker = User::factory()->create()->assignRole($role);
        $this->assertTrue(Gate::forUser($worker)->allows('appointments.export'));

        $this->get(route('staff.roles.index', ['search' => 'Coordinación']))->assertInertia(fn (Assert $page) => $page
            ->where('rows.meta.total', 1)->where('rows.data.0.permissionCount', 1)->where('rows.data.0.userCount', 1));
        $this->get(route('staff.roles.show', $role))->assertInertia(fn (Assert $page) => $page
            ->component('Staff/Access/Role')->where('permissions.0.key', 'appointments.export'));
        $this->delete(route('staff.roles.destroy', $role))->assertSessionHasErrors('role');
        $this->put(route('staff.roles.update', $role), ['label' => 'Operaciones', 'permission_ids' => []])->assertSessionHasNoErrors();
        $this->assertSame('Operaciones', $role->refresh()->label);
        $this->assertFalse(Gate::forUser($worker->fresh())->allows('appointments.export'));
        $worker->removeRole($role);
        $this->delete(route('staff.roles.destroy', $role))->assertRedirect(route('staff.roles.index'));
        $this->assertModelMissing($role);
    }

    public function test_direct_grants_affect_one_user_and_removal_keeps_inherited_permissions(): void
    {
        $super = User::factory()->create()->assignRole('super-admin');
        $reception = Role::findByName('receptionist', 'web');
        $user = User::factory()->create()->assignRole($reception);
        $peer = User::factory()->create()->assignRole($reception);
        $direct = Permission::findByName('clients.deactivate', 'web');
        $inherited = Permission::findByName('clients.update', 'web');
        $route = route('staff.users.permissions.update', $user->uuid);

        $this->actingAs($super, 'staff')->get(route('staff.users.permissions.edit', $user->uuid))->assertInertia(fn (Assert $page) => $page
            ->component('Staff/Access/UserPermissions')->has('permissionSources.direct', 0));
        $this->put($route, ['permission_ids' => [$direct->id, $inherited->id]])->assertSessionHasNoErrors();
        $this->assertTrue($user->fresh()->hasPermissionTo($direct));
        $this->assertFalse($peer->fresh()->hasPermissionTo($direct));

        $this->get(route('staff.users.show', $user->uuid))->assertInertia(fn (Assert $page) => $page
            ->where('canAssignPermissions', true)->has('permissionSources.direct', 2)
            ->where('permissionSources.effective', fn ($items) => $items->where('id', $inherited->id)->count() === 1));
        $this->put($route, ['permission_ids' => []])->assertSessionHasNoErrors();
        $this->assertFalse($user->fresh()->hasPermissionTo($direct));
        $this->assertTrue($user->fresh()->hasPermissionTo($inherited));
    }

    public function test_privileged_grants_cannot_be_obtained_through_roles_or_doctor_registration(): void
    {
        $super = User::factory()->create()->assignRole('super-admin');
        $restricted = User::factory()->create()->givePermissionTo('roles.create', 'roles.update', 'roles.viewAny', 'permissions.assign', 'permissions.viewAny', 'users.view', 'users.update', 'doctors.create');
        $protected = Permission::findByName('settings.update', 'web');
        $doctor = Role::findByName('doctor', 'web');
        $user = User::factory()->create();

        $this->actingAs($restricted, 'staff')->post(route('staff.roles.store'), [
            'label' => 'Privilegiado', 'permission_ids' => [$protected->id],
        ])->assertForbidden();
        $this->assertDatabaseMissing('roles', ['name' => 'privilegiado']);
        $this->put(route('staff.users.permissions.update', $user->uuid), ['permission_ids' => [$protected->id]])->assertForbidden();
        $this->put(route('staff.users.permissions.update', $restricted->uuid), ['permission_ids' => []])->assertForbidden();

        $ownRole = Role::create(['name' => 'own-role', 'guard_name' => 'web']);
        $restricted->assignRole($ownRole);
        $this->put(route('staff.roles.update', $ownRole), ['label' => 'Own role', 'permission_ids' => []])->assertForbidden();

        $this->actingAs($super, 'staff')->delete(route('staff.roles.destroy', $doctor))->assertForbidden();
        $this->put(route('staff.roles.update', Role::findByName('super-admin', 'web')), ['label' => 'Otro'])->assertForbidden();
        $this->put(route('staff.roles.update', $doctor), [
            'label' => 'Doctor', 'permission_ids' => [...$doctor->permissions->modelKeys(), $protected->id],
        ])->assertSessionHasNoErrors();

        $this->actingAs($restricted->fresh(), 'staff')->get(route('staff.doctors.create'))->assertForbidden();
        $this->seed(RoleAndPermissionSeeder::class);
        $this->assertTrue($doctor->fresh()->hasPermissionTo($protected));
    }
}
