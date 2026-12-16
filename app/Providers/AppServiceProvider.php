<?php

namespace App\Providers;

use App\Console\Commands\ImportIcd11Command;
use App\Console\Commands\MakeCrudCommand;
use App\Contracts\AdminDashboardQueryServiceInterface;
use App\Contracts\AmbulatoryServiceInterface;
use App\Contracts\AppointmentBookingRegistrationServiceInterface;
use App\Contracts\AppointmentOrganizerServiceInterface;
use App\Contracts\AssistanceStaffServiceInterface;
use App\Contracts\BarcodeResolverServiceInterface;
use App\Contracts\ClinicalTimelineQueryServiceInterface;
use App\Contracts\ConsultingRoomServiceInterface;
use App\Contracts\DoctorDirectoryServiceInterface;
use App\Contracts\DoctorServiceInterface;
use App\Contracts\GeoCatalogCacheInterface;
use App\Contracts\HealthCenterServiceInterface;
use App\Contracts\HospitalRoomServiceInterface;
use App\Contracts\Icd11SearchServiceInterface;
use App\Contracts\MedicalRecordServiceInterface;
use App\Contracts\MedicalSpecialtyServiceInterface;
use App\Contracts\NonWorkingDayServiceInterface;
use App\Contracts\NurseServiceInterface;
use App\Contracts\NursingCareServiceInterface;
use App\Contracts\OcrDocumentServiceInterface;
use App\Contracts\OpenViduServiceInterface;
use App\Contracts\ParishServiceInterface;
use App\Contracts\PatientDashboardQueryServiceInterface;
use App\Contracts\PatientDocumentServiceInterface;
use App\Contracts\PatientRelativeServiceInterface;
use App\Contracts\RoleRedirectResolverInterface;
use App\Contracts\StaffShiftServiceInterface;
use App\Contracts\SystemParameterServiceInterface;
use App\Contracts\TelemedicineServiceInterface;
use App\Models\AppointmentBooking;
use App\Models\HomeCareConversation;
use App\Models\NonWorkingDay;
use App\Models\NursingCareRecord;
use App\Models\PatientDocument;
use App\Models\PatientRelative;
use App\Models\StaffShift;
use App\Models\SystemParameter;
use App\Models\TelemedicineSession;
use App\Models\User;
use App\Policies\AppointmentBookingPolicy;
use App\Policies\HomeCareConversationPolicy;
use App\Policies\NonWorkingDayPolicy;
use App\Policies\NursingCarePolicy;
use App\Policies\PatientDocumentPolicy;
use App\Policies\PatientRelativePolicy;
use App\Policies\StaffShiftPolicy;
use App\Policies\SystemParameterPolicy;
use App\Policies\TelemedicineSessionPolicy;
use App\Services\AdminDashboard\AdminDashboardQueryService;
use App\Services\Ambulatory\AmbulatoryService;
use App\Services\AppointmentOrganizer\AppointmentOrganizerService;
use App\Services\AssistanceStaff\AssistanceStaffService;
use App\Services\ClinicalTimeline\ClinicalTimelineQueryService;
use App\Services\ConsultingRoom\ConsultingRoomService;
use App\Services\Doctor\DoctorService;
use App\Services\DoctorDirectory\DoctorDirectoryService;
use App\Services\Geo\GeoCatalogCache;
use App\Services\HealthCenter\HealthCenterService;
use App\Services\HospitalRoom\HospitalRoomService;
use App\Services\Icd11\Icd11SearchService;
use App\Services\MedicalRecord\MedicalRecordService;
use App\Services\MedicalSpecialty\MedicalSpecialtyService;
use App\Services\Navigation\RoleRedirectResolver;
use App\Services\NewAppointment\AppointmentBookingRegistrationService;
use App\Services\NonWorkingDays\NonWorkingDayService;
use App\Services\Nurse\NurseService;
use App\Services\NursingCare\NursingCareService;
use App\Services\Ocr\TesseractOcrDocumentService;
use App\Services\Parish\ParishService;
use App\Services\PatientDashboard\PatientDashboardQueryService;
use App\Services\PatientDashboard\PatientRelativeService;
use App\Services\PatientDocuments\PatientDocumentService;
use App\Services\Scanner\BarcodeResolverService;
use App\Services\StaffShifts\StaffShiftService;
use App\Services\SystemParameters\SystemParameterService;
use App\Services\Telemedicine\OpenViduService;
use App\Services\Telemedicine\TelemedicineService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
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
        $this->app->singleton(RoleRedirectResolverInterface::class, RoleRedirectResolver::class);
        $this->app->singleton(SystemParameterServiceInterface::class, SystemParameterService::class);
        $this->app->bind(AdminDashboardQueryServiceInterface::class, AdminDashboardQueryService::class);
        $this->app->bind(AmbulatoryServiceInterface::class, AmbulatoryService::class);
        $this->app->bind(AppointmentBookingRegistrationServiceInterface::class, AppointmentBookingRegistrationService::class);
        $this->app->bind(AppointmentOrganizerServiceInterface::class, AppointmentOrganizerService::class);
        $this->app->bind(AssistanceStaffServiceInterface::class, AssistanceStaffService::class);
        $this->app->bind(BarcodeResolverServiceInterface::class, BarcodeResolverService::class);
        $this->app->bind(ClinicalTimelineQueryServiceInterface::class, ClinicalTimelineQueryService::class);
        $this->app->bind(ConsultingRoomServiceInterface::class, ConsultingRoomService::class);
        $this->app->bind(DoctorDirectoryServiceInterface::class, DoctorDirectoryService::class);
        $this->app->bind(DoctorServiceInterface::class, DoctorService::class);
        $this->app->bind(HealthCenterServiceInterface::class, HealthCenterService::class);
        $this->app->bind(HospitalRoomServiceInterface::class, HospitalRoomService::class);
        $this->app->bind(Icd11SearchServiceInterface::class, Icd11SearchService::class);
        $this->app->bind(MedicalRecordServiceInterface::class, MedicalRecordService::class);
        $this->app->bind(MedicalSpecialtyServiceInterface::class, MedicalSpecialtyService::class);
        $this->app->bind(NonWorkingDayServiceInterface::class, NonWorkingDayService::class);
        $this->app->bind(NurseServiceInterface::class, NurseService::class);
        $this->app->bind(NursingCareServiceInterface::class, NursingCareService::class);
        $this->app->bind(OcrDocumentServiceInterface::class, TesseractOcrDocumentService::class);
        $this->app->bind(OpenViduServiceInterface::class, OpenViduService::class);
        $this->app->bind(ParishServiceInterface::class, ParishService::class);
        $this->app->bind(PatientDashboardQueryServiceInterface::class, PatientDashboardQueryService::class);
        $this->app->bind(PatientDocumentServiceInterface::class, PatientDocumentService::class);
        $this->app->bind(PatientRelativeServiceInterface::class, PatientRelativeService::class);
        $this->app->bind(StaffShiftServiceInterface::class, StaffShiftService::class);
        $this->app->bind(TelemedicineServiceInterface::class, TelemedicineService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Schema::defaultStringLength(191);

        $this->configureDefaults();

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
        Gate::define('viewMedicalConsultation', fn (User $user): bool => in_array('medical-consultation.read', $user->permissionSlugs(), true));
        Gate::define('viewGeneralSearch', fn (User $user): bool => in_array('general-search.read', $user->permissionSlugs(), true));
        Gate::define('viewDigitalQueue', fn (User $user): bool => in_array('digital-queue.read', $user->permissionSlugs(), true));
        Gate::define('viewHomeCare', fn (User $user): bool => in_array('home-care.read', $user->permissionSlugs(), true));
        Gate::define('viewDoctorDashboard', fn (User $user): bool => in_array('doctor-dashboard.read', $user->permissionSlugs(), true));
        Gate::define('viewNurseDashboard', fn (User $user): bool => in_array('nurse-dashboard.read', $user->permissionSlugs(), true));
        Gate::define('viewAssistanceDashboard', fn (User $user): bool => in_array('assistance-dashboard.read', $user->permissionSlugs(), true));
        Gate::define('viewAdminDashboard', fn (User $user): bool => in_array('admin-dashboard.read', $user->permissionSlugs(), true));
        Gate::define('viewVeterinaryDashboard', fn (User $user): bool => in_array('veterinary-dashboard.read', $user->permissionSlugs(), true));
        Gate::define('viewDentalDashboard', fn (User $user): bool => in_array('dental-dashboard.read', $user->permissionSlugs(), true));
        Gate::define('viewClinicalTimeline', fn (User $user): bool => in_array('clinical-timeline.read', $user->permissionSlugs(), true));
        Gate::define('viewIcd11', fn (User $user): bool => in_array('icd11.read', $user->permissionSlugs(), true));
        Gate::define('useIcd11Suggest', fn (User $user): bool => in_array('icd11.read', $user->permissionSlugs(), true)
            || in_array('medical-records.create', $user->permissionSlugs(), true)
            || in_array('medical-records.update', $user->permissionSlugs(), true));
        Gate::policy(AppointmentBooking::class, AppointmentBookingPolicy::class);
        Gate::policy(HomeCareConversation::class, HomeCareConversationPolicy::class);
        Gate::policy(NonWorkingDay::class, NonWorkingDayPolicy::class);
        Gate::policy(NursingCareRecord::class, NursingCarePolicy::class);
        Gate::policy(PatientDocument::class, PatientDocumentPolicy::class);
        Gate::policy(PatientRelative::class, PatientRelativePolicy::class);
        Gate::policy(StaffShift::class, StaffShiftPolicy::class);
        Gate::policy(SystemParameter::class, SystemParameterPolicy::class);
        Gate::policy(TelemedicineSession::class, TelemedicineSessionPolicy::class);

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

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
