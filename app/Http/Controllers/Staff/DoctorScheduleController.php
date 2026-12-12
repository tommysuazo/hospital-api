<?php

namespace App\Http\Controllers\Staff;

use App\Exceptions\KnownException;
use App\Http\Controllers\Controller;
use App\Http\Requests\FilterAppointmentAvailabilityRequest;
use App\Http\Requests\Staff\FilterDoctorSchedulesRequest;
use App\Http\Requests\Staff\SaveDoctorAbsenceRequest;
use App\Http\Requests\Staff\SaveWeeklyDoctorScheduleRequest;
use App\Http\Resources\StaffDoctorAbsenceResource;
use App\Http\Resources\StaffDoctorResource;
use App\Http\Resources\StaffScheduleDoctorOptionResource;
use App\Http\Resources\StaffScheduleDoctorResource;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\DoctorUnavailability;
use App\Models\MedicalArea;
use App\Services\DoctorAvailabilityService;
use App\Services\DoctorService;
use App\Services\StaffScheduleService;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class DoctorScheduleController extends Controller
{
    public function __construct(
        private readonly DoctorService $doctors,
        private readonly StaffScheduleService $schedules,
    ) {}

    public function index(FilterDoctorSchedulesRequest $request): Response
    {
        Gate::authorize('viewScheduleModule', Doctor::class);
        $filters = $request->validated();
        $canViewSchedules = Gate::allows('viewSchedules', Doctor::class);
        $canViewAbsences = Gate::allows('viewAbsences', Doctor::class);
        $tab = $filters['tab'] ?? ($canViewSchedules ? 'calendar' : 'absences');
        abort_unless($tab === 'absences' ? $canViewAbsences : $canViewSchedules, 403);

        $doctor = $tab === 'weekly' ? $this->schedules->selectedDoctor($filters['doctor'] ?? null) : null;
        $calendar = $tab === 'calendar' ? $this->schedules->monthly($filters, $canViewAbsences) : null;
        if ($calendar !== null) {
            $calendar['doctors'] = StaffScheduleDoctorResource::collection($calendar['doctors'])->resolve($request);
        }

        return Inertia::render('Staff/Schedules/Index', [
            'tab' => $tab,
            'today' => DoctorAvailabilityService::now()->toDateString(),
            'filters' => (object) $filters,
            'calendar' => $calendar,
            'selectedDoctor' => $doctor ? StaffScheduleDoctorResource::make($doctor)->resolve($request) : null,
            'absences' => $tab === 'absences' ? StaffDoctorAbsenceResource::collection($this->schedules->absences($filters)) : null,
            'canViewSchedules' => $canViewSchedules,
            'canViewAbsences' => $canViewAbsences,
            'canManageWeekly' => $doctor && Gate::allows('manageSchedule', $doctor),
            'canManageAbsences' => Gate::allows('manageAbsences', Doctor::class),
            'doctorOptions' => fn () => StaffScheduleDoctorOptionResource::collection($this->doctors->scheduleDoctorOptions())->resolve($request),
            'medicalAreas' => fn () => $this->doctors->medicalAreas(activeOnly: true)
                ->map(fn (MedicalArea $area) => StaffDoctorResource::area($area))->sortBy('name')->values(),
            'status' => $request->session()->get('status'),
        ]);
    }

    public function previewWeekly(SaveWeeklyDoctorScheduleRequest $request, Doctor $doctor): JsonResponse
    {
        return $this->preview(fn () => $this->schedules->previewWeekly($doctor, $request->validated('days')));
    }

    public function doctorCalendar(FilterAppointmentAvailabilityRequest $request, Doctor $doctor): JsonResponse
    {
        Gate::authorize('viewSchedule', $doctor);

        return response()->json(['days' => $this->schedules->doctorCalendar($doctor, $request->validated('month'))]);
    }

    public function updateWeekly(SaveWeeklyDoctorScheduleRequest $request, Doctor $doctor): RedirectResponse
    {
        return $this->write(
            fn () => $this->schedules->saveWeekly($doctor, $request->validated()),
            route('staff.schedules.index', ['tab' => 'weekly', 'doctor' => $doctor->uuid]),
            'weekly_saved',
        );
    }

    public function previewAbsence(SaveDoctorAbsenceRequest $request, ?DoctorUnavailability $absence = null): JsonResponse
    {
        return $this->preview(fn () => $this->schedules->previewAbsence($this->absenceDoctor($request, $absence), $request->validated(), $absence));
    }

    public function storeAbsence(SaveDoctorAbsenceRequest $request): RedirectResponse
    {
        return $this->write(
            fn () => $this->schedules->saveAbsence($this->absenceDoctor($request), $request->validated()),
            route('staff.schedules.index', ['tab' => 'absences']),
            'absence_saved',
        );
    }

    public function showAbsence(Request $request, DoctorUnavailability $absence): Response
    {
        Gate::authorize('viewAbsences', Doctor::class);

        return Inertia::render('Staff/Schedules/AbsenceShow', [
            'absence' => StaffDoctorAbsenceResource::make($this->schedules->absenceDetails($absence))->resolve($request),
            'canManage' => Gate::allows('manageAbsences', Doctor::class),
            'status' => $request->session()->get('status'),
        ]);
    }

    public function updateAbsence(SaveDoctorAbsenceRequest $request, DoctorUnavailability $absence): RedirectResponse
    {
        return $this->write(
            fn () => $this->schedules->saveAbsence($this->absenceDoctor($request, $absence), $request->validated(), $absence),
            route('staff.schedules.absences.show', $absence),
            'absence_saved',
        );
    }

    public function destroyAbsence(DoctorUnavailability $absence): RedirectResponse
    {
        Gate::authorize('manageAbsences', Doctor::class);

        return $this->write(
            fn () => $this->schedules->cancelAbsence($absence),
            route('staff.schedules.index', ['tab' => 'absences']),
            'absence_cancelled',
        );
    }

    private function absenceDoctor(SaveDoctorAbsenceRequest $request, ?DoctorUnavailability $absence = null): Doctor
    {
        return ($absence ? $this->schedules->absenceDoctor($absence) : $this->schedules->selectedDoctor($request->validated('doctor_uuid')))
            ?? abort(404);
    }

    private function preview(Closure $operation): JsonResponse
    {
        try {
            $impact = $operation();
        } catch (KnownException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json([
            'confirmation' => $impact['confirmation'],
            'appointments' => $impact['appointments']->map(fn (Appointment $appointment) => [
                'uuid' => $appointment->uuid,
                'date' => $appointment->appointment_date->toDateString(),
                'turn' => $appointment->turn_number,
                'url' => Gate::allows('view', $appointment) ? route('staff.appointments.show', $appointment->uuid) : null,
            ]),
        ]);
    }

    private function write(Closure $operation, string $destination, string $message): RedirectResponse
    {
        try {
            $operation();
        } catch (KnownException $exception) {
            return back()->withErrors(['schedule' => $exception->getMessage()]);
        }

        return redirect($destination)->with('status', __('schedules.'.$message, [], 'es'));
    }
}
