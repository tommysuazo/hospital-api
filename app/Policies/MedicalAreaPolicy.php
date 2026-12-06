<?php

namespace App\Policies;

use App\Models\MedicalArea;
use App\Models\User;

class MedicalAreaPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, 'viewAny');
    }

    public function view(User $user, MedicalArea $medicalArea): bool
    {
        return $this->allows($user, 'view');
    }

    public function create(User $user): bool
    {
        return $this->allows($user, 'create');
    }

    public function update(User $user, MedicalArea $medicalArea): bool
    {
        return $this->allows($user, 'update');
    }

    private function allows(User $user, string $action): bool
    {
        return $user->is_active && $user->checkPermissionTo("medical-areas.{$action}", 'web');
    }
}
