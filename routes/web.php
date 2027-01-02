<?php

use App\Http\Controllers\AccountProfileController;
use App\Http\Controllers\Client\AppointmentController;
use App\Http\Controllers\Client\DashboardController;
use App\Http\Controllers\Client\MedicalResultController as ClientMedicalResultController;
use App\Http\Controllers\Client\NotificationPreferencesController;
use App\Http\Controllers\MedicalResultDocumentController;
use App\Http\Controllers\Public\AuthController;
use App\Http\Controllers\Public\DoctorAvailabilityController;
use App\Http\Controllers\Public\DoctorController;
use App\Http\Controllers\Public\MedicalServiceController;
use App\Http\Controllers\Public\PageController;
use App\Http\Controllers\Staff\AppointmentController as StaffAppointmentController;
use App\Http\Controllers\Staff\AuditEventController as StaffAuditEventController;
use App\Http\Controllers\Staff\DashboardController as StaffDashboardController;
use App\Http\Controllers\Staff\DoctorController as StaffDoctorController;
use App\Http\Controllers\Staff\DoctorScheduleController as StaffDoctorScheduleController;
use App\Http\Controllers\Staff\InsuranceController as StaffInsuranceController;
use App\Http\Controllers\Staff\MedicalAreaController as StaffMedicalAreaController;
use App\Http\Controllers\Staff\MedicalResultController as StaffMedicalResultController;
use App\Http\Controllers\Staff\MedicalServiceController as StaffMedicalServiceController;
use App\Http\Controllers\Staff\ModuleController as StaffModuleController;
use App\Http\Controllers\Staff\PatientController as StaffPatientController;
use App\Http\Controllers\Staff\PermissionController as StaffPermissionController;
use App\Http\Controllers\Staff\RoleController as StaffRoleController;
use App\Http\Controllers\Staff\UserController as StaffUserController;
use App\Http\Middleware\EnsureActiveClient;
use App\Http\Middleware\EnsureActiveStaff;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\EncryptHistoryMiddleware;

Route::name('public.')->group(function () {
    Route::get('/', [PageController::class, 'home'])->name('home');
    Route::get('/doctors', [DoctorController::class, 'index'])->name('doctors.index');
    Route::get('/doctors/availability', [DoctorAvailabilityController::class, 'byDate'])->middleware('throttle:120,1')->name('doctors.availability.date');
    Route::get('/doctors/{doctor}', [DoctorController::class, 'show'])->name('doctors.show');
    Route::get('/doctors/{doctor}/availability', [DoctorAvailabilityController::class, 'index'])->whereUuid('doctor')->middleware('throttle:120,1')->name('doctors.availability');
    Route::get('/services', [PageController::class, 'services'])->name('services.index');
    Route::get('/services/{medicalService}', [MedicalServiceController::class, 'show'])
        ->name('services.show');
    Route::get('/about', [PageController::class, 'about'])->name('about');
    Route::get('/contact', [PageController::class, 'contact'])->name('contact');
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1')->name('login.store');
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:5,1')->name('register.store');

    Route::prefix('auth')->name('auth.')->group(function () {
        Route::get('/verify-code', [AuthController::class, 'showVerification'])->name('verify.show');
        Route::post('/verify-code', [AuthController::class, 'verifyCode'])->middleware('throttle:10,1')->name('verify.store');
        Route::post('/resend-code', [AuthController::class, 'resendCode'])->middleware('throttle:3,1')->name('code.resend');
        Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    });

    Route::prefix('password')->name('password.')->group(function () {
        Route::get('/forgot', [AuthController::class, 'showForgotPassword'])->name('forgot.show');
        Route::post('/forgot', [AuthController::class, 'sendPasswordResetCode'])->middleware('throttle:5,1')->name('forgot.store');
        Route::get('/reset', [AuthController::class, 'showResetPassword'])->name('reset.show');
        Route::post('/reset', [AuthController::class, 'resetPassword'])->middleware('throttle:5,1')->name('reset.store');
    });
});

Route::prefix('portal')->name('client.')->middleware(['auth:client', EnsureActiveClient::class])->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

    Route::prefix('notifications')->name('notifications.')->middleware([EncryptHistoryMiddleware::class, 'cache.headers:private;no_store'])->group(function () {
        Route::get('/', [NotificationPreferencesController::class, 'show'])->name('show');
        Route::patch('/', [NotificationPreferencesController::class, 'update'])->name('update');
    });

    Route::prefix('profile')->name('profile.')->middleware([EncryptHistoryMiddleware::class, 'cache.headers:private;no_store'])->group(function () {
        Route::get('/', [AccountProfileController::class, 'show'])->name('show');
        Route::patch('/', [AccountProfileController::class, 'update'])->name('update');
        Route::get('/photo/{version}', [AccountProfileController::class, 'showPhoto'])
            ->where('version', '[a-f0-9]{32}')->name('photo.show');
        Route::post('/photo', [AccountProfileController::class, 'updatePhoto'])->name('photo.update');
        Route::put('/password', [AccountProfileController::class, 'updatePassword'])->middleware('throttle:5,1,client-profile-password')->name('password.update');
    });

    Route::prefix('appointments')->name('appointments.')->group(function () {
        Route::get('/', [AppointmentController::class, 'index'])->name('index');
        Route::get('/create', [AppointmentController::class, 'create'])->name('create');
        Route::post('/', [AppointmentController::class, 'store'])
            ->middleware('throttle:10,1')
            ->name('store');
        Route::get('/{appointment:uuid}/edit', [AppointmentController::class, 'edit'])->name('edit');
        Route::get('/{appointment:uuid}/availability', [AppointmentController::class, 'availability'])->name('availability');
        Route::put('/{appointment:uuid}', [AppointmentController::class, 'update'])
            ->middleware('throttle:10,1')
            ->name('update');
    });

    Route::prefix('medical-results')->name('medical-results.')->middleware([
        EncryptHistoryMiddleware::class,
        'cache.headers:private;no_store',
    ])->scopeBindings()->group(function () {
        Route::get('/', [ClientMedicalResultController::class, 'index'])->name('index');
        Route::get('/{medicalResult}', [ClientMedicalResultController::class, 'show'])->name('show');
        Route::get('/{medicalResult}/documents/{document}', MedicalResultDocumentController::class)->name('documents.show');
    });

    Route::prefix('doctors')->name('doctors.')->group(function () {
        Route::get('/', [App\Http\Controllers\Client\DoctorController::class, 'index'])->name('index');
        Route::get('/{doctor}', [App\Http\Controllers\Client\DoctorController::class, 'show'])->name('show');
    });

    Route::prefix('services')->name('services.')->group(function () {
        Route::get('/', [App\Http\Controllers\Client\MedicalServiceController::class, 'index'])->name('index');
        Route::get('/{medicalService}', [App\Http\Controllers\Client\MedicalServiceController::class, 'show'])->name('show');
    });
});

Route::prefix('staff')->name('staff.')->middleware(['auth:staff', EnsureActiveStaff::class])->group(function () {
    Route::get('/', [StaffDashboardController::class, 'index'])->middleware([
        EncryptHistoryMiddleware::class,
        'cache.headers:private;no_store',
    ])->name('dashboard');

    Route::prefix('profile')->name('profile.')->middleware([EncryptHistoryMiddleware::class, 'cache.headers:private;no_store'])->group(function () {
        Route::get('/', [AccountProfileController::class, 'show'])->name('show');
        Route::patch('/', [AccountProfileController::class, 'update'])->name('update');
        Route::put('/password', [AccountProfileController::class, 'updatePassword'])->middleware('throttle:5,1,staff-profile-password')->name('password.update');
    });

    Route::prefix('appointments')->name('appointments.')->group(function () {
        Route::get('/', [StaffAppointmentController::class, 'index'])->name('index');
        Route::get('/create', [StaffAppointmentController::class, 'create'])->name('create');
        Route::post('/', [StaffAppointmentController::class, 'store'])->name('store');
        Route::get('/{appointment:uuid}', [StaffAppointmentController::class, 'show'])->name('show');
        Route::get('/{appointment:uuid}/edit', [StaffAppointmentController::class, 'edit'])->name('edit');
        Route::get('/{appointment:uuid}/availability', [StaffAppointmentController::class, 'availability'])->name('availability');
        Route::put('/{appointment:uuid}', [StaffAppointmentController::class, 'update'])->name('update');
        Route::patch('/{appointment:uuid}/cancel', [StaffAppointmentController::class, 'cancel'])->name('cancel');
        Route::patch('/{appointment:uuid}/complete', [StaffAppointmentController::class, 'complete'])->name('complete');
        Route::patch('/{appointment:uuid}/no-show', [StaffAppointmentController::class, 'markNoShow'])->name('no-show');
    });
    Route::prefix('clients')->name('clients.')->middleware([
        EncryptHistoryMiddleware::class,
        'cache.headers:private;no_store',
    ])->group(function () {
        Route::get('/', [StaffPatientController::class, 'index'])->name('index');
        Route::get('/{patient:uuid}', [StaffPatientController::class, 'show'])->whereUuid('patient')->name('show');
        Route::get('/{patient:uuid}/photo/{version}', [AccountProfileController::class, 'showPatientPhoto'])
            ->whereUuid('patient')->where('version', '[a-f0-9]{32}')->name('photo.show');
        Route::get('/{patient:uuid}/edit', [StaffPatientController::class, 'edit'])->whereUuid('patient')->name('edit');
        Route::put('/{patient:uuid}', [StaffPatientController::class, 'update'])->whereUuid('patient')->name('update');
        Route::patch('/{patient:uuid}/status', [StaffPatientController::class, 'updateStatus'])->whereUuid('patient')->name('status.update');
    });
    Route::get('/patients', fn (Request $request) => to_route('staff.clients.index', $request->query()))->name('patients.index');
    Route::get('/patients/{patient}', fn (string $patient) => to_route('staff.clients.show', $patient))
        ->whereUuid('patient')->name('patients.show');
    Route::get('/patients/{patient}/edit', fn (string $patient) => to_route('staff.clients.edit', $patient))
        ->whereUuid('patient')->name('patients.edit');
    Route::prefix('doctors')->name('doctors.')->group(function () {
        Route::get('/', [StaffDoctorController::class, 'index'])->name('index');
        Route::get('/create', [StaffUserController::class, 'create'])->name('create');
        Route::post('/', [StaffUserController::class, 'store'])->name('store');
        Route::get('/{doctor:uuid}', [StaffDoctorController::class, 'show'])->name('show');
        Route::get('/{doctor:uuid}/edit', [StaffDoctorController::class, 'edit'])->name('edit');
        Route::put('/{doctor:uuid}', [StaffDoctorController::class, 'update'])->name('update');
        Route::patch('/{doctor:uuid}/status', [StaffDoctorController::class, 'updateStatus'])->name('status.update');
        Route::get('/{doctor:uuid}/schedule/edit', [StaffDoctorScheduleController::class, 'editWeekly'])->name('schedule.edit');
        Route::put('/{doctor:uuid}/schedule', [StaffDoctorController::class, 'updateSchedule'])->name('schedule.update');
    });
    Route::prefix('medical-results')->name('medical-results.')->middleware([
        EncryptHistoryMiddleware::class,
        'cache.headers:private;no_store',
    ])->scopeBindings()->group(function () {
        Route::get('/', [StaffMedicalResultController::class, 'index'])->name('index');
        Route::get('/create', [StaffMedicalResultController::class, 'create'])->name('create');
        Route::post('/', [StaffMedicalResultController::class, 'store'])->name('store');
        Route::get('/{medicalResult}', [StaffMedicalResultController::class, 'show'])->name('show');
        Route::get('/{medicalResult}/edit', [StaffMedicalResultController::class, 'edit'])->name('edit');
        Route::put('/{medicalResult}', [StaffMedicalResultController::class, 'update'])->name('update');
        Route::patch('/{medicalResult}/publish', [StaffMedicalResultController::class, 'publish'])->name('publish');
        Route::patch('/{medicalResult}/withdraw', [StaffMedicalResultController::class, 'withdraw'])->name('withdraw');
        Route::delete('/{medicalResult}', [StaffMedicalResultController::class, 'destroy'])->name('destroy');
        Route::get('/{medicalResult}/documents/{document}', MedicalResultDocumentController::class)->name('documents.show');
    });
    Route::prefix('schedules')->name('schedules.')->middleware([EncryptHistoryMiddleware::class, 'cache.headers:private;no_store'])->group(function () {
        Route::get('/', [StaffDoctorScheduleController::class, 'index'])->name('index');
        Route::get('/doctor/{doctor:uuid}/availability', [StaffDoctorScheduleController::class, 'doctorCalendar'])->name('doctor.availability');
        Route::post('/weekly/{doctor:uuid}/preview', [StaffDoctorScheduleController::class, 'previewWeekly'])->name('weekly.preview');
        Route::put('/weekly/{doctor:uuid}', [StaffDoctorScheduleController::class, 'updateWeekly'])->name('weekly.update');
        Route::get('/absences', [StaffDoctorScheduleController::class, 'listAbsences'])->name('absences.index');
        Route::get('/absences/create', [StaffDoctorScheduleController::class, 'createAbsence'])->name('absences.create');
        Route::post('/absences/preview', [StaffDoctorScheduleController::class, 'previewAbsence'])->name('absences.preview');
        Route::post('/absences', [StaffDoctorScheduleController::class, 'storeAbsence'])->name('absences.store');
        Route::get('/absences/{absence}', [StaffDoctorScheduleController::class, 'showAbsence'])->whereNumber('absence')->name('absences.show');
        Route::get('/absences/{absence}/edit', [StaffDoctorScheduleController::class, 'editAbsence'])->whereNumber('absence')->name('absences.edit');
        Route::post('/absences/{absence}/preview', [StaffDoctorScheduleController::class, 'previewAbsence'])->name('absences.edit-preview');
        Route::put('/absences/{absence}', [StaffDoctorScheduleController::class, 'updateAbsence'])->name('absences.update');
        Route::delete('/absences/{absence}', [StaffDoctorScheduleController::class, 'destroyAbsence'])->name('absences.destroy');
    });
    Route::prefix('medical-areas')->name('medical-areas.')->group(function () {
        Route::get('/', [StaffMedicalAreaController::class, 'index'])->name('index');
        Route::get('/create', [StaffMedicalAreaController::class, 'create'])->name('create');
        Route::post('/', [StaffMedicalAreaController::class, 'store'])->name('store');
        Route::get('/{medicalArea}', [StaffMedicalAreaController::class, 'show'])->whereNumber('medicalArea')->name('show');
        Route::get('/{medicalArea}/edit', [StaffMedicalAreaController::class, 'edit'])->whereNumber('medicalArea')->name('edit');
        Route::put('/{medicalArea}', [StaffMedicalAreaController::class, 'update'])->whereNumber('medicalArea')->name('update');
        Route::patch('/{medicalArea}/status', [StaffMedicalAreaController::class, 'updateStatus'])->whereNumber('medicalArea')->name('status.update');
    });
    Route::prefix('medical-services')->name('medical-services.')->group(function () {
        Route::get('/', [StaffMedicalServiceController::class, 'index'])->name('index');
        Route::get('/create', [StaffMedicalServiceController::class, 'create'])->name('create');
        Route::post('/', [StaffMedicalServiceController::class, 'store'])->name('store');
        Route::get('/{medicalService}', [StaffMedicalServiceController::class, 'show'])->whereNumber('medicalService')->name('show');
        Route::get('/{medicalService}/edit', [StaffMedicalServiceController::class, 'edit'])->whereNumber('medicalService')->name('edit');
        Route::put('/{medicalService}', [StaffMedicalServiceController::class, 'update'])->whereNumber('medicalService')->name('update');
        Route::patch('/{medicalService}/status', [StaffMedicalServiceController::class, 'updateStatus'])->whereNumber('medicalService')->name('status.update');
    });
    Route::prefix('insurance')->name('insurance.')->group(function () {
        Route::get('/', [StaffInsuranceController::class, 'index'])->name('index');
        Route::get('/create', [StaffInsuranceController::class, 'create'])->name('create');
        Route::post('/', [StaffInsuranceController::class, 'store'])->name('store');
        Route::get('/{insurance}', [StaffInsuranceController::class, 'show'])->whereNumber('insurance')->name('show');
        Route::get('/{insurance}/edit', [StaffInsuranceController::class, 'edit'])->whereNumber('insurance')->name('edit');
        Route::put('/{insurance}', [StaffInsuranceController::class, 'update'])->whereNumber('insurance')->name('update');
        Route::patch('/{insurance}/status', [StaffInsuranceController::class, 'updateStatus'])->whereNumber('insurance')->name('status.update');
    });
    Route::prefix('users')->name('users.')->middleware([
        EncryptHistoryMiddleware::class,
        'cache.headers:private;no_store',
    ])->group(function () {
        Route::get('/', [StaffUserController::class, 'index'])->name('index');
        Route::get('/create', [StaffUserController::class, 'create'])->name('create');
        Route::post('/', [StaffUserController::class, 'store'])->name('store');
        Route::get('/{user:uuid}', [StaffUserController::class, 'show'])->whereUuid('user')->name('show');
        Route::get('/{user:uuid}/edit', [StaffUserController::class, 'edit'])->whereUuid('user')->name('edit');
        Route::put('/{user:uuid}', [StaffUserController::class, 'update'])->whereUuid('user')->name('update');
        Route::get('/{user:uuid}/permissions', [StaffUserController::class, 'editPermissions'])->whereUuid('user')->name('permissions.edit');
        Route::put('/{user:uuid}/permissions', [StaffUserController::class, 'updatePermissions'])->whereUuid('user')->name('permissions.update');
        Route::patch('/{user:uuid}/status', [StaffUserController::class, 'updateStatus'])->whereUuid('user')->name('status.update');
    });
    Route::prefix('roles')->name('roles.')->middleware([EncryptHistoryMiddleware::class, 'cache.headers:private;no_store'])->group(function () {
        Route::get('/', [StaffRoleController::class, 'index'])->name('index');
        Route::get('/create', [StaffRoleController::class, 'create'])->name('create');
        Route::post('/', [StaffRoleController::class, 'store'])->name('store');
        Route::get('/{role}', [StaffRoleController::class, 'show'])->whereNumber('role')->name('show');
        Route::get('/{role}/edit', [StaffRoleController::class, 'edit'])->whereNumber('role')->name('edit');
        Route::put('/{role}', [StaffRoleController::class, 'update'])->whereNumber('role')->name('update');
        Route::delete('/{role}', [StaffRoleController::class, 'destroy'])->whereNumber('role')->name('destroy');
    });
    Route::prefix('permissions')->name('permissions.')->middleware([EncryptHistoryMiddleware::class, 'cache.headers:private;no_store'])->group(function () {
        Route::get('/', [StaffPermissionController::class, 'index'])->name('index');
        Route::get('/create', [StaffPermissionController::class, 'create'])->name('create');
        Route::post('/', [StaffPermissionController::class, 'store'])->name('store');
    });
    Route::prefix('audit')->name('audit.')->middleware([EncryptHistoryMiddleware::class, 'cache.headers:private;no_store'])->group(function () {
        Route::get('/', [StaffAuditEventController::class, 'index'])->name('index');
        Route::get('/{auditEvent}', [StaffAuditEventController::class, 'show'])->whereNumber('auditEvent')->name('show');
    });
    Route::get('/settings', [StaffModuleController::class, 'show'])
        ->defaults('module', 'settings')->name('settings.index');
});
