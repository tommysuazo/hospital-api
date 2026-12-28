<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\FilterAuditEventsRequest;
use App\Http\Resources\StaffAuditEventResource;
use App\Models\AuditEvent;
use App\Services\AuditService;
use App\Support\AuditLabels;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class AuditEventController extends Controller
{
    public function __construct(private readonly AuditService $service) {}

    public function index(FilterAuditEventsRequest $request): Response
    {
        Gate::authorize('viewAny', AuditEvent::class);
        $filters = $request->validated();

        return Inertia::render('Staff/Audit/Index', [
            'events' => StaffAuditEventResource::collection($this->service->list($filters)),
            'filters' => (object) $filters,
            'modules' => array_map(
                fn (string $key) => ['value' => $key, 'label' => AuditLabels::module($key)],
                AuditLabels::MODULES,
            ),
            'actions' => array_map(
                fn (string $key, string $label) => ['value' => $key, 'label' => $label],
                array_keys(AuditLabels::ACTIONS), AuditLabels::ACTIONS,
            ),
        ]);
    }

    public function show(Request $request, AuditEvent $auditEvent): Response
    {
        Gate::authorize('view', $auditEvent);

        return Inertia::render('Staff/Audit/Show', [
            'event' => StaffAuditEventResource::make($auditEvent)->resolve($request),
        ]);
    }
}
