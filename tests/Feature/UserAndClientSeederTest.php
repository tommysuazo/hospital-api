<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Client;
use App\Models\User;
use Database\Seeders\ClientProfilePhotoSeeder;
use Database\Seeders\ClientSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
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
        $disk = Storage::fake('local');
        $this->seed(ClientSeeder::class);

        $this->assertDatabaseCount('clients', 10);
        $this->assertEqualsCanonicalizing(ClientSeeder::emails(), Client::query()->pluck('email')->all());
        $client = Client::query()->where('email', 'client1@example.test')->firstOrFail();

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

        $fixtureChecksums = array_map(fn (string $path) => hash_file('sha256', $path), glob(public_path('images/clients/paciente_*.png')));
        foreach (Client::query()->get() as $seeded) {
            $this->assertNotSame('Cliente', $seeded->first_name);
            $this->assertMatchesRegularExpression('/\p{L}/u', $seeded->first_name);
            $this->assertMatchesRegularExpression('/\p{L}/u', $seeded->last_name);
            $this->assertMatchesRegularExpression('/^profile-'.$seeded->id.'-[0-9]+\.png$/', $seeded->profile_photo);
            $path = 'client-profile-photos/'.$seeded->profile_photo;
            $disk->assertExists($path);
            $this->assertContains(hash('sha256', $disk->get($path)), $fixtureChecksums);
        }
    }

    public function test_rerunning_seeders_keeps_the_accounts_and_only_the_current_photos(): void
    {
        $disk = Storage::fake('local');
        $legacy = Client::factory()->create(['email' => 'tommysuazoxd@gmail.com']);
        $appointment = Appointment::factory()->for($legacy)->create();
        $client = Client::factory()->create([
            'email' => 'client1@example.test', 'first_name' => 'Ana', 'last_name' => 'García',
        ]);
        $placeholder = Client::factory()->create([
            'email' => 'client2@example.test', 'first_name' => 'Cliente', 'last_name' => '2',
        ]);
        $customPhoto = "profile-{$client->id}-1000.png";
        $disk->put('client-profile-photos/'.$customPhoto, 'Original photo');
        $client->forceFill(['profile_photo' => $customPhoto])->save();

        $this->seed(UserSeeder::class);
        $this->seed(ClientSeeder::class);
        $generatedName = $placeholder->fresh()->only(['first_name', 'last_name']);
        $this->seed(UserSeeder::class);
        $this->seed(ClientSeeder::class);

        $this->assertDatabaseCount('users', 6);
        $this->assertTrue(User::query()->where('email', 'tommysuazoxd@gmail.com')->firstOrFail()->hasRole('super-admin'));
        $this->assertSame(10, Client::query()->count());
        $this->assertSoftDeleted($legacy);
        $this->assertSame($legacy->id, $appointment->refresh()->client->id);
        $disk->assertMissing('client-profile-photos/'.$customPhoto);
        $client->refresh();
        $this->assertSame('Ana', $client->first_name);
        $this->assertSame('García', $client->last_name);
        $this->assertNotSame('Cliente', $generatedName['first_name']);
        $this->assertSame($generatedName, $placeholder->fresh()->only(['first_name', 'last_name']));
        $currentPhotos = Client::query()->pluck('profile_photo')
            ->map(fn (string $filename) => 'client-profile-photos/'.$filename)->all();
        $this->assertEqualsCanonicalizing($currentPhotos, $disk->allFiles('client-profile-photos'));
    }

    public function test_the_photo_seeder_only_updates_photos_of_existing_test_clients(): void
    {
        $disk = Storage::fake('local');
        $client = Client::factory()->create(['email' => 'client1@example.test', 'password' => 'test-password']);
        $other = Client::factory()->create();
        $password = $client->password;

        $this->seed(ClientProfilePhotoSeeder::class);

        $this->assertDatabaseCount('clients', 2);
        $this->assertNull($other->refresh()->profile_photo);
        $this->assertSame($password, $client->refresh()->password);
        $disk->assertExists('client-profile-photos/'.$client->profile_photo);
    }
}
