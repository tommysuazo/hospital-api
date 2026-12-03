<?php

namespace Tests\Feature;

use App\Models\Appointment;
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
        $this->actingAs($publisher, 'staff')->patch(route('staff.medical-results.publish', $result))->assertSessionHasErrors('medical_result');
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

    public function test_staff_can_repair_and_publish_a_result_with_a_missing_publication_timestamp(): void
    {
        $staff = User::factory()->create()->assignRole('super-admin');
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
        $this->patch(route('staff.medical-results.publish', $result))->assertSessionHasErrors('medical_result');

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
        $result = MedicalResult::factory()->for($client)->published()->create();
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
