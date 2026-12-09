<?php

namespace App\Policies;

use App\Models\Insurance;
use App\Models\User;

class InsurancePolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, 'viewAny');
    }

    public function view(User $user, Insurance $insurance): bool
    {
        return $this->allows($user, 'view');
    }

    public function create(User $user): bool
    {
        return $this->allows($user, 'create');
    }

    public function update(User $user, Insurance $insurance): bool
    {
        return $this->allows($user, 'update');
    }

    public function deactivate(User $user, Insurance $insurance): bool
    {
        return $this->allows($user, 'deactivate');
    }

    private function allows(User $user, string $action): bool
    {
        return $user->is_active && $user->checkPermissionTo("insurances.{$action}", 'web');
    }
}
