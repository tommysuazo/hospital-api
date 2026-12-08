<?php

namespace App\Repositories;

use App\Support\StaffAccess;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

class RoleRepository
{
    public function paginate(string $search): LengthAwarePaginator
    {
        return Role::query()->where('guard_name', 'web')
            ->when($search !== '', function (Builder $query) use ($search): void {
                $term = Str::ascii(Str::lower($search));
                $namedRoles = array_keys(array_filter(StaffAccess::ROLES, fn (string $label) => str_contains(Str::ascii(Str::lower($label)), $term)));
                $query->where(fn (Builder $query) => $query->whereLike('name', '%'.$search.'%')
                    ->orWhereLike('label', '%'.$search.'%')->orWhere(fn (Builder $query) => $query
                    ->whereNull('label')->whereIn('name', $namedRoles)));
            })
            ->withCount(['permissions', 'users' => fn (Builder $query) => $query->withTrashed()])
            ->orderBy('name')->paginate(12)->withQueryString();
    }

    public function details(Role $role): Role
    {
        return $role->load('permissions')->loadCount(['permissions', 'users' => fn (Builder $query) => $query->withTrashed()]);
    }

    public function lockAccessChanges(): void
    {
        // Serialize access changes before checking what the actor can delegate.
        Role::query()->where(['guard_name' => 'web', 'name' => 'super-admin'])->lockForUpdate()->first();
    }

    public function create(string $key, string $label): Role
    {
        $role = new Role(['name' => $key, 'guard_name' => 'web']);
        $this->updateLabel($role, $label);

        return $role;
    }

    public function updateLabel(Role $role, string $label): void
    {
        $role->forceFill(['label' => $label])->save();
    }

    public function syncPermissions(Role $role, Collection $permissions): void
    {
        $role->syncPermissions($permissions);
    }

    public function delete(Role $role): void
    {
        $role->delete();
    }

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
