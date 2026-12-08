<?php

namespace App\Http\Controllers\Staff;

use App\Enums\DayOfWeekEnum;
use App\Exceptions\KnownException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\FilterDoctorsRequest;
use App\Http\Requests\Staff\SaveDoctorRequest;
use App\Http\Requests\Staff\UpdateDoctorScheduleRequest;
use App\Http\Requests\Staff\UpdateDoctorStatusRequest;
use App\Http\Resources\StaffDoctorResource;
use App\Http\Resources\StaffDoctorScheduleResource;
use App\Models\Doctor;
use App\Models\MedicalArea;
use App\Models\User;
use App\Services\DoctorService;
use App\Services\UserService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class DoctorController extends Controller
{
    public function __construct(
        private readonly DoctorService $service,
        private readonly UserService $users,
    ) {}

    public function index(FilterDoctorsRequest $request): Response
    {
        Gate::authorize('viewAny', Doctor::class);
        $filters = $request->validated();
        $doctors = $this->service->list($filters);
        $actions = $doctors->getCollection()->mapWithKeys(fn (Doctor $doctor) => [
            $doctor->uuid => ['canView' => Gate::allows('view', $doctor)],
        ]);
        $doctorRole = Gate::allows('create', Doctor::class) ? $this->users->findStaffRole('doctor') : null;

        return Inertia::render('Staff/Doctors/Index', [
            'doctors' => StaffDoctorResource::collection($doctors),
            'actions' => (object) $actions->all(),
            'filters' => (object) $filters,
            'medicalAreas' => fn () => $this->medicalAreaOptions(),
            'minimumDate' => now()->toDateString(),
            'canCreate' => $doctorRole !== null && Gate::allows('assignDoctorRole', [User::class, $doctorRole]),
            'status' => $request->session()->get('status'),
        ]);
    }

    public function show(Request $request, Doctor $doctor): Response
    {
        Gate::authorize('view', $doctor);

        return Inertia::render('Staff/Doctors/Show', [
            'doctor' => StaffDoctorResource::make($this->service->details($doctor))->resolve($request),
            'canEdit' => Gate::allows('update', $doctor),
            'canChangeStatus' => Gate::allows('deactivate', $doctor),
            'schedule' => Gate::allows('viewSchedule', $doctor)
                ? StaffDoctorScheduleResource::make($this->service->schedule($doctor))->resolve($request)
                : null,
            'canManageSchedule' => Gate::allows('manageSchedule', $doctor),
            'canList' => Gate::allows('viewAny', Doctor::class),
            'status' => $request->session()->get('status'),
        ]);
    }

    public function edit(Request $request, Doctor $doctor): Response
    {
        Gate::authorize('update', $doctor);

        return Inertia::render('Staff/Doctors/Form', [
            'doctor' => StaffDoctorResource::make($this->service->details($doctor))->resolve($request),
            'medicalAreas' => fn () => $this->medicalAreaOptions(activeOnly: true),
            'canList' => Gate::allows('viewAny', Doctor::class),
        ]);
    }

    public function update(SaveDoctorRequest $request, Doctor $doctor): RedirectResponse
    {
        Gate::authorize('update', $doctor);

        try {
            $doctor = $this->service->update($doctor, $request->validated());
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

    public function updateSchedule(UpdateDoctorScheduleRequest $request, Doctor $doctor): RedirectResponse
    {
        $data = $request->validated();
        try {
            $this->service->updateSchedule($doctor, DayOfWeekEnum::from($data['day']), $data['ranges']);
        } catch (KnownException $exception) {
            return back()->withErrors(['schedule' => $exception->getMessage()]);
        }

        return $this->redirectAfterWrite($doctor, 'Horario actualizado.');
    }

    private function medicalAreaOptions(bool $activeOnly = false): Collection
    {
        return $this->service->medicalAreas($activeOnly)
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
