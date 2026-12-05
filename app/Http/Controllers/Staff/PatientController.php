<?php

namespace App\Http\Controllers\Staff;

use App\Exceptions\KnownException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\FilterPatientsRequest;
use App\Http\Requests\Staff\UpdatePatientRequest;
use App\Http\Requests\Staff\UpdatePatientStatusRequest;
use App\Http\Resources\StaffPatientResource;
use App\Models\Appointment;
use App\Models\Client;
use App\Models\MedicalResult;
use App\Services\ClientService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class PatientController extends Controller
{
    public function __construct(private readonly ClientService $service) {}

    public function index(FilterPatientsRequest $request): Response
    {
        Gate::authorize('viewAny', Client::class);
        $filters = $request->validated();
        $patients = $this->service->listForStaff($filters);
        $viewablePatients = $patients->getCollection()
            ->filter(fn (Client $patient) => Gate::allows('view', $patient))
            ->pluck('uuid')->values();

        return Inertia::render('Staff/Patients/Index', [
            'patients' => StaffPatientResource::collection($patients),
            'viewablePatients' => $viewablePatients,
            'filters' => (object) $filters,
            'status' => $request->session()->get('status'),
        ]);
    }

    public function show(Request $request, Client $patient): Response
    {
        Gate::authorize('view', $patient);

        return Inertia::render('Staff/Patients/Show', [
            'patient' => StaffPatientResource::make($patient)->resolve($request),
            'appointments' => fn () => Gate::allows('viewAny', Appointment::class)
                ? $this->service->recentAppointments($patient)
                    ->filter(fn (Appointment $appointment) => Gate::allows('view', $appointment))
                    ->map(StaffPatientResource::appointmentSummary(...))->values()
                : null,
            'results' => fn () => Gate::allows('viewAny', MedicalResult::class)
                ? $this->service->recentResults($patient)
                    ->filter(fn (MedicalResult $result) => Gate::allows('view', $result))
                    ->map(StaffPatientResource::resultSummary(...))->values()
                : null,
            'canEdit' => Gate::allows('update', $patient),
            'canChangeStatus' => Gate::allows('deactivate', $patient),
            'canList' => Gate::allows('viewAny', Client::class),
            'status' => $request->session()->get('status'),
        ]);
    }

    public function edit(Request $request, Client $patient): Response
    {
        Gate::authorize('update', $patient);

        return Inertia::render('Staff/Patients/Edit', [
            'patient' => StaffPatientResource::make($patient)->resolve($request),
            'maximumBirthDate' => now()->subDay()->toDateString(),
            'backUrl' => $this->destination($patient),
        ]);
    }

    public function update(UpdatePatientRequest $request, Client $patient): RedirectResponse
    {
        Gate::authorize('update', $patient);

        try {
            $this->service->updateProfile($patient, $request->validated());
        } catch (KnownException $exception) {
            return back()->withErrors(['document_number' => $exception->getMessage()]);
        }

        return redirect($this->destination($patient))->with('status', 'Datos del cliente actualizados.');
    }

    public function updateStatus(UpdatePatientStatusRequest $request, Client $patient): RedirectResponse
    {
        Gate::authorize('deactivate', $patient);
        $active = (bool) $request->validated('is_active');
        $this->service->setActive($patient, $active);

        return redirect($this->destination($patient))
            ->with('status', $active ? 'Cuenta del cliente reactivada.' : 'Cuenta del cliente suspendida.');
    }

    private function destination(Client $patient): string
    {
        return match (true) {
            Gate::allows('view', $patient) => route('staff.clients.show', $patient->uuid),
            Gate::allows('viewAny', Client::class) => route('staff.clients.index'),
            default => route('staff.dashboard'),
        };
    }
}
