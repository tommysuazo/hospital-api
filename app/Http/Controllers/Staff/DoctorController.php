<?php

namespace App\Http\Controllers\Staff;

use App\Exceptions\KnownException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\FilterDoctorsRequest;
use App\Http\Requests\Staff\SaveDoctorRequest;
use App\Http\Requests\Staff\UpdateDoctorStatusRequest;
use App\Http\Resources\StaffDoctorResource;
use App\Models\Doctor;
use App\Models\MedicalArea;
use App\Services\DoctorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class DoctorController extends Controller
{
    public function __construct(private readonly DoctorService $service) {}

    public function index(FilterDoctorsRequest $request): Response
    {
        Gate::authorize('viewAny', Doctor::class);
        $filters = $request->validated();
        $doctors = $this->service->list($filters);
        $actions = $doctors->getCollection()->mapWithKeys(fn (Doctor $doctor) => [
            $doctor->uuid => ['canView' => Gate::allows('view', $doctor)],
        ]);

        return Inertia::render('Staff/Doctors/Index', [
            'doctors' => StaffDoctorResource::collection($doctors),
            'actions' => (object) $actions->all(),
            'filters' => (object) $filters,
            'medicalAreas' => fn () => $this->medicalAreaOptions(),
            'minimumDate' => now()->toDateString(),
            'canCreate' => Gate::allows('create', Doctor::class),
            'status' => $request->session()->get('status'),
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', Doctor::class);

        return $this->form();
    }

    public function store(SaveDoctorRequest $request): RedirectResponse
    {
        Gate::authorize('create', Doctor::class);

        try {
            $doctor = $this->service->save($request->validated());
        } catch (KnownException $exception) {
            return back()->withErrors(['doctor' => $exception->getMessage()]);
        }

        return $this->redirectAfterWrite($doctor, 'Doctor registrado correctamente.');
    }

    public function show(Request $request, Doctor $doctor): Response
    {
        Gate::authorize('view', $doctor);

        return Inertia::render('Staff/Doctors/Show', [
            'doctor' => StaffDoctorResource::make($this->service->details($doctor))->resolve($request),
            'canEdit' => Gate::allows('update', $doctor),
            'canChangeStatus' => Gate::allows('deactivate', $doctor),
            'canList' => Gate::allows('viewAny', Doctor::class),
            'status' => $request->session()->get('status'),
        ]);
    }

    public function edit(Request $request, Doctor $doctor): Response
    {
        Gate::authorize('update', $doctor);

        return $this->form(StaffDoctorResource::make($this->service->details($doctor))->resolve($request));
    }

    public function update(SaveDoctorRequest $request, Doctor $doctor): RedirectResponse
    {
        Gate::authorize('update', $doctor);

        try {
            $doctor = $this->service->save($request->validated(), $doctor);
        } catch (KnownException $exception) {
            return back()->withErrors(['doctor' => $exception->getMessage()]);
        }

        return $this->redirectAfterWrite($doctor, 'Cambios guardados.');
    }

    public function updateStatus(UpdateDoctorStatusRequest $request, Doctor $doctor): RedirectResponse
    {
        Gate::authorize('deactivate', $doctor);
        $active = (bool) $request->validated('is_active');
        $this->service->setActive($doctor, $active);

        return $this->redirectAfterWrite($doctor, $active ? 'Doctor reactivado.' : 'Doctor suspendido.');
    }

    private function form(?array $doctor = null): Response
    {
        return Inertia::render('Staff/Doctors/Form', [
            'doctor' => $doctor,
            'medicalAreas' => fn () => $this->medicalAreaOptions(),
            'canList' => Gate::allows('viewAny', Doctor::class),
        ]);
    }

    private function medicalAreaOptions(): Collection
    {
        return $this->service->medicalAreas()
            ->map(fn (MedicalArea $area) => StaffDoctorResource::area($area))
            ->sortBy('name')->values();
    }

    private function redirectAfterWrite(Doctor $doctor, string $message): RedirectResponse
    {
        $redirect = match (true) {
            Gate::allows('view', $doctor) => to_route('staff.doctors.show', $doctor->uuid),
            Gate::allows('viewAny', Doctor::class) => to_route('staff.doctors.index'),
            default => to_route('staff.dashboard'),
        };

        return $redirect->with('status', $message);
    }
}
