<?php

namespace App\Policies;

use App\Models\Doctor;
use App\Models\User;

class DoctorPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, 'viewAny');
    }

    public function view(User $user, Doctor $doctor): bool
    {
        return $this->allows($user, 'view');
    }

    public function create(User $user): bool
    {
        return $this->allows($user, 'create');
    }

    public function update(User $user, Doctor $doctor): bool
    {
        return $this->allows($user, 'update');
    }

    public function deactivate(User $user, Doctor $doctor): bool
    {
        return $this->allows($user, 'deactivate');
    }

    private function allows(User $user, string $action): bool
    {
        return $user->is_active && $user->checkPermissionTo("doctors.{$action}", 'web');
    }
}
