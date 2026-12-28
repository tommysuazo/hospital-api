<?php

namespace App\Policies;

use App\Models\AuditEvent;
use App\Models\User;

class AuditEventPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && ($user->hasRole('super-admin', 'web') || $user->checkPermissionTo('audit.viewAny', 'web'));
    }

    public function view(User $user, AuditEvent $event): bool
    {
        return $this->viewAny($user);
    }
}
