<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Client;
use App\Models\MedicalResult;
use App\Models\MedicalResultTranslation;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StaffPatientManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);
    }

    public function test_staff_can_consult_patients_and_the_module_has_no_registration_endpoint(): void
    {
        $index = route('staff.clients.index');
        $viewer = User::factory()->create()->assignRole('viewer');
        $patient = Client::factory()->create([
            'first_name' => 'María',
            'last_name' => 'Rodríguez',
            'document_number' => '001-9384756-1',
        ]);
        Client::factory()->create(['first_name' => 'María', 'last_name' => 'Santos', 'is_active' => false]);

        $this->get($index)->assertRedirect(route('public.login'));
        $this->actingAs($patient, 'client')->get($index)->assertRedirect(route('public.login'));
        $this->actingAs(User::factory()->create(), 'staff')->get($index)->assertForbidden();
        $this->actingAs($viewer, 'staff')->get('/staff/patients?status=active')
            ->assertRedirect(route('staff.clients.index', ['status' => 'active']));
        $this->get('/staff/patients/'.$patient->uuid)->assertRedirect(route('staff.clients.show', $patient->uuid));
        $this->get('/staff/patients/'.$patient->uuid.'/edit')->assertRedirect(route('staff.clients.edit', $patient->uuid));
        foreach (['ría Rodr', $patient->document_number, $patient->email, $patient->phone] as $search) {
            $this->get(route('staff.clients.index', ['search' => $search, 'status' => 'active', 'sort' => 'name', 'direction' => 'asc']))
                ->assertOk()->assertHeaderContains('Cache-Control', 'no-store')
                ->assertInertia(fn (Assert $page) => $page
                    ->component('Staff/Patients/Index')
                    ->where('auth.can_view_patients', true)
                    ->where('patients.meta.total', 1)
                    ->where('patients.data.0.name', 'María Rodríguez')
                    ->where('viewablePatients.0', $patient->uuid)
                    ->missing('patients.data.0.password')
                    ->missing('patients.data.0.birthDate'));
        }
        $this->get('/staff/clients/create')->assertNotFound();
        $this->post($index, $this->editData($patient))->assertMethodNotAllowed();
        $this->get(route('public.register'))->assertOk();
    }

    public function test_the_patient_profile_only_shares_their_activity_with_authorized_staff(): void
    {
        $patient = Client::factory()->create();
        $appointment = Appointment::factory()->for($patient)->create();
        $result = MedicalResult::factory()->for($patient)->create();
        MedicalResultTranslation::factory()->for($result)->create(['locale' => 'es', 'title' => 'Hemograma']);
        MedicalResult::factory()->create();
        $profile = route('staff.clients.show', $patient->uuid);
        $viewer = User::factory()->create()->assignRole('viewer');
        $receptionist = User::factory()->create()->assignRole('receptionist');

        $this->actingAs($viewer, 'staff')->get($profile)->assertInertia(fn (Assert $page) => $page
            ->component('Staff/Patients/Show')
            ->where('patient.uuid', $patient->uuid)
            ->missing('patient.password')
            ->where('canEdit', false)
            ->where('canChangeStatus', false)
            ->has('appointments', 1)
            ->where('appointments.0.uuid', $appointment->uuid)
            ->has('results', 1)
            ->where('results.0.title', 'Hemograma')
            ->missing('results.0.description'));

        $this->get(route('staff.clients.edit', $patient->uuid))->assertForbidden();
        $this->put(route('staff.clients.update', $patient->uuid), $this->editData($patient))->assertForbidden();
        $this->patch(route('staff.clients.status.update', $patient->uuid), ['is_active' => false])->assertForbidden();
        $this->actingAs($receptionist, 'staff')->get($profile)->assertInertia(fn (Assert $page) => $page
            ->has('appointments', 1)->where('results', null));
    }

    public function test_staff_can_edit_patient_details_without_changing_access_credentials(): void
    {
        $patient = Client::factory()->create();
        $other = Client::factory()->create(['document_type' => $patient->document_type]);
        $staff = User::factory()->create()->assignRole('records-manager');
        $url = route('staff.clients.update', $patient->uuid);
        $password = $patient->password;
        $originalEmail = $patient->email;
        $this->actingAs($staff, 'staff')->get(route('staff.clients.edit', $patient->uuid))
            ->assertInertia(fn (Assert $page) => $page->component('Staff/Patients/Edit'));
        $this->put($url, [...$this->editData($patient), 'document_number' => $other->document_number])
            ->assertSessionHasErrors('document_number');
        $this->put($url, [...$this->editData($patient), 'birth_date' => now()->toDateString()])
            ->assertSessionHasErrors('birth_date');
        $this->put($url, [
            ...$this->editData($patient),
            'email' => 'new@example.test', 'password' => 'changed-password', 'is_active' => false,
        ])->assertSessionHasNoErrors()->assertRedirect(route('staff.clients.show', $patient->uuid));

        $patient->refresh();
        $this->assertSame('Elena', $patient->first_name);
        $this->assertSame('2000-05-10', $patient->birth_date->toDateString());
        $this->assertSame($originalEmail, $patient->email);
        $this->assertSame($password, $patient->password);
        $this->assertTrue($patient->is_active);
    }

    public function test_suspension_blocks_portal_access_and_reactivation_preserves_the_patient_history(): void
    {
        $staff = User::factory()->create()->assignRole('administrator');
        $patient = Client::factory()->create(['email_verified_at' => now(), 'remember_token' => 'remembered']);
        $patient->createToken('session');
        $appointment = Appointment::factory()->for($patient)->create();
        $result = MedicalResult::factory()->for($patient)->published()->create();
        $status = route('staff.clients.status.update', $patient->uuid);
        $profile = route('staff.clients.show', $patient->uuid);

        $this->actingAs($patient, 'client')->get(route('client.dashboard'))->assertOk();
        $this->actingAs($staff, 'staff')->patch($status, ['is_active' => false])->assertRedirect($profile);
        $this->assertFalse($patient->refresh()->is_active);
        $this->assertNotSame('remembered', $patient->remember_token);
        $this->assertSame(0, $patient->tokens()->count());
        $this->get(route('client.dashboard'))->assertRedirect(route('public.login'));
        $this->assertGuest('client');
        $this->assertAuthenticatedAs($staff, 'staff');
        $this->assertModelExists($appointment);
        $this->assertModelExists($result);

        $this->patch($status, ['is_active' => true])->assertRedirect($profile);
        $this->assertTrue($patient->refresh()->is_active);
        $this->actingAs($patient, 'client')->get(route('client.dashboard'))->assertOk();
    }

    private function editData(Client $client): array
    {
        return [
            'first_name' => 'Elena',
            'last_name' => 'García',
            'document_type' => $client->document_type,
            'document_number' => $client->document_number,
            'birth_date' => '2000-05-10',
            'gender' => 'female',
            'phone' => '809-555-0123',
        ];
    }
}
