<?php

namespace App\Policies;

use App\Models\MedicalService;
use App\Models\User;

class MedicalServicePolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, 'viewAny');
    }

    public function view(User $user, MedicalService $service): bool
    {
        return $this->allows($user, 'view');
    }

    public function create(User $user): bool
    {
        return $this->allows($user, 'create');
    }

    public function update(User $user, MedicalService $service): bool
    {
        return $this->allows($user, 'update');
    }

    private function allows(User $user, string $action): bool
    {
        return $user->is_active && $user->checkPermissionTo("medical-services.{$action}", 'web');
    }
}
