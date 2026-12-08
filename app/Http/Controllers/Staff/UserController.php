<?php

namespace App\Http\Controllers\Staff;

use App\Exceptions\KnownException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\FilterStaffUsersRequest;
use App\Http\Requests\Staff\SaveStaffUserRequest;
use App\Http\Requests\Staff\UpdateStaffPermissionsRequest;
use App\Http\Requests\Staff\UpdateStaffUserStatusRequest;
use App\Http\Resources\StaffDoctorResource;
use App\Http\Resources\StaffPermissionResource;
use App\Http\Resources\StaffRoleResource;
use App\Http\Resources\StaffUserResource;
use App\Models\Doctor;
use App\Models\MedicalArea;
use App\Models\User;
use App\Services\DoctorService;
use App\Services\PermissionService;
use App\Services\UserService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    public function __construct(
        private readonly UserService $service,
        private readonly DoctorService $doctors,
        private readonly PermissionService $permissions,
    ) {}

    public function index(FilterStaffUsersRequest $request): Response
    {
        Gate::authorize('viewAny', User::class);
        $filters = $request->validated();
        $users = $this->service->listForStaff($filters);
        $viewableUsers = $users->getCollection()
            ->filter(fn (User $user) => Gate::allows('view', $user))
            ->pluck('uuid')->values();

        return Inertia::render('Staff/Users/Index', [
            'users' => StaffUserResource::collection($users),
            'roles' => StaffRoleResource::collection($this->service->rolesForStaff())->resolve($request),
            'viewableUsers' => $viewableUsers,
            'canCreate' => Gate::allows('create', User::class),
            'filters' => (object) $filters,
            'status' => $request->session()->get('status'),
        ]);
    }

    public function create(Request $request): Response
    {
        if ($request->routeIs('staff.doctors.create')) {
            Gate::authorize('create', Doctor::class);
            $role = $this->selectedRole('doctor');
            Gate::authorize('assignDoctorRole', [User::class, $role]);

            return $this->form($request, fixedRole: $role);
        }

        Gate::authorize('create', User::class);

        return $this->form($request);
    }

    public function store(SaveStaffUserRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $fromDoctors = $request->routeIs('staff.doctors.store');
        $role = $this->selectedRole($fromDoctors ? 'doctor' : (int) $data['role_id']);
        Gate::authorize($fromDoctors ? 'assignDoctorRole' : 'assignRole', [User::class, $role]);

        try {
            $user = $this->service->createForStaff($data, $role, $request->user('staff'), fixedDoctorRole: $fromDoctors);
        } catch (KnownException $exception) {
            return back()->withErrors(['account' => $exception->getMessage()]);
        }

        if ($fromDoctors) {
            $doctor = $this->doctors->profileForAccount($user);
            $destination = $doctor && Gate::allows('view', $doctor)
                ? route('staff.doctors.show', $doctor->uuid)
                : $this->doctorListUrl();

            return redirect($destination)->with('status', 'Doctor registrado correctamente.');
        }

        return redirect($this->destination($user))->with('status', 'Cuenta de personal registrada.');
    }

    public function show(Request $request, User $user): Response
    {
        Gate::authorize('view', $user);
        $doctor = $this->doctors->profileForAccount($user);

        return Inertia::render('Staff/Users/Show', [
            'user' => StaffUserResource::make($this->service->details($user))->resolve($request),
            'photo' => $doctor?->trashed() ? null : $doctor?->picture,
            'canEdit' => Gate::allows('update', $user),
            'canChangeStatus' => Gate::allows('deactivate', $user),
            'canAssignPermissions' => Gate::allows('assignPermissions', $user),
            'permissionSources' => Gate::allows('viewPermissions', $user) ? $this->permissionSources($request, $user) : null,
            'backUrl' => $this->listUrl(),
            'status' => $request->session()->get('status'),
        ]);
    }

    public function editPermissions(Request $request, User $user): Response
    {
        Gate::authorize('assignPermissions', $user);

        return Inertia::render('Staff/Access/UserPermissions', [
            'user' => StaffUserResource::make($this->service->details($user))->resolve($request),
            'permissions' => StaffPermissionResource::collection($this->permissions->assignableBy($request->user('staff')))->resolve($request),
            'permissionSources' => $this->permissionSources($request, $user),
            'backUrl' => $this->destination($user),
        ]);
    }

    public function updatePermissions(UpdateStaffPermissionsRequest $request, User $user): RedirectResponse
    {
        try {
            $this->service->assignPermissions($request->user('staff'), $user, $request->validated('permission_ids'));
        } catch (KnownException $exception) {
            return back()->withErrors(['permission_ids' => $exception->getMessage()]);
        }

        return redirect($this->destination($user))->with('status', 'Permisos directos actualizados.');
    }

    private function permissionSources(Request $request, User $user): array
    {
        return array_map(fn ($permissions) => StaffPermissionResource::collection($permissions)->resolve($request), $this->service->permissionSources($user));
    }

    public function edit(Request $request, User $user): Response
    {
        Gate::authorize('update', $user);

        return $this->form($request, $user);
    }

    public function update(SaveStaffUserRequest $request, User $user): RedirectResponse
    {
        $data = $request->validated();
        $role = isset($data['role_id']) ? $this->selectedRole((int) $data['role_id']) : null;

        try {
            $this->service->updateForStaff($user, $data, $request->user('staff'), $role);
        } catch (KnownException $exception) {
            return back()->withErrors(['account' => $exception->getMessage()]);
        }

        return redirect($this->destination($user))->with('status', 'Datos de la cuenta actualizados.');
    }

    public function updateStatus(UpdateStaffUserStatusRequest $request, User $user): RedirectResponse
    {
        $active = (bool) $request->validated('is_active');

        $this->service->setActive($user, $active, $request->user('staff'));

        return redirect($this->destination($user))
            ->with('status', $active ? 'Cuenta de personal reactivada.' : 'Cuenta de personal suspendida.');
    }

    private function destination(User $user): string
    {
        return Gate::allows('view', $user) ? route('staff.users.show', $user->uuid) : $this->listUrl();
    }

    private function form(Request $request, ?User $user = null, ?Role $fixedRole = null): Response
    {
        $doctor = $user ? $this->doctors->profileForAccount($user) : null;
        $canManageDoctor = $doctor
            ? ! $doctor->trashed() && Gate::allows('update', $doctor)
            : Gate::allows('create', Doctor::class);
        $roles = $fixedRole ? collect([$fixedRole]) : $this->service->rolesForStaff(withPermissions: true)
            ->filter(fn (Role $role) => $role->name !== 'doctor' || $canManageDoctor)
            ->filter(fn (Role $role) => Gate::allows('assignRole', [User::class, $role, $user]))->values();
        $canEditDoctorProfile = $canManageDoctor && ($roles->contains('name', 'doctor') || $user?->hasRole('doctor', 'web'));

        return Inertia::render('Staff/Users/Form', [
            'user' => $user ? StaffUserResource::make($this->service->details($user))->resolve($request) : null,
            'roles' => StaffRoleResource::collection($roles)->resolve($request),
            'fixedRoleId' => $fixedRole?->id,
            'submitUrl' => match (true) {
                $user !== null => route('staff.users.update', $user->uuid),
                $fixedRole !== null => route('staff.doctors.store'),
                default => route('staff.users.store'),
            },
            'backUrl' => match (true) {
                $user !== null => $this->destination($user),
                $fixedRole !== null => $this->doctorListUrl(),
                default => $this->listUrl(),
            },
            'canEditDoctorProfile' => $canEditDoctorProfile,
            'doctorProfile' => $canEditDoctorProfile && $doctor
                ? Arr::only(StaffDoctorResource::make($this->doctors->details($doctor))->resolve($request), ['room', 'extension', 'medicalAreas', 'photo', 'titles', 'summaries'])
                : null,
            'medicalAreas' => $canEditDoctorProfile
                ? $this->doctors->medicalAreas(activeOnly: true)->map(fn (MedicalArea $area) => StaffDoctorResource::area($area))->sortBy('name')->values()
                : [],
        ]);
    }

    private function selectedRole(int|string $role): Role
    {
        return $this->service->findStaffRole($role)
            ?? throw ValidationException::withMessages(['role_id' => 'El rol seleccionado no está disponible.']);
    }

    private function listUrl(): string
    {
        return Gate::allows('viewAny', User::class) ? route('staff.users.index') : route('staff.dashboard');
    }

    private function doctorListUrl(): string
    {
        return Gate::allows('viewAny', Doctor::class) ? route('staff.doctors.index') : route('staff.dashboard');
    }
}
