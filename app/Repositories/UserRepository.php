<?php

namespace App\Repositories;

use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

class UserRepository
{
    private const PROFILE_FIELDS = ['first_name', 'last_name', 'gender', 'phone'];

    public function createDoctorAccount(array $data): User
    {
        $user = User::create([
            ...Arr::only($data, self::PROFILE_FIELDS),
            'uuid' => (string) Str::uuid(),
            'email' => $data['email'],
            'password' => $data['password'],
        ]);
        $user->assignRole(Role::findByName('doctor', 'web'));

        return $user;
    }

    public function updateProfile(User $user, array $data): void
    {
        $user->update(Arr::only($data, self::PROFILE_FIELDS));
    }

    public function findActiveByEmail(string $email): ?User
    {
        return User::query()
            ->where('email', $email)
            ->where('is_active', true)
            ->first();
    }

    public function findActiveById(int $id): ?User
    {
        return User::query()
            ->whereKey($id)
            ->where('is_active', true)
            ->first();
    }

    public function updateLastLogin(User $user): void
    {
        $user->last_login_at = now();
        $user->save();
    }
}
