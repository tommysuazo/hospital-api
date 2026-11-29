<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Client;
use App\Models\User;
use Database\Seeders\ClientSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class UserAndClientSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'seeding.super_admin' => [
                'first_name' => 'Super',
                'last_name' => 'Admin',
                'phone' => '8095564979',
                'email' => 'tommysuazoxd@gmail.com',
                'password' => 'password',
            ],
        ]);
    }

    public function test_user_seeder_creates_an_active_super_admin(): void
    {
        $this->seed(UserSeeder::class);

        $user = User::query()
            ->where('email', 'tommysuazoxd@gmail.com')
            ->firstOrFail();

        $this->assertSame('Super', $user->first_name);
        $this->assertSame('Admin', $user->last_name);
        $this->assertSame('8095564979', $user->phone);
        $this->assertNotEmpty($user->uuid);
        $this->assertContains($user->gender, ['male', 'female']);
        $this->assertTrue($user->is_active);
        $this->assertTrue(Hash::check('password', $user->password));
        $this->assertTrue($user->hasRole('super-admin'));
    }

    public function test_only_clients_have_an_email_verification_column(): void
    {
        $this->assertFalse(Schema::hasColumn('users', 'email_verified_at'));
        $this->assertTrue(Schema::hasColumn('clients', 'email_verified_at'));
    }

    public function test_user_seeder_creates_staff_with_distinct_roles(): void
    {
        $this->seed(UserSeeder::class);

        foreach (['administrator', 'receptionist', 'laboratory', 'records-manager', 'viewer'] as $role) {
            $user = User::query()->where('email', "{$role}@example.test")->firstOrFail();
            $this->assertTrue($user->is_active);
            $this->assertTrue(Hash::check('password', $user->password));
            $this->assertSame([$role], $user->getRoleNames()->all());
        }
    }

    public function test_client_seeder_creates_ten_clients_ready_to_log_in(): void
    {
        $this->seed(ClientSeeder::class);

        $this->assertDatabaseCount('clients', 10);
        $this->assertEqualsCanonicalizing(ClientSeeder::emails(), Client::query()->pluck('email')->all());
        $client = Client::query()->where('email', 'client1@example.test')->firstOrFail();

        $this->assertSame('Cliente', $client->first_name);
        $this->assertSame('1', $client->last_name);
        $this->assertNotEmpty($client->uuid);
        $this->assertNotEmpty($client->document_type);
        $this->assertNotEmpty($client->document_number);
        $this->assertNotNull($client->birth_date);
        $this->assertTrue($client->is_active);
        $this->assertNotNull($client->email_verified_at);
        $this->assertTrue(Hash::check('password', $client->password));
        $this->assertTrue(Auth::guard('client')->attempt([
            'email' => 'client1@example.test',
            'password' => 'password',
        ]));
    }

    public function test_seeders_are_idempotent(): void
    {
        $legacy = Client::factory()->create(['email' => 'tommysuazoxd@gmail.com']);
        $appointment = Appointment::factory()->for($legacy)->create();

        $this->seed(UserSeeder::class);
        $this->seed(ClientSeeder::class);
        $this->seed(UserSeeder::class);
        $this->seed(ClientSeeder::class);

        $this->assertDatabaseCount('users', 6);
        $this->assertTrue(User::query()->where('email', 'tommysuazoxd@gmail.com')->firstOrFail()->hasRole('super-admin'));
        $this->assertSame(10, Client::query()->count());
        $this->assertSoftDeleted($legacy);
        $this->assertSame($legacy->id, $appointment->refresh()->client->id);
    }
}
