<?php

namespace App\Policies;

use App\Models\Client;
use App\Models\User;

class ClientPolicy
{
    public function manageOwnProfile(Client $actor, Client $client): bool
    {
        return $actor->is_active && $actor->is($client);
    }

    public function viewAny(User $user): bool
    {
        return $this->allows($user, 'viewAny');
    }

    public function view(User $user, Client $client): bool
    {
        return $this->allows($user, 'view');
    }

    public function update(User $user, Client $client): bool
    {
        return $this->allows($user, 'update');
    }

    public function deactivate(User $user, Client $client): bool
    {
        return $this->allows($user, 'deactivate');
    }

    private function allows(User $user, string $action): bool
    {
        return $user->is_active && $user->checkPermissionTo("clients.{$action}", 'web');
    }
}
