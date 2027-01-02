<?php

namespace App\Http\Middleware;

use App\Contracts\AppointmentNotificationServiceInterface;
use App\Contracts\RoleRedirectResolverInterface;
use App\Contracts\SystemParameterServiceInterface;
use App\Enums\ClinicalThemePreset;
use App\Models\Ambulatory;
use App\Models\HealthCenter;
use App\Models\HomeCareConversation;
use App\Models\Module;
use App\Models\PatientDocument;
use App\Models\PatientRelative;
use App\Models\Role;
use App\Models\User;
use App\Services\Sidebar\SidebarVisibilityService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    public function __construct(
        protected RoleRedirectResolverInterface $roleRedirect,
        protected SidebarVisibilityService $sidebarVisibility,
        protected SystemParameterServiceInterface $systemParameters,
        protected AppointmentNotificationServiceInterface $appointmentNotifications,
    ) {}

    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Locales the application supports. The first one is the
     * default; subsequent ones are fallbacks. Keep in sync with
     * the `LOCALES` array in `resources/js/composables/useI18n.ts`.
     *
     * @var list<string>
     */
    public const SUPPORTED_LOCALES = ['es', 'en'];

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-version
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Compute the list of module `name`s (e.g. `users`, `roles`, `modules`)
     * that the given user can see in the sidebar right now.
     *
     * The check is **strictly based on the user's active role**, not on
     * the full set of roles they happen to hold. This avoids the
     * "I have superusuario + paciente, I'm active as paciente, but
     * I still see every superusuario module" bug: the visible modules
     * are always the ones granted to the role the user is currently
     * acting as. Users with `superusuario` always get the full set,
     * because the active role short-circuits to `superusuario`.
     *
     * @return list<string>
     */
    private const SUPERUSER_ONLY_MODULES = [
        'roles',
        'permissions',
        'modules',
    ];

    private const ROLE_PREVIEW_ORDER = [
        'administrador',
        'doctor',
        'enfermeria',
        'asistencial',
        'paciente',
    ];

    private const CONSOLIDATED_INFRASTRUCTURE_MODULES = [
        'ambulatories',
        'hospital-rooms',
        'consulting-rooms',
    ];

    /**
     * @var array<string, list<string>>
     */
    private const ROLE_EXCLUDED_MODULES = [
        'doctor' => ['staff-attendance'],
    ];

    /**
     * @return list<string>
     */
    private function excludedModuleNamesForNonSuperuser(): array
    {
        return array_merge(
            self::SUPERUSER_ONLY_MODULES,
            self::CONSOLIDATED_INFRASTRUCTURE_MODULES,
        );
    }

    /**
     * @return list<string>
     */
    private function excludedModuleNamesForRole(?string $roleSlug): array
    {
        return array_values(array_unique(array_merge(
            $this->excludedModuleNamesForNonSuperuser(),
            $roleSlug !== null ? (self::ROLE_EXCLUDED_MODULES[$roleSlug] ?? []) : [],
        )));
    }

    private function accessibleModuleNames(User $user): array
    {
        if ($this->userIsSuperuser($user)) {
            return Module::query()
                ->whereNotIn('name', self::CONSOLIDATED_INFRASTRUCTURE_MODULES)
                ->pluck('name')
                ->all();
        }

        $activeRole = $user->activeRole ?? $user->primaryRole();

        if ($activeRole === null) {
            return [];
        }

        // System administration modules are strictly reserved to an active
        // superusuario; strip them for every other role even if assigned in DB.
        return $activeRole->modules()
            ->whereNotIn('name', $this->excludedModuleNamesForRole($activeRole->slug))
            ->pluck('name')
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Build menu preview definitions for all non-superuser roles so an active
     * superusuario can inspect each role's exact sidebar menu on demand.
     *
     * @return list<array{
     *     id: int,
     *     name: string,
     *     slug: string,
     *     homeUrl: string,
     *     accessibleModules: list<string>
     * }>
     */
    private function roleMenuPreviews(): array
    {
        if (! Schema::hasTable('roles') || ! Schema::hasTable('modules')) {
            return [];
        }

        $excludedModules = $this->excludedModuleNamesForNonSuperuser();

        return Role::query()
            ->where('slug', '!=', Role::SUPERUSER_SLUG)
            ->with([
                'modules' => static fn ($query) => $query
                    ->whereNotIn('name', $excludedModules)
                    ->select(['modules.id', 'modules.name']),
            ])
            ->get(['id', 'name', 'slug'])
            ->sortBy(static function (Role $role): array {
                $priority = array_search($role->slug, self::ROLE_PREVIEW_ORDER, true);

                return [
                    $priority === false ? count(self::ROLE_PREVIEW_ORDER) : $priority,
                    mb_strtolower($role->name),
                ];
            })
            ->values()
            ->map(function (Role $role): array {
                $roleExcluded = $this->excludedModuleNamesForRole($role->slug);

                return [
                    'id' => $role->id,
                    'name' => $role->name,
                    'slug' => $role->slug,
                    'homeUrl' => $this->roleRedirect->homeUrlForRoleSlug($role->slug),
                    'accessibleModules' => $role->modules
                        ->pluck('name')
                        ->map(static fn ($name): string => (string) $name)
                        ->reject(static fn (string $name): bool => in_array($name, $roleExcluded, true))
                        ->unique()
                        ->values()
                        ->all(),
                ];
            })
            ->all();
    }

    /**
     * Return the canonical `display_name` for every module the user
     * can access, keyed by the module's kebab/snake `name`.
     *
     * The sidebar reads this map as the **source of truth** for the
     * human-readable title shown next to each module icon.
     *
     * @param  list<string>  $accessible
     * @return array<string, string>
     */
    private function moduleDisplayNamesForUser(array $accessible): array
    {
        if ($accessible === []) {
            return [];
        }

        return Module::query()
            ->whereIn('name', $accessible)
            ->pluck('display_name', 'name')
            ->all();
    }

    /**
     * Return true if the user is currently acting as `superusuario`.
     */
    private function userIsSuperuser(User $user): bool
    {
        $activeRole = $user->activeRole ?? $user->primaryRole();

        return $activeRole?->slug === Role::SUPERUSER_SLUG;
    }

    /**
     * Return active health centers and branches selectable by the acting user.
     *
     * @return array<int, array{
     *     id: int,
     *     name: string,
     *     centerTypeLabel: string,
     *     branches: array<int, array{id: int, name: string}>
     * }>
     */
    private function availableFacilitiesForUser(?User $user, bool $isPatientRole, bool $hasFacilities): array
    {
        if ($user === null || $isPatientRole || ! $hasFacilities) {
            return [];
        }

        $activeRole = $user->activeRole ?? $user->primaryRole();
        $activeSlug = $activeRole?->slug;

        if ($activeSlug === 'doctor') {
            $doctor = $user->doctor()->where('is_active', true)->first() ?? $user->doctor()->first();

            if ($doctor !== null) {
                $assignedCenterIds = $doctor->healthCenters()
                    ->where('health_centers.is_active', true)
                    ->pluck('health_centers.id')
                    ->map(static fn ($id): int => (int) $id)
                    ->all();
                $assignedBranchIds = $doctor->ambulatories()
                    ->where('ambulatories.is_active', true)
                    ->pluck('ambulatories.id')
                    ->map(static fn ($id): int => (int) $id)
                    ->all();

                if ($assignedCenterIds === [] || $assignedBranchIds === []) {
                    return [];
                }

                return HealthCenter::query()
                    ->where('is_active', true)
                    ->whereIn('id', $assignedCenterIds)
                    ->whereHas('branches', fn ($q) => $q->where('is_active', true)->whereIn('id', $assignedBranchIds))
                    ->with([
                        'branches' => fn ($query) => $query
                            ->where('is_active', true)
                            ->whereIn('id', $assignedBranchIds)
                            ->orderBy('name')
                            ->select(['id', 'health_center_id', 'name']),
                    ])
                    ->orderBy('name')
                    ->get(['id', 'name', 'center_type'])
                    ->map(fn (HealthCenter $center): array => [
                        'id' => $center->id,
                        'name' => $center->name,
                        'centerTypeLabel' => $center->center_type_label,
                        'branches' => $center->branches->map(fn (Ambulatory $branch): array => [
                            'id' => $branch->id,
                            'name' => $branch->name,
                        ])->values()->all(),
                    ])
                    ->values()
                    ->all();
            }
        }

        if ($activeSlug === 'enfermeria' || $activeSlug === 'asistencial') {
            $scopedStaff = $activeSlug === 'enfermeria'
                ? ($user->nurse()->where('is_active', true)->first() ?? $user->nurse()->first())
                : ($user->assistanceStaff()->where('is_active', true)->first() ?? $user->assistanceStaff()->first());

            if ($scopedStaff !== null && $scopedStaff->hasAnyAssignedFacilities()) {
                $assignedCenterIds = $scopedStaff->healthCenters()
                    ->where('health_centers.is_active', true)
                    ->pluck('health_centers.id')
                    ->map(static fn ($id): int => (int) $id)
                    ->all();
                $hasAnyBranchAssignment = $scopedStaff->ambulatories()->exists();
                $assignedBranchIds = $hasAnyBranchAssignment
                    ? $scopedStaff->ambulatories()
                        ->where('ambulatories.is_active', true)
                        ->pluck('ambulatories.id')
                        ->map(static fn ($id): int => (int) $id)
                        ->all()
                    : [];

                if ($assignedCenterIds === []) {
                    return [];
                }

                return HealthCenter::query()
                    ->where('is_active', true)
                    ->whereIn('id', $assignedCenterIds)
                    ->when(
                        $hasAnyBranchAssignment,
                        static fn ($query) => $query->where(static function ($sub) use ($assignedBranchIds): void {
                            $sub->doesntHave('branches');
                            if ($assignedBranchIds !== []) {
                                $sub->orWhereHas('branches', fn ($b) => $b->where('is_active', true)->whereIn('id', $assignedBranchIds));
                            }
                        }),
                    )
                    ->with([
                        'branches' => fn ($query) => $query
                            ->where('is_active', true)
                            ->when(
                                $hasAnyBranchAssignment,
                                static fn ($b) => $b->whereIn('id', $assignedBranchIds === [] ? [-1] : $assignedBranchIds),
                            )
                            ->orderBy('name')
                            ->select(['id', 'health_center_id', 'name']),
                    ])
                    ->orderBy('name')
                    ->get(['id', 'name', 'center_type'])
                    ->map(fn (HealthCenter $center): array => [
                        'id' => $center->id,
                        'name' => $center->name,
                        'centerTypeLabel' => $center->center_type_label,
                        'branches' => $center->branches->map(fn (Ambulatory $branch): array => [
                            'id' => $branch->id,
                            'name' => $branch->name,
                        ])->values()->all(),
                    ])
                    ->values()
                    ->all();
            }
        }

        return HealthCenter::query()
            ->where('is_active', true)
            ->with([
                'branches' => fn ($query) => $query
                    ->where('is_active', true)
                    ->orderBy('name')
                    ->select(['id', 'health_center_id', 'name']),
            ])
            ->orderBy('name')
            ->get(['id', 'name', 'center_type'])
            ->map(fn (HealthCenter $center): array => [
                'id' => $center->id,
                'name' => $center->name,
                'centerTypeLabel' => $center->center_type_label,
                'branches' => $center->branches->map(fn (Ambulatory $branch): array => [
                    'id' => $branch->id,
                    'name' => $branch->name,
                ])->values()->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * Resolve the active locale for this request, honouring the
     * precedence:
     *   1. `locale` query / body parameter (set by the LocaleController
     *      just before redirecting).
     *   2. `locale` stored in the session (the user's last choice).
     *   3. `APP_LOCALE` from `.env`.
     *
     * Persists the resolved value back to the session so subsequent
     * requests keep it, and pushes it onto the Laravel `App` facade
     * so any `trans()` / `__()` call inside the request uses the same
     * language.
     */
    private function resolveLocale(Request $request): string
    {
        $default = config('app.locale', self::SUPPORTED_LOCALES[0]);

        $candidate = $request->input('locale')
            ?? ($request->hasSession() ? $request->session()->get('locale') : null)
            ?? $default;

        if (! in_array($candidate, self::SUPPORTED_LOCALES, true)) {
            $candidate = $default;
        }

        if (! in_array($candidate, self::SUPPORTED_LOCALES, true)) {
            $candidate = self::SUPPORTED_LOCALES[0];
        }

        if ($request->hasSession()) {
            $request->session()->put('locale', $candidate);
        }
        App::setLocale($candidate);

        return $candidate;
    }

    /**
     * Load every `lang/<locale>/*.php` file into a single
     * `{ [locale]: { ... } }` map, ready to ship to the frontend.
     *
     * Only loads files that exist on disk so a missing translation
     * directory does not 500 the whole request; the frontend just
     * shows English fallbacks.
     *
     * @return array<string, array<string, mixed>>
     */
    private function loadTranslations(): array
    {
        return Cache::remember(
            'i18n:translations:v1',
            now()->addHours(12),
            function (): array {
                $result = [];

                foreach (self::SUPPORTED_LOCALES as $locale) {
                    $base = lang_path($locale);

                    if (! File::isDirectory($base)) {
                        $result[$locale] = [];

                        continue;
                    }

                    $merged = [];
                    foreach (File::files($base) as $file) {
                        if ($file->getExtension() !== 'php') {
                            continue;
                        }
                        $values = require $file->getPathname();
                        if (is_array($values)) {
                            $merged = array_replace_recursive($merged, $values);
                        }
                    }

                    $result[$locale] = $merged;
                }

                return $result;
            },
        );
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        /** @var User|null $user */
        $user = $request->user();
        $user?->loadMissing(['activeRole', 'roles', 'activeHealthCenter', 'activeAmbulatory']);

        $activeRole = $user ? ($user->activeRole ?? $user->primaryRole()) : null;
        $isPatientRole = $activeRole?->slug === 'paciente';

        $hasFacilities = ! $isPatientRole
            && Schema::hasTable('health_centers')
            && HealthCenter::query()->where('is_active', true)->exists();

        $roles = $user?->selectableRoles()->map(fn (Role $role): array => [
            'id' => $role->id,
            'name' => $role->name,
            'slug' => $role->slug,
            'color_class' => $role->color_class,
            'text_class' => $role->text_class,
            'icon_svg' => $role->icon_svg,
        ])->values()->all() ?? [];

        $locale = $this->resolveLocale($request);
        $isSuperuser = $user ? $this->userIsSuperuser($user) : false;
        $accessibleModules = $user ? $this->accessibleModuleNames($user) : [];
        $moduleDisplayNames = $user ? $this->moduleDisplayNamesForUser($accessibleModules) : [];

        return [
            ...parent::share($request),
            'name' => $this->systemParameters->syncRuntimeAppName(),
            'branding' => $this->systemParameters->getBrandingPayload(),
            'features' => [
                'appointmentModalities' => $this->systemParameters->getEnabledAppointmentModalities(),
                'patientPromotionsEnabled' => $this->systemParameters->isPatientPromotionsEnabled(),
            ],
            'locale' => $locale,
            'translations' => Inertia::once(fn (): array => $this->loadTranslations()),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->primaryRole()?->slug,
                    'roleName' => $user->primaryRole()?->name,
                    'permissions' => $user->permissionSlugs(),
                ] : null,
                'roles' => $roles,
                'activeRole' => $user ? [
                    'id' => $user->active_role_id,
                    'name' => $user->activeRole?->name,
                    'slug' => $user->activeRole?->slug,
                ] : null,
                'activeFacility' => ! $isPatientRole
                    && $user
                    && $user->activeHealthCenter
                    && $user->activeHealthCenter->is_active ? [
                        'healthCenter' => [
                            'id' => $user->activeHealthCenter->id,
                            'name' => $user->activeHealthCenter->name,
                            'centerTypeLabel' => $user->activeHealthCenter->center_type_label,
                        ],
                        'branch' => $user->activeAmbulatory && $user->activeAmbulatory->is_active ? [
                            'id' => $user->activeAmbulatory->id,
                            'name' => $user->activeAmbulatory->name,
                        ] : null,
                    ] : null,
                'hasFacilities' => $hasFacilities,
                'availableFacilities' => $this->availableFacilitiesForUser($user, $isPatientRole, $hasFacilities),
                'hasMultipleRoles' => (bool) (count($roles) > 1),
                'isSuperuser' => $isSuperuser,
                'routeRoleSlug' => function () use ($request, $activeRole): ?string {
                    $routeRoleSlug = $request->attributes->get('route_role_slug');

                    return is_string($routeRoleSlug) && $routeRoleSlug !== ''
                        ? $routeRoleSlug
                        : $activeRole?->slug;
                },
                'isPreviewingRoleRoute' => fn (): bool => (bool) $request->attributes->get('route_role_is_preview', false),
                'homeUrl' => $user ? $this->roleRedirect->homeUrl($user) : route('dashboard', [], false),
                'accessibleModules' => $accessibleModules,
                'moduleDisplayNames' => $moduleDisplayNames,
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'sidebarHiddenItems' => fn (): array => $this->sidebarVisibility->getHiddenKeys(),
            'sidebarRolePreviews' => fn (): array => $isSuperuser ? $this->roleMenuPreviews() : [],
            'themeSettings' => $user
                ? ClinicalThemePreset::normalize($user->theme_settings)
                : ClinicalThemePreset::defaultPayload(),
            'patientNotifications' => $user !== null && $isPatientRole && Schema::hasTable('notifications')
                ? $this->appointmentNotifications->formatForUser($user)
                : null,
            'patientNavCounts' => $user !== null && (
                $isPatientRole
                || $request->is(
                    'patient-dashboard',
                    'patient-dashboard/*',
                    'dashboard/paciente',
                    'dashboard/paciente/*',
                    'dashboard/*/patient-dashboard',
                    'dashboard/*/patient-dashboard/*',
                )
            )
                ? fn (): array => [
                    'relativesCount' => Schema::hasTable('patient_relatives')
                        ? PatientRelative::query()->where('user_id', $user->id)->count()
                        : 0,
                    'documentsCount' => Schema::hasTable('patient_documents')
                        ? PatientDocument::query()->where('patient_user_id', $user->id)->count()
                        : 0,
                    'activeHomeCareCount' => Schema::hasTable('home_care_conversations')
                        ? HomeCareConversation::query()
                            ->where('patient_user_id', $user->id)
                            ->where('status', HomeCareConversation::STATUS_ACTIVE)
                            ->count()
                        : 0,
                ]
                : null,
        ];
    }
}
