<?php

namespace App\Providers;

use App\Console\Commands\MakeCrudCommand;
use App\Contracts\AppointmentOrganizerServiceInterface;
use App\Contracts\AssistanceStaffServiceInterface;
use App\Contracts\ConsultingRoomServiceInterface;
use App\Contracts\DoctorDirectoryServiceInterface;
use App\Contracts\DoctorServiceInterface;
use App\Contracts\GeoCatalogCacheInterface;
use App\Contracts\HospitalRoomServiceInterface;
use App\Contracts\MedicalSpecialtyServiceInterface;
use App\Contracts\NurseServiceInterface;
use App\Contracts\ParishServiceInterface;
use App\Models\User;
use App\Services\AppointmentOrganizer\AppointmentOrganizerService;
use App\Services\AssistanceStaff\AssistanceStaffService;
use App\Services\ConsultingRoom\ConsultingRoomService;
use App\Services\Doctor\DoctorService;
use App\Services\DoctorDirectory\DoctorDirectoryService;
use App\Services\Geo\GeoCatalogCache;
use App\Services\HospitalRoom\HospitalRoomService;
use App\Services\MedicalSpecialty\MedicalSpecialtyService;
use App\Services\Nurse\NurseService;
use App\Services\Parish\ParishService;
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
        $this->app->bind(AppointmentOrganizerServiceInterface::class, AppointmentOrganizerService::class);
        $this->app->bind(AssistanceStaffServiceInterface::class, AssistanceStaffService::class);
        $this->app->bind(ConsultingRoomServiceInterface::class, ConsultingRoomService::class);
        $this->app->bind(DoctorDirectoryServiceInterface::class, DoctorDirectoryService::class);
        $this->app->bind(DoctorServiceInterface::class, DoctorService::class);
        $this->app->bind(HospitalRoomServiceInterface::class, HospitalRoomService::class);
        $this->app->bind(MedicalSpecialtyServiceInterface::class, MedicalSpecialtyService::class);
        $this->app->bind(NurseServiceInterface::class, NurseService::class);
        $this->app->bind(ParishServiceInterface::class, ParishService::class);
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
        Gate::define('viewWaitingRoom', fn (User $user): bool => in_array('waiting-room.read', $user->permissionSlugs(), true));
        Gate::define('viewPatientDashboard', fn (User $user): bool => in_array('patient-dashboard.read', $user->permissionSlugs(), true));
        Gate::define('viewMedicalConsultation', fn (User $user): bool => in_array('medical-consultation.read', $user->permissionSlugs(), true));
        Gate::define('viewGeneralSearch', fn (User $user): bool => in_array('general-search.read', $user->permissionSlugs(), true));
        Gate::define('viewDigitalQueue', fn (User $user): bool => in_array('digital-queue.read', $user->permissionSlugs(), true));

        $this->commands([
            MakeCrudCommand::class,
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
