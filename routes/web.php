<?php

use App\Contracts\RoleRedirectResolverInterface;
use App\Http\Controllers\AdminDashboard\AdminDashboardController;
use App\Http\Controllers\Api\V1\ScannerController;
use App\Http\Controllers\AppointmentOrganizer\AppointmentOrganizerController;
use App\Http\Controllers\AssistanceDashboard\AssistanceDashboardController;
use App\Http\Controllers\AssistanceDirectory\AssistanceDirectoryController;
use App\Http\Controllers\AssistanceStaff\AssistanceStaffController;
use App\Http\Controllers\Attendance\StaffAttendancePageController;
use App\Http\Controllers\AuditLogs\AuditLogController;
use App\Http\Controllers\Auth\PasswordRecoveryController;
use App\Http\Controllers\Auth\PatientOnboardingController;
use App\Http\Controllers\ClinicalTimeline\ClinicalEventsController;
use App\Http\Controllers\ClinicalTimeline\ClinicalTimelineController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DentalDashboard\DentalDashboardController;
use App\Http\Controllers\DigitalQueue\DigitalQueueController;
use App\Http\Controllers\DoctorDashboard\DoctorDashboardController;
use App\Http\Controllers\DoctorDirectory\DoctorDirectoryController;
use App\Http\Controllers\Doctors\DoctorsController;
use App\Http\Controllers\EmergencyCare\EmergencyCareController;
use App\Http\Controllers\FacilitySelectionController;
use App\Http\Controllers\GeneralSearch\GeneralSearchController;
use App\Http\Controllers\HealthCenters\BranchFloorsController;
use App\Http\Controllers\HealthCenters\FloorSpacesController;
use App\Http\Controllers\HealthCenters\HealthCenterBranchesController;
use App\Http\Controllers\HealthCenters\HealthCentersController;
use App\Http\Controllers\HealthCenters\LegacyInfrastructureRedirectController;
use App\Http\Controllers\HomeCare\HomeCareController;
use App\Http\Controllers\HomeCare\HomeCareConversationController;
use App\Http\Controllers\Icd11\Icd11Controller;
use App\Http\Controllers\InteractiveAnatomy\InteractiveAnatomyController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\MedicalConsultation\MedicalConsultationController;
use App\Http\Controllers\MedicalRecords\MedicalRecordsController;
use App\Http\Controllers\MedicalSpecialties\MedicalSpecialtiesController;
use App\Http\Controllers\Modules\ModuleController;
use App\Http\Controllers\Municipalities\MunicipalitiesController;
use App\Http\Controllers\NewAppointment\NewAppointmentController;
use App\Http\Controllers\NonWorkingDays\NonWorkingDaysController;
use App\Http\Controllers\Notifications\PatientNotificationController;
use App\Http\Controllers\NurseDashboard\NurseDashboardController;
use App\Http\Controllers\Nurses\NursesController;
use App\Http\Controllers\NursingCare\NursingCareController;
use App\Http\Controllers\Ocr\OcrController;
use App\Http\Controllers\Parishes\ParishesController;
use App\Http\Controllers\PatientDashboard\PatientDashboardController;
use App\Http\Controllers\PatientDashboard\PatientDocumentsController;
use App\Http\Controllers\PatientDashboard\PatientMedicalHistoryController;
use App\Http\Controllers\PatientDashboard\PatientRelativesController;
use App\Http\Controllers\PatientDashboard\PatientVideoRoomController;
use App\Http\Controllers\PatientEvolution\PatientEvolutionController;
use App\Http\Controllers\PatientPromotions\PatientPromotionsController;
use App\Http\Controllers\PatientRegistration\PatientRegistrationController;
use App\Http\Controllers\PatientTracking\PatientTrackingController;
use App\Http\Controllers\Permissions\PermissionController;
use App\Http\Controllers\PlaceholderModuleController;
use App\Http\Controllers\PreconsultationTriage\PreconsultationTriageController;
use App\Http\Controllers\Roles\RoleController;
use App\Http\Controllers\RoleSelectionController;
use App\Http\Controllers\Sidebar\SidebarVisibilityController;
use App\Http\Controllers\StaffShifts\StaffShiftController;
use App\Http\Controllers\States\StatesController;
use App\Http\Controllers\SwitchRoleController;
use App\Http\Controllers\SystemParameters\SystemParametersController;
use App\Http\Controllers\Telemedicine\TelemedicineController;
use App\Http\Controllers\Users\UserController;
use App\Http\Controllers\VeterinaryDashboard\VeterinaryDashboardController;
use App\Http\Controllers\WaitingRoom\WaitingRoomController;
use App\Http\Middleware\EnsureModuleAccess;
use App\Http\Middleware\EnsureRoleRouteScope;
use App\Http\Middleware\EnsureRoleSelection;
use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/login')->name('home');

Route::get('/pwa/manifest.webmanifest', function () {
    $manifestPath = public_path('manifest.webmanifest');
    abort_unless(is_file($manifestPath), 404);

    return response()->file($manifestPath, [
        'Content-Type' => 'application/manifest+json; charset=utf-8',
        'Cache-Control' => 'no-cache, must-revalidate',
    ]);
})->name('pwa.manifest');

Route::middleware(['guest'])->group(function () {
    Route::get('/forgot-password', [PasswordRecoveryController::class, 'show'])
        ->name('password.request');
    Route::post('/forgot-password', [PasswordRecoveryController::class, 'sendCode'])
        ->middleware('throttle:password-recovery-send')
        ->name('password.email');
    Route::post('/forgot-password/resend', [PasswordRecoveryController::class, 'resendCode'])
        ->middleware('throttle:password-recovery-send')
        ->name('password.code.resend');
    Route::post('/forgot-password/verify', [PasswordRecoveryController::class, 'verifyCode'])
        ->middleware('throttle:password-recovery-verify')
        ->name('password.code.verify');
    Route::post('/forgot-password/reset', [PasswordRecoveryController::class, 'resetPassword'])
        ->middleware('throttle:password-recovery-reset')
        ->name('password.code.reset');
    Route::post('/forgot-password/restart', [PasswordRecoveryController::class, 'restart'])
        ->name('password.code.restart');
});

// Locale switcher used by the frontend i18n composable. Must be
// outside the `auth` group so the user can change the language on
// the login screen (before being authenticated).
Route::patch('/locale', [LocaleController::class, 'update'])
    ->middleware('throttle:30,1')
    ->name('locale.update');

// Public guest / patient invitation room for Telemedicine video consultations.
// Secured by a 48-char random cryptographic invite_token so patients or invited
// guests can join in a separate browser tab without colliding with the doctor's session.
Route::middleware(['throttle:60,1'])
    ->prefix('telemedicine/join')
    ->name('telemedicine.guest.')
    ->group(function () {
        Route::get('/{inviteToken}', [TelemedicineController::class, 'showGuestRoom'])
            ->where('inviteToken', '[A-Za-z0-9\-_]{20,128}')
            ->name('join');
        Route::post('/{inviteToken}/token', [TelemedicineController::class, 'generateGuestToken'])
            ->where('inviteToken', '[A-Za-z0-9\-_]{20,128}')
            ->name('token');
    });

Route::middleware(['auth', 'verified', EnsureRoleSelection::class])->group(function () {
    Route::get('dashboard', function (Request $request, RoleRedirectResolverInterface $roleRedirect) {
        return $roleRedirect->redirectToHome($request->user());
    })->name('dashboard');
    Route::get('register/welcome', [PatientOnboardingController::class, 'welcome'])->name('register.welcome');
    Route::post('register/welcome/login', [PatientOnboardingController::class, 'logoutToLogin'])->name('register.welcome.login');
    Route::get('patient-profile/complete', [PatientOnboardingController::class, 'showCompleteProfile'])->name('patient.profile.complete');
    Route::post('patient-profile/complete', [PatientOnboardingController::class, 'storeCompleteProfile'])->name('patient.profile.complete.store');
    Route::get('role-selection', [RoleSelectionController::class, 'index'])->name('role.selection');
    Route::post('role-selection', [RoleSelectionController::class, 'store'])->name('role.selection.store');
    Route::get('facility-selection', [FacilitySelectionController::class, 'index'])->name('facility.selection');
    Route::post('facility-selection', [FacilitySelectionController::class, 'store'])->name('facility.selection.store');
    Route::get('branch-selection', [FacilitySelectionController::class, 'branchIndex'])->name('branch.selection');
    Route::post('branch-selection', [FacilitySelectionController::class, 'branchStore'])->name('branch.selection.store');
    Route::post('switch-role', SwitchRoleController::class)->name('switch-role');
    Route::patch('/sidebar-visibility', [SidebarVisibilityController::class, 'update'])->name('sidebar-visibility.update');

    Route::middleware(['throttle:60,1'])
        ->prefix('notifications')
        ->name('notifications.')
        ->group(function (): void {
            Route::get('/', [PatientNotificationController::class, 'index'])->name('index');
            Route::patch('/{notification}/read', [PatientNotificationController::class, 'markAsRead'])
                ->where('notification', '[0-9a-fA-F\-]{36}')
                ->name('read');
            Route::post('/read-all', [PatientNotificationController::class, 'markAllAsRead'])->name('read-all');
            Route::post('/push-subscriptions', [PatientNotificationController::class, 'storePushSubscription'])->name('push.store');
            Route::delete('/push-subscriptions', [PatientNotificationController::class, 'destroyPushSubscription'])->name('push.destroy');
        });
});

require __DIR__.'/settings.php';

Route::middleware(['auth', 'verified', EnsureRoleSelection::class, EnsureRoleRouteScope::class])
    ->prefix('dashboard/{role}')
    ->where(['role' => '[a-z0-9\-_]+'])
    ->group(function () {
        Route::get('/', DashboardController::class)->name('role.dashboard');

        Route::middleware(['throttle:admin', EnsureModuleAccess::class])->prefix('users')->name('users.')->group(function () {
            Route::get('/', [UserController::class, 'index'])->name('index');
            Route::post('/', [UserController::class, 'store'])->name('store');
            Route::get('/check-email', [UserController::class, 'checkEmail'])->middleware('throttle:lookup')->name('check-email');
            Route::get('/check-dni', [UserController::class, 'checkDni'])->middleware('throttle:lookup')->name('check-dni');
            Route::get('/{user}/edit', [UserController::class, 'edit'])->name('edit');
            Route::patch('/{user}', [UserController::class, 'update'])->name('update');
            Route::patch('/{user}/reset-password', [UserController::class, 'resetPassword'])->name('reset-password');
            Route::post('/{user}/permissions', [UserController::class, 'assignPermissions'])->name('assignPermissions');
            Route::patch('/{user}/roles', [UserController::class, 'assignRoles'])->name('assignRoles');
            Route::post('/{user}/photo', [UserController::class, 'photoStore'])->name('photo.store');
            Route::delete('/{user}/photo', [UserController::class, 'photoDestroy'])->name('photo.destroy');
            Route::delete('/{user}', [UserController::class, 'destroy'])->name('destroy');
        });

        Route::middleware(['auth', 'verified', 'throttle:admin', EnsureRoleSelection::class, EnsureModuleAccess::class])->prefix('roles')->name('roles.')->group(function () {
            Route::get('/', [RoleController::class, 'index'])->name('index');
            Route::post('/', [RoleController::class, 'store'])->name('store');
            Route::get('/{item}/edit', [RoleController::class, 'edit'])->name('edit');
            Route::patch('/{item}', [RoleController::class, 'update'])->name('update');
            Route::delete('/{item}', [RoleController::class, 'destroy'])->name('destroy');
            Route::post('/{item}/permissions', [RoleController::class, 'assignPermissions'])->name('assignPermissions');
            Route::patch('/{item}/modules', [RoleController::class, 'assignModules'])->name('assignModules');
            Route::patch('/{item}/modules/permissions', [RoleController::class, 'assignModulePermissions'])->name('assignModulePermissions');
        });

        Route::middleware(['auth', 'verified', 'throttle:admin', EnsureRoleSelection::class, EnsureModuleAccess::class])->prefix('permissions')->name('permissions.')->group(function () {
            Route::get('/', [PermissionController::class, 'index'])->name('index');
            Route::post('/', [PermissionController::class, 'store'])->name('store');
            Route::get('/{item}/edit', [PermissionController::class, 'edit'])->name('edit');
            Route::patch('/{item}', [PermissionController::class, 'update'])->name('update');
            Route::delete('/{item}', [PermissionController::class, 'destroy'])->name('destroy');
        });

        Route::middleware(['auth', 'verified', 'throttle:admin', EnsureRoleSelection::class, EnsureModuleAccess::class])->prefix('modules')->name('modules.')->group(function () {
            Route::get('/', [ModuleController::class, 'index'])->name('index');
            Route::post('/', [ModuleController::class, 'store'])->name('store');
            Route::get('/{item}/edit', [ModuleController::class, 'edit'])->name('edit');
            Route::patch('/{item}', [ModuleController::class, 'update'])->name('update');
            Route::delete('/{item}', [ModuleController::class, 'destroy'])->name('destroy');
        });

        Route::middleware(['auth', 'verified', 'throttle:admin', EnsureRoleSelection::class, EnsureModuleAccess::class])->prefix('audit-logs')->name('audit-logs.')->group(function () {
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
                Route::patch('/{item}/toggle-active', [MedicalSpecialtiesController::class, 'toggleActive'])->name('toggleActive');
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
                Route::get('/check-email', [DoctorsController::class, 'checkEmail'])->middleware('throttle:lookup')->name('check-email');
                Route::get('/check-dni', [DoctorsController::class, 'checkDni'])->middleware('throttle:lookup')->name('check-dni');
                Route::get('/check-license', [DoctorsController::class, 'checkLicense'])->middleware('throttle:lookup')->name('check-license');
                Route::get('/lookup-user', [DoctorsController::class, 'lookupUser'])->middleware('throttle:lookup')->name('lookup-user');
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
                Route::get('/check-email', [NursesController::class, 'checkEmail'])->middleware('throttle:lookup')->name('check-email');
                Route::get('/check-dni', [NursesController::class, 'checkDni'])->middleware('throttle:lookup')->name('check-dni');
                Route::get('/check-license', [NursesController::class, 'checkLicense'])->middleware('throttle:lookup')->name('check-license');
                Route::get('/lookup-user', [NursesController::class, 'lookupUser'])->middleware('throttle:lookup')->name('lookup-user');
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
                Route::get('/check-email', [AssistanceStaffController::class, 'checkEmail'])->middleware('throttle:lookup')->name('check-email');
                Route::get('/check-dni', [AssistanceStaffController::class, 'checkDni'])->middleware('throttle:lookup')->name('check-dni');
                Route::get('/check-code', [AssistanceStaffController::class, 'checkCode'])->middleware('throttle:lookup')->name('check-code');
                Route::get('/lookup-user', [AssistanceStaffController::class, 'lookupUser'])->middleware('throttle:lookup')->name('lookup-user');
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
            ->prefix('assistance-directory')
            ->name('assistance-directory.')
            ->group(function () {
                Route::get('/', [AssistanceDirectoryController::class, 'index'])->name('index');
                Route::get('/doctors/{doctor}/turns', [AssistanceDirectoryController::class, 'doctorTurns'])
                    ->middleware('throttle:60,1')
                    ->whereNumber('doctor')
                    ->name('doctors.turns');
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
                Route::post('/', [PreconsultationTriageController::class, 'store'])->name('store');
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
            ->prefix('document-scanner')
            ->name('document-scanner.')
            ->group(function () {
                Route::get('/', [OcrController::class, 'index'])->name('index');
            });

        Route::middleware(['auth', 'verified', EnsureRoleSelection::class, EnsureModuleAccess::class])
            ->prefix('health-scanner')
            ->name('health-scanner.')
            ->group(function () {
                Route::get('/', [ScannerController::class, 'index'])->name('index');
            });

        Route::middleware(['auth', 'verified', EnsureRoleSelection::class, EnsureModuleAccess::class])
            ->prefix('staff-attendance')
            ->name('staff-attendance.')
            ->group(function (): void {
                Route::get('/', [StaffAttendancePageController::class, 'index'])->name('index');
                Route::get('/totem', [StaffAttendancePageController::class, 'totem'])->name('totem');
                Route::get('/clock', [StaffAttendancePageController::class, 'clock'])->name('clock');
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
                Route::get('/home-care', [HomeCareConversationController::class, 'patientIndex'])->name('home-care.index');
                Route::get('/home-care/{conversation}', [HomeCareConversationController::class, 'showForPatient'])->name('home-care.show');
                Route::post('/home-care/{conversation}/messages', [HomeCareConversationController::class, 'storePatientMessage'])->name('home-care.messages.store');
                Route::get('/documents', [PatientDocumentsController::class, 'index'])->name('documents.index');
                Route::post('/documents', [PatientDocumentsController::class, 'store'])->name('documents.store');
                Route::patch('/documents/{document}', [PatientDocumentsController::class, 'update'])->name('documents.update');
                Route::delete('/documents/{document}', [PatientDocumentsController::class, 'destroy'])->name('documents.destroy');
                Route::get('/documents/{document}/preview', [PatientDocumentsController::class, 'preview'])->name('documents.preview');
                Route::get('/documents/{document}/download', [PatientDocumentsController::class, 'download'])->name('documents.download');
                Route::get('/medical-history', [PatientMedicalHistoryController::class, 'index'])->name('medical-history.index');
                Route::middleware('throttle:60,1')->group(function () {
                    Route::post('/medical-history', [PatientMedicalHistoryController::class, 'store'])->name('medical-history.store');
                    Route::patch('/medical-history/{type}/{id}', [PatientMedicalHistoryController::class, 'update'])
                        ->whereIn('type', ['allergy', 'condition', 'surgery', 'hospitalization', 'medication'])
                        ->whereNumber('id')
                        ->name('medical-history.update');
                    Route::delete('/medical-history/{type}/{id}', [PatientMedicalHistoryController::class, 'destroy'])
                        ->whereIn('type', ['allergy', 'condition', 'surgery', 'hospitalization', 'medication'])
                        ->whereNumber('id')
                        ->name('medical-history.destroy');
                });
                Route::get('/relatives', [PatientRelativesController::class, 'index'])->name('relatives.index');
                Route::post('/relatives', [PatientRelativesController::class, 'store'])->name('relatives.store');
                Route::patch('/relatives/{relative}/delegation', [PatientRelativesController::class, 'updateDelegation'])->name('relatives.delegation.update');
                Route::get('/relatives/{relative}/support-document', [PatientRelativesController::class, 'showSupportDocument'])->name('relatives.support-document.show');
                Route::delete('/relatives/{relative}', [PatientRelativesController::class, 'destroy'])->name('relatives.destroy');
                Route::get('/family-tree', [PatientRelativesController::class, 'familyTree'])->name('family-tree');
                Route::get('/appointments/{booking}/reschedule-options', [PatientDashboardController::class, 'rescheduleOptions'])->name('appointments.reschedule-options');
                Route::get('/appointments/{booking}/video-room', [PatientDashboardController::class, 'joinVideoRoom'])->name('appointments.video-room');
                Route::get('/appointments/{booking}/video-room/state', [PatientVideoRoomController::class, 'state'])->name('appointments.video-room.state');
                Route::get('/appointments/{booking}/video-room/documents/{document}/preview', [PatientVideoRoomController::class, 'previewDocument'])->name('appointments.video-room.documents.preview');
                Route::get('/appointments/{booking}/video-room/documents/{document}/download', [PatientVideoRoomController::class, 'downloadDocument'])->name('appointments.video-room.documents.download');
                Route::middleware('throttle:60,1')->group(function () {
                    Route::post('/appointments/{booking}/video-room/token', [PatientVideoRoomController::class, 'token'])->name('appointments.video-room.token');
                    Route::post('/appointments/{booking}/video-room/documents', [PatientVideoRoomController::class, 'uploadDocument'])->name('appointments.video-room.documents.store');
                });
                Route::post('/appointments/{booking}/reschedule', [PatientDashboardController::class, 'reschedule'])->name('appointments.reschedule');
                Route::post('/appointments/{booking}/cancel', [PatientDashboardController::class, 'cancel'])->name('appointments.cancel');
                Route::get('/', [PatientDashboardController::class, 'index'])->name('index');
            });

        Route::middleware(['auth', 'verified', EnsureRoleSelection::class, EnsureModuleAccess::class])
            ->prefix('doctor-dashboard')
            ->name('doctor-dashboard.')
            ->group(function () {
                Route::get('/', [DoctorDashboardController::class, 'index'])->name('index');
                Route::get('/prescriptions', [DoctorDashboardController::class, 'prescriptions'])->name('prescriptions.index');
                Route::get('/lab-orders', [DoctorDashboardController::class, 'labOrders'])->name('lab-orders.index');
                Route::get('/bookings/{booking}/details', [DoctorDashboardController::class, 'showDetails'])->name('bookings.details');
                Route::get('/bookings/{booking}/reschedule-options', [DoctorDashboardController::class, 'rescheduleOptions'])->name('bookings.reschedule-options');
                Route::get('/bookings/{booking}/reschedule-availability', [DoctorDashboardController::class, 'rescheduleAvailability'])->name('bookings.reschedule-availability');

                Route::middleware('throttle:60,1')->group(function () {
                    Route::post('/bookings/{booking}/status', [DoctorDashboardController::class, 'updateStatus'])->name('bookings.status');
                    Route::post('/bookings/{booking}/open-video', [DoctorDashboardController::class, 'openVideoRoom'])->name('bookings.open-video');
                    Route::post('/bookings/{booking}/open-consultation', [DoctorDashboardController::class, 'openConsultation'])->name('bookings.open-consultation');
                    Route::post('/bookings/{booking}/cancel', [DoctorDashboardController::class, 'cancel'])->name('bookings.cancel');
                    Route::post('/bookings/{booking}/reschedule', [DoctorDashboardController::class, 'reschedule'])->name('bookings.reschedule');
                });
            });

        Route::middleware(['auth', 'verified', EnsureRoleSelection::class, EnsureModuleAccess::class])
            ->prefix('nurse-dashboard')
            ->name('nurse-dashboard.')
            ->group(function () {
                Route::get('/', [NurseDashboardController::class, 'index'])->name('index');
            });

        Route::middleware(['auth', 'verified', EnsureRoleSelection::class, EnsureModuleAccess::class])
            ->prefix('admin-dashboard')
            ->name('admin-dashboard.')
            ->group(function () {
                Route::get('/', [AdminDashboardController::class, 'index'])->name('index');
            });

        Route::middleware(['auth', 'verified', EnsureRoleSelection::class, EnsureModuleAccess::class])
            ->prefix('assistance-dashboard')
            ->name('assistance-dashboard.')
            ->group(function () {
                Route::get('/', [AssistanceDashboardController::class, 'index'])->name('index');
                Route::get('/bookings/{booking}/details', [AssistanceDashboardController::class, 'showDetails'])->name('bookings.details');
                Route::get('/bookings/{booking}/reschedule-options', [AssistanceDashboardController::class, 'rescheduleOptions'])->name('bookings.reschedule-options');
                Route::get('/bookings/{booking}/reschedule-availability', [AssistanceDashboardController::class, 'rescheduleAvailability'])->name('bookings.reschedule-availability');

                Route::middleware('throttle:60,1')->group(function () {
                    Route::post('/bookings/{booking}/arrive-and-assign', [AssistanceDashboardController::class, 'arriveAndAssignTurn'])->name('bookings.arrive-and-assign');
                    Route::patch('/bookings/{booking}/arrival-order', [AssistanceDashboardController::class, 'updateArrivalOrder'])->name('bookings.arrival-order');
                    Route::patch('/bookings/{booking}/check-in', [AssistanceDashboardController::class, 'toggleCheckIn'])->name('bookings.check-in');
                    Route::post('/bookings/{booking}/confirm', [AssistanceDashboardController::class, 'confirm'])->name('bookings.confirm');
                    Route::post('/bookings/{booking}/preconsultation', [AssistanceDashboardController::class, 'sendToPreconsultation'])->name('bookings.preconsultation');
                    Route::post('/bookings/{booking}/call', [AssistanceDashboardController::class, 'callPatient'])->name('bookings.call');
                    Route::post('/bookings/{booking}/defer', [AssistanceDashboardController::class, 'markDeferred'])->name('bookings.defer');
                    Route::post('/bookings/{booking}/cancel', [AssistanceDashboardController::class, 'cancel'])->name('bookings.cancel');
                    Route::post('/bookings/{booking}/reschedule', [AssistanceDashboardController::class, 'reschedule'])->name('bookings.reschedule');
                });
            });

        Route::middleware(['auth', 'verified', EnsureRoleSelection::class, EnsureModuleAccess::class])
            ->prefix('veterinary-dashboard')
            ->name('veterinary-dashboard.')
            ->group(function () {
                Route::get('/', [VeterinaryDashboardController::class, 'index'])->name('index');
            });

        Route::middleware(['auth', 'verified', EnsureRoleSelection::class, EnsureModuleAccess::class])
            ->prefix('dental-dashboard')
            ->name('dental-dashboard.')
            ->group(function () {
                Route::get('/', [DentalDashboardController::class, 'index'])->name('index');
            });

        Route::middleware(['auth', 'verified', EnsureRoleSelection::class, EnsureModuleAccess::class])
            ->prefix('medical-consultation')
            ->name('medical-consultation.')
            ->group(function () {
                Route::get('/', [MedicalConsultationController::class, 'index'])->name('index');
                Route::post('/', [MedicalConsultationController::class, 'store'])->name('store');
                Route::patch('/draft', [MedicalConsultationController::class, 'saveDraft'])->name('draft.update');
                Route::post('/commit', [MedicalConsultationController::class, 'commit'])->name('commit');
                Route::post('/{medicalRecord}/antecedents/{type}/{id}/validate', [MedicalConsultationController::class, 'validateAntecedent'])
                    ->whereIn('type', ['allergy', 'condition', 'surgery', 'hospitalization', 'medication'])
                    ->whereNumber('id')
                    ->middleware('throttle:60,1')
                    ->name('antecedents.validate');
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
                Route::get('/state', [DigitalQueueController::class, 'state'])->middleware('throttle:120,1')->name('state');
                Route::get('/stream', [DigitalQueueController::class, 'stream'])->name('stream');
                Route::post('/bookings/{booking}/call', [DigitalQueueController::class, 'call'])->middleware('throttle:60,1')->name('bookings.call');
            });

        Route::middleware(['auth', 'verified', EnsureRoleSelection::class, EnsureModuleAccess::class])
            ->prefix('home-care')
            ->name('home-care.')
            ->group(function () {
                Route::get('/conversations/{conversation}', [HomeCareConversationController::class, 'showForDoctor'])->name('conversations.show');
                Route::post('/conversations/{conversation}/messages', [HomeCareConversationController::class, 'storeDoctorMessage'])->name('conversations.messages.store');
                Route::get('/', [HomeCareController::class, 'index'])->name('index');
            });

        Route::middleware(['auth', 'verified', EnsureRoleSelection::class, EnsureModuleAccess::class])
            ->prefix('telemedicine')
            ->name('telemedicine.')
            ->group(function () {
                Route::get('/', [TelemedicineController::class, 'index'])->name('index');
                Route::get('/{telemedicineSession}/attachments', [TelemedicineController::class, 'attachments'])->name('attachments.index');
                Route::get('/{telemedicineSession}/documents/{document}/preview', [TelemedicineController::class, 'previewDocument'])->name('documents.preview');
                Route::get('/{telemedicineSession}/documents/{document}/download', [TelemedicineController::class, 'downloadDocument'])->name('documents.download');
                Route::post('/{telemedicineSession}/token', [TelemedicineController::class, 'generateToken'])->name('token');
                Route::patch('/{telemedicineSession}/notes', [TelemedicineController::class, 'saveClinicalNotes'])->name('notes.update');
                Route::post('/{telemedicineSession}/prescriptions', [TelemedicineController::class, 'storePrescription'])->name('prescriptions.store');
                Route::delete('/{telemedicineSession}/prescriptions/{prescriptionId}', [TelemedicineController::class, 'destroyPrescription'])->name('prescriptions.destroy');
                Route::post('/{telemedicineSession}/lab-orders', [TelemedicineController::class, 'storeLabOrder'])->name('lab-orders.store');
                Route::delete('/{telemedicineSession}/lab-orders/{orderId}', [TelemedicineController::class, 'destroyLabOrder'])->name('lab-orders.destroy');
                Route::post('/{telemedicineSession}/certificates', [TelemedicineController::class, 'storeCertificate'])->name('certificates.store');
                Route::delete('/{telemedicineSession}/certificates/{certificateId}', [TelemedicineController::class, 'destroyCertificate'])->name('certificates.destroy');
                Route::post('/{telemedicineSession}/antecedents/{type}/{id}/validate', [TelemedicineController::class, 'validateAntecedent'])
                    ->whereIn('type', ['allergy', 'condition', 'surgery', 'hospitalization', 'medication'])
                    ->whereNumber('id')
                    ->middleware('throttle:60,1')
                    ->name('antecedents.validate');
                Route::post('/{telemedicineSession}/commit-hce', [TelemedicineController::class, 'commitToHce'])->name('commit-hce');
                Route::post('/{telemedicineSession}/end', [TelemedicineController::class, 'endConsultation'])->name('end');
                Route::post('/{telemedicineSession}/reopen', [TelemedicineController::class, 'reopenConsultation'])->name('reopen');
            });

        Route::middleware(['auth', 'verified', EnsureRoleSelection::class, EnsureModuleAccess::class])
            ->prefix('new-appointment')
            ->name('new-appointment.')
            ->group(function () {
                Route::get('/', [NewAppointmentController::class, 'index'])->name('index');
                Route::get('/availability', [NewAppointmentController::class, 'availability'])->name('availability');
                Route::delete('/documents/free-space', [NewAppointmentController::class, 'freeStorageSpace'])->name('documents.free-space');
                Route::get('/documents/{document}/preview', [NewAppointmentController::class, 'previewDocument'])->name('documents.preview');
                Route::post('/', [NewAppointmentController::class, 'store'])->name('store');
            });

        Route::middleware(['auth', 'verified', EnsureRoleSelection::class, EnsureModuleAccess::class])
            ->prefix('staff-shifts')
            ->name('staff-shifts.')
            ->group(function () {
                Route::get('/', [StaffShiftController::class, 'index'])->name('index');
                Route::post('/', [StaffShiftController::class, 'store'])->name('store');
                Route::patch('/{staffShift}', [StaffShiftController::class, 'update'])->name('update');
                Route::patch('/{staffShift}/status', [StaffShiftController::class, 'updateStatus'])->name('status');
                Route::post('/{staffShift}/handover', [StaffShiftController::class, 'handover'])->name('handover');
                Route::delete('/{staffShift}', [StaffShiftController::class, 'destroy'])->name('destroy');
            });

        Route::middleware(['auth', 'verified', EnsureRoleSelection::class, EnsureModuleAccess::class])
            ->prefix('nursing-care')
            ->name('nursing-care.')
            ->group(function () {
                Route::get('/', [NursingCareController::class, 'index'])->name('index');
                Route::post('/', [NursingCareController::class, 'store'])->name('store');
                Route::patch('/{nursingCareRecord}/toggle-task', [NursingCareController::class, 'toggleTask'])->name('toggle-task');
                Route::patch('/{nursingCareRecord}/vitals', [NursingCareController::class, 'updateVitals'])->name('vitals');
                Route::post('/{nursingCareRecord}/medications', [NursingCareController::class, 'administerMedication'])->name('medications');
                Route::post('/{nursingCareRecord}/evolution', [NursingCareController::class, 'storeEvolution'])->name('evolution');
                Route::patch('/alerts/{nursingAlert}/resolve', [NursingCareController::class, 'resolveAlert'])->name('alerts.resolve');
                Route::post('/inventory/restock', [NursingCareController::class, 'requestInventoryRestock'])->name('inventory.restock');
                Route::delete('/{nursingCareRecord}', [NursingCareController::class, 'destroy'])->name('destroy');
            });

        Route::middleware(['auth', 'verified', EnsureRoleSelection::class, EnsureModuleAccess::class])
            ->prefix('appointment-organizer')
            ->name('appointment-organizer.')
            ->group(function () {
                Route::get('/', [AppointmentOrganizerController::class, 'index'])->name('index');
                Route::get('/available-consulting-rooms', [AppointmentOrganizerController::class, 'availableConsultingRooms'])->name('available-consulting-rooms');
                Route::get('/schedules/renewable', [AppointmentOrganizerController::class, 'renewableSchedules'])->name('schedules.renewable');
                Route::post('/schedules', [AppointmentOrganizerController::class, 'storeSchedule'])->name('schedules.store');
                Route::patch('/schedules/{schedule}/renew', [AppointmentOrganizerController::class, 'renewSchedule'])->name('schedules.renew');
                Route::delete('/schedules/{schedule}', [AppointmentOrganizerController::class, 'destroySchedule'])->name('schedules.destroy');
                Route::post('/slots', [AppointmentOrganizerController::class, 'storeSlot'])->name('slots.store');
                Route::patch('/slots/{slot}', [AppointmentOrganizerController::class, 'updateSlot'])->name('slots.update');
                Route::delete('/slots/{slot}', [AppointmentOrganizerController::class, 'destroySlot'])->name('slots.destroy');
            });

        Route::middleware(['auth', 'verified', EnsureRoleSelection::class, EnsureModuleAccess::class])
            ->prefix('non-working-days')
            ->name('non-working-days.')
            ->group(function () {
                Route::get('/', [NonWorkingDaysController::class, 'index'])->name('index');
                Route::post('/', [NonWorkingDaysController::class, 'store'])->name('store');
                Route::patch('/{nonWorkingDay}', [NonWorkingDaysController::class, 'update'])->name('update');
                Route::delete('/{nonWorkingDay}', [NonWorkingDaysController::class, 'destroy'])->name('destroy');
            });

        Route::middleware(['auth', 'verified', EnsureRoleSelection::class])
            ->get('/consulting-rooms', [LegacyInfrastructureRedirectController::class, 'consultingRooms'])
            ->name('consulting-rooms.index');

        Route::middleware(['auth', 'verified', EnsureRoleSelection::class, EnsureModuleAccess::class])
            ->prefix('health-centers')
            ->name('health-centers.')
            ->scopeBindings()
            ->group(function () {
                Route::get('/', [HealthCentersController::class, 'index'])->name('index');
                Route::post('/', [HealthCentersController::class, 'store'])->name('store');
                Route::get('/{item}/edit', [HealthCentersController::class, 'edit'])->name('edit');
                Route::patch('/{item}', [HealthCentersController::class, 'update'])->name('update');
                Route::patch('/{item}/toggle-active', [HealthCentersController::class, 'toggleActive'])->name('toggleActive');
                Route::delete('/{item}', [HealthCentersController::class, 'destroy'])->name('destroy');

                Route::post('/{healthCenter}/branches', [HealthCenterBranchesController::class, 'store'])->name('branches.store');
                Route::patch('/{healthCenter}/branches/{branch}', [HealthCenterBranchesController::class, 'update'])->name('branches.update');
                Route::patch('/{healthCenter}/branches/{branch}/toggle-active', [HealthCenterBranchesController::class, 'toggleActive'])->name('branches.toggleActive');
                Route::delete('/{healthCenter}/branches/{branch}', [HealthCenterBranchesController::class, 'destroy'])->name('branches.destroy');

                Route::post('/{healthCenter}/branches/{branch}/floors', [BranchFloorsController::class, 'store'])->name('floors.store');
                Route::patch('/{healthCenter}/branches/{branch}/floors/{floor}', [BranchFloorsController::class, 'update'])->name('floors.update');
                Route::patch('/{healthCenter}/branches/{branch}/floors/{floor}/toggle-active', [BranchFloorsController::class, 'toggleActive'])->name('floors.toggleActive');
                Route::delete('/{healthCenter}/branches/{branch}/floors/{floor}', [BranchFloorsController::class, 'destroy'])->name('floors.destroy');

                Route::post('/{healthCenter}/branches/{branch}/floors/{floor}/spaces', [FloorSpacesController::class, 'store'])->name('spaces.store');
                Route::patch('/{healthCenter}/branches/{branch}/floors/{floor}/spaces/{space}', [FloorSpacesController::class, 'update'])->name('spaces.update');
                Route::patch('/{healthCenter}/branches/{branch}/floors/{floor}/spaces/{space}/toggle-active', [FloorSpacesController::class, 'toggleActive'])->name('spaces.toggleActive');
                Route::patch('/{healthCenter}/branches/{branch}/floors/{floor}/spaces/{space}/operational-status', [FloorSpacesController::class, 'updateOperationalStatus'])->name('spaces.operationalStatus');
                Route::delete('/{healthCenter}/branches/{branch}/floors/{floor}/spaces/{space}', [FloorSpacesController::class, 'destroy'])->name('spaces.destroy');
            });

        Route::middleware(['auth', 'verified', EnsureRoleSelection::class])
            ->get('/ambulatories', [LegacyInfrastructureRedirectController::class, 'branches'])
            ->name('ambulatories.index');

        Route::middleware(['auth', 'verified', EnsureRoleSelection::class])
            ->get('/icd11/suggest', [Icd11Controller::class, 'suggest'])
            ->name('icd11.suggest');

        Route::middleware(['auth', 'verified', EnsureRoleSelection::class, EnsureModuleAccess::class])
            ->prefix('icd11')
            ->name('icd11.')
            ->group(function () {
                Route::get('/', [Icd11Controller::class, 'index'])->name('index');
                Route::post('/import', [Icd11Controller::class, 'import'])->name('import');
                Route::get('/{code}', [Icd11Controller::class, 'show'])
                    ->where('code', '[A-Za-z0-9.\-]+')
                    ->name('show');
            });

        Route::middleware(['auth', 'verified', EnsureRoleSelection::class, EnsureModuleAccess::class])
            ->prefix('clinical-timeline')
            ->name('clinical-timeline.')
            ->group(function () {
                Route::get('/', [ClinicalTimelineController::class, 'index'])->name('index');
                Route::get('/search-patients', [ClinicalEventsController::class, 'searchPatients'])
                    ->middleware('throttle:lookup')
                    ->name('search-patients');
                Route::post('/{medicalRecord}/notes', [ClinicalEventsController::class, 'storeNote'])->name('notes.store');
                Route::patch('/{medicalRecord}/notes/{clinicalNote}', [ClinicalEventsController::class, 'updateDraftNote'])->name('notes.update');
                Route::post('/{medicalRecord}/notes/{clinicalNote}/sign', [ClinicalEventsController::class, 'signNote'])->name('notes.sign');
                Route::post('/{medicalRecord}/vitals', [ClinicalEventsController::class, 'storeVitals'])->name('vitals.store');
                Route::post('/{medicalRecord}/prescriptions', [ClinicalEventsController::class, 'storePrescription'])->name('prescriptions.store');
                Route::post('/{medicalRecord}/prescriptions/{prescription}/sign', [ClinicalEventsController::class, 'signPrescription'])->name('prescriptions.sign');
                Route::get('/{medicalRecord}/prescriptions/{prescription}/print', [ClinicalEventsController::class, 'printPrescription'])->name('prescriptions.print');
                Route::post('/{medicalRecord}/diagnostics', [ClinicalEventsController::class, 'storeDiagnostic'])->name('diagnostics.store');
                Route::patch('/{medicalRecord}/diagnostics/{diagnosticReport}', [ClinicalEventsController::class, 'updateDiagnostic'])->name('diagnostics.update');
                Route::post('/{medicalRecord}/diagnostics/{diagnosticReport}/validate', [ClinicalEventsController::class, 'validatePatientStudy'])->name('diagnostics.validate');
                Route::post('/{medicalRecord}/diagnostics/{diagnosticReport}/release', [ClinicalEventsController::class, 'releaseToPatient'])->name('diagnostics.release');
                Route::get('/{medicalRecord}/diagnostics/{diagnosticReport}/attachment', [ClinicalEventsController::class, 'downloadAttachment'])->name('diagnostics.attachment');
                Route::post('/{medicalRecord}/patient-studies', [ClinicalEventsController::class, 'uploadPatientStudy'])->name('patient-studies.store');
                Route::post('/{medicalRecord}/histories', [ClinicalEventsController::class, 'storeHistory'])->name('histories.store');
                Route::post('/{medicalRecord}/allergies', [ClinicalEventsController::class, 'storeAllergy'])->name('allergies.store');
                Route::post('/{medicalRecord}/conditions', [ClinicalEventsController::class, 'storeCondition'])->name('conditions.store');
                Route::post('/{medicalRecord}/admissions', [ClinicalEventsController::class, 'storeAdmission'])->name('admissions.store');
                Route::post('/{medicalRecord}/procedures', [ClinicalEventsController::class, 'storeProcedure'])->name('procedures.store');
                Route::post('/{medicalRecord}/addenda', [ClinicalEventsController::class, 'storeAddendum'])->name('addenda.store');
                Route::get('/{medicalRecord}/summary/print', [ClinicalEventsController::class, 'printSummary'])->name('summary.print');
            });

        Route::middleware(['auth', 'verified', EnsureRoleSelection::class, EnsureModuleAccess::class])
            ->prefix('medical-records')
            ->name('medical-records.')
            ->group(function () {
                Route::get('/', [MedicalRecordsController::class, 'index'])->name('index');
                Route::get('/lookup-patient', [MedicalRecordsController::class, 'lookupPatient'])->middleware('throttle:lookup')->name('lookup-patient');
                Route::post('/', [MedicalRecordsController::class, 'store'])->name('store');
                Route::get('/{medicalRecord}', [MedicalRecordsController::class, 'show'])->name('show');
                Route::patch('/{medicalRecord}', [MedicalRecordsController::class, 'update'])->name('update');
                Route::delete('/{medicalRecord}', [MedicalRecordsController::class, 'destroy'])->name('destroy');
                Route::post('/{medicalRecord}/episodes', [MedicalRecordsController::class, 'storeEpisode'])->name('episodes.store');
                Route::patch('/{medicalRecord}/episodes/{episode}/status', [MedicalRecordsController::class, 'updateEpisodeStatus'])->name('episodes.status');
                Route::post('/{medicalRecord}/activities', [MedicalRecordsController::class, 'storeActivity'])->name('activities.store');
                Route::post('/{medicalRecord}/episodes/{episode}/specialist-referral', [MedicalRecordsController::class, 'storeSpecialistReferral'])->name('episodes.specialist-referral');
            });

        Route::middleware(['auth', 'verified', EnsureRoleSelection::class])
            ->get('/hospital-rooms', [LegacyInfrastructureRedirectController::class, 'hospitalRooms'])
            ->name('hospital-rooms.index');

        Route::middleware(['auth', 'verified', EnsureRoleSelection::class, EnsureModuleAccess::class])->group(function () {
            Route::get('states', [StatesController::class, 'index'])->name('states.index');
            Route::post('states', [StatesController::class, 'store'])->name('states.store');
            Route::get('states/{item}/edit', [StatesController::class, 'edit'])->name('states.edit');
            Route::patch('states/{item}', [StatesController::class, 'update'])->name('states.update');
            Route::patch('states/{item}/toggle-active', [StatesController::class, 'toggleActive'])->name('states.toggleActive');
            Route::delete('states/{item}', [StatesController::class, 'destroy'])->name('states.destroy');
        });

        Route::middleware(['auth', 'verified', EnsureRoleSelection::class, EnsureModuleAccess::class])->group(function () {
            Route::get('municipalities', [MunicipalitiesController::class, 'index'])->name('municipalities.index');
            Route::post('municipalities', [MunicipalitiesController::class, 'store'])->name('municipalities.store');
            Route::get('municipalities/{item}/edit', [MunicipalitiesController::class, 'edit'])->name('municipalities.edit');
            Route::patch('municipalities/{item}', [MunicipalitiesController::class, 'update'])->name('municipalities.update');
            Route::patch('municipalities/{item}/toggle-active', [MunicipalitiesController::class, 'toggleActive'])->name('municipalities.toggleActive');
            Route::delete('municipalities/{item}', [MunicipalitiesController::class, 'destroy'])->name('municipalities.destroy');
        });

        Route::middleware(['auth', 'verified', 'throttle:admin', EnsureRoleSelection::class, EnsureModuleAccess::class])
            ->prefix('system-parameters')
            ->name('system-parameters.')
            ->group(function () {
                Route::get('/', [SystemParametersController::class, 'index'])->name('index');
                Route::patch('/', [SystemParametersController::class, 'update'])->name('update');
            });

        Route::middleware(['auth', 'verified', 'throttle:admin', EnsureRoleSelection::class, EnsureModuleAccess::class])
            ->prefix('patient-promotions')
            ->name('patient-promotions.')
            ->group(function () {
                Route::get('/', [PatientPromotionsController::class, 'index'])->name('index');
                Route::post('/', [PatientPromotionsController::class, 'store'])->name('store');
                Route::get('/{item}/edit', [PatientPromotionsController::class, 'edit'])->name('edit');
                Route::patch('/{item}', [PatientPromotionsController::class, 'update'])->name('update');
                Route::patch('/{item}/toggle-active', [PatientPromotionsController::class, 'toggleActive'])->name('toggleActive');
                Route::delete('/{item}', [PatientPromotionsController::class, 'destroy'])->name('destroy');
            });

        Route::middleware(['auth', 'verified', 'throttle:admin', EnsureRoleSelection::class, EnsureModuleAccess::class])
            ->prefix('patient-registration')
            ->name('patient-registration.')
            ->group(function () {
                Route::get('/', [PatientRegistrationController::class, 'index'])->name('index');
                Route::post('/', [PatientRegistrationController::class, 'store'])->name('store');
                Route::get('/check-email', [PatientRegistrationController::class, 'checkEmail'])
                    ->middleware('throttle:lookup')
                    ->name('check-email');
                Route::get('/check-dni', [PatientRegistrationController::class, 'checkDni'])
                    ->middleware('throttle:lookup')
                    ->name('check-dni');
            });

        Route::middleware(['auth', 'verified', 'throttle:admin', EnsureRoleSelection::class, EnsureModuleAccess::class])
            ->prefix('emergency-care')
            ->name('emergency-care.')
            ->group(function () {
                Route::get('/', [EmergencyCareController::class, 'index'])->name('index');
                Route::get('/lookup-patients', [EmergencyCareController::class, 'lookupPatients'])
                    ->middleware('throttle:lookup')
                    ->name('lookup-patients');
                Route::post('/', [EmergencyCareController::class, 'store'])->name('store');
                Route::patch('/{emergencyCare}', [EmergencyCareController::class, 'update'])->name('update');
                Route::post('/{emergencyCare}/link-patient', [EmergencyCareController::class, 'linkPatient'])->name('link-patient');
                Route::delete('/{emergencyCare}', [EmergencyCareController::class, 'destroy'])->name('destroy');
            });

        Route::middleware([EnsureModuleAccess::class])->group(function () {
            foreach (PlaceholderModuleController::MODULES as $slug => $meta) {
                Route::get('/'.$slug, PlaceholderModuleController::class)
                    ->defaults('placeholderSlug', $slug)
                    ->name($slug.'.index');
            }
        });
    });

$legacyModulePrefixes = array_values(array_unique(array_merge([
    'users',
    'roles',
    'permissions',
    'modules',
    'audit-logs',
    'medical-specialties',
    'parishes',
    'doctors',
    'nurses',
    'assistance-staff',
    'doctor-directory',
    'assistance-directory',
    'patient-tracking',
    'preconsultation-triage',
    'patient-evolution',
    'interactive-anatomy',
    'document-scanner',
    'health-scanner',
    'staff-attendance',
    'waiting-room',
    'patient-dashboard',
    'doctor-dashboard',
    'nurse-dashboard',
    'admin-dashboard',
    'assistance-dashboard',
    'veterinary-dashboard',
    'dental-dashboard',
    'medical-consultation',
    'general-search',
    'digital-queue',
    'home-care',
    'telemedicine',
    'new-appointment',
    'staff-shifts',
    'nursing-care',
    'appointment-organizer',
    'non-working-days',
    'consulting-rooms',
    'health-centers',
    'ambulatories',
    'icd11',
    'clinical-timeline',
    'medical-records',
    'hospital-rooms',
    'states',
    'municipalities',
    'system-parameters',
    'patient-promotions',
    'patient-registration',
    'emergency-care',
], array_keys(PlaceholderModuleController::MODULES))));

Route::middleware(['auth', 'verified', EnsureRoleSelection::class])
    ->get('/{legacyPrefix}/{subpath?}', function (
        Request $request,
        RoleRedirectResolverInterface $roleRedirect,
        string $legacyPrefix,
        ?string $subpath = null,
    ) {
        $roleSlug = $roleRedirect->activeRoleSlug($request->user());

        if ($roleSlug === null || trim($roleSlug) === '') {
            abort(403, 'Tu cuenta no tiene un rol asignado.');
        }

        $normalizedRoleSlug = strtolower(trim($roleSlug));

        if ($legacyPrefix === 'doctor-dashboard' && ($subpath === null || $subpath === '')) {
            $targetRoleSlug = in_array($normalizedRoleSlug, ['doctor', Role::SUPERUSER_SLUG], true)
                ? 'doctor'
                : $normalizedRoleSlug;
            $target = '/dashboard/'.$targetRoleSlug;
        } else {
            $target = '/dashboard/'.$normalizedRoleSlug.'/'.$legacyPrefix;

            if ($subpath !== null && $subpath !== '') {
                $target .= '/'.ltrim($subpath, '/');
            }
        }

        $queryString = $request->getQueryString();

        if ($queryString !== null && $queryString !== '') {
            $target .= '?'.$queryString;
        }

        return redirect()->to($target, 302);
    })
    ->whereIn('legacyPrefix', $legacyModulePrefixes)
    ->where('subpath', '.*');
