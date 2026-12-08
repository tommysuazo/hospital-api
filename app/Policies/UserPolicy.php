<?php

namespace App\Policies;

use App\Models\User;
use Spatie\Permission\Models\Role;

class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $this->allows($actor, 'users.viewAny');
    }

    public function view(User $actor, User $user): bool
    {
        return $this->allows($actor, 'users.view');
    }

    public function create(User $actor): bool
    {
        return $this->allows($actor, 'users.create') && $this->allows($actor, 'roles.assign');
    }

    public function assignRole(User $actor, Role $role, ?User $user = null): bool
    {
        $canAssign = $user === null
            ? $this->create($actor)
            : ! $actor->is($user) && $this->update($actor, $user) && $this->allows($actor, 'roles.assign');

        return $canAssign
            && $role->guard_name === 'web'
            && ($this->isSuperAdmin($actor) || ($role->name !== 'super-admin'
                && $this->coversPermissions($actor, $role->permissions->modelKeys())));
    }

    public function update(User $actor, User $user): bool
    {
        return $this->canManage($actor, $user, 'users.update');
    }

    public function deactivate(User $actor, User $user): bool
    {
        return ! $actor->is($user) && $this->canManage($actor, $user, 'users.deactivate');
    }

    private function canManage(User $actor, User $user, string $permission): bool
    {
        return $this->allows($actor, $permission)
            && ($this->isSuperAdmin($actor) || (! $this->isSuperAdmin($user)
                && $this->coversPermissions($actor, $user->getAllPermissions()->modelKeys())));
    }

    private function allows(User $actor, string $permission): bool
    {
        return $actor->is_active && ($this->isSuperAdmin($actor) || $actor->checkPermissionTo($permission, 'web'));
    }

    private function isSuperAdmin(User $user): bool
    {
        return $user->hasRole('super-admin', 'web');
    }

    private function coversPermissions(User $actor, array $permissionIds): bool
    {
        return array_diff($permissionIds, $actor->getAllPermissions()->modelKeys()) === [];
    }
}
