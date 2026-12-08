<?php

namespace App\Repositories;

use Illuminate\Database\Eloquent\Collection;
use Spatie\Permission\Models\Role;

class RoleRepository
{
    /** @return Collection<int, Role> */
    public function forStaff(bool $withPermissions = false): Collection
    {
        return Role::query()
            ->where('guard_name', 'web')
            ->when($withPermissions, fn ($query) => $query->with('permissions'))
            ->orderBy('name')
            ->get();
    }

    public function findForStaff(int|string $role): ?Role
    {
        return Role::query()->where('guard_name', 'web')->with('permissions')
            ->where(is_int($role) ? 'id' : 'name', $role)->first();
    }
}
