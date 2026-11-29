<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use InvalidArgumentException;
use Spatie\Permission\Models\Role;

class UserSeeder extends Seeder
{
    private const STAFF_NAMES = [
        'administrator' => 'Administración',
        'receptionist' => 'Recepción',
        'laboratory' => 'Laboratorio',
        'records-manager' => 'Archivo',
        'viewer' => 'Consulta',
    ];

    public function run(): void
    {
        $data = config('seeding.super_admin');

        $this->ensureRequiredData($data);

        $roles = ['super-admin', ...array_keys(self::STAFF_NAMES)];

        if (Role::query()
            ->where('guard_name', 'web')
            ->whereIn('name', $roles)
            ->count() !== count($roles)) {
            $this->call(RoleAndPermissionSeeder::class);
        }

        $this->seedUser([
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'],
            'phone' => $data['phone'],
            'email' => $data['email'],
            'password' => $data['password'],
        ], 'super-admin');

        foreach (self::STAFF_NAMES as $role => $name) {
            $this->seedUser([
                'first_name' => $name,
                'last_name' => 'Prueba',
                'email' => "{$role}@example.test",
                'password' => 'password',
            ], $role);
        }
    }

    /** @param  array<string, mixed>  $data */
    private function seedUser(array $data, string $role): void
    {
        $user = User::withTrashed()
            ->where('email', $data['email'])
            ->first();

        if ($user === null) {
            $user = User::factory()->create($data);
        } else {
            $user->forceFill([
                ...$data,
                'is_active' => true,
                'deleted_at' => null,
            ])->save();
        }

        $user->syncRoles([$role]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function ensureRequiredData(array $data): void
    {
        foreach (['first_name', 'last_name', 'phone', 'email', 'password'] as $key) {
            if (! is_string($data[$key] ?? null) || trim($data[$key]) === '') {
                throw new InvalidArgumentException("Missing required seeding configuration: seeding.super_admin.{$key}");
            }
        }
    }
}
