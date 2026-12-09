<?php

namespace App\Http\Controllers\Staff;

use App\Exceptions\KnownException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\FilterInsurancesRequest;
use App\Http\Requests\Staff\SaveInsuranceRequest;
use App\Http\Requests\Staff\UpdateInsuranceStatusRequest;
use App\Http\Resources\StaffInsuranceResource;
use App\Models\Insurance;
use App\Services\InsuranceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class InsuranceController extends Controller
{
    public function __construct(private readonly InsuranceService $service) {}

    public function index(FilterInsurancesRequest $request): Response
    {
        Gate::authorize('viewAny', Insurance::class);
        $filters = $request->validated();
        $insurances = $this->service->listForStaff($filters);
        $viewableInsurances = $insurances->getCollection()
            ->filter(fn (Insurance $insurance) => Gate::allows('view', $insurance))
            ->pluck('id')->values();

        return Inertia::render('Staff/Insurance/Index', [
            'insurances' => StaffInsuranceResource::collection($insurances),
            'filters' => (object) $filters,
            'viewableInsurances' => $viewableInsurances,
            'canCreate' => Gate::allows('create', Insurance::class),
            'status' => $request->session()->get('status'),
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', Insurance::class);

        return Inertia::render('Staff/Insurance/Form', ['backUrl' => $this->listUrl()]);
    }

    public function store(SaveInsuranceRequest $request): RedirectResponse
    {
        Gate::authorize('create', Insurance::class);

        return $this->save($request, null, 'Seguro registrado.');
    }

    public function show(Request $request, Insurance $insurance): Response
    {
        Gate::authorize('view', $insurance);

        return Inertia::render('Staff/Insurance/Show', [
            'insurance' => StaffInsuranceResource::make($insurance)->resolve($request),
            'canEdit' => Gate::allows('update', $insurance),
            'canChangeStatus' => Gate::allows('deactivate', $insurance),
            'backUrl' => $this->listUrl(),
            'status' => $request->session()->get('status'),
        ]);
    }

    public function edit(Request $request, Insurance $insurance): Response
    {
        Gate::authorize('update', $insurance);

        return Inertia::render('Staff/Insurance/Form', [
            'insurance' => StaffInsuranceResource::make($insurance)->resolve($request),
            'backUrl' => $this->destination($insurance),
        ]);
    }

    public function update(SaveInsuranceRequest $request, Insurance $insurance): RedirectResponse
    {
        Gate::authorize('update', $insurance);

        return $this->save($request, $insurance, 'Cambios guardados.');
    }

    public function updateStatus(UpdateInsuranceStatusRequest $request, Insurance $insurance): RedirectResponse
    {
        Gate::authorize('deactivate', $insurance);
        $active = (bool) $request->validated('is_active');
        $this->service->setActive($insurance, $active);

        return redirect($this->destination($insurance))->with('status', $active ? 'Seguro activado.' : 'Seguro desactivado.');
    }

    private function save(SaveInsuranceRequest $request, ?Insurance $insurance, string $message): RedirectResponse
    {
        try {
            $insurance = $this->service->save($request->validated(), $insurance);
        } catch (KnownException $exception) {
            return back()->withErrors(['insurance' => $exception->getMessage()])->withInput();
        }

        return redirect($this->destination($insurance))->with('status', $message);
    }

    private function destination(Insurance $insurance): string
    {
        return Gate::allows('view', $insurance) ? route('staff.insurance.show', $insurance) : $this->listUrl();
    }

    private function listUrl(): string
    {
        return Gate::allows('viewAny', Insurance::class) ? route('staff.insurance.index') : route('staff.dashboard');
    }
}
