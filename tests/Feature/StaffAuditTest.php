<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\AppointmentHistory;
use App\Models\AuditEvent;
use App\Models\Client;
use App\Models\User;
use App\Notifications\AuthVerificationCodeNotification;
use App\Services\AuditService;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StaffAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_active_staff_with_audit_access_can_see_the_list_and_detail(): void
    {
        $this->seed(RoleAndPermissionSeeder::class);
        $viewer = User::factory()->create()->assignRole('viewer');
        $client = Client::factory()->create();
        app(AuditService::class)->account('registered', $client, $client);
        $event = AuditEvent::query()->sole();

        $this->actingAs($client, 'client')->get(route('staff.audit.index'))
            ->assertRedirect(route('public.login'));
        $this->actingAs($viewer, 'staff')->get(route('staff.audit.index'))->assertForbidden();
        $this->get(route('staff.audit.show', $event))->assertForbidden();
        $this->get(route('staff.dashboard'))->assertInertia(fn (Assert $page) => $page->where('auth.can_view_audit', false));

        $viewer->givePermissionTo('audit.viewAny');
        $response = $this->actingAs($viewer->fresh(), 'staff')->get(route('staff.audit.index'))
            ->assertOk()->assertInertia(fn (Assert $page) => $page->component('Staff/Audit/Index')
            ->where('auth.type', 'staff')->where('auth.can_view_audit', true));
        $this->assertTrue($response->inertiaPage()['encryptHistory']);
        $this->get(route('staff.audit.show', $event))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Staff/Audit/Show')->where('event.id', $event->id)->where('event.actorType', 'Cliente'));
    }

    public function test_the_list_is_chronological_and_applies_the_submitted_filters(): void
    {
        $this->seed(RoleAndPermissionSeeder::class);
        $staff = User::factory()->create(['first_name' => 'Laura', 'last_name' => 'Ramírez'])->assignRole('administrator');
        $audit = app(AuditService::class);
        $this->travelTo(CarbonImmutable::parse('2026-12-17 02:00:00', 'UTC'));
        foreach (range(1, 11) as $id) {
            $audit->record('medical-results', 'published', $id, "Resultado #{$id}", $staff);
        }
        $audit->record('medical-results', 'withdrawn', 12, 'Resultado #12', $staff);
        $this->travelTo(CarbonImmutable::parse('2026-12-17 04:00:00', 'UTC'));
        $audit->record('medical-results', 'published', 13, 'Resultado #13', $staff);

        $filters = ['from' => '2026-12-16', 'until' => '2026-12-16', 'search' => 'laura', 'module' => 'medical-results', 'action' => 'published'];
        $this->actingAs($staff, 'staff')->get(route('staff.audit.index', $filters))
            ->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('events.meta.total', 11)->has('events.data', 10)
            ->where('events.data.0.subject', 'Resultado #11')
            ->where('events.data.0.date', '16/12/2026')
            ->missing('events.data.0.details'));
        $this->get(route('staff.audit.index', [...$filters, 'page' => 2]))->assertInertia(fn (Assert $page) => $page
            ->has('events.data', 1)->where('events.data.0.subject', 'Resultado #1'));
        $this->get(route('staff.audit.index', ['search' => '%']))->assertInertia(fn (Assert $page) => $page->has('events.data', 0));
    }

    public function test_existing_appointment_history_is_imported_without_its_clinical_notes(): void
    {
        $appointment = Appointment::factory()->create();
        $actor = User::factory()->create(['first_name' => 'Eva', 'last_name' => 'Martínez']);
        $history = AppointmentHistory::factory()->for($appointment)->create([
            'event' => 'cancelled',
            'actor_type' => User::class,
            'actor_id' => $actor->id,
            'new_values' => ['status' => 'cancelled', 'note' => 'Nota privada'],
        ]);

        $migration = require database_path('migrations/2026_12_28_000002_backfill_audit_events.php');
        $migration->up();

        $event = AuditEvent::query()->where('module', 'appointments')->sole();
        $this->assertSame($appointment->id, $event->subject_id);
        $this->assertSame('cancelled', $event->action);
        $this->assertSame('Eva Martínez', $event->actor_name);
        $this->assertTrue($event->occurred_at->equalTo($history->created_at));
        $this->assertArrayNotHasKey('note', $event->details ?? []);
    }

    public function test_sending_a_verification_email_creates_no_audit_event(): void
    {
        $client = Client::factory()->create(['email_verified_at' => null]);
        $client->notify(new AuthVerificationCodeNotification('867530', 'registration'));

        $this->assertDatabaseCount('audit_events', 0);
    }

    public function test_existing_notification_events_are_excluded_from_the_list_and_detail(): void
    {
        $this->seed(RoleAndPermissionSeeder::class);
        $staff = User::factory()->create()->assignRole('super-admin');
        $client = Client::factory()->create();
        $audit = app(AuditService::class);
        $audit->account('registered', $client, $client);
        $audit->account('whatsapp_enabled', $client, $client);
        $audit->record('auth', 'verification_sent', $client->id, 'Correo de verificación');
        $audit->record('notifications', 'whatsapp_submitted', $client->id, 'Aviso al cliente');

        $this->actingAs($staff, 'staff')->get(route('staff.audit.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('events.meta.total', 1)
                ->where('events.data.0.action', 'Registró una cuenta'));

        $events = AuditEvent::query()->where('action', '!=', 'registered')->get();
        foreach ($events as $event) {
            $this->get(route('staff.audit.show', $event))->assertForbidden();
        }
    }
}
