<?php

namespace App\Http\Controllers\Staff;

use App\Enums\MedicalResultStatusEnum;
use App\Exceptions\KnownException;
use App\Http\Controllers\Controller;
use App\Http\Requests\FilterMedicalResultsRequest;
use App\Http\Requests\Staff\SaveMedicalResultRequest;
use App\Http\Resources\MedicalResultResource;
use App\Models\Appointment;
use App\Models\Client;
use App\Models\MedicalResult;
use App\Services\MedicalResultService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class MedicalResultController extends Controller
{
    public function __construct(private readonly MedicalResultService $service) {}

    public function index(FilterMedicalResultsRequest $request): Response
    {
        Gate::authorize('viewAny', MedicalResult::class);
        $filters = $request->safe()->only(['search', 'date', 'status']);

        return Inertia::render('Staff/MedicalResults/Index', [
            'results' => MedicalResultResource::collection($this->service->list($filters)),
            'filters' => (object) $filters,
            'canCreate' => Gate::allows('create', MedicalResult::class),
            'status' => $request->session()->get('status'),
        ]);
    }

    public function create(FilterMedicalResultsRequest $request): Response
    {
        Gate::authorize('create', MedicalResult::class);
        $data = $request->validated();

        return Inertia::render('Staff/MedicalResults/Form', [
            'selectedClientUuid' => $data['client_uuid'] ?? '',
            'clients' => fn () => $this->service->activeClients()->map(fn (Client $client): array => [
                'value' => $client->uuid,
                'label' => trim("{$client->first_name} {$client->last_name}").($client->document_number ? " · {$client->document_number}" : ''),
            ])->values(),
            'appointments' => fn () => $this->appointmentOptions($this->service->appointments($data['client_uuid'] ?? null)),
        ]);
    }

    public function store(SaveMedicalResultRequest $request): RedirectResponse
    {
        Gate::authorize('create', MedicalResult::class);

        try {
            $result = $this->service->saveDraft($request->user(), $request->validated());
        } catch (KnownException $exception) {
            return back()->withErrors(['medical_result' => $exception->getMessage()]);
        }

        return $this->redirectToResult($result, 'Borrador guardado.');
    }

    public function show(Request $request, MedicalResult $medicalResult): Response
    {
        Gate::authorize('view', $medicalResult);
        $draft = $medicalResult->status === MedicalResultStatusEnum::Draft->value;

        return Inertia::render('Staff/MedicalResults/Show', [
            'result' => MedicalResultResource::make($this->service->details($medicalResult, staff: true))->resolve($request),
            'canEdit' => $draft && Gate::allows('update', $medicalResult),
            'canPublish' => Gate::allows('publish', $medicalResult),
            'canDelete' => $draft && Gate::allows('delete', $medicalResult),
            'status' => $request->session()->get('status'),
        ]);
    }

    public function edit(Request $request, MedicalResult $medicalResult): Response|RedirectResponse
    {
        Gate::authorize('update', $medicalResult);

        if ($medicalResult->status !== MedicalResultStatusEnum::Draft->value) {
            return $this->redirectToResult($medicalResult, 'Retira el resultado publicado antes de modificarlo.');
        }

        return Inertia::render('Staff/MedicalResults/Form', [
            'result' => MedicalResultResource::make($this->service->details($medicalResult, staff: true))->resolve($request),
            'appointments' => $this->appointmentOptions($this->service->appointmentsForResult($medicalResult)),
        ]);
    }

    public function update(SaveMedicalResultRequest $request, MedicalResult $medicalResult): RedirectResponse
    {
        Gate::authorize('update', $medicalResult);

        try {
            $this->service->saveDraft($request->user(), $request->validated(), $medicalResult);
        } catch (KnownException $exception) {
            return back()->withErrors(['medical_result' => $exception->getMessage()]);
        }

        return $this->redirectToResult($medicalResult, 'Cambios guardados.');
    }

    public function publish(Request $request, MedicalResult $medicalResult): RedirectResponse
    {
        Gate::authorize('publish', $medicalResult);

        try {
            $this->service->publish($medicalResult, $request->user());
        } catch (KnownException $exception) {
            return back()->withErrors(['medical_result' => $exception->getMessage()]);
        }

        return $this->redirectToResult($medicalResult, 'Resultado publicado.');
    }

    public function withdraw(Request $request, MedicalResult $medicalResult): RedirectResponse
    {
        Gate::authorize('publish', $medicalResult);
        $this->service->withdraw($medicalResult, $request->user());

        return $this->redirectToResult($medicalResult, 'Resultado retirado.');
    }

    public function destroy(MedicalResult $medicalResult): RedirectResponse
    {
        Gate::authorize('delete', $medicalResult);

        try {
            $this->service->deleteDraft($medicalResult);
        } catch (KnownException $exception) {
            return back()->withErrors(['medical_result' => $exception->getMessage()]);
        }

        return to_route('staff.medical-results.index')->with('status', 'Borrador eliminado.');
    }

    private function appointmentOptions(Collection $appointments): Collection
    {
        return $appointments->map(fn (Appointment $appointment): array => [
            'value' => $appointment->uuid,
            'label' => $appointment->appointment_date->format('d/m/Y')." · Turno #{$appointment->turn_number}",
        ])->values();
    }

    private function redirectToResult(MedicalResult $result, string $status): RedirectResponse
    {
        $redirect = Gate::allows('view', $result)
            ? to_route('staff.medical-results.show', $result)
            : to_route('staff.medical-results.index');

        return $redirect->with('status', $status);
    }
}
