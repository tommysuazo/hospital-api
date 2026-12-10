<?php

namespace App\Policies;

use App\Models\User;
use App\Support\StaffAccess;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class UserPolicy
{
    public function manageOwnProfile(User $actor, User $user): bool
    {
        return $actor->is_active && $actor->is($user);
    }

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

    public function viewPermissions(User $actor, User $user): bool
    {
        return $this->view($actor, $user) && Gate::forUser($actor)->allows('viewAny', Permission::class);
    }

    public function assignPermissions(User $actor, User $user): bool
    {
        return ! $actor->is($user) && ! $this->isSuperAdmin($user)
            && $this->update($actor, $user) && $this->viewPermissions($actor, $user)
            && Gate::forUser($actor)->allows('assignAny', Permission::class);
    }

    public function assignDoctorRole(User $actor, Role $role): bool
    {
        return $actor->is_active && $role->guard_name === 'web' && $role->name === 'doctor'
            && ($this->isSuperAdmin($actor) || $role->permissions->pluck('name')
                ->diff(StaffAccess::DOCTOR_PERMISSIONS)->diff($actor->getAllPermissions()->pluck('name'))->isEmpty());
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
