<?php

namespace App\Policies;

use App\Enums\AppointmentStatusEnum;
use App\Models\Appointment;
use App\Models\Client;
use App\Models\User;

class AppointmentPolicy
{
    public function viewAny(Client|User $account): bool
    {
        return $account->is_active;
    }

    public function view(Client|User $account, Appointment $appointment): bool
    {
        return $account instanceof User
            ? $account->is_active
            : $account->is_active && $appointment->client_id === $account->id;
    }

    public function create(Client|User $account): bool
    {
        return $account instanceof User
            ? $account->is_active
            : $account->is_active && $account->email_verified_at !== null;
    }

    public function update(Client|User $account, Appointment $appointment): bool
    {
        if ($account instanceof User) {
            return $account->is_active;
        }

        return $account->is_active
            && $account->email_verified_at !== null
            && $appointment->client_id === $account->id
            && $appointment->status === AppointmentStatusEnum::Confirmed->value;
    }

    public function changeStatus(User $user, Appointment $appointment): bool
    {
        return $user->is_active;
    }
}
