<?php

namespace App\Services;

use App\Exceptions\KnownException;
use App\Models\User;
use App\Repositories\PermissionRepository;
use App\Repositories\RoleRepository;
use App\Repositories\UserRepository;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

class PermissionService
{
    public function __construct(
        private readonly PermissionRepository $permissions,
        private readonly RoleRepository $roles,
        private readonly UserRepository $users,
        private readonly AuditService $audit,
    ) {}

    public function list(string $search): LengthAwarePaginator
    {
        return $this->permissions->paginate($search);
    }

    public function create(array $data, User $actor): void
    {
        try {
            DB::transaction(function () use ($data, $actor): void {
                $this->roles->lockAccessChanges();
                $actor = $this->users->lockAccount($actor->id) ?? throw new AuthorizationException;
                Gate::forUser($actor)->authorize('create', Permission::class);
                $permission = $this->permissions->create($data);
                $this->audit->record('permissions', 'created', $permission->id, $permission->name, $actor);
                DB::afterCommit(fn () => app(PermissionRegistrar::class)->forgetCachedPermissions());
            });
        } catch (UniqueConstraintViolationException) {
            throw new KnownException('Ya existe un permiso con esa clave.');
        }
    }

    public function assignableBy(User $actor): Collection
    {
        $gate = Gate::forUser($actor);

        return $this->permissions->forStaff()->filter(fn (Permission $permission) => $gate->allows('assign', $permission))->values();
    }

    public function forAssignment(User $actor, array $ids): Collection
    {
        $permissions = $this->permissions->findMany($ids);
        if ($permissions->count() !== count($ids)) {
            throw new KnownException('Uno de los permisos seleccionados ya no está disponible.');
        }

        $gate = Gate::forUser($actor);
        foreach ($permissions as $permission) {
            $gate->authorize('assign', $permission);
        }

        return $permissions;
    }
}
