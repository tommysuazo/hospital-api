<?php

namespace App\Http\Controllers\Staff;

use App\Exceptions\KnownException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\FilterStaffAccessRequest;
use App\Http\Requests\Staff\SaveStaffRoleRequest;
use App\Http\Resources\StaffPermissionResource;
use App\Http\Resources\StaffRoleResource;
use App\Services\PermissionService;
use App\Services\RoleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    public function __construct(
        private readonly RoleService $roles,
        private readonly PermissionService $permissions,
    ) {}

    public function index(FilterStaffAccessRequest $request): Response|RedirectResponse
    {
        if (Gate::denies('viewAny', Role::class) && Gate::allows('viewAny', Permission::class)) {
            return to_route('staff.permissions.index');
        }

        Gate::authorize('viewAny', Role::class);
        $search = $request->validated('search') ?? '';

        return Inertia::render('Staff/Access/Index', [
            'section' => 'roles',
            'rows' => StaffRoleResource::collection($this->roles->list($search)),
            'search' => $search,
            'canCreate' => Gate::allows('create', Role::class),
            'status' => $request->session()->get('status'),
        ]);
    }

    public function show(Request $request, Role $role): Response
    {
        Gate::authorize('view', $role);
        $role = $this->roles->details($role);

        return Inertia::render('Staff/Access/Role', [
            'role' => StaffRoleResource::make($role)->resolve($request),
            'permissions' => StaffPermissionResource::collection($role->permissions)->resolve($request),
            'canEdit' => Gate::allows('update', $role),
            'canDelete' => Gate::allows('delete', $role),
            'status' => $request->session()->get('status'),
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', Role::class);

        return $this->form($request);
    }

    public function edit(Request $request, Role $role): Response
    {
        Gate::authorize('update', $role);

        return $this->form($request, $this->roles->details($role));
    }

    public function store(SaveStaffRoleRequest $request): RedirectResponse
    {
        return $this->save($request);
    }

    public function update(SaveStaffRoleRequest $request, Role $role): RedirectResponse
    {
        return $this->save($request, $role);
    }

    public function destroy(Request $request, Role $role): RedirectResponse
    {
        Gate::authorize('delete', $role);

        try {
            $this->roles->delete($request->user('staff'), $role);
        } catch (KnownException $exception) {
            return back()->withErrors(['role' => $exception->getMessage()]);
        }

        return redirect($this->indexUrl())->with('status', 'Rol eliminado.');
    }

    private function save(SaveStaffRoleRequest $request, ?Role $role = null): RedirectResponse
    {
        try {
            $saved = $this->roles->save($request->user('staff'), $request->validated(), $role);
        } catch (KnownException $exception) {
            return back()->withErrors(['role' => $exception->getMessage()]);
        }

        return redirect($this->destination($saved))->with('status', $role ? 'Rol actualizado.' : 'Rol registrado.');
    }

    private function form(Request $request, ?Role $role = null): Response
    {
        $canAssign = Gate::allows('assignPermissions', $role ?? Role::class);

        return Inertia::render('Staff/Access/RoleForm', [
            'role' => $role ? StaffRoleResource::make($role)->resolve($request) : null,
            'permissionIds' => $role?->permissions->modelKeys() ?? [],
            'canAssign' => $canAssign,
            'permissions' => $canAssign ? StaffPermissionResource::collection($this->permissions->assignableBy($request->user('staff')))->resolve($request) : [],
            'backUrl' => $role ? $this->destination($role) : $this->indexUrl(),
        ]);
    }

    private function destination(Role $role): string
    {
        return Gate::allows('view', $role) ? route('staff.roles.show', $role) : $this->indexUrl();
    }

    private function indexUrl(): string
    {
        return match (true) {
            Gate::allows('viewAny', Role::class) => route('staff.roles.index'),
            Gate::allows('viewAny', Permission::class) => route('staff.permissions.index'),
            default => route('staff.dashboard'),
        };
    }
}
