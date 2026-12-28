<?php

namespace App\Services;

use App\Exceptions\KnownException;
use App\Models\User;
use App\Repositories\RoleRepository;
use App\Repositories\UserRepository;
use App\Support\StaffAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleService
{
    public function __construct(
        private readonly RoleRepository $roles,
        private readonly UserRepository $users,
        private readonly PermissionService $permissions,
        private readonly AuditService $audit,
    ) {}

    public function list(string $search): LengthAwarePaginator
    {
        return $this->roles->paginate($search);
    }

    public function details(Role $role): Role
    {
        return $this->roles->details($role);
    }

    public function save(User $actor, array $data, ?Role $role = null): Role
    {
        try {
            return DB::transaction(function () use ($actor, $data, $role): Role {
                $this->roles->lockAccessChanges();
                $actor = $this->activeActor($actor);
                $existing = $role ? $this->currentRole($role) : null;
                $gate = Gate::forUser($actor);
                $gate->authorize($existing ? 'update' : 'create', $existing ?? Role::class);

                $label = $data['label'];
                $key = Str::slug($label);
                if ($key === '') {
                    throw new KnownException('Escribe un nombre con letras o números para el rol.');
                }
                if ($this->roles->forStaff()->contains(fn (Role $other) => ! $other->is($existing)
                    && ($other->name === $key || Str::slug(StaffAccess::roleLabel($other)) === $key))) {
                    throw new KnownException('Ya existe un rol con ese nombre.');
                }

                $role = $existing ?? $this->roles->create($key, $label);
                if ($existing) {
                    $this->roles->updateLabel($role, $label);
                }
                $this->audit->record('roles', $existing ? 'updated' : 'created', $role->id, $label, $actor);

                if (array_key_exists('permission_ids', $data)) {
                    $gate->authorize('assignPermissions', $existing ?? Role::class);
                    $permissions = $this->permissions->forAssignment($actor, $data['permission_ids']);
                    $this->roles->syncPermissions($role, $permissions);
                    $this->audit->record('roles', 'permissions_changed', $role->id, $label, $actor,
                        ['permissions' => $permissions->pluck('name')->sort()->values()->all()]);
                    DB::afterCommit(fn () => app(PermissionRegistrar::class)->forgetCachedPermissions());
                }

                return $role;
            });
        } catch (UniqueConstraintViolationException) {
            throw new KnownException('Ya existe un rol con ese nombre.');
        }
    }

    public function delete(User $actor, Role $role): void
    {
        DB::transaction(function () use ($actor, $role): void {
            $this->roles->lockAccessChanges();
            $actor = $this->activeActor($actor);
            $role = $this->roles->details($this->currentRole($role));
            Gate::forUser($actor)->authorize('delete', $role);

            if ($role->users_count > 0) {
                throw new KnownException('Reasigna a las cuentas que usan este rol desde Personal antes de eliminarlo.');
            }

            $this->roles->delete($role);
            $this->audit->record('roles', 'deleted', $role->id, StaffAccess::roleLabel($role), $actor);
            DB::afterCommit(fn () => app(PermissionRegistrar::class)->forgetCachedPermissions());
        });
    }

    private function activeActor(User $actor): User
    {
        return $this->users->lockAccount($actor->id) ?? throw new AuthorizationException;
    }

    private function currentRole(Role $role): Role
    {
        return $this->roles->findForStaff($role->id) ?? throw (new ModelNotFoundException)->setModel(Role::class, [$role->id]);
    }
}
