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

    public function viewSchedule(User $user, Doctor $doctor): bool
    {
        return $this->viewSchedules($user);
    }

    public function viewSchedules(User $user): bool
    {
        return $this->allows($user, 'view') && ($user->checkPermissionTo('doctor-schedules.view', 'web')
            || $user->checkPermissionTo('doctor-schedules.manage', 'web'));
    }

    public function manageSchedule(User $user, Doctor $doctor): bool
    {
        return $this->view($user, $doctor) && $user->checkPermissionTo('doctor-schedules.manage', 'web');
    }

    public function viewScheduleModule(User $user): bool
    {
        return $this->viewSchedules($user) || $this->viewAbsences($user);
    }

    public function viewAbsences(User $user): bool
    {
        return $this->allows($user, 'view') && ($user->checkPermissionTo('doctor-unavailabilities.view', 'web') || $this->manageAbsences($user));
    }

    public function manageAbsences(User $user): bool
    {
        return $this->allows($user, 'view') && $user->checkPermissionTo('doctor-unavailabilities.manage', 'web');
    }

    private function allows(User $user, string $action): bool
    {
        return $user->is_active && $user->checkPermissionTo("doctors.{$action}", 'web');
    }
}
