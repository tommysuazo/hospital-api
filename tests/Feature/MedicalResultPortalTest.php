<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\AuditEvent;
use App\Models\Client;
use App\Models\MedicalResult;
use App\Models\MedicalResultDocument;
use App\Models\MedicalResultTranslation;
use App\Models\User;
use App\Services\MedicalResultService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MedicalResultPortalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);
        Storage::fake('local');
        Storage::fake('public');
    }

    public function test_result_pages_use_encrypted_history_and_prevent_response_caching(): void
    {
        $staff = User::factory()->create()->assignRole('laboratory');
        $client = Client::factory()->create();
        $result = MedicalResult::factory()->for($client)->published()->create();
        $draft = MedicalResult::factory()->for($client)->create();

        $this->actingAs($client, 'client');
        foreach ([route('client.medical-results.index'), route('client.medical-results.show', $result)] as $url) {
            Inertia::encryptHistory(false);
            $response = $this->get($url)->assertOk()->assertHeaderContains('Cache-Control', 'no-store');
            $this->assertTrue($response->inertiaPage()['encryptHistory']);
        }

        $this->actingAs($staff, 'staff');
        foreach ([
            route('staff.dashboard'),
            route('staff.medical-results.index'),
            route('staff.medical-results.show', $result),
            route('staff.medical-results.create'),
            route('staff.medical-results.edit', $draft),
        ] as $url) {
            Inertia::encryptHistory(false);
            $response = $this->get($url)->assertOk()->assertHeaderContains('Cache-Control', 'no-store');
            $this->assertTrue($response->inertiaPage()['encryptHistory']);
        }
    }

    public function test_logout_invalidates_the_session_and_clears_inertia_history(): void
    {
        $staff = User::factory()->create()->assignRole('viewer');
        $client = Client::factory()->create();
        $result = MedicalResult::factory()->for($client)->published()->create();

        $this->actingAs($staff, 'staff')->actingAs($client, 'client');
        $this->post(route('public.auth.logout'))->assertRedirectToRoute('public.login');

        $this->assertGuest('staff');
        $this->assertGuest('client');
        $this->assertTrue($this->get(route('public.login'))->assertOk()->inertiaPage()['clearHistory']);
        $this->assertFalse($this->get(route('public.login'))->assertOk()->inertiaPage()['clearHistory']);
        $this->get(route('client.medical-results.show', $result))->assertRedirectToRoute('public.login');
    }

    public function test_client_cannot_see_a_correction_saved_after_the_route_loads_the_published_result(): void
    {
        $client = Client::factory()->create();
        $result = MedicalResult::factory()->for($client)->published()->create();
        $this->editAfterRouteBinding($result);

        $this->actingAs($client, 'client')->get(route('client.medical-results.show', $result))
            ->assertForbidden()->assertDontSee('Corrección inédita');
        $this->assertSame('withdrawn', $result->refresh()->displayStatus());
    }

    public function test_client_cannot_download_a_document_if_the_result_is_withdrawn_after_route_binding(): void
    {
        $client = Client::factory()->create();
        $result = MedicalResult::factory()->for($client)->published()->create();
        $document = MedicalResultDocument::factory()->for($result)->create();
        Storage::disk('local')->put($document->file_path, $this->pdfContent());
        $this->editAfterRouteBinding($result);

        $this->actingAs($client, 'client')->get(route('client.medical-results.documents.show', [$result, $document]))
            ->assertForbidden();
        $this->assertSame('withdrawn', $result->refresh()->displayStatus());
    }

    public function test_staff_can_upload_publish_and_withdraw_a_result_for_its_patient(): void
    {
        $staff = User::factory()->create()->assignRole('laboratory');
        $client = Client::factory()->create();
        $other = Client::factory()->create();
        $appointment = Appointment::factory()->for($client)->create();
        Appointment::factory()->for($other)->create();

        $this->actingAs($staff, 'staff')->get(route('staff.medical-results.create', ['client_uuid' => $client->uuid]))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Staff/MedicalResults/Form')->has('appointments', 1)
                ->where('canUploadDocuments', true)
                ->where('backUrl', route('staff.medical-results.index'))
                ->where('appointments.0.value', $appointment->uuid));

        $this->post(route('staff.medical-results.store'), [
            'client_uuid' => $client->uuid,
            'appointment_uuid' => $appointment->uuid,
            'title' => 'Hemograma completo',
            'description' => 'Informe de laboratorio',
            'files' => [
                $this->pdf(),
                UploadedFile::fake()->createWithContent('foto.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jv6sAAAAASUVORK5CYII=')),
            ],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $result = MedicalResult::query()->sole();
        $this->assertSame('draft', $result->status);
        $this->assertSame($staff->id, $result->created_by);
        $this->assertSame($staff->id, $result->uploaded_by);
        $this->assertSame($appointment->id, $result->appointment_id);
        $this->assertCount(2, $result->documents);
        $this->assertEqualsCanonicalizing(['application/pdf', 'image/png'], $result->documents->pluck('mime_type')->all());

        foreach ($result->documents as $document) {
            Storage::disk('local')->assertExists($document->file_path);
            Storage::disk('public')->assertMissing($document->file_path);
        }

        $pdf = $result->documents->firstWhere('mime_type', 'application/pdf');
        $photo = $result->documents->firstWhere('mime_type', 'image/png');
        $viewerUrl = route('client.medical-results.show', $result);
        $downloadUrl = route('client.medical-results.documents.show', [$result, $pdf]);

        $this->actingAs($client, 'client')->get($viewerUrl)->assertForbidden();
        $this->get($downloadUrl)->assertForbidden();
        $this->get(route('client.medical-results.index'))->assertInertia(fn (Assert $page) => $page
            ->component('Client/MedicalResults/Index')->has('results.data', 0));

        $this->actingAs($staff, 'staff')->patch(route('staff.medical-results.publish', $result))
            ->assertRedirect(route('staff.medical-results.show', $result));
        $this->assertSame($staff->id, $result->refresh()->published_by);
        $this->assertNotNull($result->published_at);

        $this->actingAs($other, 'client')->get($viewerUrl)->assertForbidden();
        $this->get($downloadUrl)->assertForbidden();
        $this->get(route('client.medical-results.index'))->assertInertia(fn (Assert $page) => $page->has('results.data', 0));

        $this->actingAs($client, 'client')->get($viewerUrl)->assertInertia(fn (Assert $page) => $page
            ->component('Client/MedicalResults/Show')
            ->where('result.title', 'Hemograma completo')
            ->has('result.documents', 2)
            ->missing('result.documents.0.file_path')
            ->missing('result.uploadedBy')
            ->missing('result.client'));
        $this->get(route('client.medical-results.index', ['search' => 'Hemograma']))->assertInertia(fn (Assert $page) => $page
            ->has('results.data', 1)->where('results.meta.total', 1)->where('results.data.0.uuid', $result->uuid)
            ->where('results.data.0.documentCount', 2)->missing('results.data.0.documents'));
        $this->get($downloadUrl)->assertOk()->assertDownload('informe.pdf')->assertStreamedContent($this->pdfContent());
        $this->get(route('client.medical-results.documents.show', [$result, $photo, 'preview' => 1]))
            ->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('Content-Disposition', 'inline; filename=foto.png');

        $this->actingAs($staff, 'staff')->patch(route('staff.medical-results.withdraw', $result))
            ->assertRedirect(route('staff.medical-results.show', $result));
        $this->assertSame('withdrawn', $result->refresh()->displayStatus());
        $this->assertSame($staff->id, $result->withdrawn_by);
        $this->actingAs($client, 'client')->get($downloadUrl)->assertForbidden();
        $this->get(route('client.medical-results.index'))->assertInertia(fn (Assert $page) => $page->has('results.data', 0));
        $audit = AuditEvent::query()->where('module', 'medical-results')->orderBy('id')->get();
        $this->assertSame(['created', 'uploaded', 'published', 'withdrawn'], $audit->pluck('action')->all());
        $this->assertSame(['attachments' => 2], $audit[1]->details);
        $this->assertSame("Resultado #{$result->id}", $audit[1]->subject_label);
    }

    public function test_validation_prevents_invalid_uploads_and_mismatched_appointments(): void
    {
        $staff = User::factory()->create()->assignRole('laboratory');
        $client = Client::factory()->create();
        $otherAppointment = Appointment::factory()->create();
        $data = ['client_uuid' => $client->uuid, 'title' => 'Informe'];
        $svg = UploadedFile::fake()->createWithContent('falso.pdf', '<svg xmlns="http://www.w3.org/2000/svg"></svg>');

        $this->actingAs($staff, 'staff')->post(route('staff.medical-results.store'), [
            ...$data,
            'files' => [new UploadedFile($svg->getPathname(), 'falso.pdf', 'application/pdf', null, true)],
        ])->assertSessionHasErrors('files.0');

        $this->post(route('staff.medical-results.store'), [
            ...$data,
            'files' => [$this->pdf()->size(10241)],
        ])->assertSessionHasErrors('files.0');

        $this->post(route('staff.medical-results.store'), [
            ...$data,
            'appointment_uuid' => $otherAppointment->uuid,
            'files' => [$this->pdf()],
        ])->assertSessionHasErrors('medical_result');

        $this->assertDatabaseCount('medical_results', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_staff_permissions_and_document_parent_are_enforced(): void
    {
        $viewer = User::factory()->create()->assignRole('viewer');
        $worker = User::factory()->create()->assignRole('records-manager');
        $unauthorized = User::factory()->create();
        $result = MedicalResult::factory()->create();
        $otherDocument = MedicalResultDocument::factory()->create();

        $this->get(route('client.medical-results.index'))->assertRedirect(route('public.login'));
        $this->actingAs($unauthorized, 'staff')->get(route('staff.medical-results.index'))->assertForbidden();
        $this->actingAs($viewer, 'staff')->get(route('staff.medical-results.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Staff/MedicalResults/Index')->where('canCreate', false));
        $this->get(route('staff.medical-results.create'))->assertForbidden();
        $this->get(route('staff.medical-results.edit', $result))->assertForbidden();
        $this->get(route('staff.medical-results.documents.show', [$result, $otherDocument]))->assertNotFound();
        $this->actingAs($worker, 'staff')->patch(route('staff.medical-results.publish', $result))->assertForbidden();

        $publisher = User::factory()->create()->assignRole(Role::findByName('doctor', 'web'));
        $this->actingAs($publisher, 'staff')->patch(route('staff.medical-results.publish', $result))->assertForbidden();
    }

    public function test_staff_without_an_upload_role_cannot_attach_files_and_only_the_uploader_can_publish(): void
    {
        $recordsManager = User::factory()->create()->assignRole('records-manager');
        $recordsManager->givePermissionTo(Permission::findByName('medical-results.publish', 'web'));
        $admin = User::factory()->create()->assignRole('super-admin');
        $doctor = User::factory()->create()->assignRole('doctor');
        $technician = User::factory()->create()->assignRole('laboratory');
        $client = Client::factory()->create();
        $data = ['client_uuid' => $client->uuid, 'title' => 'Informe'];
        $store = route('staff.medical-results.store');

        $this->actingAs($recordsManager, 'staff')->get(route('staff.medical-results.create'))->assertInertia(
            fn (Assert $page) => $page->where('canUploadDocuments', false)
        );
        $this->post($store, [...$data, 'files' => [$this->pdf()]])->assertForbidden();

        $this->post($store, [...$data, 'uploaded_by' => $doctor->id])
            ->assertSessionHasNoErrors()->assertRedirect();
        $result = MedicalResult::query()->sole();
        $this->assertSame($recordsManager->id, $result->created_by);
        $this->assertNull($result->uploaded_by);

        $show = route('staff.medical-results.show', $result);
        $update = route('staff.medical-results.update', $result);
        $publish = route('staff.medical-results.publish', $result);

        $this->post($update, [
            '_method' => 'put', 'title' => 'Informe', 'files' => [$this->pdf()],
        ])->assertForbidden();
        $this->assertSame([], Storage::disk('local')->allFiles());

        $this->actingAs($doctor, 'staff')->post($update, [
            '_method' => 'put', 'title' => 'Informe', 'files' => [$this->pdf()],
        ])->assertSessionHasNoErrors()->assertRedirect($show);
        $this->assertSame($doctor->id, $result->refresh()->uploaded_by);
        $this->get($show)->assertInertia(fn (Assert $page) => $page
            ->where('canPublish', true)
            ->where('result.uploadedBy', trim("{$doctor->first_name} {$doctor->last_name}")));

        foreach ([$technician, $recordsManager, $admin] as $staff) {
            $this->actingAs($staff, 'staff')->get($show)
                ->assertInertia(fn (Assert $page) => $page->where('canPublish', false));
            $this->patch($publish)->assertForbidden();
        }
        $this->assertFalse($result->refresh()->isPublished());

        $this->actingAs($doctor, 'staff')->patch($publish)->assertRedirect($show);
        $this->assertSame($doctor->id, $result->refresh()->published_by);
    }

    public function test_super_admin_can_create_and_edit_results_with_attachments_and_publish_their_own_upload(): void
    {
        $admin = User::factory()->create()->assignRole('super-admin');
        $client = Client::factory()->create();

        $this->actingAs($admin, 'staff')->get(route('staff.medical-results.create'))
            ->assertInertia(fn (Assert $page) => $page->where('canUploadDocuments', true));

        $this->post(route('staff.medical-results.store'), [
            'client_uuid' => $client->uuid,
            'title' => 'Informe inicial',
            'files' => [$this->pdf()],
        ])->assertSessionHasNoErrors();

        $result = MedicalResult::query()->sole();
        $show = route('staff.medical-results.show', $result);
        $this->assertSame($admin->id, $result->uploaded_by);
        $this->assertCount(1, $result->documents);
        Storage::disk('local')->assertExists($result->documents->sole()->file_path);

        $this->get(route('staff.medical-results.edit', $result))
            ->assertInertia(fn (Assert $page) => $page->where('canUploadDocuments', true));
        $this->post(route('staff.medical-results.update', $result), [
            '_method' => 'put',
            'title' => 'Informe corregido',
            'remove_documents' => [$result->documents->sole()->uuid],
            'files' => [$this->pdf()],
        ])->assertSessionHasNoErrors()->assertRedirect($show);

        $this->get($show)->assertInertia(fn (Assert $page) => $page
            ->where('result.title', 'Informe corregido')
            ->has('result.documents', 1)
            ->where('canPublish', true));

        $this->patch(route('staff.medical-results.publish', $result))
            ->assertSessionHasNoErrors()->assertRedirect($show);
        $this->assertSame($admin->id, $result->refresh()->published_by);
    }

    public function test_a_different_uploader_must_replace_all_existing_attachments_to_publish(): void
    {
        $original = User::factory()->create()->assignRole('laboratory');
        $replacement = User::factory()->create()->assignRole('doctor');
        $result = MedicalResult::factory()->create(['uploaded_by' => $original->id]);
        $documents = MedicalResultDocument::factory()->count(2)->for($result)->create();
        $update = route('staff.medical-results.update', $result);
        $publish = route('staff.medical-results.publish', $result);

        $this->actingAs($replacement, 'staff')->post($update, [
            '_method' => 'put',
            'title' => 'Informe',
            'remove_documents' => [$documents->first()->uuid],
            'files' => [$this->pdf()],
        ])->assertSessionHasErrors('medical_result');
        $this->assertSame($original->id, $result->refresh()->uploaded_by);
        $this->assertCount(2, $result->documents);

        $this->post($update, [
            '_method' => 'put',
            'title' => 'Informe actualizado',
            'remove_documents' => $documents->pluck('uuid')->all(),
            'files' => [$this->pdf()],
        ])->assertSessionHasNoErrors();
        $this->assertCount(1, $result->refresh()->documents);
        $this->assertSame($replacement->id, $result->uploaded_by);
        $this->actingAs($original, 'staff')->patch($publish)->assertForbidden();
        $this->actingAs($replacement, 'staff')->patch($publish)->assertSessionHasNoErrors();
        $this->assertSame($replacement->id, $result->refresh()->published_by);
    }

    public function test_staff_with_only_write_permissions_returns_to_the_dashboard_after_result_changes(): void
    {
        $role = Role::findByName('laboratory', 'web');
        $role->syncPermissions(
            Permission::findByName('medical-results.create', 'web'),
            Permission::findByName('medical-results.update', 'web'),
            Permission::findByName('medical-results.publish', 'web'),
            Permission::findByName('medical-results.delete', 'web'),
        );
        $staff = User::factory()->create()->assignRole($role);
        $client = Client::factory()->create();
        $dashboard = route('staff.dashboard');

        $this->actingAs($staff, 'staff')->get(route('staff.medical-results.create'))->assertInertia(fn (Assert $page) => $page
            ->where('backUrl', $dashboard));
        $this->post(route('staff.medical-results.store'), [
            'client_uuid' => $client->uuid,
            'title' => 'Informe',
            'files' => [$this->pdf()],
        ])->assertRedirect($dashboard)->assertSessionHas('status', 'Borrador guardado.');

        $result = MedicalResult::query()->sole();
        $this->get($dashboard)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Staff/Dashboard')->where('status', 'Borrador guardado.'));
        $this->get(route('staff.medical-results.index'))->assertForbidden();
        $this->get(route('staff.medical-results.show', $result))->assertForbidden();
        $this->get(route('staff.medical-results.edit', $result))->assertInertia(fn (Assert $page) => $page
            ->where('backUrl', $dashboard));

        $this->put(route('staff.medical-results.update', $result), ['title' => 'Informe actualizado'])
            ->assertRedirect($dashboard)->assertSessionHas('status', 'Cambios guardados.');
        $this->assertSame('Informe actualizado', $result->translations()->sole()->title);

        $this->patch(route('staff.medical-results.publish', $result))
            ->assertRedirect($dashboard)->assertSessionHas('status', 'Resultado publicado.');
        $this->assertTrue($result->refresh()->isPublished());

        $this->patch(route('staff.medical-results.withdraw', $result))
            ->assertRedirect($dashboard)->assertSessionHas('status', 'Resultado retirado.');
        $this->assertSame('withdrawn', $result->refresh()->displayStatus());

        $this->delete(route('staff.medical-results.destroy', $result))
            ->assertRedirect($dashboard)->assertSessionHas('status', 'Borrador eliminado.');
        $this->assertSoftDeleted($result);
    }

    public function test_staff_with_list_access_returns_to_the_list_when_the_detail_is_unavailable(): void
    {
        $staff = User::factory()->create();
        $staff->givePermissionTo(
            Permission::findByName('medical-results.create', 'web'),
            Permission::findByName('medical-results.delete', 'web'),
            Permission::findByName('medical-results.viewAny', 'web'),
        );
        $client = Client::factory()->create();
        $index = route('staff.medical-results.index');

        $this->actingAs($staff, 'staff')->post(route('staff.medical-results.store'), [
            'client_uuid' => $client->uuid,
            'title' => 'Informe',
        ])->assertRedirect($index)->assertSessionHas('status', 'Borrador guardado.');

        $result = MedicalResult::query()->sole();
        $this->get($index)->assertOk()->assertInertia(fn (Assert $page) => $page->has('viewableResults', 0));
        $this->get(route('staff.medical-results.show', $result))->assertForbidden();
        $this->delete(route('staff.medical-results.destroy', $result))
            ->assertRedirect($index)->assertSessionHas('status', 'Borrador eliminado.');
        $this->assertSoftDeleted($result);
    }

    public function test_editing_replaces_documents_only_after_a_result_is_withdrawn(): void
    {
        $staff = User::factory()->create()->assignRole('laboratory');
        $result = MedicalResult::factory()->published()->create();
        $document = MedicalResultDocument::factory()->for($result)->create();
        Storage::disk('local')->put($document->file_path, 'old document');
        $edit = route('staff.medical-results.update', $result);

        $this->actingAs($staff, 'staff')->put($edit, ['title' => 'Corregido'])->assertSessionHasErrors('medical_result');
        $this->patch(route('staff.medical-results.withdraw', $result));

        $this->post($edit, [
            '_method' => 'put',
            'title' => 'Corregido',
            'remove_documents' => [$document->uuid],
            'files' => [$this->pdf()],
        ])->assertSessionHasNoErrors()->assertRedirect(route('staff.medical-results.show', $result));

        $this->assertSoftDeleted($document);
        $this->assertCount(1, $result->refresh()->documents);
        $this->assertSame('Corregido', $result->translations()->sole()->title);
        $this->get(route('staff.medical-results.documents.show', [$result, $document]))->assertNotFound();
        $this->patch(route('staff.medical-results.publish', $result))->assertSessionHasNoErrors();
        $this->assertTrue($result->refresh()->isPublished());
    }

    public function test_staff_can_search_results_by_the_combined_patient_name(): void
    {
        $staff = User::factory()->create()->assignRole('viewer');
        $client = Client::factory()->create([
            'first_name' => 'María',
            'last_name' => 'Rodríguez',
            'document_number' => '001-4321987-1',
        ]);
        $result = MedicalResult::factory()->for($client)->create();
        MedicalResult::factory()->for(Client::factory()->create(['first_name' => 'María', 'last_name' => 'Santos']))->create();
        MedicalResult::factory()->for(Client::factory()->create(['first_name' => 'Lucía', 'last_name' => 'Rodríguez']))->create();

        $this->actingAs($staff, 'staff');
        foreach (['María Rodríguez', 'ría Rodr', '001-4321987-1'] as $search) {
            $this->get(route('staff.medical-results.index', ['search' => $search]))->assertInertia(fn (Assert $page) => $page
                ->has('results.data', 1)->where('results.data.0.uuid', $result->uuid));
        }
        foreach (['María', 'Rodríguez'] as $search) {
            $this->get(route('staff.medical-results.index', ['search' => $search]))
                ->assertInertia(fn (Assert $page) => $page->has('results.data', 2));
        }
    }

    public function test_zero_is_a_search_term_in_both_results_portals(): void
    {
        $staff = User::factory()->create()->assignRole('viewer');
        $client = Client::factory()->create(['document_number' => '12345678911']);
        $other = Client::factory()->create(['document_number' => '01234567891']);
        $byTitle = MedicalResult::factory()->for($client)->published()->create();
        MedicalResultTranslation::factory()->for($byTitle)->create(['title' => 'Estudio 0']);
        $unmatched = MedicalResult::factory()->for($client)->published()->create();
        MedicalResultTranslation::factory()->for($unmatched)->create(['title' => 'Hemograma']);
        $byDocument = MedicalResult::factory()->for($other)->published()->create();

        $response = $this->actingAs($staff, 'staff')->get(route('staff.medical-results.index', ['search' => '0']))
            ->assertInertia(fn (Assert $page) => $page->where('filters.search', '0')->has('results.data', 2));
        $this->assertEqualsCanonicalizing(
            [$byDocument->uuid, $byTitle->uuid],
            array_column($response->inertiaProps('results.data'), 'uuid'),
        );
        $this->get(route('staff.medical-results.index', ['search' => '']))
            ->assertInertia(fn (Assert $page) => $page->has('results.data', 3));

        $this->actingAs($client, 'client')->get(route('client.medical-results.index', ['search' => '0']))
            ->assertInertia(fn (Assert $page) => $page->where('filters.search', '0')
                ->has('results.data', 1)->where('results.data.0.uuid', $byTitle->uuid));
        $this->get(route('client.medical-results.index', ['search' => '']))
            ->assertInertia(fn (Assert $page) => $page->has('results.data', 2));
    }

    public function test_staff_can_sort_the_results_table_and_see_the_account_that_uploaded_each_result(): void
    {
        $viewer = User::factory()->create()->assignRole('viewer');
        $creator = User::factory()->create(['first_name' => 'Elena', 'last_name' => 'Mora']);
        $uploader = User::factory()->create(['first_name' => 'Zoé', 'last_name' => 'Reyes']);
        $otherUploader = User::factory()->create(['first_name' => 'Ana', 'last_name' => 'Cruz']);
        $client = Client::factory()->create(['first_name' => 'Clara', 'last_name' => 'Díaz']);
        $otherClient = Client::factory()->create(['first_name' => 'Alba', 'last_name' => 'López']);
        $published = MedicalResult::factory()->for($client)->createdBy($creator)->published()->create([
            'uploaded_by' => $uploader->id, 'created_at' => '2026-12-01 08:00:00',
        ]);
        $draft = MedicalResult::factory()->for($otherClient)->create([
            'uploaded_by' => $otherUploader->id, 'created_at' => '2026-12-02 08:00:00',
        ]);
        $withdrawn = MedicalResult::factory()->for($client)->createdBy($creator)->create([
            'withdrawn_at' => '2026-12-03 09:00:00', 'created_at' => '2026-12-03 08:00:00',
        ]);
        MedicalResultTranslation::factory()->for($published)->create(['locale' => 'es', 'title' => 'Análisis']);
        MedicalResultTranslation::factory()->for($published)->create(['locale' => 'en', 'title' => 'Zeta']);
        MedicalResultTranslation::factory()->for($draft)->create(['locale' => 'es', 'title' => 'Hemograma']);
        $uploader->delete();

        $this->actingAs($viewer, 'staff')->get(route('staff.medical-results.index', ['sort' => 'title', 'direction' => 'asc']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.sort', 'title')
                ->where('filters.direction', 'asc')
                ->where('results.data.0.title', 'Análisis')
                ->where('results.data.0.client.name', 'Clara Díaz')
                ->where('results.data.0.uploadedBy', 'Zoé Reyes')
                ->where('results.data.0.registeredAt', '2026-12-01')
                ->where('results.data.0.status', 'published')
                ->where('results.data.2.title', 'Resultado médico')
                ->where('results.data.2.uploadedBy', null)
                ->has('viewableResults', 3));

        foreach (['client' => $draft, 'uploadedBy' => $draft, 'registeredAt' => $published, 'status' => $draft] as $sort => $first) {
            $this->get(route('staff.medical-results.index', ['sort' => $sort, 'direction' => 'asc']))
                ->assertInertia(fn (Assert $page) => $page->where('results.data.0.uuid', $first->uuid));
        }
        $this->get(route('staff.medical-results.index', ['sort' => 'status', 'direction' => 'desc']))
            ->assertInertia(fn (Assert $page) => $page->where('results.data.0.uuid', $withdrawn->uuid));

        $this->get(route('staff.medical-results.index', [
            'search' => 'Clara Díaz', 'date' => '2026-12-01', 'sort' => 'title', 'direction' => 'desc',
        ]))->assertInertia(fn (Assert $page) => $page
            ->has('results.data', 1)->where('results.data.0.uuid', $published->uuid));
        $this->get(route('staff.medical-results.index', ['sort' => 'actions']))
            ->assertSessionHasErrors('sort');

        $this->actingAs($client, 'client')->get(route('client.medical-results.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('results.data', 1)
                ->missing('results.data.0.uploadedBy'));
    }

    public function test_staff_can_repair_and_publish_a_result_with_a_missing_publication_timestamp(): void
    {
        $staff = User::factory()->create()->assignRole('super-admin', 'laboratory');
        $client = Client::factory()->create();
        $result = MedicalResult::factory()->for($client)->published()->create(['published_at' => null]);
        $show = route('client.medical-results.show', $result);

        $this->actingAs($client, 'client')->get($show)->assertForbidden();
        $this->get(route('client.medical-results.index'))->assertInertia(fn (Assert $page) => $page->has('results.data', 0));

        $this->actingAs($staff, 'staff')->get(route('staff.medical-results.show', $result))
            ->assertInertia(fn (Assert $page) => $page->where('result.status', 'draft')->where('canEdit', true)->where('canDelete', true));
        $this->get(route('staff.medical-results.edit', $result))->assertOk();
        $this->get(route('staff.dashboard'))->assertInertia(fn (Assert $page) => $page->where('stats.draftResults', 1));
        $this->get(route('staff.medical-results.index', ['status' => 'draft']))->assertInertia(fn (Assert $page) => $page
            ->has('results.data', 1)->where('results.data.0.uuid', $result->uuid));
        $this->get(route('staff.medical-results.index', ['status' => 'published']))
            ->assertInertia(fn (Assert $page) => $page->has('results.data', 0));
        $this->patch(route('staff.medical-results.publish', $result))->assertForbidden();

        $this->post(route('staff.medical-results.update', $result), [
            '_method' => 'put',
            'title' => 'Informe reparado',
            'files' => [$this->pdf()],
        ])->assertSessionHasNoErrors()->assertRedirect(route('staff.medical-results.show', $result));
        $this->assertSame('draft', $result->refresh()->status);
        $this->assertNull($result->published_at);

        $this->patch(route('staff.medical-results.publish', $result))->assertSessionHasNoErrors();
        $this->assertNotNull($result->refresh()->published_at);
        $this->actingAs($client, 'client')->get($show)->assertInertia(fn (Assert $page) => $page
            ->where('result.status', 'published')->where('result.title', 'Informe reparado')->has('result.documents', 1));
    }

    public function test_staff_can_withdraw_or_delete_results_with_a_missing_publication_timestamp(): void
    {
        $staff = User::factory()->create()->assignRole('super-admin');
        $withdrawn = MedicalResult::factory()->published()->create(['published_at' => null]);
        $deleted = MedicalResult::factory()->published()->create(['published_at' => null]);

        $this->actingAs($staff, 'staff')->patch(route('staff.medical-results.withdraw', $withdrawn))
            ->assertRedirect(route('staff.medical-results.show', $withdrawn));
        $this->assertSame('draft', $withdrawn->refresh()->status);
        $this->assertNotNull($withdrawn->withdrawn_at);
        $this->get(route('staff.medical-results.edit', $withdrawn))->assertOk();

        $this->delete(route('staff.medical-results.destroy', $deleted))->assertRedirect(route('staff.medical-results.index'));
        $this->assertSoftDeleted($deleted);
    }

    public function test_client_sees_the_corrected_spanish_text_until_staff_reviews_the_english_translation(): void
    {
        $staff = User::factory()->create()->assignRole('laboratory');
        $client = Client::factory()->create();
        $result = MedicalResult::factory()->for($client)->published()->create(['uploaded_by' => $staff->id]);
        $document = MedicalResultDocument::factory()->for($result)->create();
        Storage::disk('local')->put($document->file_path, $this->pdfContent());
        MedicalResultTranslation::factory()->for($result)->create([
            'locale' => 'es', 'title' => 'Estudio anterior', 'description' => 'Descripción anterior',
        ]);
        $english = MedicalResultTranslation::factory()->for($result)->create([
            'locale' => 'en', 'title' => 'Previous report', 'description' => 'Previous description',
        ]);
        $show = route('client.medical-results.show', $result);
        $edit = route('staff.medical-results.update', $result);
        $withdraw = route('staff.medical-results.withdraw', $result);
        $publish = route('staff.medical-results.publish', $result);
        $correction = ['title' => 'Estudio corregido', 'description' => 'Descripción corregida'];

        $this->actingAs($client, 'client')->get($show)->assertInertia(fn (Assert $page) => $page
            ->where('result.title', 'Previous report'));

        $this->actingAs($staff, 'staff')->patch($withdraw);
        $this->put($edit, $correction)->assertSessionHasNoErrors();
        $this->assertTrue($english->refresh()->requires_review);
        $this->get(route('staff.medical-results.edit', $result))->assertInertia(fn (Assert $page) => $page
            ->where('result.englishTranslation.requiresReview', true)
            ->where('result.englishTranslation.title', 'Previous report'));
        $this->patch($publish)->assertSessionHasNoErrors();

        $this->actingAs($client, 'client')->get($show)->assertInertia(fn (Assert $page) => $page
            ->where('result.title', 'Estudio corregido')
            ->where('result.description', 'Descripción corregida')
            ->missing('result.englishTranslation'));
        $this->get(route('client.medical-results.index', ['search' => 'Previous report']))
            ->assertInertia(fn (Assert $page) => $page->has('results.data', 0));

        $this->actingAs($staff, 'staff')->patch($withdraw);
        $this->put($edit, [...$correction, 'review_english' => true])->assertSessionHasErrors('english_title');
        $this->put($edit, [
            ...$correction,
            'review_english' => true,
            'english_title' => 'Corrected report',
            'english_description' => 'Corrected description',
        ])->assertSessionHasNoErrors();
        $this->assertFalse($english->refresh()->requires_review);
        $this->patch($publish)->assertSessionHasNoErrors();

        $this->actingAs($client, 'client')->get($show)->assertInertia(fn (Assert $page) => $page
            ->where('result.title', 'Corrected report')->where('result.description', 'Corrected description'));
    }

    public function test_adding_a_document_requires_review_even_when_the_spanish_text_is_unchanged(): void
    {
        $staff = User::factory()->create()->assignRole('laboratory');
        $result = MedicalResult::factory()->create();
        MedicalResultTranslation::factory()->for($result)->create([
            'locale' => 'es', 'title' => 'Estudio', 'description' => null,
        ]);
        $english = MedicalResultTranslation::factory()->for($result)->create(['locale' => 'en']);
        $update = route('staff.medical-results.update', $result);

        $this->actingAs($staff, 'staff')->put($update, ['title' => 'Estudio'])->assertSessionHasNoErrors();
        $this->assertFalse($english->refresh()->requires_review);
        $this->post($update, ['_method' => 'put', 'title' => 'Estudio', 'files' => [$this->pdf()]])
            ->assertSessionHasNoErrors();
        $this->assertTrue($english->refresh()->requires_review);
    }

    private function editAfterRouteBinding(MedicalResult $result): void
    {
        $staff = User::factory()->create();
        $service = app(MedicalResultService::class);
        $edited = false;

        MedicalResult::retrieved(function (MedicalResult $bound) use ($result, $staff, $service, &$edited): void {
            if ($edited || ! $bound->is($result)) {
                return;
            }

            $edited = true;
            $service->withdraw($bound, $staff);
            $service->saveDraft($staff, ['title' => 'Corrección inédita'], $bound);
        });
    }

    private function pdf(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('informe.pdf', $this->pdfContent());
    }

    private function pdfContent(): string
    {
        return "%PDF-1.4\n% Informe de prueba\n%%EOF\n";
    }
}
