<?php

namespace App\Http\Controllers;

use App\Contracts\AssistanceDashboardServiceInterface;
use App\Contracts\DoctorDashboardServiceInterface;
use App\Contracts\GeoCatalogCacheInterface;
use App\Contracts\PatientDashboardQueryServiceInterface;
use App\Enums\UserStatus;
use App\Models\Module;
use App\Models\Role;
use App\Models\User;
use App\Models\UsersProfile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __construct(
        protected GeoCatalogCacheInterface $geoCache,
        protected AssistanceDashboardServiceInterface $assistanceDashboardService,
        protected DoctorDashboardServiceInterface $doctorDashboardService,
        protected PatientDashboardQueryServiceInterface $patientDashboardQueryService,
    ) {}

    private const ADMIN_ROLE_SLUGS = [
        Role::SUPERUSER_SLUG,
        'administrador',
    ];

    private const CLINICAL_ROLE_SLUGS = [
        'doctor',
        'enfermeria',
        'asistencial',
    ];

    /**
     * Dashboard modules that unlock the executive summary (/dashboard)
     * for the roles they are assigned to. An active superusuario
     * bypasses this list. The `patient-dashboard` module is excluded:
     * patients are redirected to their own dashboard instead.
     *
     * @var list<string>
     */
    private const DASHBOARD_MODULE_SLUGS = [
        'admin-dashboard',
        'doctor-dashboard',
        'nurse-dashboard',
        'assistance-dashboard',
        'veterinary-dashboard',
        'dental-dashboard',
    ];

    public function __invoke(Request $request): Response|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $activeRole = $user->activeRole ?? $user->primaryRole();
        $routeRole = $request->attributes->get('route_role');
        $targetRole = $routeRole instanceof Role ? $routeRole : $activeRole;

        if ($activeRole === null || $targetRole === null) {
            abort(403, 'Tu cuenta no tiene un rol asignado. Contacta a un administrador o cierra sesión para ingresar con otra cuenta.');
        }

        $roleSlug = $targetRole->slug;

        if ($activeRole->slug !== Role::SUPERUSER_SLUG) {
            $accessibleModules = $activeRole->modules()->pluck('name')->all();

            if ($accessibleModules === []) {
                abort(403, 'No tienes acceso a este módulo.');
            }
        }

        if ($roleSlug === Role::SUPERUSER_SLUG) {
            return Inertia::render('superusuario/Dashboard', $this->buildAdminPayload());
        }

        if ($roleSlug === 'administrador') {
            return Inertia::render('administrador/Dashboard', $this->buildAdminPayload());
        }

        if ($roleSlug === 'doctor') {
            $user->loadMissing(['activeHealthCenter:id,name', 'activeAmbulatory:id,name']);

            $rawDate = $request->query('date');
            $date = is_string($rawDate) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawDate) === 1
                ? $rawDate
                : null;

            $rawMonth = $request->query('month');
            $month = is_string($rawMonth) && preg_match('/^\d{4}-\d{2}$/', $rawMonth) === 1
                ? $rawMonth
                : null;

            $rawRange = $request->query('history_range');
            $historyRange = is_string($rawRange) && in_array($rawRange, ['today', '7d', '30d'], true)
                ? $rawRange
                : '7d';

            return Inertia::render(
                'doctor/Dashboard',
                $this->doctorDashboardService->getHomeDashboardPayload($user, $date, $month, $historyRange),
            );
        }

        if ($roleSlug === 'enfermeria') {
            return Inertia::render('enfermeria/Dashboard', $this->buildClinicalPayload($user));
        }

        if ($roleSlug === 'asistencial') {
            $user->loadMissing(['activeHealthCenter:id,name', 'activeAmbulatory:id,name']);

            return Inertia::render(
                'asistencial/Dashboard',
                $this->assistanceDashboardService->getHomeSummary($user),
            );
        }

        if ($roleSlug === 'paciente') {
            return Inertia::render(
                'paciente/Dashboard',
                $this->buildPatientDashboardPagePayload($request, $user),
            );
        }

        return Inertia::render(
            'dashboards/RoleDashboard',
            $this->buildCustomRolePayload($targetRole, $user),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function buildPatientDashboardPagePayload(Request $request, User $user): array
    {
        $dashboardData = $this->patientDashboardQueryService->getPatientDashboardData($user);

        return [
            'initialView' => $request->query('view') === 'completed' ? 'completed' : 'active',
            'documentsCount' => $dashboardData['documentsCount'],
            'relativesCount' => $dashboardData['relativesCount'],
            'relativesSummary' => $dashboardData['relativesSummary'],
            'eligibleBeneficiaries' => $dashboardData['eligibleBeneficiaries'],
            'bookingPenalty' => $dashboardData['bookingPenalty'],
            'appointments' => $dashboardData['appointments'],
            'promotions' => $dashboardData['promotions'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildCustomRolePayload(Role $role, User $user): array
    {
        $modules = $role->modules()
            ->orderBy('display_name')
            ->get(['modules.id', 'modules.name', 'modules.display_name', 'modules.description', 'modules.type'])
            ->map(fn (Module $module): array => [
                'id' => $module->id,
                'name' => $module->name,
                'displayName' => $module->display_name ?? ucfirst($module->name),
                'description' => $module->description,
                'type' => $module->type?->value,
                'href' => '/dashboard/'.$role->slug.'/'.$module->name,
            ])
            ->values()
            ->all();

        $permissionsCount = DB::table('roles_modules_permissions')
            ->where('role_id', $role->id)
            ->count();

        return [
            'role' => [
                'id' => $role->id,
                'name' => $role->name,
                'slug' => $role->slug,
                'color_class' => $role->color_class,
                'text_class' => $role->text_class,
            ],
            'stats' => [
                'assignedModulesCount' => count($modules),
                'assignedPermissionsCount' => $permissionsCount,
                'accountStatusLabel' => $user->status?->label() ?? 'Activo',
            ],
            'assignedModules' => $modules,
        ];
    }

    private function resolveDashboardMode(string $roleSlug): string
    {
        if (in_array($roleSlug, self::ADMIN_ROLE_SLUGS, true)) {
            return 'admin';
        }

        if (in_array($roleSlug, self::CLINICAL_ROLE_SLUGS, true)) {
            return 'clinical';
        }

        return 'patient';
    }

    /**
     * @return array<string, mixed>
     */
    private function buildAdminPayload(): array
    {
        $totalUsers = User::query()->count();
        $activeUsers = User::query()->where('status', UserStatus::Active)->count();
        $totalRoles = Role::query()->count();
        $totalModules = Module::query()->count();
        $geoCounts = $this->geoCache->geoCounts();
        $totalStates = $geoCounts['totalStates'];
        $totalMunicipalities = $geoCounts['totalMunicipalities'];

        $totalAuditLogs = 0;
        $todayAuditLogs = 0;
        $recentAuditLogs = [];

        if (Schema::hasTable('audit_logs')) {
            $totalAuditLogs = DB::table('audit_logs')->count();
            $todayAuditLogs = DB::table('audit_logs')
                ->where('performed_at', '>=', now()->startOfDay())
                ->count();

            $recentAuditLogs = DB::table('audit_logs')
                ->leftJoin('users', 'users.id', '=', 'audit_logs.user_id')
                ->select([
                    'audit_logs.id',
                    'audit_logs.action',
                    'audit_logs.target_resource',
                    'audit_logs.ip_address',
                    'audit_logs.performed_at',
                    'users.name as user_name',
                ])
                ->orderByDesc('audit_logs.performed_at')
                ->orderByDesc('audit_logs.id')
                ->limit(5)
                ->get()
                ->map(fn (object $log): array => [
                    'id' => (int) $log->id,
                    'action' => (string) $log->action,
                    'targetResource' => (string) $log->target_resource,
                    'userName' => $log->user_name ? (string) $log->user_name : 'Sistema',
                    'ipAddress' => $log->ip_address ? (string) $log->ip_address : null,
                    'performedAt' => $log->performed_at
                        ? Carbon::parse((string) $log->performed_at)->diffForHumans()
                        : null,
                ])
                ->all();
        }

        $recentUsers = User::query()
            ->with(['roles:id,slug,name,color_class,text_class,icon_svg'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(6)
            ->get()
            ->map(fn (User $item): array => [
                'id' => $item->id,
                'name' => $item->name,
                'email' => $item->email,
                'status' => $item->status?->value,
                'statusLabel' => $item->status?->label(),
                'statusColorClass' => $item->status?->colorClass(),
                'roles' => $item->roles->map(fn (Role $role): array => [
                    'slug' => $role->slug,
                    'name' => $role->name,
                    'color_class' => $role->color_class,
                    'text_class' => $role->text_class,
                    'icon_svg' => $role->icon_svg,
                ])->values()->all(),
                'createdAt' => $item->created_at?->diffForHumans(),
            ])
            ->all();

        return [
            'dashboardMode' => 'admin',
            'metrics' => [
                'totalUsers' => $totalUsers,
                'activeUsers' => $activeUsers,
                'totalRoles' => $totalRoles,
                'totalModules' => $totalModules,
                'totalStates' => $totalStates,
                'totalMunicipalities' => $totalMunicipalities,
                'totalAuditLogs' => $totalAuditLogs,
                'todayAuditLogs' => $todayAuditLogs,
            ],
            'recentUsers' => $recentUsers,
            'recentAuditLogs' => $recentAuditLogs,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildClinicalPayload(User $user): array
    {
        $patientsQuery = User::query()->whereHas('roles', fn ($q) => $q->where('slug', 'paciente'));

        $totalPatients = (clone $patientsQuery)->count();
        $activePatients = (clone $patientsQuery)
            ->where('status', UserStatus::Active)
            ->count();

        $totalProfiles = UsersProfile::query()->count();
        $profilesWithLocation = UsersProfile::query()
            ->whereNotNull('state_id')
            ->count();
        $geoCounts = $this->geoCache->geoCounts();
        $activeStates = $geoCounts['activeStates'];
        $activeMunicipalities = $geoCounts['activeMunicipalities'];

        $ownProfile = $user->usersProfile()->with(['state:id,name', 'municipality:id,name'])->first();
        [$ownProfileCompletion] = $this->calculateProfileCompletion($ownProfile);

        $recentPatients = (clone $patientsQuery)
            ->with([
                'usersProfile' => fn ($q) => $q->with(['state:id,name', 'municipality:id,name'])->limit(1),
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(6)
            ->get()
            ->map(function (User $patient): array {
                /** @var UsersProfile|null $profile */
                $profile = $patient->usersProfile->first();
                [$completion] = $this->calculateProfileCompletion($profile);

                $location = collect([
                    $profile?->municipality?->name,
                    $profile?->state?->name,
                ])->filter()->implode(', ');

                return [
                    'id' => $patient->id,
                    'name' => $patient->name,
                    'email' => $patient->email,
                    'status' => $patient->status?->value,
                    'statusLabel' => $patient->status?->label(),
                    'statusColorClass' => $patient->status?->colorClass(),
                    'location' => $location !== '' ? $location : null,
                    'profileCompletion' => $completion,
                    'createdAt' => $patient->created_at?->diffForHumans(),
                ];
            })
            ->all();

        return [
            'dashboardMode' => 'clinical',
            'clinicalMetrics' => [
                'totalPatients' => $totalPatients,
                'activePatients' => $activePatients,
                'totalProfiles' => $totalProfiles,
                'profilesWithLocation' => $profilesWithLocation,
                'activeStates' => $activeStates,
                'activeMunicipalities' => $activeMunicipalities,
                'ownProfileCompletion' => $ownProfileCompletion,
            ],
            'recentPatients' => $recentPatients,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildPatientPayload(User $user): array
    {
        /** @var UsersProfile|null $profile */
        $profile = $user->usersProfile()
            ->with(['state:id,name', 'municipality:id,name'])
            ->first();

        [$profileCompletion, $missingFields] = $this->calculateProfileCompletion($profile);

        $document = $profile && $profile->dni
            ? trim(($profile->nacionality?->value ?? '').'-'.$profile->dni, '-')
            : null;

        $location = collect([
            $profile?->municipality?->name,
            $profile?->state?->name,
        ])->filter()->implode(', ');

        $passkeysCount = Schema::hasTable('passkeys')
            ? $user->passkeys()->count()
            : 0;

        return [
            'dashboardMode' => 'patient',
            'patientSummary' => [
                'statusLabel' => $user->status?->label() ?? 'Activo',
                'statusColorClass' => $user->status?->colorClass() ?? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300',
                'emailVerified' => $user->email_verified_at !== null,
                'twoFactorEnabled' => $user->two_factor_confirmed_at !== null,
                'passkeysCount' => $passkeysCount,
                'profileCompletion' => $profileCompletion,
                'missingFields' => $missingFields,
                'memberSince' => $user->created_at?->translatedFormat('d M Y'),
                'profile' => $profile ? [
                    'fullName' => trim($profile->first_name.' '.$profile->last_name),
                    'document' => $document,
                    'birthDate' => $profile->birth_date?->format('d/m/Y'),
                    'gender' => $profile->gender?->value,
                    'phoneMobile' => $profile->phone_mobile,
                    'location' => $location !== '' ? $location : null,
                    'address' => $profile->address,
                ] : null,
            ],
        ];
    }

    /**
     * @return array{0: int, 1: list<string>}
     */
    private function calculateProfileCompletion(?UsersProfile $profile): array
    {
        $fields = [
            'first_name' => 'Nombre',
            'last_name' => 'Apellido',
            'dni' => 'Documento de identidad',
            'birth_date' => 'Fecha de nacimiento',
            'gender' => 'Género',
            'phone_mobile' => 'Teléfono móvil',
            'state_id' => 'Estado',
            'municipality_id' => 'Municipio',
            'address' => 'Dirección',
        ];

        if ($profile === null) {
            return [0, array_values($fields)];
        }

        $filled = 0;
        $missing = [];

        foreach ($fields as $attribute => $label) {
            $value = $profile->{$attribute};

            if ($value !== null && $value !== '') {
                $filled++;
            } else {
                $missing[] = $label;
            }
        }

        $percentage = (int) round(($filled / count($fields)) * 100);

        return [$percentage, $missing];
    }
}
