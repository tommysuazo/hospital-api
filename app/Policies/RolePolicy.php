<?php

namespace App\Policies;

use App\Models\User;
use App\Support\StaffAccess;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RolePolicy
{
    public function viewAny(User $actor): bool
    {
        return $this->allows($actor, 'roles.viewAny');
    }

    public function view(User $actor, Role $role): bool
    {
        return $role->guard_name === 'web' && $this->viewAny($actor);
    }

    public function create(User $actor): bool
    {
        return $this->allows($actor, 'roles.create');
    }

    public function update(User $actor, Role $role): bool
    {
        return $this->allows($actor, 'roles.update') && $this->canManage($actor, $role);
    }

    public function delete(User $actor, Role $role): bool
    {
        return $this->allows($actor, 'roles.delete') && $this->canManage($actor, $role)
            && ! isset(StaffAccess::ROLES[$role->name]);
    }

    public function assignPermissions(User $actor, ?Role $role = null): bool
    {
        if ($role === null) {
            return $this->create($actor) && Gate::forUser($actor)->allows('assignAny', Permission::class);
        }

        return $this->update($actor, $role) && ! $actor->hasRole($role)
            && Gate::forUser($actor)->allows('assignAny', Permission::class);
    }

    private function canManage(User $actor, Role $role): bool
    {
        return $role->guard_name === 'web' && $role->name !== 'super-admin'
            && ($actor->hasRole('super-admin', 'web')
                || $role->permissions->diff($actor->getAllPermissions())->isEmpty());
    }

    private function allows(User $actor, string $permission): bool
    {
        return $actor->is_active && ($actor->hasRole('super-admin', 'web') || $actor->checkPermissionTo($permission, 'web'));
    }
}
