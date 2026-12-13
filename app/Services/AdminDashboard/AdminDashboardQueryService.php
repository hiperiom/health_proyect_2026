<?php

namespace App\Services\AdminDashboard;

use App\Contracts\AdminDashboardQueryServiceInterface;
use App\Enums\ClinicalEpisodeStatus;
use App\Enums\ClinicalEpisodeType;
use App\Enums\UserStatus;
use App\Models\Ambulatory;
use App\Models\AppointmentBooking;
use App\Models\AssistanceStaff;
use App\Models\ClinicalEpisode;
use App\Models\ConsultingRoom;
use App\Models\Doctor;
use App\Models\HealthCenter;
use App\Models\MedicalRecord;
use App\Models\MedicalSpecialty;
use App\Models\Nurse;
use App\Models\Role;
use App\Models\StaffShift;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Schema;

class AdminDashboardQueryService implements AdminDashboardQueryServiceInterface
{
    /**
     * System-governance modules reserved exclusively for Superusuario.
     *
     * @var list<string>
     */
    public const SUPERUSER_ONLY_MODULES = [
        'roles',
        'permissions',
        'modules',
        'audit-logs',
        'states',
        'municipalities',
        'parishes',
    ];

    /**
     * Operational quick-access modules relevant to an institutional Administrator.
     *
     * @var array<string, array{title: string, description: string, category: string}>
     */
    private const OPERATIONAL_SHORTCUTS = [
        'health-centers' => [
            'title' => 'Centros de Salud',
            'description' => 'Administra hospitales, clínicas y redes institucionales',
            'category' => 'Infraestructura',
        ],
        'ambulatories' => [
            'title' => 'Sucursales',
            'description' => 'Controla sedes operativas, mapa y estado activo',
            'category' => 'Infraestructura',
        ],
        'consulting-rooms' => [
            'title' => 'Consultorios',
            'description' => 'Disponibilidad física por piso y ala para agendas',
            'category' => 'Infraestructura',
        ],
        'doctors' => [
            'title' => 'Doctores',
            'description' => 'Plantilla médica, especialidades y credenciales',
            'category' => 'Equipo de Salud',
        ],
        'nurses' => [
            'title' => 'Enfermería',
            'description' => 'Personal de enfermería, turnos y áreas clínicas',
            'category' => 'Equipo de Salud',
        ],
        'assistance-staff' => [
            'title' => 'Personal Asistencial',
            'description' => 'Admisiones, recepción y logística hospitalaria',
            'category' => 'Equipo de Salud',
        ],
        'appointment-organizer' => [
            'title' => 'Organizador de Citas',
            'description' => 'Planificación de bloques, cupos y consulta de días no laborables',
            'category' => 'Operación Clínica',
        ],
        'staff-shifts' => [
            'title' => 'Guardias Asistenciales',
            'description' => 'Cobertura de turnos y relevos SBAR de guardia',
            'category' => 'Operación Clínica',
        ],
        'medical-records' => [
            'title' => 'Historias Médicas',
            'description' => 'Seguimiento de HCE, emergencias y consultas',
            'category' => 'Operación Clínica',
        ],
        'users' => [
            'title' => 'Usuarios Operativos',
            'description' => 'Alta y activación de cuentas de personal y pacientes',
            'category' => 'Equipo de Salud',
        ],
        'icd11' => [
            'title' => 'Catálogo CIE-11',
            'description' => 'Consulta clínica híbrida de diagnósticos OMS',
            'category' => 'Operación Clínica',
        ],
    ];

    /**
     * {@inheritDoc}
     */
    public function getDashboardData(User $user, array $filters = []): array
    {
        $range = in_array($filters['range'] ?? '7d', ['today', '7d', '30d'], true)
            ? (string) ($filters['range'] ?? '7d')
            : '7d';

        $healthCenterId = isset($filters['health_center_id']) && is_int($filters['health_center_id']) && $filters['health_center_id'] > 0
            ? $filters['health_center_id']
            : null;

        $rangeStart = match ($range) {
            'today' => now()->startOfDay(),
            '30d' => now()->subDays(29)->startOfDay(),
            default => now()->subDays(6)->startOfDay(),
        };

        $healthCenters = $this->loadHealthCenters();
        $selectedCenter = $healthCenterId !== null
            ? collect($healthCenters)->firstWhere('id', $healthCenterId)
            : null;

        // If a filter ID does not exist, reset cleanly.
        if ($healthCenterId !== null && $selectedCenter === null) {
            $healthCenterId = null;
        }

        $branches = $this->loadBranches($healthCenterId);
        $branchIds = collect($branches)->pluck('id')->all();

        $infrastructure = $this->buildInfrastructureMetrics($healthCenters, $branches);
        $workforce = $this->buildWorkforceMetrics();
        $clinicalOps = $this->buildClinicalOperationMetrics($rangeStart, $branchIds, $healthCenterId !== null);
        $operationalUsers = $this->buildOperationalUsers($rangeStart);
        $upcomingAppointments = $this->loadRecentAppointments($rangeStart);
        $activeShifts = $this->loadActiveShifts();
        $specialtyCoverage = $this->loadSpecialtyCoverage();
        $alerts = $this->buildOperationalAlerts(
            $infrastructure,
            $clinicalOps,
            $operationalUsers,
            $specialtyCoverage,
            $branches,
        );
        $shortcuts = $this->buildOperationalShortcuts($user);

        return [
            'filters' => [
                'health_center_id' => $healthCenterId,
                'range' => $range,
            ],
            'healthCenterOptions' => collect($healthCenters)
                ->map(fn (array $center): array => [
                    'id' => $center['id'],
                    'name' => $center['name'],
                    'center_type_label' => $center['center_type_label'],
                ])
                ->values()
                ->all(),
            'kpis' => [
                'active_branches' => $infrastructure['active_branches'],
                'total_branches' => $infrastructure['total_branches'],
                'active_health_centers' => $infrastructure['active_health_centers'],
                'total_health_centers' => $infrastructure['total_health_centers'],
                'active_consulting_rooms' => $infrastructure['active_consulting_rooms'],
                'total_consulting_rooms' => $infrastructure['total_consulting_rooms'],
                'total_clinical_staff' => $workforce['total_clinical_staff'],
                'active_clinical_staff' => $workforce['active_clinical_staff'],
                'appointments_in_range' => $clinicalOps['appointments_in_range'],
                'appointments_today' => $clinicalOps['appointments_today'],
                'open_emergencies' => $clinicalOps['open_emergencies'],
                'open_episodes' => $clinicalOps['open_episodes'],
                'operational_users_total' => $operationalUsers['total'],
                'operational_users_active' => $operationalUsers['active'],
                'operational_users_pending' => $operationalUsers['pending'],
                'active_shifts_today' => $clinicalOps['active_shifts_today'],
            ],
            'infrastructure' => $infrastructure,
            'workforce' => $workforce,
            'clinicalOps' => $clinicalOps,
            'branches' => $branches,
            'upcomingAppointments' => $upcomingAppointments,
            'activeShifts' => $activeShifts,
            'specialtyCoverage' => $specialtyCoverage,
            'recentOperationalUsers' => $operationalUsers['recent'],
            'alerts' => $alerts,
            'shortcuts' => $shortcuts,
            'scopeNotice' => [
                'role_label' => ($user->activeRole ?? $user->primaryRole())?->name ?? 'Administrador',
                'is_superuser' => ($user->activeRole ?? $user->primaryRole())?->slug === Role::SUPERUSER_SLUG,
                'excluded_governance' => ['Roles', 'Permisos', 'Módulos del sistema', 'Auditoría técnica', 'Cuentas Superusuario'],
            ],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function loadHealthCenters(): array
    {
        if (! Schema::hasTable('health_centers')) {
            return [];
        }

        return HealthCenter::query()
            ->withCount('branches')
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get()
            ->map(fn (HealthCenter $center): array => [
                'id' => $center->id,
                'name' => $center->name,
                'center_type' => $center->center_type,
                'center_type_label' => $center->center_type_label,
                'phone' => $center->phone,
                'email' => $center->email,
                'is_active' => $center->is_active,
                'branches_count' => (int) ($center->branches_count ?? 0),
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function loadBranches(?int $healthCenterId): array
    {
        if (! Schema::hasTable('ambulatories')) {
            return [];
        }

        $openEpisodesByBranch = [];

        if (Schema::hasTable('clinical_episodes')) {
            $openEpisodesByBranch = ClinicalEpisode::query()
                ->whereIn('status', [
                    ClinicalEpisodeStatus::Open->value,
                    ClinicalEpisodeStatus::InFollowup->value,
                    ClinicalEpisodeStatus::Referred->value,
                ])
                ->whereNotNull('ambulatory_id')
                ->selectRaw('ambulatory_id, COUNT(*) as total')
                ->groupBy('ambulatory_id')
                ->pluck('total', 'ambulatory_id')
                ->map(fn (mixed $v): int => (int) $v)
                ->all();
        }

        return Ambulatory::query()
            ->with('healthCenter:id,name,center_type')
            ->when(
                $healthCenterId !== null,
                fn ($q) => $q->where('health_center_id', $healthCenterId)
            )
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get()
            ->map(fn (Ambulatory $branch): array => [
                'id' => $branch->id,
                'name' => $branch->name,
                'description' => $branch->description,
                'health_center_id' => $branch->health_center_id,
                'health_center_name' => $branch->healthCenter?->name,
                'health_center_type' => $branch->healthCenter?->center_type_label,
                'google_maps_url' => $branch->google_maps_url,
                'is_active' => $branch->is_active,
                'open_episodes_count' => $openEpisodesByBranch[$branch->id] ?? 0,
            ])
            ->values()
            ->all();
    }

    /**
     * @param  list<array<string, mixed>>  $healthCenters
     * @param  list<array<string, mixed>>  $branches
     * @return array<string, int>
     */
    private function buildInfrastructureMetrics(array $healthCenters, array $branches): array
    {
        $totalConsultingRooms = Schema::hasTable('consulting_rooms')
            ? ConsultingRoom::query()->count()
            : 0;
        $activeConsultingRooms = Schema::hasTable('consulting_rooms')
            ? ConsultingRoom::query()->where('is_active', true)->count()
            : 0;

        $totalMedicalRecords = Schema::hasTable('medical_records')
            ? MedicalRecord::query()->count()
            : 0;

        return [
            'total_health_centers' => count($healthCenters),
            'active_health_centers' => collect($healthCenters)->where('is_active', true)->count(),
            'total_branches' => count($branches),
            'active_branches' => collect($branches)->where('is_active', true)->count(),
            'independent_branches' => collect($branches)->whereNull('health_center_id')->count(),
            'total_consulting_rooms' => $totalConsultingRooms,
            'active_consulting_rooms' => $activeConsultingRooms,
            'inactive_consulting_rooms' => max(0, $totalConsultingRooms - $activeConsultingRooms),
            'total_medical_records' => $totalMedicalRecords,
        ];
    }

    /**
     * @return array<string, int>
     */
    private function buildWorkforceMetrics(): array
    {
        $doctorsTotal = Schema::hasTable('doctors') ? Doctor::query()->count() : 0;
        $doctorsActive = Schema::hasTable('doctors') ? Doctor::query()->where('is_active', true)->count() : 0;

        $nursesTotal = Schema::hasTable('nurses') ? Nurse::query()->count() : 0;
        $nursesActive = Schema::hasTable('nurses') ? Nurse::query()->where('is_active', true)->count() : 0;

        $assistanceTotal = Schema::hasTable('assistance_staff') ? AssistanceStaff::query()->count() : 0;
        $assistanceActive = Schema::hasTable('assistance_staff') ? AssistanceStaff::query()->where('is_active', true)->count() : 0;

        $specialtiesTotal = Schema::hasTable('medical_specialties') ? MedicalSpecialty::query()->count() : 0;

        return [
            'doctors_total' => $doctorsTotal,
            'doctors_active' => $doctorsActive,
            'nurses_total' => $nursesTotal,
            'nurses_active' => $nursesActive,
            'assistance_total' => $assistanceTotal,
            'assistance_active' => $assistanceActive,
            'specialties_total' => $specialtiesTotal,
            'total_clinical_staff' => $doctorsTotal + $nursesTotal + $assistanceTotal,
            'active_clinical_staff' => $doctorsActive + $nursesActive + $assistanceActive,
        ];
    }

    /**
     * @param  list<int>  $branchIds
     * @return array<string, int>
     */
    private function buildClinicalOperationMetrics(CarbonInterface $rangeStart, array $branchIds, bool $filteredByCenter): array
    {
        $appointmentsToday = 0;
        $appointmentsInRange = 0;
        $appointmentsConfirmed = 0;
        $appointmentsPending = 0;

        if (Schema::hasTable('appointment_bookings')) {
            $appointmentsToday = AppointmentBooking::query()
                ->whereDate('appointment_date', now()->toDateString())
                ->count();

            $rangeQuery = AppointmentBooking::query()
                ->whereDate('appointment_date', '>=', $rangeStart->toDateString());

            $appointmentsInRange = (clone $rangeQuery)->count();
            $appointmentsConfirmed = (clone $rangeQuery)
                ->whereIn('status', ['confirmed', 'completed'])
                ->count();
            $appointmentsPending = (clone $rangeQuery)
                ->whereIn('status', ['pending', 'scheduled'])
                ->count();
        }

        $openEpisodes = 0;
        $openEmergencies = 0;
        $openConsultations = 0;
        $referredEpisodes = 0;

        if (Schema::hasTable('clinical_episodes')) {
            $openStatuses = [
                ClinicalEpisodeStatus::Open->value,
                ClinicalEpisodeStatus::InFollowup->value,
                ClinicalEpisodeStatus::Referred->value,
            ];

            $episodeQuery = ClinicalEpisode::query()->whereIn('status', $openStatuses);

            if ($filteredByCenter) {
                $episodeQuery->whereIn('ambulatory_id', $branchIds === [] ? [-1] : $branchIds);
            }

            $openEpisodes = (clone $episodeQuery)->count();
            $openEmergencies = (clone $episodeQuery)
                ->where('episode_type', ClinicalEpisodeType::Emergency->value)
                ->count();
            $openConsultations = (clone $episodeQuery)
                ->where('episode_type', ClinicalEpisodeType::OutpatientConsultation->value)
                ->count();
            $referredEpisodes = (clone $episodeQuery)
                ->where('status', ClinicalEpisodeStatus::Referred->value)
                ->count();
        }

        $activeShiftsToday = 0;
        $scheduledShiftsToday = 0;

        if (Schema::hasTable('staff_shifts')) {
            $activeShiftsToday = StaffShift::query()
                ->whereDate('shift_date', now()->toDateString())
                ->whereIn('status', ['active', 'in_progress'])
                ->count();

            $scheduledShiftsToday = StaffShift::query()
                ->whereDate('shift_date', now()->toDateString())
                ->where('status', 'scheduled')
                ->count();
        }

        return [
            'appointments_today' => $appointmentsToday,
            'appointments_in_range' => $appointmentsInRange,
            'appointments_confirmed' => $appointmentsConfirmed,
            'appointments_pending' => $appointmentsPending,
            'open_episodes' => $openEpisodes,
            'open_emergencies' => $openEmergencies,
            'open_consultations' => $openConsultations,
            'referred_episodes' => $referredEpisodes,
            'active_shifts_today' => $activeShiftsToday,
            'scheduled_shifts_today' => $scheduledShiftsToday,
        ];
    }

    /**
     * Load operational user metrics strictly EXCLUDING superusuario accounts.
     *
     * @return array{total: int, active: int, pending: int, patients: int, recent: list<array<string, mixed>>}
     */
    private function buildOperationalUsers(CarbonInterface $rangeStart): array
    {
        $baseQuery = User::query()
            ->whereDoesntHave('roles', fn ($q) => $q->where('slug', Role::SUPERUSER_SLUG));

        $total = (clone $baseQuery)->count();
        $active = (clone $baseQuery)->where('status', UserStatus::Active)->count();
        $pending = (clone $baseQuery)->where('status', '!=', UserStatus::Active)->count();
        $patients = (clone $baseQuery)
            ->whereHas('roles', fn ($q) => $q->where('slug', 'paciente'))
            ->count();

        $recent = (clone $baseQuery)
            ->with(['roles' => fn ($q) => $q
                ->where('slug', '!=', Role::SUPERUSER_SLUG)
                ->select(['roles.id', 'roles.slug', 'roles.name', 'roles.color_class', 'roles.text_class']),
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(6)
            ->get()
            ->map(fn (User $account): array => [
                'id' => $account->id,
                'name' => $account->name,
                'email' => $account->email,
                'status' => $account->status?->value,
                'status_label' => $account->status?->label() ?? 'Activo',
                'is_recent_in_range' => $account->created_at !== null && $account->created_at->gte($rangeStart),
                'roles' => $account->roles->map(fn (Role $r): array => [
                    'slug' => $r->slug,
                    'name' => $r->name,
                ])->values()->all(),
                'created_at_human' => $account->created_at?->diffForHumans() ?? '—',
            ])
            ->values()
            ->all();

        return [
            'total' => $total,
            'active' => $active,
            'pending' => $pending,
            'patients' => $patients,
            'recent' => $recent,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function loadRecentAppointments(CarbonInterface $rangeStart): array
    {
        if (! Schema::hasTable('appointment_bookings')) {
            return [];
        }

        return AppointmentBooking::query()
            ->with(['patient:id,name'])
            ->whereDate('appointment_date', '>=', $rangeStart->toDateString())
            ->orderBy('appointment_date')
            ->orderBy('appointment_time')
            ->limit(6)
            ->get()
            ->map(fn (AppointmentBooking $booking): array => [
                'id' => $booking->id,
                'code' => $booking->code,
                'patient_name' => $booking->patient?->name ?? 'Paciente',
                'specialty_name' => $booking->specialty_name ?? 'Medicina General',
                'doctor_name' => $booking->doctor_name ?? 'Por asignar',
                'outpatient_center' => $booking->outpatient_center ?? 'Sede principal',
                'appointment_date' => $booking->appointment_date?->format('d/m/Y') ?? '—',
                'appointment_time' => $booking->appointment_time ?? '—',
                'status' => $booking->status ?? 'confirmed',
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function loadActiveShifts(): array
    {
        if (! Schema::hasTable('staff_shifts')) {
            return [];
        }

        return StaffShift::query()
            ->orderByDesc('shift_date')
            ->orderBy('start_time')
            ->limit(5)
            ->get()
            ->map(fn (StaffShift $shift): array => [
                'id' => $shift->id,
                'code' => $shift->code,
                'staff_name' => $shift->staff_name,
                'staff_category' => $shift->staff_category,
                'role_label' => $shift->role_label,
                'service_area' => $shift->service_area,
                'shift_type' => $shift->shift_type,
                'shift_date' => $shift->shift_date?->format('d/m/Y') ?? '—',
                'time_window' => trim(($shift->start_time ?? '').' – '.($shift->end_time ?? ''), ' –'),
                'status' => $shift->status,
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<array{id: int, name: string, doctors_count: int}>
     */
    private function loadSpecialtyCoverage(): array
    {
        if (! Schema::hasTable('medical_specialties')) {
            return [];
        }

        $hasPivot = Schema::hasTable('doctor_medical_specialty');

        $query = MedicalSpecialty::query()->orderBy('name')->limit(8);

        if ($hasPivot) {
            $query->withCount(['doctors' => fn ($q) => $q->where('is_active', true)]);
        }

        return $query->get()
            ->map(fn (MedicalSpecialty $spec): array => [
                'id' => $spec->id,
                'name' => $spec->name,
                'doctors_count' => $hasPivot ? (int) ($spec->doctors_count ?? 0) : 0,
            ])
            ->sortByDesc('doctors_count')
            ->values()
            ->all();
    }

    /**
     * @param  array<string, int>  $infrastructure
     * @param  array<string, int>  $clinicalOps
     * @param  array<string, mixed>  $operationalUsers
     * @param  list<array{id: int, name: string, doctors_count: int}>  $specialtyCoverage
     * @param  list<array<string, mixed>>  $branches
     * @return list<array{id: string, severity: string, title: string, detail: string, href: string, action_label: string}>
     */
    private function buildOperationalAlerts(
        array $infrastructure,
        array $clinicalOps,
        array $operationalUsers,
        array $specialtyCoverage,
        array $branches,
    ): array {
        $alerts = [];

        if ($clinicalOps['open_emergencies'] > 0) {
            $alerts[] = [
                'id' => 'open-emergencies',
                'severity' => 'critical',
                'title' => sprintf('%d emergencia(s) clínica(s) activa(s)', $clinicalOps['open_emergencies']),
                'detail' => 'Existen episodios de emergencia abiertos o en seguimiento que requieren monitoreo de egreso o referencia.',
                'href' => '/medical-records',
                'action_label' => 'Revisar HCE',
            ];
        }

        if ($infrastructure['inactive_consulting_rooms'] > 0) {
            $alerts[] = [
                'id' => 'inactive-rooms',
                'severity' => 'warning',
                'title' => sprintf('%d consultorio(s) inactivo(s)', $infrastructure['inactive_consulting_rooms']),
                'detail' => 'Estos espacios no aparecen disponibles para el Organizador de Citas hasta ser reactivados.',
                'href' => '/consulting-rooms',
                'action_label' => 'Gestionar consultorios',
            ];
        }

        $inactiveBranches = collect($branches)->where('is_active', false)->count();
        if ($inactiveBranches > 0) {
            $alerts[] = [
                'id' => 'inactive-branches',
                'severity' => 'warning',
                'title' => sprintf('%d sucursal(es) desactivada(s)', $inactiveBranches),
                'detail' => 'Verifica el estado operativo de tus sedes o su vinculación a un Centro de Salud.',
                'href' => '/ambulatories',
                'action_label' => 'Ver sucursales',
            ];
        }

        if (($operationalUsers['pending'] ?? 0) > 0) {
            $alerts[] = [
                'id' => 'pending-users',
                'severity' => 'info',
                'title' => sprintf('%d cuenta(s) operativa(s) no activa(s)', (int) $operationalUsers['pending']),
                'detail' => 'Cuentas de personal o pacientes pendientes o inactivas (excluyendo cuentas de Superusuario).',
                'href' => '/users',
                'action_label' => 'Revisar usuarios',
            ];
        }

        $uncoveredSpecialties = collect($specialtyCoverage)->where('doctors_count', 0)->count();
        if ($uncoveredSpecialties > 0) {
            $alerts[] = [
                'id' => 'uncovered-specialties',
                'severity' => 'info',
                'title' => sprintf('%d especialidad(es) sin médicos activos asignados', $uncoveredSpecialties),
                'detail' => 'Asigna especialistas para habilitar agendas y derivaciones clínicas en esas áreas.',
                'href' => '/doctors',
                'action_label' => 'Asignar doctores',
            ];
        }

        return $alerts;
    }

    /**
     * Build quick operational shortcuts strictly excluding Superusuario-only governance modules.
     *
     * @return list<array{slug: string, title: string, description: string, category: string, href: string}>
     */
    private function buildOperationalShortcuts(User $user): array
    {
        $activeRole = $user->activeRole ?? $user->primaryRole();
        $isSuperuser = $activeRole?->slug === Role::SUPERUSER_SLUG;

        $allowedModules = $isSuperuser
            ? array_keys(self::OPERATIONAL_SHORTCUTS)
            : ($activeRole?->modules()->pluck('name')->all() ?? []);

        $shortcuts = [];

        foreach (self::OPERATIONAL_SHORTCUTS as $slug => $meta) {
            if (in_array($slug, self::SUPERUSER_ONLY_MODULES, true)) {
                continue;
            }

            if (! in_array($slug, $allowedModules, true)) {
                continue;
            }

            $shortcuts[] = [
                'slug' => $slug,
                'title' => $meta['title'],
                'description' => $meta['description'],
                'category' => $meta['category'],
                'href' => '/'.$slug,
            ];
        }

        return $shortcuts;
    }
}
