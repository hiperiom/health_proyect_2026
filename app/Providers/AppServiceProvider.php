<?php

namespace App\Providers;

use App\Console\Commands\ImportIcd11Command;
use App\Console\Commands\MakeCrudCommand;
use App\Contracts\AdminDashboardQueryServiceInterface;
use App\Contracts\AmbulatoryServiceInterface;
use App\Contracts\AppointmentBookingAuditServiceInterface;
use App\Contracts\AppointmentBookingRegistrationServiceInterface;
use App\Contracts\AppointmentLifecycleServiceInterface;
use App\Contracts\AppointmentNotificationServiceInterface;
use App\Contracts\AppointmentOrganizerServiceInterface;
use App\Contracts\AssistanceDashboardServiceInterface;
use App\Contracts\AssistanceDirectoryServiceInterface;
use App\Contracts\AssistanceStaffServiceInterface;
use App\Contracts\AttendanceClockServiceInterface;
use App\Contracts\AuditLogQueryServiceInterface;
use App\Contracts\BarcodeResolverServiceInterface;
use App\Contracts\BranchFloorServiceInterface;
use App\Contracts\BranchInfrastructureServiceInterface;
use App\Contracts\ClinicalAddendumServiceInterface;
use App\Contracts\ClinicalAuditServiceInterface;
use App\Contracts\ClinicalEventServiceInterface;
use App\Contracts\ClinicalTimelineQueryServiceInterface;
use App\Contracts\ConsultingRoomServiceInterface;
use App\Contracts\DeviceEnrollmentServiceInterface;
use App\Contracts\DigitalQueueServiceInterface;
use App\Contracts\DoctorDashboardServiceInterface;
use App\Contracts\DoctorDirectoryServiceInterface;
use App\Contracts\DoctorServiceInterface;
use App\Contracts\EmergencyCareServiceInterface;
use App\Contracts\FacilitySpaceServiceInterface;
use App\Contracts\GeoCatalogCacheInterface;
use App\Contracts\HealthCenterServiceInterface;
use App\Contracts\HomeCareServiceInterface;
use App\Contracts\HospitalRoomServiceInterface;
use App\Contracts\Icd11SearchServiceInterface;
use App\Contracts\InfrastructureAvailabilityServiceInterface;
use App\Contracts\MedicalRecordServiceInterface;
use App\Contracts\MedicalSpecialtyServiceInterface;
use App\Contracts\ModuleServiceInterface;
use App\Contracts\MunicipalityServiceInterface;
use App\Contracts\NonWorkingDayServiceInterface;
use App\Contracts\NurseServiceInterface;
use App\Contracts\NursingCareServiceInterface;
use App\Contracts\OcrDocumentServiceInterface;
use App\Contracts\OpenViduServiceInterface;
use App\Contracts\ParishServiceInterface;
use App\Contracts\PasswordRecoveryCodeGeneratorInterface;
use App\Contracts\PasswordRecoveryServiceInterface;
use App\Contracts\PatientDashboardQueryServiceInterface;
use App\Contracts\PatientDocumentServiceInterface;
use App\Contracts\PatientMedicalHistoryServiceInterface;
use App\Contracts\PatientPromotionServiceInterface;
use App\Contracts\PatientRegistrationServiceInterface;
use App\Contracts\PatientRelativeServiceInterface;
use App\Contracts\PermissionServiceInterface;
use App\Contracts\RoleRedirectResolverInterface;
use App\Contracts\RoleServiceInterface;
use App\Contracts\StaffShiftServiceInterface;
use App\Contracts\StateServiceInterface;
use App\Contracts\SystemParameterServiceInterface;
use App\Contracts\TelemedicineServiceInterface;
use App\Contracts\TotemChallengeServiceInterface;
use App\Contracts\UserServiceInterface;
use App\Contracts\WebPushDispatcherInterface;
use App\Events\DigitalQueueUpdated;
use App\Listeners\PublishDigitalQueueUpdate;
use App\Models\Ambulatory;
use App\Models\AppointmentBooking;
use App\Models\AuditLog;
use App\Models\BranchFloor;
use App\Models\EmergencyCare;
use App\Models\FacilitySpace;
use App\Models\HealthCenter;
use App\Models\HomeCareConversation;
use App\Models\MedicalRecord;
use App\Models\Module;
use App\Models\Municipality;
use App\Models\NonWorkingDay;
use App\Models\NursingCareRecord;
use App\Models\PatientDocument;
use App\Models\PatientPromotion;
use App\Models\PatientRelative;
use App\Models\Permission;
use App\Models\Role;
use App\Models\StaffShift;
use App\Models\State;
use App\Models\SystemParameter;
use App\Models\TelemedicineSession;
use App\Models\User;
use App\Observers\AppointmentBookingObserver;
use App\Policies\AmbulatoryPolicy;
use App\Policies\AppointmentBookingPolicy;
use App\Policies\AuditLogPolicy;
use App\Policies\BranchFloorPolicy;
use App\Policies\EmergencyCarePolicy;
use App\Policies\FacilitySpacePolicy;
use App\Policies\HealthCenterPolicy;
use App\Policies\HomeCareConversationPolicy;
use App\Policies\MedicalRecordPolicy;
use App\Policies\ModulePolicy;
use App\Policies\MunicipalityPolicy;
use App\Policies\NonWorkingDayPolicy;
use App\Policies\NursingCarePolicy;
use App\Policies\PatientDocumentPolicy;
use App\Policies\PatientPromotionPolicy;
use App\Policies\PatientRelativePolicy;
use App\Policies\PermissionPolicy;
use App\Policies\RolePolicy;
use App\Policies\StaffShiftPolicy;
use App\Policies\StatePolicy;
use App\Policies\SystemParameterPolicy;
use App\Policies\TelemedicineSessionPolicy;
use App\Policies\UserPolicy;
use App\Services\AdminDashboard\AdminDashboardQueryService;
use App\Services\Ambulatory\AmbulatoryService;
use App\Services\AppointmentOrganizer\AppointmentOrganizerService;
use App\Services\Appointments\AppointmentBookingAuditService;
use App\Services\Appointments\AppointmentLifecycleService;
use App\Services\AssistanceDashboard\AssistanceDashboardService;
use App\Services\AssistanceDirectory\AssistanceDirectoryService;
use App\Services\AssistanceStaff\AssistanceStaffService;
use App\Services\Attendance\AttendanceClockService;
use App\Services\Attendance\DeviceEnrollmentService;
use App\Services\Attendance\TotemChallengeService;
use App\Services\AuditLogs\AuditLogQueryService;
use App\Services\Auth\PasswordRecoveryCodeGenerator;
use App\Services\Auth\PasswordRecoveryService;
use App\Services\ClinicalTimeline\ClinicalTimelineQueryService;
use App\Services\ConsultingRoom\ConsultingRoomService;
use App\Services\DigitalQueue\DigitalQueueService;
use App\Services\Doctor\DoctorService;
use App\Services\DoctorDashboard\DoctorDashboardService;
use App\Services\DoctorDirectory\DoctorDirectoryService;
use App\Services\EmergencyCare\EmergencyCareService;
use App\Services\Geo\GeoCatalogCache;
use App\Services\HealthCenter\HealthCenterService;
use App\Services\HomeCare\HomeCareService;
use App\Services\HospitalRoom\HospitalRoomService;
use App\Services\Icd11\Icd11SearchService;
use App\Services\Infrastructure\BranchFloorService;
use App\Services\Infrastructure\BranchInfrastructureService;
use App\Services\Infrastructure\FacilitySpaceService;
use App\Services\Infrastructure\InfrastructureAvailabilityService;
use App\Services\MedicalRecord\ClinicalAddendumService;
use App\Services\MedicalRecord\ClinicalAuditService;
use App\Services\MedicalRecord\ClinicalEventService;
use App\Services\MedicalRecord\MedicalRecordService;
use App\Services\MedicalSpecialty\MedicalSpecialtyService;
use App\Services\Modules\ModuleService;
use App\Services\Municipality\MunicipalityService;
use App\Services\Navigation\RoleRedirectResolver;
use App\Services\NewAppointment\AppointmentBookingRegistrationService;
use App\Services\NonWorkingDays\NonWorkingDayService;
use App\Services\Notifications\AppointmentNotificationService;
use App\Services\Notifications\WebPushDispatcher;
use App\Services\Nurse\NurseService;
use App\Services\NursingCare\NursingCareService;
use App\Services\Ocr\TesseractOcrDocumentService;
use App\Services\Parish\ParishService;
use App\Services\PatientDashboard\PatientDashboardQueryService;
use App\Services\PatientDashboard\PatientMedicalHistoryService;
use App\Services\PatientDashboard\PatientRelativeService;
use App\Services\PatientDocuments\PatientDocumentService;
use App\Services\PatientPromotions\PatientPromotionService;
use App\Services\PatientRegistration\PatientRegistrationService;
use App\Services\Permissions\PermissionService;
use App\Services\Roles\RoleService;
use App\Services\Scanner\BarcodeResolverService;
use App\Services\StaffShifts\StaffShiftService;
use App\Services\State\StateService;
use App\Services\SystemParameters\SystemParameterService;
use App\Services\Telemedicine\OpenViduService;
use App\Services\Telemedicine\TelemedicineService;
use App\Services\Users\UserService;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(GeoCatalogCacheInterface::class, GeoCatalogCache::class);
        $this->app->singleton(AppointmentBookingAuditServiceInterface::class, AppointmentBookingAuditService::class);
        $this->app->singleton(RoleRedirectResolverInterface::class, RoleRedirectResolver::class);
        $this->app->singleton(SystemParameterServiceInterface::class, SystemParameterService::class);
        $this->app->bind(AdminDashboardQueryServiceInterface::class, AdminDashboardQueryService::class);
        $this->app->bind(AmbulatoryServiceInterface::class, AmbulatoryService::class);
        $this->app->bind(AppointmentBookingRegistrationServiceInterface::class, AppointmentBookingRegistrationService::class);
        $this->app->bind(AppointmentLifecycleServiceInterface::class, AppointmentLifecycleService::class);
        $this->app->bind(AppointmentNotificationServiceInterface::class, AppointmentNotificationService::class);
        $this->app->bind(AppointmentOrganizerServiceInterface::class, AppointmentOrganizerService::class);
        $this->app->bind(AssistanceDashboardServiceInterface::class, AssistanceDashboardService::class);
        $this->app->bind(AssistanceDirectoryServiceInterface::class, AssistanceDirectoryService::class);
        $this->app->bind(AssistanceStaffServiceInterface::class, AssistanceStaffService::class);
        $this->app->bind(AttendanceClockServiceInterface::class, AttendanceClockService::class);
        $this->app->bind(AuditLogQueryServiceInterface::class, AuditLogQueryService::class);
        $this->app->bind(BarcodeResolverServiceInterface::class, BarcodeResolverService::class);
        $this->app->bind(BranchFloorServiceInterface::class, BranchFloorService::class);
        $this->app->bind(BranchInfrastructureServiceInterface::class, BranchInfrastructureService::class);
        $this->app->bind(ClinicalAddendumServiceInterface::class, ClinicalAddendumService::class);
        $this->app->bind(ClinicalAuditServiceInterface::class, ClinicalAuditService::class);
        $this->app->bind(ClinicalEventServiceInterface::class, ClinicalEventService::class);
        $this->app->bind(ClinicalTimelineQueryServiceInterface::class, ClinicalTimelineQueryService::class);
        $this->app->bind(ConsultingRoomServiceInterface::class, ConsultingRoomService::class);
        $this->app->bind(DeviceEnrollmentServiceInterface::class, DeviceEnrollmentService::class);
        $this->app->bind(DigitalQueueServiceInterface::class, DigitalQueueService::class);
        $this->app->bind(DoctorDashboardServiceInterface::class, DoctorDashboardService::class);
        $this->app->bind(DoctorDirectoryServiceInterface::class, DoctorDirectoryService::class);
        $this->app->bind(DoctorServiceInterface::class, DoctorService::class);
        $this->app->bind(EmergencyCareServiceInterface::class, EmergencyCareService::class);
        $this->app->bind(FacilitySpaceServiceInterface::class, FacilitySpaceService::class);
        $this->app->bind(HealthCenterServiceInterface::class, HealthCenterService::class);
        $this->app->bind(HomeCareServiceInterface::class, HomeCareService::class);
        $this->app->bind(HospitalRoomServiceInterface::class, HospitalRoomService::class);
        $this->app->bind(Icd11SearchServiceInterface::class, Icd11SearchService::class);
        $this->app->bind(InfrastructureAvailabilityServiceInterface::class, InfrastructureAvailabilityService::class);
        $this->app->bind(MedicalRecordServiceInterface::class, MedicalRecordService::class);
        $this->app->bind(MedicalSpecialtyServiceInterface::class, MedicalSpecialtyService::class);
        $this->app->bind(ModuleServiceInterface::class, ModuleService::class);
        $this->app->bind(MunicipalityServiceInterface::class, MunicipalityService::class);
        $this->app->bind(NonWorkingDayServiceInterface::class, NonWorkingDayService::class);
        $this->app->bind(NurseServiceInterface::class, NurseService::class);
        $this->app->bind(NursingCareServiceInterface::class, NursingCareService::class);
        $this->app->bind(OcrDocumentServiceInterface::class, TesseractOcrDocumentService::class);
        $this->app->bind(OpenViduServiceInterface::class, OpenViduService::class);
        $this->app->bind(ParishServiceInterface::class, ParishService::class);
        $this->app->bind(PasswordRecoveryCodeGeneratorInterface::class, PasswordRecoveryCodeGenerator::class);
        $this->app->bind(PasswordRecoveryServiceInterface::class, PasswordRecoveryService::class);
        $this->app->bind(PatientDashboardQueryServiceInterface::class, PatientDashboardQueryService::class);
        $this->app->bind(PatientDocumentServiceInterface::class, PatientDocumentService::class);
        $this->app->bind(PatientMedicalHistoryServiceInterface::class, PatientMedicalHistoryService::class);
        $this->app->bind(PatientPromotionServiceInterface::class, PatientPromotionService::class);
        $this->app->bind(PatientRegistrationServiceInterface::class, PatientRegistrationService::class);
        $this->app->bind(PatientRelativeServiceInterface::class, PatientRelativeService::class);
        $this->app->bind(PermissionServiceInterface::class, PermissionService::class);
        $this->app->bind(RoleServiceInterface::class, RoleService::class);
        $this->app->bind(StaffShiftServiceInterface::class, StaffShiftService::class);
        $this->app->bind(StateServiceInterface::class, StateService::class);
        $this->app->bind(TelemedicineServiceInterface::class, TelemedicineService::class);
        $this->app->bind(TotemChallengeServiceInterface::class, TotemChallengeService::class);
        $this->app->bind(UserServiceInterface::class, UserService::class);
        $this->app->bind(WebPushDispatcherInterface::class, WebPushDispatcher::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Schema::defaultStringLength(191);

        $this->configureDefaults();
        $this->configureSecurityHardening();

        AppointmentBooking::observe(AppointmentBookingObserver::class);
        Event::listen(DigitalQueueUpdated::class, PublishDigitalQueueUpdate::class);

        Gate::define('viewDoctorDirectory', fn (User $user): bool => in_array('doctor-directory.read', $user->permissionSlugs(), true));
        Gate::define('viewPatientTracking', fn (User $user): bool => in_array('patient-tracking.read', $user->permissionSlugs(), true));
        Gate::define('viewPreconsultationTriage', fn (User $user): bool => in_array('preconsultation-triage.read', $user->permissionSlugs(), true));
        Gate::define('viewPatientEvolution', fn (User $user): bool => in_array('patient-evolution.read', $user->permissionSlugs(), true));
        Gate::define('viewInteractiveAnatomy', fn (User $user): bool => in_array('interactive-anatomy.read', $user->permissionSlugs(), true));
        Gate::define('viewDocumentScanner', fn (User $user): bool => in_array('document-scanner.read', $user->permissionSlugs(), true));
        Gate::define('viewHealthScanner', fn (User $user): bool => in_array('health-scanner.read', $user->permissionSlugs(), true));
        Gate::define('viewStaffAttendance', fn (User $user): bool => in_array('staff-attendance.read', $user->permissionSlugs(), true));
        Gate::define('manageStaffAttendance', fn (User $user): bool => in_array('staff-attendance.manage', $user->permissionSlugs(), true));
        Gate::define('viewWaitingRoom', fn (User $user): bool => in_array('waiting-room.read', $user->permissionSlugs(), true));
        Gate::define('viewPatientDashboard', fn (User $user): bool => in_array('patient-dashboard.read', $user->permissionSlugs(), true));
        Gate::define('viewPatientRegistration', fn (User $user): bool => in_array('patient-registration.read', $user->permissionSlugs(), true));
        Gate::define('createPatientRegistration', fn (User $user): bool => in_array('patient-registration.create', $user->permissionSlugs(), true));
        Gate::define('viewMedicalConsultation', fn (User $user): bool => in_array('medical-consultation.read', $user->permissionSlugs(), true));
        Gate::define('viewGeneralSearch', fn (User $user): bool => in_array('general-search.read', $user->permissionSlugs(), true));
        Gate::define('viewDigitalQueue', fn (User $user): bool => in_array('digital-queue.read', $user->permissionSlugs(), true));
        Gate::define('viewHomeCare', fn (User $user): bool => in_array('home-care.read', $user->permissionSlugs(), true));
        Gate::define('viewDoctorDashboard', fn (User $user): bool => in_array('doctor-dashboard.read', $user->permissionSlugs(), true));
        Gate::define('viewNurseDashboard', fn (User $user): bool => in_array('nurse-dashboard.read', $user->permissionSlugs(), true));
        Gate::define('viewAssistanceDashboard', fn (User $user): bool => in_array('assistance-dashboard.read', $user->permissionSlugs(), true));
        Gate::define('viewAssistanceDirectory', fn (User $user): bool => in_array('assistance-directory.read', $user->permissionSlugs(), true));
        Gate::define('viewAdminDashboard', fn (User $user): bool => in_array('admin-dashboard.read', $user->permissionSlugs(), true));
        Gate::define('viewVeterinaryDashboard', fn (User $user): bool => in_array('veterinary-dashboard.read', $user->permissionSlugs(), true));
        Gate::define('viewDentalDashboard', fn (User $user): bool => in_array('dental-dashboard.read', $user->permissionSlugs(), true));
        Gate::define('viewClinicalTimeline', fn (User $user): bool => in_array('clinical-timeline.read', $user->permissionSlugs(), true)
            || in_array('clinical-timeline.read-own', $user->permissionSlugs(), true));
        Gate::define('viewIcd11', fn (User $user): bool => in_array('icd11.read', $user->permissionSlugs(), true));
        Gate::define('useIcd11Suggest', fn (User $user): bool => in_array('icd11.read', $user->permissionSlugs(), true)
            || in_array('medical-records.create', $user->permissionSlugs(), true)
            || in_array('medical-records.update', $user->permissionSlugs(), true));
        Gate::policy(Ambulatory::class, AmbulatoryPolicy::class);
        Gate::policy(AppointmentBooking::class, AppointmentBookingPolicy::class);
        Gate::policy(AuditLog::class, AuditLogPolicy::class);
        Gate::policy(BranchFloor::class, BranchFloorPolicy::class);
        Gate::policy(EmergencyCare::class, EmergencyCarePolicy::class);
        Gate::policy(FacilitySpace::class, FacilitySpacePolicy::class);
        Gate::policy(HealthCenter::class, HealthCenterPolicy::class);
        Gate::policy(HomeCareConversation::class, HomeCareConversationPolicy::class);
        Gate::policy(MedicalRecord::class, MedicalRecordPolicy::class);
        Gate::policy(Module::class, ModulePolicy::class);
        Gate::policy(Municipality::class, MunicipalityPolicy::class);
        Gate::policy(NonWorkingDay::class, NonWorkingDayPolicy::class);
        Gate::policy(NursingCareRecord::class, NursingCarePolicy::class);
        Gate::policy(PatientDocument::class, PatientDocumentPolicy::class);
        Gate::policy(PatientPromotion::class, PatientPromotionPolicy::class);
        Gate::policy(PatientRelative::class, PatientRelativePolicy::class);
        Gate::policy(Permission::class, PermissionPolicy::class);
        Gate::policy(Role::class, RolePolicy::class);
        Gate::policy(StaffShift::class, StaffShiftPolicy::class);
        Gate::policy(State::class, StatePolicy::class);
        Gate::policy(SystemParameter::class, SystemParameterPolicy::class);
        Gate::policy(TelemedicineSession::class, TelemedicineSessionPolicy::class);
        Gate::policy(User::class, UserPolicy::class);

        try {
            $this->app->make(SystemParameterServiceInterface::class)->syncRuntimeAppName();
        } catch (\Throwable) {
            // Ignored during early bootstrap before database/tables exist.
        }

        $this->commands([
            MakeCrudCommand::class,
            ImportIcd11Command::class,
        ]);
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(function (): Password {
            if ($this->app->isProduction()) {
                return Password::min(12)
                    ->mixedCase()
                    ->letters()
                    ->numbers()
                    ->symbols()
                    ->uncompromised();
            }

            if ($this->app->runningUnitTests()) {
                return Password::min(8);
            }

            return Password::min(10)
                ->mixedCase()
                ->letters()
                ->numbers();
        });
    }

    /**
     * Configure HTTPS enforcement, route parameter constraints, API/admin
     * rate limiters, and security activity monitoring listeners.
     */
    protected function configureSecurityHardening(): void
    {
        $trustedProxies = config('security.trusted_proxies');

        if (is_string($trustedProxies) && trim($trustedProxies) !== '') {
            $proxies = trim($trustedProxies) === '*'
                ? '*'
                : array_values(array_filter(array_map('trim', explode(',', $trustedProxies))));

            TrustProxies::at($proxies);
        }

        if ($this->app->isProduction() || (bool) config('security.force_https', false)) {
            URL::forceScheme('https');
        }

        foreach ([
            'user',
            'item',
            'healthCenter',
            'branch',
            'floor',
            'space',
            'booking',
            'doctor',
            'nurse',
            'assistanceStaff',
            'relative',
            'document',
            'device',
            'log',
            'alert',
            'schedule',
            'slot',
            'nonWorkingDay',
            'staffShift',
            'nursingCareRecord',
            'nursingAlert',
            'medicalRecord',
            'clinicalNote',
            'prescription',
            'diagnosticReport',
            'hospitalAdmission',
            'clinicalProcedure',
            'episode',
            'emergencyCare',
            'conversation',
            'telemedicineSession',
            'prescriptionId',
            'orderId',
            'certificateId',
        ] as $numericParam) {
            Route::pattern($numericParam, '[0-9]+');
        }

        RateLimiter::for('ocr', static fn (Request $request): Limit => Limit::perMinute(15)->by(
            (string) ($request->user()?->id ?? $request->ip())
        ));

        RateLimiter::for('scanner', static fn (Request $request): Limit => Limit::perMinute(60)->by(
            (string) ($request->user()?->id ?? $request->ip())
        ));

        RateLimiter::for('attendance', static fn (Request $request): Limit => Limit::perMinute(30)->by(
            (string) ($request->user()?->id ?? $request->ip())
        ));

        RateLimiter::for('attendance-clock', static fn (Request $request): Limit => Limit::perMinute(15)->by(
            (string) ($request->user()?->id ?? $request->ip()).'|clock'
        ));

        RateLimiter::for('admin', static fn (Request $request): Limit => Limit::perMinute(120)->by(
            (string) ($request->user()?->id ?? $request->ip()).'|admin'
        ));

        RateLimiter::for('lookup', static fn (Request $request): Limit => Limit::perMinute(30)->by(
            (string) ($request->user()?->id ?? $request->ip()).'|lookup'
        ));

        Event::listen(Failed::class, static function (Failed $event): void {
            $request = request();

            Log::channel('security')->warning('auth.login_failed', [
                'guard' => $event->guard,
                'user_id' => $event->user?->getAuthIdentifier(),
                'email_masked' => isset($event->credentials['email']) && is_string($event->credentials['email'])
                    ? preg_replace('/(^.).*(@.*$)/', '$1***$2', $event->credentials['email'])
                    : null,
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);
        });

        Event::listen(Lockout::class, static function (Lockout $event): void {
            Log::channel('security')->warning('auth.login_lockout', [
                'ip' => $event->request->ip(),
                'user_agent' => $event->request->userAgent(),
            ]);
        });
    }
}
