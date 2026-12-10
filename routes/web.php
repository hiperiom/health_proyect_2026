<?php

use App\Http\Controllers\AppointmentOrganizer\AppointmentOrganizerController;
use App\Http\Controllers\AssistanceStaff\AssistanceStaffController;
use App\Http\Controllers\AuditLogs\AuditLogController;
use App\Http\Controllers\ConsultingRooms\ConsultingRoomsController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DigitalQueue\DigitalQueueController;
use App\Http\Controllers\DoctorDirectory\DoctorDirectoryController;
use App\Http\Controllers\Doctors\DoctorsController;
use App\Http\Controllers\GeneralSearch\GeneralSearchController;
use App\Http\Controllers\HospitalRooms\HospitalRoomsController;
use App\Http\Controllers\InteractiveAnatomy\InteractiveAnatomyController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\MedicalConsultation\MedicalConsultationController;
use App\Http\Controllers\MedicalSpecialties\MedicalSpecialtiesController;
use App\Http\Controllers\Modules\ModuleController;
use App\Http\Controllers\Municipalities\MunicipalitiesController;
use App\Http\Controllers\Nurses\NursesController;
use App\Http\Controllers\Parishes\ParishesController;
use App\Http\Controllers\PatientDashboard\PatientDashboardController;
use App\Http\Controllers\PatientEvolution\PatientEvolutionController;
use App\Http\Controllers\PatientTracking\PatientTrackingController;
use App\Http\Controllers\Permissions\PermissionController;
use App\Http\Controllers\PreconsultationTriage\PreconsultationTriageController;
use App\Http\Controllers\Roles\RoleController;
use App\Http\Controllers\RoleSelectionController;
use App\Http\Controllers\States\StatesController;
use App\Http\Controllers\SwitchRoleController;
use App\Http\Controllers\Users\UserController;
use App\Http\Controllers\WaitingRoom\WaitingRoomController;
use App\Http\Middleware\EnsureModuleAccess;
use App\Http\Middleware\EnsureRoleSelection;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/login')->name('home');

// Locale switcher used by the frontend i18n composable. Must be
// outside the `auth` group so the user can change the language on
// the login screen (before being authenticated).
Route::patch('/locale', [LocaleController::class, 'update'])->name('locale.update');

Route::middleware(['auth', 'verified', EnsureRoleSelection::class])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
    Route::get('role-selection', [RoleSelectionController::class, 'index'])->name('role.selection');
    Route::post('role-selection', [RoleSelectionController::class, 'store'])->name('role.selection.store');
    Route::post('switch-role', SwitchRoleController::class)->name('switch-role');
});

require __DIR__.'/settings.php';

Route::middleware(['auth', EnsureModuleAccess::class])->prefix('users')->name('users.')->group(function () {
    Route::get('/', [UserController::class, 'index'])->name('index');
    Route::post('/', [UserController::class, 'store'])->name('store');
    Route::get('/check-email', [UserController::class, 'checkEmail'])->name('check-email');
    Route::get('/check-dni', [UserController::class, 'checkDni'])->name('check-dni');
    Route::get('/{user}/edit', [UserController::class, 'edit'])->name('edit');
    Route::patch('/{user}', [UserController::class, 'update'])->name('update');
    Route::patch('/{user}/reset-password', [UserController::class, 'resetPassword'])->name('reset-password');
    Route::post('/{user}/permissions', [UserController::class, 'assignPermissions'])->name('assignPermissions');
    Route::patch('/{user}/roles', [UserController::class, 'assignRoles'])->name('assignRoles');
    Route::post('/{user}/photo', [UserController::class, 'photoStore'])->name('photo.store');
    Route::delete('/{user}/photo', [UserController::class, 'photoDestroy'])->name('photo.destroy');
    Route::delete('/{user}', [UserController::class, 'destroy'])->name('destroy');
});

Route::middleware(['auth', EnsureModuleAccess::class])->prefix('roles')->name('roles.')->group(function () {
    Route::get('/', [RoleController::class, 'index'])->name('index');
    Route::post('/', [RoleController::class, 'store'])->name('store');
    Route::get('/{item}/edit', [RoleController::class, 'edit'])->name('edit');
    Route::patch('/{item}', [RoleController::class, 'update'])->name('update');
    Route::delete('/{item}', [RoleController::class, 'destroy'])->name('destroy');
    Route::post('/{item}/permissions', [RoleController::class, 'assignPermissions'])->name('assignPermissions');
    Route::patch('/{item}/modules', [RoleController::class, 'assignModules'])->name('assignModules');
    Route::patch('/{item}/modules/permissions', [RoleController::class, 'assignModulePermissions'])->name('assignModulePermissions');
});

Route::middleware(['auth', EnsureModuleAccess::class])->prefix('permissions')->name('permissions.')->group(function () {
    Route::get('/', [PermissionController::class, 'index'])->name('index');
    Route::post('/', [PermissionController::class, 'store'])->name('store');
    Route::get('/{item}/edit', [PermissionController::class, 'edit'])->name('edit');
    Route::patch('/{item}', [PermissionController::class, 'update'])->name('update');
    Route::delete('/{item}', [PermissionController::class, 'destroy'])->name('destroy');
});

Route::middleware(['auth', EnsureModuleAccess::class])->prefix('modules')->name('modules.')->group(function () {
    Route::get('/', [ModuleController::class, 'index'])->name('index');
    Route::post('/', [ModuleController::class, 'store'])->name('store');
    Route::get('/{item}/edit', [ModuleController::class, 'edit'])->name('edit');
    Route::patch('/{item}', [ModuleController::class, 'update'])->name('update');
    Route::delete('/{item}', [ModuleController::class, 'destroy'])->name('destroy');
});

Route::middleware(['auth', EnsureRoleSelection::class, EnsureModuleAccess::class])->prefix('audit-logs')->name('audit-logs.')->group(function () {
    Route::get('/', [AuditLogController::class, 'index'])->name('index');
});

Route::middleware(['auth', 'verified', EnsureRoleSelection::class, EnsureModuleAccess::class])
    ->prefix('medical-specialties')
    ->name('medical-specialties.')
    ->group(function () {
        Route::get('/', [MedicalSpecialtiesController::class, 'index'])->name('index');
        Route::post('/', [MedicalSpecialtiesController::class, 'store'])->name('store');
        Route::get('/{item}/edit', [MedicalSpecialtiesController::class, 'edit'])->name('edit');
        Route::patch('/{item}', [MedicalSpecialtiesController::class, 'update'])->name('update');
        Route::delete('/{item}', [MedicalSpecialtiesController::class, 'destroy'])->name('destroy');
    });

Route::middleware(['auth', 'verified', EnsureRoleSelection::class, EnsureModuleAccess::class])
    ->prefix('parishes')
    ->name('parishes.')
    ->group(function () {
        Route::get('/', [ParishesController::class, 'index'])->name('index');
        Route::post('/', [ParishesController::class, 'store'])->name('store');
        Route::get('/{item}/edit', [ParishesController::class, 'edit'])->name('edit');
        Route::patch('/{item}', [ParishesController::class, 'update'])->name('update');
        Route::patch('/{item}/toggle-active', [ParishesController::class, 'toggleActive'])->name('toggleActive');
        Route::delete('/{item}', [ParishesController::class, 'destroy'])->name('destroy');
    });

Route::middleware(['auth', 'verified', EnsureRoleSelection::class, EnsureModuleAccess::class])
    ->prefix('doctors')
    ->name('doctors.')
    ->group(function () {
        Route::get('/', [DoctorsController::class, 'index'])->name('index');
        Route::post('/', [DoctorsController::class, 'store'])->name('store');
        Route::get('/check-email', [DoctorsController::class, 'checkEmail'])->name('check-email');
        Route::get('/check-dni', [DoctorsController::class, 'checkDni'])->name('check-dni');
        Route::get('/check-license', [DoctorsController::class, 'checkLicense'])->name('check-license');
        Route::get('/lookup-user', [DoctorsController::class, 'lookupUser'])->name('lookup-user');
        Route::get('/{doctor}/edit', [DoctorsController::class, 'edit'])->name('edit');
        Route::patch('/{doctor}', [DoctorsController::class, 'update'])->name('update');
        Route::patch('/{doctor}/toggle-active', [DoctorsController::class, 'toggleActive'])->name('toggleActive');
        Route::delete('/{doctor}', [DoctorsController::class, 'destroy'])->name('destroy');
    });

Route::middleware(['auth', 'verified', EnsureRoleSelection::class, EnsureModuleAccess::class])
    ->prefix('nurses')
    ->name('nurses.')
    ->group(function () {
        Route::get('/', [NursesController::class, 'index'])->name('index');
        Route::post('/', [NursesController::class, 'store'])->name('store');
        Route::get('/check-email', [NursesController::class, 'checkEmail'])->name('check-email');
        Route::get('/check-dni', [NursesController::class, 'checkDni'])->name('check-dni');
        Route::get('/check-license', [NursesController::class, 'checkLicense'])->name('check-license');
        Route::get('/lookup-user', [NursesController::class, 'lookupUser'])->name('lookup-user');
        Route::get('/{nurse}/edit', [NursesController::class, 'edit'])->name('edit');
        Route::patch('/{nurse}', [NursesController::class, 'update'])->name('update');
        Route::patch('/{nurse}/toggle-active', [NursesController::class, 'toggleActive'])->name('toggleActive');
        Route::delete('/{nurse}', [NursesController::class, 'destroy'])->name('destroy');
    });

Route::middleware(['auth', 'verified', EnsureRoleSelection::class, EnsureModuleAccess::class])
    ->prefix('assistance-staff')
    ->name('assistance-staff.')
    ->group(function () {
        Route::get('/', [AssistanceStaffController::class, 'index'])->name('index');
        Route::post('/', [AssistanceStaffController::class, 'store'])->name('store');
        Route::get('/check-email', [AssistanceStaffController::class, 'checkEmail'])->name('check-email');
        Route::get('/check-dni', [AssistanceStaffController::class, 'checkDni'])->name('check-dni');
        Route::get('/check-code', [AssistanceStaffController::class, 'checkCode'])->name('check-code');
        Route::get('/lookup-user', [AssistanceStaffController::class, 'lookupUser'])->name('lookup-user');
        Route::get('/{assistanceStaff}/edit', [AssistanceStaffController::class, 'edit'])->name('edit');
        Route::patch('/{assistanceStaff}', [AssistanceStaffController::class, 'update'])->name('update');
        Route::patch('/{assistanceStaff}/toggle-active', [AssistanceStaffController::class, 'toggleActive'])->name('toggleActive');
        Route::delete('/{assistanceStaff}', [AssistanceStaffController::class, 'destroy'])->name('destroy');
    });

Route::middleware(['auth', 'verified', EnsureRoleSelection::class, EnsureModuleAccess::class])
    ->prefix('doctor-directory')
    ->name('doctor-directory.')
    ->group(function () {
        Route::get('/', [DoctorDirectoryController::class, 'index'])->name('index');
    });

Route::middleware(['auth', 'verified', EnsureRoleSelection::class, EnsureModuleAccess::class])
    ->prefix('patient-tracking')
    ->name('patient-tracking.')
    ->group(function () {
        Route::get('/', [PatientTrackingController::class, 'index'])->name('index');
    });

Route::middleware(['auth', 'verified', EnsureRoleSelection::class, EnsureModuleAccess::class])
    ->prefix('preconsultation-triage')
    ->name('preconsultation-triage.')
    ->group(function () {
        Route::get('/', [PreconsultationTriageController::class, 'index'])->name('index');
    });

Route::middleware(['auth', 'verified', EnsureRoleSelection::class, EnsureModuleAccess::class])
    ->prefix('patient-evolution')
    ->name('patient-evolution.')
    ->group(function () {
        Route::get('/', [PatientEvolutionController::class, 'index'])->name('index');
    });

Route::middleware(['auth', 'verified', EnsureRoleSelection::class, EnsureModuleAccess::class])
    ->prefix('interactive-anatomy')
    ->name('interactive-anatomy.')
    ->group(function () {
        Route::get('/', [InteractiveAnatomyController::class, 'index'])->name('index');
    });

Route::middleware(['auth', 'verified', EnsureRoleSelection::class, EnsureModuleAccess::class])
    ->prefix('waiting-room')
    ->name('waiting-room.')
    ->group(function () {
        Route::get('/', [WaitingRoomController::class, 'index'])->name('index');
    });

Route::middleware(['auth', 'verified', EnsureRoleSelection::class, EnsureModuleAccess::class])
    ->prefix('patient-dashboard')
    ->name('patient-dashboard.')
    ->group(function () {
        Route::get('/', [PatientDashboardController::class, 'index'])->name('index');
    });

Route::middleware(['auth', 'verified', EnsureRoleSelection::class, EnsureModuleAccess::class])
    ->prefix('medical-consultation')
    ->name('medical-consultation.')
    ->group(function () {
        Route::get('/', [MedicalConsultationController::class, 'index'])->name('index');
    });

Route::middleware(['auth', 'verified', EnsureRoleSelection::class, EnsureModuleAccess::class])
    ->prefix('general-search')
    ->name('general-search.')
    ->group(function () {
        Route::get('/', [GeneralSearchController::class, 'index'])->name('index');
    });

Route::middleware(['auth', 'verified', EnsureRoleSelection::class, EnsureModuleAccess::class])
    ->prefix('digital-queue')
    ->name('digital-queue.')
    ->group(function () {
        Route::get('/', [DigitalQueueController::class, 'index'])->name('index');
    });

Route::middleware(['auth', 'verified', EnsureRoleSelection::class, EnsureModuleAccess::class])
    ->prefix('appointment-organizer')
    ->name('appointment-organizer.')
    ->group(function () {
        Route::get('/', [AppointmentOrganizerController::class, 'index'])->name('index');
        Route::get('/available-consulting-rooms', [AppointmentOrganizerController::class, 'availableConsultingRooms'])->name('available-consulting-rooms');
        Route::post('/schedules', [AppointmentOrganizerController::class, 'storeSchedule'])->name('schedules.store');
        Route::delete('/schedules/{schedule}', [AppointmentOrganizerController::class, 'destroySchedule'])->name('schedules.destroy');
        Route::post('/slots', [AppointmentOrganizerController::class, 'storeSlot'])->name('slots.store');
        Route::patch('/slots/{slot}', [AppointmentOrganizerController::class, 'updateSlot'])->name('slots.update');
        Route::delete('/slots/{slot}', [AppointmentOrganizerController::class, 'destroySlot'])->name('slots.destroy');
        Route::post('/non-working-days', [AppointmentOrganizerController::class, 'storeNonWorkingDay'])->name('non-working-days.store');
        Route::delete('/non-working-days/{nonWorkingDay}', [AppointmentOrganizerController::class, 'destroyNonWorkingDay'])->name('non-working-days.destroy');
    });

Route::middleware(['auth', 'verified', EnsureRoleSelection::class, EnsureModuleAccess::class])
    ->prefix('consulting-rooms')
    ->name('consulting-rooms.')
    ->group(function () {
        Route::get('/', [ConsultingRoomsController::class, 'index'])->name('index');
        Route::post('/', [ConsultingRoomsController::class, 'store'])->name('store');
        Route::get('/{item}/edit', [ConsultingRoomsController::class, 'edit'])->name('edit');
        Route::patch('/{item}', [ConsultingRoomsController::class, 'update'])->name('update');
        Route::patch('/{item}/toggle-active', [ConsultingRoomsController::class, 'toggleActive'])->name('toggleActive');
        Route::delete('/{item}', [ConsultingRoomsController::class, 'destroy'])->name('destroy');
    });

Route::middleware(['auth', 'verified', EnsureRoleSelection::class, EnsureModuleAccess::class])
    ->prefix('hospital-rooms')
    ->name('hospital-rooms.')
    ->group(function () {
        Route::get('/', [HospitalRoomsController::class, 'index'])->name('index');
        Route::post('/', [HospitalRoomsController::class, 'store'])->name('store');
        Route::get('/{item}/edit', [HospitalRoomsController::class, 'edit'])->name('edit');
        Route::patch('/{item}', [HospitalRoomsController::class, 'update'])->name('update');
        Route::patch('/{item}/toggle-active', [HospitalRoomsController::class, 'toggleActive'])->name('toggleActive');
        Route::patch('/{item}/occupancy', [HospitalRoomsController::class, 'updateOccupancy'])->name('updateOccupancy');
        Route::delete('/{item}', [HospitalRoomsController::class, 'destroy'])->name('destroy');
    });

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('states', [StatesController::class, 'index'])->name('states.index');
    Route::post('states', [StatesController::class, 'store'])->name('states.store');
    Route::get('states/{item}/edit', [StatesController::class, 'edit'])->name('states.edit');
    Route::patch('states/{item}', [StatesController::class, 'update'])->name('states.update');
    Route::patch('states/{item}/toggle-active', [StatesController::class, 'toggleActive'])->name('states.toggleActive');
    Route::delete('states/{item}', [StatesController::class, 'destroy'])->name('states.destroy');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('municipalities', [MunicipalitiesController::class, 'index'])->name('municipalities.index');
    Route::post('municipalities', [MunicipalitiesController::class, 'store'])->name('municipalities.store');
    Route::get('municipalities/{item}/edit', [MunicipalitiesController::class, 'edit'])->name('municipalities.edit');
    Route::patch('municipalities/{item}', [MunicipalitiesController::class, 'update'])->name('municipalities.update');
    Route::patch('municipalities/{item}/toggle-active', [MunicipalitiesController::class, 'toggleActive'])->name('municipalities.toggleActive');
    Route::delete('municipalities/{item}', [MunicipalitiesController::class, 'destroy'])->name('municipalities.destroy');
});
