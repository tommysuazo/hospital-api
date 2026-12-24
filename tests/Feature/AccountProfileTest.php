<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AccountProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_portal_displays_its_own_profile_even_with_both_accounts_signed_in(): void
    {
        $client = Client::factory()->create(['first_name' => 'Elena', 'last_name' => 'Mora', 'birth_date' => '1990-03-06']);
        $staff = User::factory()->create(['first_name' => 'David', 'last_name' => 'Santos']);
        $staff->assignRole(Role::create(['name' => 'operations', 'label' => 'Operaciones', 'guard_name' => 'web']));

        $this->get(route('client.profile.show'))->assertRedirect(route('public.login'));
        $this->actingAs($client, 'client')->get(route('staff.profile.show'))->assertRedirect(route('public.login'));

        $this->actingAs($staff, 'staff');
        $clientPage = $this->get(route('client.profile.show'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Client/Profile')->where('profile.name', 'Elena Mora')->where('profile.email', $client->email)
            ->where('profile.documentNumber', $client->document_number)->where('profile.birthDate', '06/03/1990')
            ->missing('profile.password')->missing('profile.roles'));
        $this->assertTrue($clientPage->inertiaPage()['encryptHistory']);
        $this->assertTrue($clientPage->headers->hasCacheControlDirective('no-store'));
        $staffPage = $this->get(route('staff.profile.show'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Staff/Profile')->where('profile.name', 'David Santos')->where('profile.email', $staff->email)
            ->where('profile.roles', ['Operaciones'])->where('profile.isActive', true)
            ->missing('profile.password')->missing('profile.documentNumber'));
        $this->assertTrue($staffPage->inertiaPage()['encryptHistory']);
        $this->assertTrue($staffPage->headers->hasCacheControlDirective('no-store'));
    }

    public function test_phone_updates_only_the_account_from_the_active_portal(): void
    {
        $client = Client::factory()->create(['phone' => '809-555-0100']);
        $staff = User::factory()->create(['phone' => '809-555-0101']);
        $this->actingAs($client, 'client')->actingAs($staff, 'staff');

        $this->patch(route('client.profile.update'), ['phone' => '809-555-0120', 'email' => 'new@example.test', 'first_name' => 'Otro'])
            ->assertRedirect(route('client.profile.show'))->assertSessionHas('status', 'Teléfono actualizado.');
        $this->assertSame('809-555-0120', $client->fresh()->phone);
        $this->assertSame($client->email, $client->fresh()->email);
        $this->assertSame($client->first_name, $client->fresh()->first_name);
        $this->assertSame('809-555-0101', $staff->fresh()->phone);

        $this->patch(route('staff.profile.update'), ['phone' => str_repeat('1', 31)])->assertSessionHasErrors('phone');
        $this->patch(route('staff.profile.update'), ['phone' => ''])->assertRedirect(route('staff.profile.show'));
        $this->assertNull($staff->fresh()->phone);
    }

    public function test_both_portals_require_the_current_password_and_keep_the_session_open_after_changing_it(): void
    {
        foreach (['client', 'staff'] as $guard) {
            $account = ($guard === 'client' ? Client::factory() : User::factory())->create([
                'password' => 'old-password', 'remember_token' => 'old-token',
            ]);
            $account->createToken('old-token');
            $this->actingAs($account, $guard);

            $url = route($guard.'.profile.password.update');
            $passwords = ['current_password' => 'old-password', 'password' => 'new-password', 'password_confirmation' => 'new-password'];

            $this->put($url, [...$passwords, 'password_confirmation' => 'mismatch'])
                ->assertSessionHasErrors('password')->assertSessionMissing('_old_input.password');
            $this->put($url, [...$passwords, 'current_password' => 'incorrect'])
                ->assertSessionHasErrors('current_password')->assertSessionMissing('_old_input.current_password');
            $this->assertTrue(Hash::check('old-password', $account->fresh()->password));

            $this->put($url, $passwords)->assertRedirect(route($guard.'.profile.show'))
                ->assertSessionHas('status', 'Contraseña actualizada.');
            $this->assertTrue(Hash::check('new-password', $account->fresh()->password));
            $this->assertFalse(Hash::check('old-password', $account->fresh()->password));
            $this->assertNotSame('old-token', $account->fresh()->remember_token);
            $this->assertSame(0, $account->tokens()->count());
            $this->get(route($guard.'.profile.show'))->assertOk();
        }
    }
}
