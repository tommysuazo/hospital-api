<?php

namespace App\Policies;

use App\Models\User;
use Spatie\Permission\Models\Permission;

class PermissionPolicy
{
    public function viewAny(User $actor): bool
    {
        return $this->allows($actor, 'permissions.viewAny');
    }

    public function create(User $actor): bool
    {
        return $this->allows($actor, 'permissions.create');
    }

    public function assignAny(User $actor): bool
    {
        return $this->allows($actor, 'permissions.assign');
    }

    public function assign(User $actor, Permission $permission): bool
    {
        return $permission->guard_name === 'web'
            && $this->assignAny($actor)
            && ($actor->hasRole('super-admin', 'web') || $actor->checkPermissionTo($permission));
    }

    private function allows(User $actor, string $permission): bool
    {
        return $actor->is_active && ($actor->hasRole('super-admin', 'web') || $actor->checkPermissionTo($permission, 'web'));
    }
}
