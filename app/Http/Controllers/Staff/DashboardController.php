<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\MedicalResult;
use App\Services\StaffDashboardService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __construct(private readonly StaffDashboardService $dashboardService) {}

    public function index(Request $request): Response
    {
        return Inertia::render('Staff/Dashboard', [
            ...$this->dashboardService->getDashboardData(Gate::allows('viewAny', MedicalResult::class)),
            'status' => $request->session()->get('status'),
        ]);
    }
}
