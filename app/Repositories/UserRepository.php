<?php

namespace App\Repositories;

use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

class UserRepository
{
    private const PROFILE_FIELDS = ['first_name', 'last_name', 'gender', 'phone'];

    public function paginateForStaff(array $filters): LengthAwarePaginator
    {
        $search = $filters['search'] ?? '';
        $status = $filters['status'] ?? null;
        $roleId = $filters['role'] ?? null;
        $direction = ($filters['direction'] ?? null) === 'desc' ? 'desc' : 'asc';

        $query = User::query()
            ->select(['id', 'uuid', 'first_name', 'last_name', 'email', 'phone', 'is_active', 'created_at'])
            ->with('roles:id,name,guard_name')
            ->when($status !== null, fn (Builder $query) => $query->where('is_active', $status === 'active'))
            ->when($roleId !== null, fn (Builder $query) => $query->whereHas('roles', fn (Builder $roles) => $roles
                ->whereKey($roleId)->where('guard_name', 'web')))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $pattern = '%'.$search.'%';
                $name = $query->getConnection()->getDriverName() === 'sqlite'
                    ? "trim(first_name) || ' ' || trim(last_name)"
                    : "concat(trim(first_name), ' ', trim(last_name))";

                $query->where(fn (Builder $match) => $match
                    ->whereRaw("{$name} like ?", [$pattern])
                    ->orWhereLike('email', $pattern)
                    ->orWhereLike('phone', $pattern));
            });

        match ($filters['sort'] ?? null) {
            'name' => $query->orderBy('first_name', $direction)->orderBy('last_name', $direction),
            'email' => $query->orderBy('email', $direction),
            'phone' => $query->orderBy('phone', $direction),
            'registeredAt' => $query->orderBy('created_at', $direction),
            'isActive' => $query->orderBy('is_active', $direction === 'asc' ? 'desc' : 'asc'),
            default => $query,
        };

        return $query->orderBy('first_name')->orderBy('last_name')->orderBy('id')->paginate(10)->withQueryString();
    }

    public function loadStaffDetails(User $user): User
    {
        return $user->loadMissing('roles:id,name,label,guard_name');
    }

    public function createWithRole(array $data, Role $role): User
    {
        $user = User::create([
            ...Arr::only($data, self::PROFILE_FIELDS),
            'uuid' => (string) Str::uuid(),
            'email' => $data['email'],
            'password' => $data['password'],
        ]);
        $user->assignRole($role);

        return $user;
    }

    public function updateProfile(User $user, array $data): void
    {
        $user->update(Arr::only($data, self::PROFILE_FIELDS));
    }

    public function updateProfilePhoto(User $user, ?string $photo): void
    {
        $user->forceFill(['profile_photo' => $photo])->save();
    }

    public function updateStaffAccount(User $user, array $data): bool
    {
        $user->fill(Arr::only($data, [...self::PROFILE_FIELDS, 'email', 'password']));
        $user->save();

        return $user->wasChanged(['email', 'password']);
    }

    public function replaceStaffRole(User $user, Role $role): void
    {
        $replacedRoles = $user->roles->where('guard_name', $role->guard_name)
            ->reject(fn (Role $current) => $current->is($role));

        if ($replacedRoles->isNotEmpty()) {
            $user->removeRole($replacedRoles);
        }
        $user->assignRole($role);
    }

    /** @return Collection<int, User> */
    public function lockAccounts(int $firstId, int $secondId): Collection
    {
        return User::query()->orderBy('id')->lockForUpdate()->findOrFail([$firstId, $secondId]);
    }

    public function lockAccount(int $id): ?User
    {
        return User::query()->lockForUpdate()->find($id);
    }

    public function syncStaffPermissions(User $user, Collection $permissions): void
    {
        $otherGuards = $user->permissions->where('guard_name', '!=', 'web');
        $user->syncPermissions($otherGuards->merge($permissions));
    }

    public function updateStatus(User $user, bool $active): void
    {
        $user->update(['is_active' => $active]);
    }

    public function invalidateAccess(User $user): void
    {
        $user->remember_token = Str::random(60);
        $user->save();
        $user->tokens()->delete();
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
