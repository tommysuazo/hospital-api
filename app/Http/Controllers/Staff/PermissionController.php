<?php

namespace App\Http\Controllers\Staff;

use App\Exceptions\KnownException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\CreateStaffPermissionRequest;
use App\Http\Requests\Staff\FilterStaffAccessRequest;
use App\Http\Resources\StaffPermissionResource;
use App\Services\PermissionService;
use App\Support\StaffAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Permission;

class PermissionController extends Controller
{
    public function __construct(private readonly PermissionService $permissions) {}

    public function index(FilterStaffAccessRequest $request): Response
    {
        Gate::authorize('viewAny', Permission::class);
        $search = $request->validated('search') ?? '';

        return Inertia::render('Staff/Access/Index', [
            'section' => 'permissions',
            'rows' => StaffPermissionResource::collection($this->permissions->list($search)),
            'search' => $search,
            'canCreate' => Gate::allows('create', Permission::class),
            'status' => $request->session()->get('status'),
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', Permission::class);

        return Inertia::render('Staff/Access/PermissionForm', [
            'modules' => array_values(StaffAccess::MODULES),
            'backUrl' => $this->indexUrl(),
        ]);
    }

    public function store(CreateStaffPermissionRequest $request): RedirectResponse
    {
        try {
            $this->permissions->create($request->validated(), $request->user('staff'));
        } catch (KnownException $exception) {
            return back()->withErrors(['key' => $exception->getMessage()]);
        }

        return redirect($this->indexUrl())->with('status', 'Permiso registrado.');
    }

    private function indexUrl(): string
    {
        return Gate::allows('viewAny', Permission::class) ? route('staff.permissions.index') : route('staff.dashboard');
    }
}
