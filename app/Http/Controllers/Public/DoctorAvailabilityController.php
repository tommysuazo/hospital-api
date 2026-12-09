<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Http\Requests\FilterAppointmentAvailabilityRequest;
use App\Http\Requests\FilterDoctorAvailabilityDateRequest;
use App\Services\AppointmentService;
use Illuminate\Http\JsonResponse;

class DoctorAvailabilityController extends Controller
{
    public function __construct(private readonly AppointmentService $appointments) {}

    public function index(FilterAppointmentAvailabilityRequest $request, string $doctor): JsonResponse
    {
        return response()->json(['days' => $this->appointments->availabilityCalendar($doctor, $request->validated('month'))]);
    }

    public function byDate(FilterDoctorAvailabilityDateRequest $request): JsonResponse
    {
        return response()->json(['doctors' => $this->appointments->availableDoctors($request->validated('date'))]);
    }
}
