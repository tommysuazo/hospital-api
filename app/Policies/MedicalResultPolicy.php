<?php

namespace App\Policies;

use App\Models\Client;
use App\Models\MedicalResult;
use App\Models\User;

class MedicalResultPolicy
{
    public function viewAny(Client|User $account): bool
    {
        return $account instanceof Client
            ? $account->is_active
            : $this->allows($account, 'viewAny');
    }

    public function view(Client|User $account, MedicalResult $medicalResult): bool
    {
        return $account instanceof Client
            ? $account->is_active && $medicalResult->client_id === $account->id && $medicalResult->isPublished()
            : $this->allows($account, 'view');
    }

    public function create(User $user): bool
    {
        return $this->allows($user, 'create');
    }

    public function update(User $user, MedicalResult $medicalResult): bool
    {
        return $this->allows($user, 'update');
    }

    public function publish(User $user, MedicalResult $medicalResult): bool
    {
        return $this->uploadDocuments($user) && $medicalResult->wasUploadedBy($user);
    }

    public function uploadDocuments(User $user): bool
    {
        if ($user->hasRole('super-admin', 'web')) {
            return $user->is_active;
        }

        return $user->hasAnyRole(['doctor', 'laboratory']) && $this->allows($user, 'publish');
    }

    public function withdraw(User $user, MedicalResult $medicalResult): bool
    {
        return $this->allows($user, 'publish');
    }

    public function delete(User $user, MedicalResult $medicalResult): bool
    {
        return $this->allows($user, 'delete');
    }

    private function allows(User $user, string $action): bool
    {
        return $user->is_active && $user->checkPermissionTo("medical-results.{$action}", 'web');
    }
}
