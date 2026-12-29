<?php

namespace App\Services;

use App\Exceptions\KnownException;
use App\Models\Doctor;
use App\Models\User;
use App\Repositories\RoleRepository;
use App\Repositories\UserRepository;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Role;

class UserService
{
    public function __construct(
        private readonly UserRepository $userRepository,
        private readonly RoleRepository $roleRepository,
        private readonly DoctorService $doctorService,
        private readonly PermissionService $permissionService,
        private readonly AuditService $audit,
        private readonly StaffProfilePhotoService $photos,
    ) {}

    public function listForStaff(array $filters): LengthAwarePaginator
    {
        return $this->userRepository->paginateForStaff($filters);
    }

    public function details(User $user): User
    {
        return $this->userRepository->loadStaffDetails($user);
    }

    /** @return Collection<int, Role> */
    public function rolesForStaff(bool $withPermissions = false): Collection
    {
        return $this->roleRepository->forStaff($withPermissions);
    }

    public function findStaffRole(int|string $role): ?Role
    {
        return $this->roleRepository->findForStaff($role);
    }

    public function createForStaff(array $data, Role $role, User $actor, bool $fixedDoctorRole = false): User
    {
        try {
            return DB::transaction(function () use ($data, $role, $actor, $fixedDoctorRole): User {
                $this->roleRepository->lockAccessChanges();
                $actor = $this->userRepository->lockAccount($actor->id) ?? throw new AuthorizationException;
                $role = $this->findStaffRole($role->id) ?? throw new KnownException('El rol seleccionado ya no está disponible.');
                $gate = Gate::forUser($actor);
                if ($fixedDoctorRole) {
                    $gate->authorize('create', Doctor::class);
                }
                $gate->authorize($fixedDoctorRole ? 'assignDoctorRole' : 'assignRole', [User::class, $role]);

                $user = $this->userRepository->createWithRole($data, $role);
                $doctorProfile = [];
                if ($role->name === 'doctor') {
                    $doctorProfile = $data['doctor_profile'] ?? [];
                    $this->doctorService->saveForAccount($user, $doctorProfile, $actor);
                }
                $this->photos->update($user, $data + $doctorProfile);

                $this->audit->record('users', 'created', $user->id, $this->audit->accountName($user), $actor, ['role' => $role->name]);

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            throw new KnownException('Ese correo ya está registrado para otra cuenta de staff.');
        }
    }

    public function updateForStaff(User $user, array $data, User $actor, ?Role $role): void
    {
        try {
            DB::transaction(function () use ($user, $data, $actor, $role): void {
                $this->roleRepository->lockAccessChanges();
                $accounts = $this->userRepository->lockAccounts($user->id, $actor->id);
                $user = $accounts->find($user->id);
                $actor = $accounts->find($actor->id);
                $gate = Gate::forUser($actor);
                $gate->authorize('update', $user);
                if ($role !== null) {
                    $role = $this->findStaffRole($role->id) ?? throw new KnownException('El rol seleccionado ya no está disponible.');
                    $gate->authorize('assignRole', [User::class, $role, $user]);
                }

                if (($data['password'] ?? null) === null) {
                    unset($data['password']);
                }
                if ($this->userRepository->updateStaffAccount($user, $data)) {
                    $this->userRepository->invalidateAccess($user);
                }
                if ($role !== null) {
                    $this->userRepository->replaceStaffRole($user, $role);
                }

                $doctorProfile = [];
                if ($role?->name === 'doctor' || (isset($data['doctor_profile']) && $user->hasRole('doctor', 'web'))) {
                    $doctorProfile = $data['doctor_profile'] ?? [];
                    $this->doctorService->saveForAccount($user, $doctorProfile, $actor);
                }
                $this->photos->update($user, $data + $doctorProfile);

                $this->audit->record('users', 'updated', $user->id, $this->audit->accountName($user), $actor,
                    $role === null ? [] : ['role' => $role->name]);
            });
        } catch (UniqueConstraintViolationException) {
            throw new KnownException('Ese correo ya está registrado para otra cuenta de staff.');
        }
    }

    public function permissionSources(User $user): array
    {
        $inherited = $user->getPermissionsViaRoles()->where('guard_name', 'web')->unique('id')->values();
        $direct = $user->getDirectPermissions()->where('guard_name', 'web')->values();

        return [
            'inherited' => $inherited,
            'direct' => $direct,
            'effective' => $inherited->merge($direct)->unique('id')->values(),
        ];
    }

    public function assignPermissions(User $actor, User $user, array $permissionIds): void
    {
        DB::transaction(function () use ($user, $actor, $permissionIds): void {
            $this->roleRepository->lockAccessChanges();
            $accounts = $this->userRepository->lockAccounts($user->id, $actor->id);
            $user = $accounts->find($user->id);
            $actor = $accounts->find($actor->id);
            Gate::forUser($actor)->authorize('assignPermissions', $user);
            $permissions = $this->permissionService->forAssignment($actor, $permissionIds);
            $this->userRepository->syncStaffPermissions($user, $permissions);
            $this->audit->record('users', 'permissions_changed', $user->id, $this->audit->accountName($user), $actor,
                ['permissions' => $permissions->pluck('name')->sort()->values()->all()]);
        });
    }

    public function setActive(User $user, bool $active, User $actor): void
    {
        DB::transaction(function () use ($user, $active, $actor): void {
            $accounts = $this->userRepository->lockAccounts($user->id, $actor->id);
            $user = $accounts->find($user->id);
            $actor = $accounts->find($actor->id);
            Gate::forUser($actor)->authorize('deactivate', $user);

            if ($user->is_active === $active) {
                return;
            }

            $this->userRepository->updateStatus($user, $active);
            if (! $active) {
                $this->userRepository->invalidateAccess($user);
            }
            $this->audit->account($active ? 'activated' : 'deactivated', $user, $actor);
        });
    }

    public function findActiveByEmail(string $email): ?User
    {
        return $this->userRepository->findActiveByEmail($email);
    }

    public function findActiveById(int $id): ?User
    {
        return $this->userRepository->findActiveById($id);
    }

    public function updateLastLogin(User $user): void
    {
        $this->userRepository->updateLastLogin($user);
    }
}
