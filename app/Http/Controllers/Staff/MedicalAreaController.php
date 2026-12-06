<?php

namespace App\Http\Controllers\Staff;

use App\Exceptions\KnownException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\FilterMedicalAreasRequest;
use App\Http\Requests\Staff\SaveMedicalAreaRequest;
use App\Http\Requests\Staff\UpdateMedicalAreaStatusRequest;
use App\Http\Resources\StaffMedicalAreaResource;
use App\Models\MedicalArea;
use App\Services\MedicalAreaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class MedicalAreaController extends Controller
{
    public function __construct(private readonly MedicalAreaService $service) {}

    public function index(FilterMedicalAreasRequest $request): Response
    {
        Gate::authorize('viewAny', MedicalArea::class);
        $filters = $request->validated();
        $areas = $this->service->listForStaff($filters);
        $viewableAreas = $areas->getCollection()
            ->filter(fn (MedicalArea $medicalArea) => Gate::allows('view', $medicalArea))
            ->pluck('id')->values();

        return Inertia::render('Staff/MedicalAreas/Index', [
            'areas' => StaffMedicalAreaResource::collection($areas),
            'filters' => (object) $filters,
            'viewableAreas' => $viewableAreas,
            'canCreate' => Gate::allows('create', MedicalArea::class),
            'status' => $request->session()->get('status'),
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', MedicalArea::class);

        return Inertia::render('Staff/MedicalAreas/Form', ['backUrl' => $this->listUrl()]);
    }

    public function store(SaveMedicalAreaRequest $request): RedirectResponse
    {
        Gate::authorize('create', MedicalArea::class);

        try {
            $medicalArea = $this->service->save($request->validated());
        } catch (KnownException $exception) {
            return back()->withErrors(['name_es' => $exception->getMessage()]);
        }

        return redirect($this->destination($medicalArea))->with('status', 'Área médica registrada.');
    }

    public function show(Request $request, MedicalArea $medicalArea): Response
    {
        Gate::authorize('view', $medicalArea);

        return Inertia::render('Staff/MedicalAreas/Show', [
            'area' => StaffMedicalAreaResource::make($this->service->details($medicalArea))->resolve($request),
            'canEdit' => Gate::allows('update', $medicalArea),
            'backUrl' => $this->listUrl(),
            'status' => $request->session()->get('status'),
        ]);
    }

    public function edit(Request $request, MedicalArea $medicalArea): Response
    {
        Gate::authorize('update', $medicalArea);

        return Inertia::render('Staff/MedicalAreas/Form', [
            'area' => StaffMedicalAreaResource::make($this->service->details($medicalArea))->resolve($request),
            'backUrl' => $this->destination($medicalArea),
        ]);
    }

    public function update(SaveMedicalAreaRequest $request, MedicalArea $medicalArea): RedirectResponse
    {
        Gate::authorize('update', $medicalArea);
        $this->service->save($request->validated(), $medicalArea);

        return redirect($this->destination($medicalArea))->with('status', 'Cambios guardados.');
    }

    public function updateStatus(UpdateMedicalAreaStatusRequest $request, MedicalArea $medicalArea): RedirectResponse
    {
        Gate::authorize('update', $medicalArea);
        $active = (bool) $request->validated('is_active');
        $this->service->setActive($medicalArea, $active);

        return redirect($this->destination($medicalArea))
            ->with('status', $active ? 'Área médica reactivada.' : 'Área médica desactivada.');
    }

    private function destination(MedicalArea $medicalArea): string
    {
        return Gate::allows('view', $medicalArea) ? route('staff.medical-areas.show', $medicalArea) : $this->listUrl();
    }

    private function listUrl(): string
    {
        return Gate::allows('viewAny', MedicalArea::class) ? route('staff.medical-areas.index') : route('staff.dashboard');
    }
}
