<?php

namespace App\Http\Controllers\Staff;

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
        $filters = $request->safe()->only(['search', 'date', 'status', 'sort', 'direction']);
        $results = $this->service->list($filters);
        $viewableResults = $results->getCollection()
            ->filter(fn (MedicalResult $result) => Gate::allows('view', $result))
            ->pluck('uuid')->values();

        return Inertia::render('Staff/MedicalResults/Index', [
            'results' => MedicalResultResource::collection($results),
            'viewableResults' => $viewableResults,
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
            'backUrl' => $this->accessiblePageUrl(),
            'canUploadDocuments' => Gate::allows('uploadDocuments', MedicalResult::class),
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
        $data = $this->authorizedDraftData($request);

        try {
            $result = $this->service->saveDraft($request->user(), $data);
        } catch (KnownException $exception) {
            return back()->withErrors(['medical_result' => $exception->getMessage()]);
        }

        return $this->redirectToAccessiblePage('Borrador guardado.', $result);
    }

    public function show(Request $request, MedicalResult $medicalResult): Response
    {
        Gate::authorize('view', $medicalResult);
        $draft = ! $medicalResult->isPublished();

        return Inertia::render('Staff/MedicalResults/Show', [
            'result' => MedicalResultResource::make($this->service->details($medicalResult, staff: true))->resolve($request),
            'canEdit' => $draft && Gate::allows('update', $medicalResult),
            'canPublish' => Gate::allows('publish', $medicalResult),
            'canWithdraw' => Gate::allows('withdraw', $medicalResult),
            'canUploadDocuments' => Gate::allows('uploadDocuments', MedicalResult::class),
            'canDelete' => $draft && Gate::allows('delete', $medicalResult),
            'status' => $request->session()->get('status'),
        ]);
    }

    public function edit(Request $request, MedicalResult $medicalResult): Response|RedirectResponse
    {
        Gate::authorize('update', $medicalResult);

        if ($medicalResult->isPublished()) {
            return $this->redirectToAccessiblePage('Retira el resultado publicado antes de modificarlo.', $medicalResult);
        }

        return Inertia::render('Staff/MedicalResults/Form', [
            'result' => MedicalResultResource::make($this->service->details($medicalResult, staff: true))->resolve($request),
            'backUrl' => $this->accessiblePageUrl($medicalResult),
            'canUploadDocuments' => Gate::allows('uploadDocuments', MedicalResult::class),
            'appointments' => $this->appointmentOptions($this->service->appointmentsForResult($medicalResult)),
        ]);
    }

    public function update(SaveMedicalResultRequest $request, MedicalResult $medicalResult): RedirectResponse
    {
        Gate::authorize('update', $medicalResult);
        $data = $this->authorizedDraftData($request);

        try {
            $this->service->saveDraft($request->user(), $data, $medicalResult);
        } catch (KnownException $exception) {
            return back()->withErrors(['medical_result' => $exception->getMessage()]);
        }

        return $this->redirectToAccessiblePage('Cambios guardados.', $medicalResult);
    }

    public function publish(Request $request, MedicalResult $medicalResult): RedirectResponse
    {
        Gate::authorize('publish', $medicalResult);

        try {
            $this->service->publish($medicalResult, $request->user());
        } catch (KnownException $exception) {
            return back()->withErrors(['medical_result' => $exception->getMessage()]);
        }

        return $this->redirectToAccessiblePage('Resultado publicado.', $medicalResult);
    }

    public function withdraw(Request $request, MedicalResult $medicalResult): RedirectResponse
    {
        Gate::authorize('withdraw', $medicalResult);
        $this->service->withdraw($medicalResult, $request->user());

        return $this->redirectToAccessiblePage('Resultado retirado.', $medicalResult);
    }

    public function destroy(MedicalResult $medicalResult): RedirectResponse
    {
        Gate::authorize('delete', $medicalResult);

        try {
            $this->service->deleteDraft($medicalResult);
        } catch (KnownException $exception) {
            return back()->withErrors(['medical_result' => $exception->getMessage()]);
        }

        return $this->redirectToAccessiblePage('Borrador eliminado.');
    }

    private function authorizedDraftData(SaveMedicalResultRequest $request): array
    {
        $data = $request->validated();

        if ($data['files'] ?? []) {
            Gate::authorize('uploadDocuments', MedicalResult::class);
        }

        return $data;
    }

    private function appointmentOptions(Collection $appointments): Collection
    {
        return $appointments->map(fn (Appointment $appointment): array => [
            'value' => $appointment->uuid,
            'label' => $appointment->appointment_date->format('d/m/Y')." · Turno #{$appointment->turn_number}",
        ])->values();
    }

    private function redirectToAccessiblePage(string $status, ?MedicalResult $result = null): RedirectResponse
    {
        return redirect($this->accessiblePageUrl($result))->with('status', $status);
    }

    private function accessiblePageUrl(?MedicalResult $result = null): string
    {
        return match (true) {
            $result !== null && Gate::allows('view', $result) => route('staff.medical-results.show', $result),
            Gate::allows('viewAny', MedicalResult::class) => route('staff.medical-results.index'),
            default => route('staff.dashboard'),
        };
    }
}
