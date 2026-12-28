<?php

namespace Tests\Feature;

use App\Enums\AppointmentForEnum;
use App\Enums\ClientWhatsAppNotice;
use App\Enums\DayOfWeekEnum;
use App\Models\Appointment;
use App\Models\Client;
use App\Models\ClientWhatsAppMessage;
use App\Models\Doctor;
use App\Models\DoctorSchedule;
use App\Models\MedicalArea;
use App\Models\MedicalResult;
use App\Models\MedicalResultDocument;
use App\Models\User;
use App\Services\ClientWhatsAppService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ClientWhatsAppNotificationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.whatsapp' => [
            'enabled' => true, 'token' => 'testing-token', 'version' => 'v27.0', 'phone_number_id' => '123456',
        ]]);
        Http::preventStrayRequests();
    }

    public function test_consent_is_only_available_to_the_client_and_phone_changes_revoke_it(): void
    {
        $client = Client::factory()->create(['phone' => '809-555-0123']);
        $url = route('client.notifications.show');
        $update = route('client.notifications.update');

        $this->actingAs(User::factory()->create(), 'staff')->get($url)->assertRedirectToRoute('public.login');
        $this->actingAs($client, 'client')->get($url)->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Client/Notifications')
                ->where('preferences.enabled', false)->where('preferences.phone', '+18095550123')
                ->where('preferences.available', true));
        $this->patch($update, ['enabled' => true, 'phone' => '+18095550123'])->assertRedirect($url)->assertSessionHasNoErrors();
        $this->assertNotNull($client->fresh()->whatsapp_opted_in_at);
        $this->assertNotNull($client->fresh()->whatsapp_consent_id);

        $this->patch(route('client.profile.update'), ['phone' => '809-555-0124'])->assertRedirect();
        $this->assertNull($client->fresh()->whatsapp_consent_id);
        $this->assertNull($client->fresh()->whatsapp_opted_in_at);
        $this->patch($update, ['enabled' => true, 'phone' => '+18095550123'])->assertSessionHasErrors('enabled');
        $this->assertNull($client->fresh()->whatsapp_consent_id);

        $this->patch(route('client.profile.update'), ['phone' => '555'])->assertRedirect();
        $this->patch($update, ['enabled' => true])->assertSessionHasErrors('enabled');
        $this->assertNull($client->fresh()->whatsapp_consent_id);
    }

    public function test_appointment_actions_submit_the_expected_templates_and_parameters(): void
    {
        $this->seed(RoleAndPermissionSeeder::class);
        $this->travelTo(now()->setDate(2026, 11, 11)->setTime(9, 0));
        $staff = User::factory()->create()->assignRole('receptionist');
        $client = $this->subscribedClient();
        $doctor = Doctor::factory()->for(User::factory()->state(['is_active' => true]))->create(['is_active' => true]);
        $area = MedicalArea::factory()->create(['is_active' => true]);
        $doctor->medicalAreas()->attach($area);
        DoctorSchedule::factory()->for($doctor)->create(['day_of_week' => DayOfWeekEnum::Thursday->value]);
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.example']]])]);

        $this->actingAs($client, 'client')->post(route('client.appointments.store'), [
            'doctor_uuid' => $doctor->uuid,
            'medical_area_slug' => $area->slug,
            'appointment_for' => AppointmentForEnum::Self->value,
            'appointment_date' => '2026-11-12',
            'reason' => 'Motivo privado',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $appointment = Appointment::query()->sole();
        Http::assertNothingSent();
        $this->artisan('whatsapp:deliver')->expectsOutput('Avisos aceptados por WhatsApp: 1')->assertSuccessful();

        $this->put(route('client.appointments.update', $appointment->uuid), ['appointment_date' => '2026-11-19'])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->artisan('whatsapp:deliver')->assertSuccessful();

        $this->actingAs($staff, 'staff')->patch(route('staff.appointments.cancel', $appointment->uuid), ['note' => 'Nota privada'])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->artisan('whatsapp:deliver')->assertSuccessful();
        $this->artisan('whatsapp:deliver')->expectsOutput('Avisos aceptados por WhatsApp: 0')->assertSuccessful();

        Http::assertSentCount(3);
        foreach ([
            ['cmo_cita_confirmada', ['12/11/2026', '1']],
            ['cmo_cita_reprogramada', ['19/11/2026', '1']],
            ['cmo_cita_cancelada', ['19/11/2026']],
        ] as [$template, $parameters]) {
            Http::assertSent(fn (Request $request) => $request->url() === 'https://graph.facebook.com/v27.0/123456/messages'
                && $request['to'] === '18095550123'
                && $request['template'] === [
                    'name' => $template,
                    'language' => ['code' => 'es'],
                    'components' => [[
                        'type' => 'body',
                        'parameters' => array_map(fn (string $value) => ['type' => 'text', 'text' => $value], $parameters),
                    ]],
                ]);
        }
        $this->assertDatabaseMissing('audit_events', ['module' => 'notifications']);
        $this->assertDatabaseMissing('audit_events', ['action' => 'whatsapp_enabled', 'subject_id' => $client->id]);
        $this->assertDatabaseHas('audit_events', ['module' => 'appointments', 'action' => 'cancelled', 'subject_id' => $appointment->id]);
    }

    public function test_publishing_sends_a_plain_notice_and_withdrawn_results_are_skipped(): void
    {
        $this->seed(RoleAndPermissionSeeder::class);
        Storage::fake('local');
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.result']]])]);
        $client = $this->subscribedClient();
        $staff = User::factory()->create()->assignRole('laboratory');
        $result = MedicalResult::factory()->for($client)->createdBy($staff)->create(['uploaded_by' => $staff->id]);
        $document = MedicalResultDocument::factory()->for($result)->create();
        Storage::disk('local')->put($document->file_path, 'Documento privado');

        $this->actingAs($staff, 'staff')->patch(route('staff.medical-results.publish', $result))->assertSessionHasNoErrors()->assertRedirect();
        $this->patch(route('staff.medical-results.withdraw', $result))->assertSessionHasNoErrors()->assertRedirect();
        $this->artisan('whatsapp:deliver')->expectsOutput('Avisos aceptados por WhatsApp: 0')->assertSuccessful();
        Http::assertNothingSent();

        $this->patch(route('staff.medical-results.publish', $result))->assertSessionHasNoErrors()->assertRedirect();
        $this->artisan('whatsapp:deliver')->expectsOutput('Avisos aceptados por WhatsApp: 1')->assertSuccessful();
        Http::assertSent(fn (Request $request) => $request['template'] === [
            'name' => 'cmo_resultado_disponible', 'language' => ['code' => 'es'],
        ]);
        $this->actingAs($client, 'client')->get(route('client.medical-results.show', $result))->assertOk();
        $this->get(route('client.medical-results.documents.show', [$result, $document]))->assertOk();
        $this->assertDatabaseCount('client_whatsapp_messages', 2);
    }

    public function test_pending_notices_are_skipped_after_consent_changes_or_a_newer_event(): void
    {
        $client = $this->subscribedClient();
        $appointment = Appointment::factory()->for($client)->create();
        $notifications = app(ClientWhatsAppService::class);
        $notifications->appointment($appointment, ClientWhatsAppNotice::AppointmentConfirmed);
        $notifications->appointment($appointment, ClientWhatsAppNotice::AppointmentRescheduled);
        $this->assertSame(1, ClientWhatsAppMessage::query()->where('status', ClientWhatsAppMessage::SKIPPED)->count());
        $notifications->updateConsent($client, false);
        $notifications->updateConsent($client, true, $client->phone);
        $this->assertSame(0, $notifications->deliverPending());
        $this->assertSame(2, ClientWhatsAppMessage::query()->where('status', ClientWhatsAppMessage::SKIPPED)->count());
        $this->assertDatabaseMissing('audit_events', ['action' => 'whatsapp_disabled', 'subject_id' => $client->id]);
    }

    public function test_messages_require_consent_and_throttled_requests_are_retried_later(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::sequence()
            ->push(['error' => ['code' => 130429]], 429)
            ->push(['messages' => [['id' => 'wamid.retry']]])]);
        $client = Client::factory()->create(['phone' => '8095550123']);
        $appointment = Appointment::factory()->for($client)->create();
        $notifications = app(ClientWhatsAppService::class);
        $notifications->appointment($appointment, ClientWhatsAppNotice::AppointmentConfirmed);
        $this->assertDatabaseCount('client_whatsapp_messages', 0);

        $notifications->updateConsent($client, true, $client->phone);
        $notifications->appointment($appointment, ClientWhatsAppNotice::AppointmentConfirmed);
        $this->assertSame(0, $notifications->deliverPending());
        $this->assertSame(0, $notifications->deliverPending());
        Http::assertSentCount(1);

        $this->travel(5)->minutes();
        $this->assertSame(1, $notifications->deliverPending());
        Http::assertSentCount(2);
        $this->assertDatabaseHas('client_whatsapp_messages', [
            'status' => ClientWhatsAppMessage::ACCEPTED, 'provider_message_id' => 'wamid.retry',
        ]);
    }

    private function subscribedClient(): Client
    {
        $client = Client::factory()->create(['phone' => '8095550123', 'email_verified_at' => now()]);
        app(ClientWhatsAppService::class)->updateConsent($client, true, $client->phone);

        return $client->fresh();
    }
}
