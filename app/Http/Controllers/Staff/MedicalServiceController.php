<?php

namespace App\Http\Controllers\Staff;

use App\Exceptions\KnownException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\FilterMedicalServicesRequest;
use App\Http\Requests\Staff\SaveMedicalServiceRequest;
use App\Http\Requests\Staff\UpdateMedicalServiceStatusRequest;
use App\Http\Resources\StaffMedicalServiceCategoryResource;
use App\Http\Resources\StaffMedicalServiceResource;
use App\Models\MedicalService;
use App\Services\MedicalServiceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class MedicalServiceController extends Controller
{
    public function __construct(private readonly MedicalServiceService $service) {}

    public function index(FilterMedicalServicesRequest $request): Response
    {
        Gate::authorize('viewAny', MedicalService::class);
        $filters = $request->validated();
        $services = $this->service->listForStaff($filters);
        $viewableServices = $services->getCollection()
            ->filter(fn (MedicalService $service) => Gate::allows('view', $service))
            ->pluck('id')->values();

        return Inertia::render('Staff/MedicalServices/Index', [
            'services' => StaffMedicalServiceResource::collection($services),
            'categories' => $this->categories($request),
            'filters' => (object) $filters,
            'viewableServices' => $viewableServices,
            'canCreate' => Gate::allows('create', MedicalService::class),
            'status' => $request->session()->get('status'),
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', MedicalService::class);

        return Inertia::render('Staff/MedicalServices/Form', [
            'categories' => $this->categories($request),
            'backUrl' => $this->listUrl(),
        ]);
    }

    public function store(SaveMedicalServiceRequest $request): RedirectResponse
    {
        Gate::authorize('create', MedicalService::class);

        try {
            $medicalService = $this->service->save($request->validated());
        } catch (KnownException $exception) {
            return back()->withErrors(['translations.es.name' => $exception->getMessage()])->withInput();
        }

        return redirect($this->destination($medicalService))->with('status', 'Servicio médico registrado.');
    }

    public function show(Request $request, MedicalService $medicalService): Response
    {
        Gate::authorize('view', $medicalService);

        return Inertia::render('Staff/MedicalServices/Show', [
            'service' => StaffMedicalServiceResource::make($this->service->details($medicalService))->resolve($request),
            'canEdit' => Gate::allows('update', $medicalService),
            'backUrl' => $this->listUrl(),
            'status' => $request->session()->get('status'),
        ]);
    }

    public function edit(Request $request, MedicalService $medicalService): Response
    {
        Gate::authorize('update', $medicalService);

        return Inertia::render('Staff/MedicalServices/Form', [
            'service' => StaffMedicalServiceResource::make($this->service->details($medicalService))->resolve($request),
            'categories' => $this->categories($request),
            'backUrl' => $this->destination($medicalService),
        ]);
    }

    public function update(SaveMedicalServiceRequest $request, MedicalService $medicalService): RedirectResponse
    {
        Gate::authorize('update', $medicalService);
        $this->service->save($request->validated(), $medicalService);

        return redirect($this->destination($medicalService))->with('status', 'Cambios guardados.');
    }

    public function updateStatus(UpdateMedicalServiceStatusRequest $request, MedicalService $medicalService): RedirectResponse
    {
        Gate::authorize('update', $medicalService);
        $active = (bool) $request->validated('is_active');
        $this->service->setActive($medicalService, $active);

        return redirect($this->destination($medicalService))
            ->with('status', $active ? 'Servicio médico activado.' : 'Servicio médico desactivado.');
    }

    private function categories(Request $request): array
    {
        return StaffMedicalServiceCategoryResource::collection($this->service->categoryOptions())->resolve($request);
    }

    private function destination(MedicalService $service): string
    {
        return Gate::allows('view', $service) ? route('staff.medical-services.show', $service) : $this->listUrl();
    }

    private function listUrl(): string
    {
        return Gate::allows('viewAny', MedicalService::class) ? route('staff.medical-services.index') : route('staff.dashboard');
    }
}
