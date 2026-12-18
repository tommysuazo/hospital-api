<?php

namespace App\Http\Controllers\Staff;

use App\Exceptions\KnownException;
use App\Http\Controllers\Controller;
use App\Http\Requests\FilterAppointmentAvailabilityRequest;
use App\Http\Requests\Staff\FilterDoctorAbsencesRequest;
use App\Http\Requests\Staff\FilterDoctorSchedulesRequest;
use App\Http\Requests\Staff\ManageDoctorAbsenceRequest;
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
        Gate::authorize('viewSchedules', Doctor::class);
        $filters = $request->validated();
        $calendar = $this->schedules->monthly($filters, Gate::allows('viewAbsences', Doctor::class));
        $calendar['doctors'] = StaffScheduleDoctorResource::collection($calendar['doctors'])->resolve($request);

        return Inertia::render('Staff/Schedules/Index', [
            'filters' => (object) $filters,
            'calendar' => $calendar,
            'canManageAbsences' => Gate::allows('manageAbsences', Doctor::class),
            'doctorOptions' => fn () => $this->doctorOptions($request),
            'medicalAreas' => fn () => $this->doctors->medicalAreas(activeOnly: true)
                ->map(fn (MedicalArea $area) => StaffDoctorResource::area($area))->sortBy('name')->values(),
            'status' => $request->session()->get('status'),
        ]);
    }

    public function editWeekly(Request $request, Doctor $doctor): Response
    {
        Gate::authorize('manageSchedule', $doctor);

        return Inertia::render('Staff/Schedules/WeeklySchedule', [
            'doctor' => StaffScheduleDoctorResource::make($this->doctors->schedule($this->doctors->details($doctor)))->resolve($request),
            'backUrl' => $this->doctorScheduleUrl($doctor),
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
            $this->doctorScheduleUrl($doctor),
            'weekly_saved',
        );
    }

    public function listAbsences(FilterDoctorAbsencesRequest $request): Response
    {
        Gate::authorize('viewAbsences', Doctor::class);
        $filters = $request->validated();

        return Inertia::render('Staff/Schedules/ScheduleAbsences', [
            'filters' => (object) $filters,
            'absences' => StaffDoctorAbsenceResource::collection($this->schedules->absences($filters)),
            'canManage' => Gate::allows('manageAbsences', Doctor::class),
            'doctorOptions' => fn () => $this->doctorOptions($request),
            'status' => $request->session()->get('status'),
        ]);
    }

    public function createAbsence(Request $request): Response
    {
        Gate::authorize('manageAbsences', Doctor::class);

        return Inertia::render('Staff/Schedules/AbsenceEdit', [
            'today' => DoctorAvailabilityService::now()->toDateString(),
            'doctorOptions' => fn () => $this->doctorOptions($request),
            'backUrl' => route('staff.schedules.absences.index'),
        ]);
    }

    public function previewAbsence(SaveDoctorAbsenceRequest $request, ?DoctorUnavailability $absence = null): JsonResponse
    {
        return $this->preview(fn () => $this->schedules->previewAbsence($this->absenceDoctor($request, $absence), $request->validated(), $absence));
    }

    public function storeAbsence(SaveDoctorAbsenceRequest $request): RedirectResponse
    {
        return $this->write(
            fn () => $this->schedules->saveAbsence($this->absenceDoctor($request), $request->validated()),
            $this->absenceDestination($request, route('staff.schedules.absences.index')),
            'absence_saved',
        );
    }

    public function showAbsence(Request $request, DoctorUnavailability $absence): JsonResponse|Response
    {
        Gate::authorize('viewAbsences', Doctor::class);
        $result = StaffDoctorAbsenceResource::make($this->schedules->absenceDetails($absence))->resolve($request);

        if ($request->expectsJson()) {
            return response()->json(['absence' => $result]);
        }

        return Inertia::render('Staff/Schedules/AbsenceShow', [
            'absence' => $result,
            'canManage' => Gate::allows('manageAbsences', Doctor::class),
            'status' => $request->session()->get('status'),
        ]);
    }

    public function editAbsence(Request $request, DoctorUnavailability $absence): JsonResponse|Response
    {
        Gate::authorize('manageAbsences', Doctor::class);
        $result = StaffDoctorAbsenceResource::make($this->schedules->absenceDetails($absence))->resolve($request);

        if ($request->expectsJson()) {
            return response()->json(['absence' => $result]);
        }

        return Inertia::render('Staff/Schedules/AbsenceEdit', [
            'absence' => $result,
            'backUrl' => route('staff.schedules.absences.show', $absence),
        ]);
    }

    public function updateAbsence(SaveDoctorAbsenceRequest $request, DoctorUnavailability $absence): RedirectResponse
    {
        return $this->write(
            fn () => $this->schedules->saveAbsence($this->absenceDoctor($request, $absence), $request->validated(), $absence),
            $this->absenceDestination($request, route('staff.schedules.absences.show', $absence)),
            'absence_saved',
        );
    }

    public function destroyAbsence(ManageDoctorAbsenceRequest $request, DoctorUnavailability $absence): RedirectResponse
    {
        return $this->write(
            fn () => $this->schedules->cancelAbsence($absence),
            $this->absenceDestination($request, route('staff.schedules.absences.index')),
            'absence_cancelled',
        );
    }

    private function doctorOptions(Request $request): array
    {
        return StaffScheduleDoctorOptionResource::collection($this->doctors->scheduleDoctorOptions())->resolve($request);
    }

    private function doctorScheduleUrl(Doctor $doctor): string
    {
        return route('staff.doctors.show', $doctor->uuid).'#doctor-schedule';
    }

    private function absenceDestination(ManageDoctorAbsenceRequest $request, string $default): string
    {
        $calendar = $request->validated('calendar');

        return $calendar && Gate::allows('viewSchedules', Doctor::class)
            ? route('staff.schedules.index', array_filter($calendar))
            : $default;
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
