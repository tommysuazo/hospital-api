<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Http\Requests\FilterMedicalResultsRequest;
use App\Http\Resources\MedicalResultResource;
use App\Models\MedicalResult;
use App\Services\MedicalResultService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class MedicalResultController extends Controller
{
    public function __construct(private readonly MedicalResultService $service) {}

    public function index(FilterMedicalResultsRequest $request): Response
    {
        Gate::authorize('viewAny', MedicalResult::class);
        $filters = $request->safe()->only(['search', 'date']);

        return Inertia::render('Client/MedicalResults/Index', [
            'results' => MedicalResultResource::collection($this->service->list($filters, $request->user()->id)),
            'filters' => (object) $filters,
        ]);
    }

    public function show(Request $request, MedicalResult $medicalResult): Response
    {
        $snapshot = $this->service->details($medicalResult);
        Gate::authorize('view', $snapshot);

        return Inertia::render('Client/MedicalResults/Show', [
            'result' => MedicalResultResource::make($snapshot)->resolve($request),
        ]);
    }
}
