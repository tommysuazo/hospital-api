<?php

namespace App\Http\Controllers\Staff;

use App\Enums\AppointmentForEnum;
use App\Enums\AppointmentStatusEnum;
use App\Exceptions\KnownException;
use App\Http\Controllers\Controller;
use App\Http\Requests\FilterAppointmentAvailabilityRequest;
use App\Http\Requests\Staff\ChangeAppointmentStatusRequest;
use App\Http\Requests\Staff\FilterAppointmentsRequest;
use App\Http\Requests\Staff\StoreAppointmentRequest;
use App\Http\Requests\Staff\UpdateAppointmentRequest;
use App\Http\Resources\AppointmentDoctorResource;
use App\Http\Resources\StaffAppointmentResource;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\User;
use App\Services\AppointmentService;
use App\Services\DoctorAvailabilityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class AppointmentController extends Controller
{
    public function __construct(private readonly AppointmentService $appointmentService) {}

    public function index(FilterAppointmentsRequest $request): Response
    {
        Gate::authorize('viewAny', Appointment::class);

        $appointments = $this->appointmentService->getStaffAppointments($request->validated());
        $doctors = $this->appointmentService->getCreationDoctors();
        $doctorProfileUrls = $appointments->getCollection()->pluck('doctor')->filter()->unique('id')
            ->filter(fn (Doctor $doctor) => Gate::allows('view', $doctor))
            ->mapWithKeys(fn (Doctor $doctor) => [$doctor->uuid => route('staff.doctors.show', $doctor->uuid)]);

        return Inertia::render('Staff/Appointments/Index', [
            'appointments' => [
                'data' => StaffAppointmentResource::collection($appointments->getCollection())->resolve($request),
                'currentPage' => $appointments->currentPage(),
                'lastPage' => $appointments->lastPage(),
                'total' => $appointments->total(),
            ],
            'doctorProfileUrls' => (object) $doctorProfileUrls->all(),
            'doctors' => $doctors->map(fn ($doctor): array => [
                'uuid' => $doctor->uuid,
                'name' => trim("{$doctor->user->first_name} {$doctor->user->last_name}"),
                'lastName' => $doctor->user->last_name,
            ])->values(),
            'medicalAreas' => $doctors->flatMap(fn ($doctor) => $doctor->medicalAreas)
                ->unique('slug')
                ->map(function ($area): array {
                    $translation = $area->translations->firstWhere('locale', 'es') ?? $area->translations->first();

                    return ['slug' => $area->slug, 'name' => $translation?->name ?? $area->slug];
                })->sortBy('name')->values(),
            'statusOptions' => $this->statusOptions(),
            'filters' => $request->safe()->only(['search', 'doctor', 'medical_area', 'status', 'date_from', 'date_to', 'sort', 'direction']),
            'status' => $request->session()->get('status'),
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', Appointment::class);

        return Inertia::render('Staff/Appointments/Form', [
            'appointment' => null,
            'clients' => $this->appointmentService->getStaffClients()->map(fn ($client): array => [
                'uuid' => $client->uuid,
                'name' => trim("{$client->first_name} {$client->last_name}"),
                'document' => $client->document_number,
                'email' => $client->email,
            ])->values(),
            'doctors' => AppointmentDoctorResource::collection(
                $this->appointmentService->getCreationDoctors()
            )->resolve($request),
            'appointmentForOptions' => $this->appointmentForOptions(),
            'minimumDate' => DoctorAvailabilityService::now()->toDateString(),
        ]);
    }

    public function store(StoreAppointmentRequest $request): RedirectResponse
    {
        Gate::authorize('create', Appointment::class);

        /** @var User $actor */
        $actor = $request->user('staff');

        try {
            $appointment = $this->appointmentService->createForStaff($actor, $request->validated());

            return to_route('staff.appointments.show', ['appointment' => $appointment->uuid])
                ->with('status', "Cita creada correctamente con el turno #{$appointment->turn_number}.");
        } catch (KnownException $exception) {
            return back()->withErrors(['appointment' => $exception->getMessage()])->withInput();
        } catch (Throwable $exception) {
            report($exception);

            return back()->withErrors(['appointment' => 'No fue posible crear la cita.'])->withInput();
        }
    }

    public function show(Request $request, Appointment $appointment): Response
    {
        Gate::authorize('view', $appointment);

        return Inertia::render('Staff/Appointments/Show', [
            'appointment' => StaffAppointmentResource::make(
                $this->appointmentService->getStaffAppointment($appointment)
            )->resolve($request),
            'status' => $request->session()->get('status'),
        ]);
    }

    public function availability(FilterAppointmentAvailabilityRequest $request, Appointment $appointment): JsonResponse
    {
        Gate::authorize('update', $appointment);
        $doctor = $this->appointmentService->getReschedulingDoctor($appointment);

        return response()->json(['days' => $doctor
            ? $this->appointmentService->availabilityCalendar($doctor->uuid, $request->validated('month'), $appointment)
            : (object) []]);
    }

    public function edit(Request $request, Appointment $appointment): Response
    {
        Gate::authorize('update', $appointment);

        $doctor = $this->appointmentService->getReschedulingDoctor($appointment);

        return Inertia::render('Staff/Appointments/Form', [
            'appointment' => StaffAppointmentResource::make(
                $this->appointmentService->getStaffAppointment($appointment)
            )->resolve($request),
            'reschedulingDoctor' => $doctor ? AppointmentDoctorResource::make($doctor)->resolve($request) : null,
            'minimumDate' => DoctorAvailabilityService::now()->toDateString(),
        ]);
    }

    public function update(UpdateAppointmentRequest $request, Appointment $appointment): RedirectResponse
    {
        Gate::authorize('update', $appointment);

        /** @var User $actor */
        $actor = $request->user('staff');

        try {
            $this->appointmentService->updateForStaff($actor, $appointment, $request->validated());

            return to_route('staff.appointments.show', ['appointment' => $appointment->uuid])
                ->with('status', 'La cita fue reprogramada correctamente.');
        } catch (KnownException $exception) {
            return back()->withErrors(['appointment' => $exception->getMessage()])->withInput();
        } catch (Throwable $exception) {
            report($exception);

            return back()->withErrors(['appointment' => 'No fue posible actualizar la cita.'])->withInput();
        }
    }

    public function cancel(ChangeAppointmentStatusRequest $request, Appointment $appointment): RedirectResponse
    {
        return $this->changeStatus($request, $appointment, AppointmentStatusEnum::Cancelled);
    }

    public function complete(ChangeAppointmentStatusRequest $request, Appointment $appointment): RedirectResponse
    {
        return $this->changeStatus($request, $appointment, AppointmentStatusEnum::Completed);
    }

    public function markNoShow(ChangeAppointmentStatusRequest $request, Appointment $appointment): RedirectResponse
    {
        return $this->changeStatus($request, $appointment, AppointmentStatusEnum::NoShow);
    }

    private function changeStatus(
        ChangeAppointmentStatusRequest $request,
        Appointment $appointment,
        AppointmentStatusEnum $status,
    ): RedirectResponse {
        Gate::authorize('changeStatus', $appointment);

        /** @var User $actor */
        $actor = $request->user('staff');

        try {
            $this->appointmentService->changeStatus($actor, $appointment, $status, $request->validated('note'));

            return to_route('staff.appointments.show', ['appointment' => $appointment->uuid])
                ->with('status', 'El estado de la cita fue actualizado correctamente.');
        } catch (KnownException $exception) {
            return back()->withErrors(['appointment' => $exception->getMessage()]);
        } catch (Throwable $exception) {
            report($exception);

            return back()->withErrors(['appointment' => 'No fue posible cambiar el estado de la cita.']);
        }
    }

    /** @return list<array{value: string, label: string}> */
    private function statusOptions(): array
    {
        return [
            ['value' => AppointmentStatusEnum::Confirmed->value, 'label' => 'Confirmada'],
            ['value' => AppointmentStatusEnum::Completed->value, 'label' => 'Completada'],
            ['value' => AppointmentStatusEnum::Cancelled->value, 'label' => 'Cancelada'],
            ['value' => AppointmentStatusEnum::NoShow->value, 'label' => 'No asistió'],
        ];
    }

    /** @return list<array{value: string, label: string}> */
    private function appointmentForOptions(): array
    {
        return [
            ['value' => AppointmentForEnum::Self->value, 'label' => 'Cliente'],
            ['value' => AppointmentForEnum::Dependent->value, 'label' => 'Dependiente'],
        ];
    }
}
