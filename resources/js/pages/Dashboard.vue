<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    Activity,
    AlertCircle,
    ArrowUpRight,
    BedDouble,
    Blocks,
    BookOpenText,
    Building2,
    CalendarClock,
    CalendarDays,
    CalendarOff,
    CalendarPlus,
    CalendarSearch,
    ClipboardCheck,
    ClipboardList,
    ClipboardPlus,
    FileHeart,
    FileText,
    GitCommitVertical,
    HeartPulse,
    Home,
    Hospital,
    KeyRound,
    LayoutDashboard,
    LayoutGrid,
    Lock,
    Map,
    MapPin,
    Monitor,
    Palette,
    PawPrint,
    RefreshCw,
    Scan,
    Search,
    Shield,
    ShieldCheck,
    SlidersHorizontal,
    Smile,
    Stethoscope,
    Tag,
    Ticket,
    UserCheck,
    UserCog,
    Users,
    Video,
} from '@lucide/vue';
import type { Component } from 'vue';
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { useAppName } from '@/composables/useAppName';
import { getInitials } from '@/composables/useInitials';
import { useRoleRouting } from '@/composables/useRoleRouting';
import { resolveRoleBadgeClasses } from '@/lib/roleBadge';
import { dashboard } from '@/routes';
import { edit as editAppearance } from '@/routes/appearance';
import { edit as editProfile } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            {
                title: 'Panel Principal',
                href: dashboard().url,
            },
        ],
    }),
});

type DashboardMode = 'admin' | 'clinical' | 'patient';

type DashboardRole = {
    slug: string;
    name: string;
    color_class?: string | null;
    text_class?: string | null;
    icon_svg?: string | null;
};

type RecentUser = {
    id: number;
    name: string;
    email: string;
    status: string | null;
    statusLabel: string | null;
    statusColorClass: string | null;
    roles: DashboardRole[];
    createdAt: string | null;
};

type RecentAuditLog = {
    id: number;
    action: string;
    targetResource: string;
    userName: string;
    ipAddress: string | null;
    performedAt: string | null;
};

type AdminMetrics = {
    totalUsers: number;
    activeUsers: number;
    totalRoles: number;
    totalModules: number;
    totalStates: number;
    totalMunicipalities: number;
    totalAuditLogs: number;
    todayAuditLogs: number;
};

type ClinicalMetrics = {
    totalPatients: number;
    activePatients: number;
    totalProfiles: number;
    profilesWithLocation: number;
    activeStates: number;
    activeMunicipalities: number;
    ownProfileCompletion: number;
};

type RecentPatient = {
    id: number;
    name: string;
    email: string;
    status: string | null;
    statusLabel: string | null;
    statusColorClass: string | null;
    location: string | null;
    profileCompletion: number;
    createdAt: string | null;
};

type PatientSummary = {
    statusLabel: string;
    statusColorClass: string;
    emailVerified: boolean;
    twoFactorEnabled: boolean;
    passkeysCount: number;
    profileCompletion: number;
    missingFields: string[];
    memberSince: string | null;
    profile: {
        fullName: string;
        document: string | null;
        birthDate: string | null;
        gender: string | null;
        phoneMobile: string | null;
        location: string | null;
        address: string | null;
    } | null;
};

const props = withDefaults(
    defineProps<{
        dashboardMode?: DashboardMode;
        metrics?: AdminMetrics;
        recentUsers?: RecentUser[];
        recentAuditLogs?: RecentAuditLog[];
        clinicalMetrics?: ClinicalMetrics;
        recentPatients?: RecentPatient[];
        patientSummary?: PatientSummary | null;
    }>(),
    {
        dashboardMode: 'admin',
        metrics: () => ({
            totalUsers: 0,
            activeUsers: 0,
            totalRoles: 0,
            totalModules: 0,
            totalStates: 0,
            totalMunicipalities: 0,
            totalAuditLogs: 0,
            todayAuditLogs: 0,
        }),
        recentUsers: () => [],
        recentAuditLogs: () => [],
        clinicalMetrics: () => ({
            totalPatients: 0,
            activePatients: 0,
            totalProfiles: 0,
            profilesWithLocation: 0,
            activeStates: 0,
            activeMunicipalities: 0,
            ownProfileCompletion: 0,
        }),
        recentPatients: () => [],
        patientSummary: null,
    },
);

const page = usePage();
const { appName } = useAppName();
const { moduleUrl } = useRoleRouting();
const isRefreshing = ref(false);
const refreshError = ref<string | null>(null);

const authUser = computed(
    () =>
        (
            page.props.auth as
                { user?: { name?: string; email?: string } | null } | undefined
        )?.user,
);

const activeRoleName = computed(
    () =>
        (
            page.props.auth as
                { activeRole?: { name?: string | null } | null } | undefined
        )?.activeRole?.name ?? null,
);

const accessibleModules = computed<string[]>(
    () =>
        (page.props.auth as { accessibleModules?: string[] } | undefined)
            ?.accessibleModules ?? [],
);

const moduleDisplayNames = computed<Record<string, string>>(
    () =>
        (
            page.props.auth as
                { moduleDisplayNames?: Record<string, string> } | undefined
        )?.moduleDisplayNames ?? {},
);

const MODULE_ICONS: Record<string, Component> = {
    users: Users,
    roles: Shield,
    permissions: KeyRound,
    modules: Blocks,
    states: Map,
    municipalities: MapPin,
    parishes: MapPin,
    'audit-logs': ClipboardList,
    'medical-specialties': Stethoscope,
    doctors: UserCheck,
    nurses: Activity,
    'assistance-staff': ClipboardList,
    'doctor-directory': Stethoscope,
    'assistance-directory': CalendarSearch,
    'patient-tracking': Activity,
    'preconsultation-triage': ClipboardPlus,
    'patient-evolution': FileText,
    'clinical-timeline': GitCommitVertical,
    'interactive-anatomy': Scan,
    'waiting-room': Monitor,
    'patient-dashboard': LayoutGrid,
    'admin-dashboard': LayoutDashboard,
    'doctor-dashboard': Stethoscope,
    'nurse-dashboard': Activity,
    'assistance-dashboard': ClipboardList,
    'veterinary-dashboard': PawPrint,
    'dental-dashboard': Smile,
    'medical-consultation': ClipboardCheck,
    'general-search': Search,
    'digital-queue': Ticket,
    'home-care': Home,
    telemedicine: Video,
    'new-appointment': CalendarPlus,
    'nursing-care': HeartPulse,
    'staff-shifts': CalendarClock,
    'appointment-organizer': CalendarDays,
    'consulting-rooms': Building2,
    'health-centers': Hospital,
    ambulatories: Building2,
    'medical-records': FileHeart,
    icd11: BookOpenText,
    'hospital-rooms': BedDouble,
    'non-working-days': CalendarOff,
    'system-parameters': SlidersHorizontal,
    'patient-promotions': Tag,
};

const MODULE_DESCRIPTIONS: Record<string, string> = {
    users: 'Cuentas, perfiles clínicos y asignación de roles',
    roles: 'Perfiles de acceso y matriz de módulos',
    permissions: 'Permisos granulares por funcionalidad',
    modules: 'Catálogo de módulos habilitados',
    states: 'Entidades federales activas del sistema',
    municipalities: 'Catálogo municipal vinculado a estados',
    parishes: 'Catálogo parroquial vinculado a municipios',
    'audit-logs': 'Registro de actividad y trazabilidad del sistema',
    'medical-specialties': 'Catálogo jerárquico de especialidades clínicas',
    doctors: 'Directorio médico, especialidades, títulos y firma digital',
    nurses: 'Personal de enfermería, colegiatura, área, turno y certificación BLS',
    'assistance-staff':
        'Personal asistencial, admisiones, logística, puesto y turnos',
    'doctor-directory':
        'Directorio de centros de salud, sucursales y médicos de la red',
    'assistance-directory':
        'Consulta por sucursal de especialidades, médicos, pacientes citados y cupos diarios',
    'patient-tracking':
        'Monitoreo y seguimiento clínico de pacientes en tiempo real',
    'preconsultation-triage':
        'Ficha inicial de antecedentes, alergias, medicación y signos vitales',
    'patient-evolution':
        'Historia clínica cronológica por episodios, días, evolución y récipes',
    'clinical-timeline':
        'Línea de tiempo vertical interactiva conectada a la Historia Médica Electrónica real',
    'interactive-anatomy':
        'Atlas anatómico interactivo masculino y femenino con observaciones clínicas',
    'waiting-room':
        'Panel en tiempo real de sala de espera con modo pantalla completa',
    'patient-dashboard':
        'Resumen de citas, exámenes, adherencia, calendario y perfil del paciente',
    'admin-dashboard':
        'Centro de mando operativo para administradores institucionales (sedes, equipo, consultorios, citas y alertas)',
    'doctor-dashboard':
        'Agenda clínica diaria, resultados críticos, firmas pendientes y acceso a telemedicina',
    'nurse-dashboard':
        'Ronda de medicación eMAR, signos vitales NEWS2, cuidados de guardia y entrega SBAR',
    'assistance-dashboard': 'Gestión de citas médicas',
    'veterinary-dashboard':
        'Agenda por especie, hospitalización en boxes, quirófano ASA, laboratorio, vacunación y dosis mg/kg',
    'dental-dashboard':
        'Agenda por sillón, odontograma FDI interactivo, bioseguridad, laboratorio dental y cálculo de carpules',
    'medical-consultation':
        'Registro de consulta actual con signos vitales, CIE-11 e historial comparativo',
    'general-search':
        'Buscador general simple y avanzado de pacientes, exámenes, doctores y citas',
    'digital-queue':
        'Turnero digital clínico para llamado por servicio y pantalla de sala en tiempo real',
    'home-care':
        'Tablero Kanban de atención domiciliaria vía chat, monitoreo NEWS2, diagnósticos CIE-11 y récipes',
    telemedicine:
        'Videoconsulta OpenVidu con panel clínico en tiempo real para historia, récipes, laboratorio y constancias',
    'new-appointment':
        'Asistente paso a paso para agendar una nueva cita por ambulatorio, especialidad, médico y exámenes previos',
    'nursing-care':
        'Panel de cuidados de enfermería, rondas, camas críticas, alertas, medicación e inventario concatenado a guardias',
    'staff-shifts':
        'Gestión de guardias del personal médico, de enfermería y asistencial con relevo SBAR y cobertura',
    'appointment-organizer':
        'Planificación dinámica de agendas médicas, descansos y cupos',
    'consulting-rooms':
        'Catálogo de consultorios físicos y disponibilidad para agendas médicas',
    'health-centers':
        'Gestión de centros de salud (hospitales, clínicas, redes) y sus sucursales hijas',
    ambulatories:
        'Gestión de sucursales, centro de salud padre, Google Maps y fotografía referencial',
    'medical-records':
        'Historia Clínica Electrónica (HCE) con MRN único, episodios, laboratorio y citas a especialistas',
    icd11: 'Buscador híbrido OMS CIE-11 (Docker local, API Cloud y catálogo offline) integrado a Historias Médicas',
    'hospital-rooms':
        'Control hospitalario de habitaciones por pisos, camas y bioseguridad',
    'system-parameters':
        'Configuración general del sistema, identidad y nombre de la aplicación',
    'non-working-days':
        'Calendario de días festivos, vacaciones médicas y bloqueos administrativos',
    'patient-promotions':
        'Administración de promociones y ofertas destacadas para pacientes',
};

const quickModules = computed(() =>
    accessibleModules.value.slice(0, 7).map((name) => ({
        name,
        title:
            moduleDisplayNames.value[name] ??
            name.charAt(0).toUpperCase() + name.slice(1),
        description:
            MODULE_DESCRIPTIONS[name] ?? 'Acceder a la gestión del módulo',
        href: moduleUrl(name),
        icon: MODULE_ICONS[name] ?? FileText,
    })),
);

const accountShortcuts = computed(() => [
    {
        name: 'settings-profile',
        title: 'Mi perfil',
        description: 'Actualiza tu nombre y correo electrónico',
        href: editProfile().url,
        icon: UserCog,
    },
    {
        name: 'settings-security',
        title: 'Seguridad y 2FA',
        description: 'Contraseña, verificación en dos pasos y llaves',
        href: editSecurity().url,
        icon: Lock,
    },
    {
        name: 'settings-appearance',
        title: 'Apariencia',
        description: 'Alterna entre modo claro, oscuro o del sistema',
        href: editAppearance().url,
        icon: Palette,
    },
]);

const activeRate = computed(() => {
    if (props.metrics.totalUsers === 0) {
        return 0;
    }

    return Math.round(
        (props.metrics.activeUsers / props.metrics.totalUsers) * 100,
    );
});

const patientActiveRate = computed(() => {
    if (props.clinicalMetrics.totalPatients === 0) {
        return 0;
    }

    return Math.round(
        (props.clinicalMetrics.activePatients /
            props.clinicalMetrics.totalPatients) *
            100,
    );
});

const canAccessUsers = computed(() =>
    accessibleModules.value.includes('users'),
);

const canAccessAuditLogs = computed(() =>
    accessibleModules.value.includes('audit-logs'),
);

const headerDescription = computed(() => {
    const prefix = activeRoleName.value
        ? `Sesión activa como ${activeRoleName.value} · `
        : '';

    if (props.dashboardMode === 'admin') {
        return `${prefix}Resumen administrativo y trazabilidad de la plataforma`;
    }

    if (props.dashboardMode === 'clinical') {
        return `${prefix}Seguimiento operativo de pacientes y cobertura del sistema`;
    }

    return `${prefix}Estado de tu cuenta y datos personales registrados`;
});

function resolveProgressTone(percent: number): string {
    if (percent >= 100) {
        return 'is-complete';
    }

    if (percent >= 40) {
        return 'is-progress';
    }

    return 'is-low';
}

function resolveActionTone(action: string): string {
    switch (action) {
        case 'INSERT':
            return 'is-insert';
        case 'UPDATE':
            return 'is-update';
        case 'DELETE':
            return 'is-delete';
        default:
            return 'is-neutral';
    }
}

function resolveStatusTone(status: string | null): string {
    switch (status) {
        case 'active':
            return 'is-active';
        case 'inactive':
            return 'is-inactive';
        case 'archived':
            return 'is-archived';
        default:
            return 'is-neutral';
    }
}

function resolvePatientSummaryStatusTone(statusLabel: string): string {
    const normalized = statusLabel.trim().toLowerCase();

    if (normalized === 'activo') {
        return 'is-active';
    }

    if (normalized === 'inactivo') {
        return 'is-inactive';
    }

    if (normalized === 'archivado') {
        return 'is-archived';
    }

    return 'is-active';
}

function handleRefresh(): void {
    if (isRefreshing.value) {
        return;
    }

    refreshError.value = null;

    router.reload({
        onStart: () => {
            isRefreshing.value = true;
        },
        onError: () => {
            refreshError.value =
                'No se pudo actualizar el resumen del panel. Intenta nuevamente.';
        },
        onFinish: () => {
            isRefreshing.value = false;
        },
    });
}
</script>

<template>
    <div class="crud-page clinic-overflow-x-clip dash-page">
        <Head title="Panel Principal" />

        <!-- Cabecera de página -->
        <header class="dash-header">
            <Heading
                variant="page"
                :title="`Hola, ${authUser?.name ?? 'Usuario'}`"
                :description="headerDescription"
            />
            <div class="dash-header-actions">
                <Button
                    variant="outline"
                    class="dash-touch-btn"
                    :disabled="isRefreshing"
                    :aria-busy="isRefreshing"
                    @click="handleRefresh"
                >
                    <RefreshCw
                        :size="16"
                        class="dash-btn-icon"
                        :class="{ 'dash-spin': isRefreshing }"
                        aria-hidden="true"
                    />
                    <span>Actualizar</span>
                </Button>

                <Button
                    v-if="dashboardMode === 'admin' && canAccessAuditLogs"
                    variant="outline"
                    class="dash-touch-btn"
                    as-child
                >
                    <Link :href="moduleUrl('audit-logs')">
                        <ClipboardList
                            :size="16"
                            class="dash-btn-icon"
                            aria-hidden="true"
                        />
                        <span>Ver auditoría</span>
                    </Link>
                </Button>

                <Button
                    v-if="canAccessUsers"
                    class="dash-touch-btn"
                    as-child
                >
                    <Link :href="moduleUrl('users')">
                        <Users
                            :size="16"
                            class="dash-btn-icon"
                            aria-hidden="true"
                        />
                        <span>Gestionar usuarios</span>
                    </Link>
                </Button>

                <Button
                    v-else-if="dashboardMode === 'patient'"
                    variant="outline"
                    class="dash-touch-btn"
                    as-child
                >
                    <Link :href="editProfile()">
                        <UserCog
                            :size="16"
                            class="dash-btn-icon"
                            aria-hidden="true"
                        />
                        <span>Configurar cuenta</span>
                    </Link>
                </Button>
            </div>
        </header>

        <!-- Error de sincronización -->
        <Transition name="dash-fade">
            <div
                v-if="refreshError"
                role="alert"
                class="dash-error-banner clinic-text-sm"
            >
                <AlertCircle
                    :size="18"
                    class="dash-error-icon"
                    aria-hidden="true"
                />
                <span class="dash-error-text">{{ refreshError }}</span>
                <button
                    type="button"
                    class="dash-error-retry clinic-text-xs"
                    :disabled="isRefreshing"
                    @click="handleRefresh"
                >
                    Reintentar
                </button>
            </div>
        </Transition>

        <!-- Skeleton durante recarga -->
        <template v-if="isRefreshing">
            <section
                aria-label="Cargando indicadores del panel"
                aria-busy="true"
                class="dash-kpi-grid"
            >
                <div
                    v-for="idx in 4"
                    :key="`dash-kpi-skel-${idx}`"
                    class="app-surface-card dash-kpi-card"
                    aria-hidden="true"
                >
                    <div class="dash-kpi-content">
                        <span class="clinic-skeleton dash-skel-metric"></span>
                        <span class="clinic-skeleton dash-skel-label"></span>
                        <span class="clinic-skeleton dash-skel-caption"></span>
                    </div>
                    <span class="clinic-skeleton dash-skel-watermark"></span>
                </div>
            </section>
        </template>

        <!-- VISTA ADMINISTRATIVA (Superusuario / Administrador) -->
        <template v-else-if="dashboardMode === 'admin'">
            <section
                aria-label="Indicadores administrativos de la plataforma"
                class="dash-kpi-grid"
            >
                <article class="app-surface-card dash-kpi-card">
                    <div class="dash-kpi-content">
                        <span
                            class="dash-kpi-metric clinic-text-hero clinic-tabular is-primary"
                        >
                            {{ metrics.totalUsers }}
                        </span>
                        <span class="dash-kpi-label clinic-text-base">
                            Usuarios registrados
                        </span>
                        <p
                            class="dash-kpi-caption clinic-text-xs clinic-tabular mb-0"
                        >
                            {{ activeRate }}% activos
                        </p>
                    </div>
                    <span
                        class="dash-kpi-watermark is-primary"
                        aria-hidden="true"
                    >
                        <Users :size="68" :stroke-width="1.5" />
                    </span>
                </article>

                <article class="app-surface-card dash-kpi-card">
                    <div class="dash-kpi-content">
                        <span
                            class="dash-kpi-metric clinic-text-hero clinic-tabular is-success"
                        >
                            {{ metrics.activeUsers }}
                        </span>
                        <span class="dash-kpi-label clinic-text-base">
                            Cuentas activas
                        </span>
                        <p class="dash-kpi-caption clinic-text-xs mb-0">
                            con acceso vigente
                        </p>
                    </div>
                    <span
                        class="dash-kpi-watermark is-success"
                        aria-hidden="true"
                    >
                        <UserCheck :size="68" :stroke-width="1.5" />
                    </span>
                </article>

                <article class="app-surface-card dash-kpi-card">
                    <div class="dash-kpi-content">
                        <span
                            class="dash-kpi-metric clinic-text-hero clinic-tabular"
                        >
                            {{ metrics.totalRoles }}
                        </span>
                        <span class="dash-kpi-label clinic-text-base">
                            Roles y módulos
                        </span>
                        <p
                            class="dash-kpi-caption clinic-text-xs clinic-tabular mb-0"
                        >
                            roles · {{ metrics.totalModules }} módulos
                        </p>
                    </div>
                    <span
                        class="dash-kpi-watermark is-neutral"
                        aria-hidden="true"
                    >
                        <Shield :size="68" :stroke-width="1.5" />
                    </span>
                </article>

                <article class="app-surface-card dash-kpi-card">
                    <div class="dash-kpi-content">
                        <span
                            class="dash-kpi-metric clinic-text-hero clinic-tabular"
                        >
                            {{ metrics.totalAuditLogs }}
                        </span>
                        <span class="dash-kpi-label clinic-text-base">
                            Eventos de auditoría
                        </span>
                        <p
                            class="dash-kpi-caption clinic-text-xs clinic-tabular mb-0"
                        >
                            {{ metrics.todayAuditLogs }} hoy ·
                            {{ metrics.totalStates }} estados
                        </p>
                    </div>
                    <span
                        class="dash-kpi-watermark is-neutral"
                        aria-hidden="true"
                    >
                        <ClipboardList :size="68" :stroke-width="1.5" />
                    </span>
                </article>
            </section>

            <div class="dash-main-grid">
                <div class="dash-primary-col">
                    <section class="app-surface-card dash-section">
                        <div class="dash-section-head">
                            <div class="dash-section-titles">
                                <h2
                                    class="dash-section-title clinic-text-title mb-0"
                                >
                                    Usuarios recientes
                                </h2>
                                <p
                                    class="dash-section-subtitle clinic-text-xs mb-0"
                                >
                                    Últimas cuentas incorporadas al sistema
                                </p>
                            </div>
                            <Button
                                v-if="canAccessUsers"
                                variant="ghost"
                                size="sm"
                                class="dash-link-btn"
                                as-child
                            >
                                <Link :href="moduleUrl('users')">
                                    <span>Ver todos</span>
                                    <ArrowUpRight
                                        :size="14"
                                        aria-hidden="true"
                                    />
                                </Link>
                            </Button>
                        </div>

                        <div class="dash-list">
                            <div
                                v-for="user in recentUsers"
                                :key="user.id"
                                class="dash-list-row"
                            >
                                <div class="dash-list-identity">
                                    <span class="dash-avatar" aria-hidden="true">
                                        {{ getInitials(user.name) }}
                                    </span>
                                    <div class="dash-list-text">
                                        <p
                                            class="dash-item-title clinic-text-sm mb-0"
                                        >
                                            {{ user.name }}
                                        </p>
                                        <p
                                            class="dash-item-subtitle clinic-text-xs mb-0"
                                        >
                                            {{ user.email }}
                                        </p>
                                    </div>
                                </div>

                                <div class="dash-list-trailing">
                                    <span
                                        v-for="role in user.roles.slice(0, 2)"
                                        :key="role.slug"
                                        class="role-badge dash-role-chip clinic-text-xs"
                                        :class="resolveRoleBadgeClasses(role)"
                                    >
                                        {{ role.name }}
                                    </span>
                                    <span
                                        v-if="user.status"
                                        class="dash-status-pill clinic-text-xs"
                                        :class="resolveStatusTone(user.status)"
                                    >
                                        {{ user.statusLabel ?? user.status }}
                                    </span>
                                </div>
                            </div>

                            <div
                                v-if="recentUsers.length === 0"
                                class="dash-empty clinic-text-sm"
                            >
                                Aún no hay usuarios registrados.
                            </div>
                        </div>
                    </section>

                    <section
                        v-if="recentAuditLogs.length > 0"
                        class="app-surface-card dash-section"
                    >
                        <div class="dash-section-head">
                            <div class="dash-section-titles">
                                <h2
                                    class="dash-section-title clinic-text-title mb-0"
                                >
                                    Actividad reciente de auditoría
                                </h2>
                                <p
                                    class="dash-section-subtitle clinic-text-xs mb-0"
                                >
                                    Últimos eventos registrados automáticamente
                                </p>
                            </div>
                            <Button
                                v-if="canAccessAuditLogs"
                                variant="ghost"
                                size="sm"
                                class="dash-link-btn"
                                as-child
                            >
                                <Link :href="moduleUrl('audit-logs')">
                                    <span>Explorar registros</span>
                                    <ArrowUpRight
                                        :size="14"
                                        aria-hidden="true"
                                    />
                                </Link>
                            </Button>
                        </div>

                        <div class="dash-list">
                            <div
                                v-for="log in recentAuditLogs"
                                :key="log.id"
                                class="dash-list-row"
                            >
                                <div class="dash-list-identity">
                                    <span
                                        class="dash-action-pill clinic-text-xs"
                                        :class="resolveActionTone(log.action)"
                                    >
                                        {{ log.action }}
                                    </span>
                                    <div class="dash-list-text">
                                        <p
                                            class="dash-item-title clinic-text-sm mb-0"
                                        >
                                            {{ log.targetResource }}
                                        </p>
                                        <p
                                            class="dash-item-subtitle clinic-text-xs mb-0"
                                        >
                                            {{ log.userName }}
                                            <template v-if="log.ipAddress">
                                                · {{ log.ipAddress }}
                                            </template>
                                        </p>
                                    </div>
                                </div>
                                <span
                                    class="dash-item-meta clinic-text-xs clinic-tabular"
                                >
                                    {{ log.performedAt ?? '—' }}
                                </span>
                            </div>
                        </div>
                    </section>
                </div>

                <section
                    class="app-surface-card dash-section dash-aside-col"
                >
                    <div class="dash-section-head">
                        <div class="dash-section-titles">
                            <h2
                                class="dash-section-title clinic-text-title mb-0"
                            >
                                Accesos rápidos
                            </h2>
                            <p
                                class="dash-section-subtitle clinic-text-xs mb-0"
                            >
                                Módulos habilitados para tu rol actual
                            </p>
                        </div>
                    </div>

                    <div class="dash-list">
                        <Link
                            v-for="mod in quickModules"
                            :key="mod.name"
                            :href="mod.href"
                            class="dash-shortcut-link"
                        >
                            <span
                                class="dash-shortcut-icon is-primary"
                                aria-hidden="true"
                            >
                                <component :is="mod.icon" :size="17" />
                            </span>
                            <div class="dash-list-text">
                                <p class="dash-item-title clinic-text-sm mb-0">
                                    {{ mod.title }}
                                </p>
                                <p
                                    class="dash-item-subtitle dash-clamp-2 clinic-text-xs mb-0"
                                >
                                    {{ mod.description }}
                                </p>
                            </div>
                            <ArrowUpRight
                                :size="16"
                                class="dash-shortcut-arrow"
                                aria-hidden="true"
                            />
                        </Link>

                        <div
                            v-if="quickModules.length === 0"
                            class="dash-empty clinic-text-sm"
                        >
                            No hay módulos asignados a tu rol.
                        </div>
                    </div>
                </section>
            </div>
        </template>

        <!-- VISTA CLÍNICA (Doctor, Enfermería) -->
        <template v-else-if="dashboardMode === 'clinical'">
            <section
                aria-label="Indicadores clínicos y de cobertura"
                class="dash-kpi-grid"
            >
                <article class="app-surface-card dash-kpi-card">
                    <div class="dash-kpi-content">
                        <span
                            class="dash-kpi-metric clinic-text-hero clinic-tabular is-primary"
                        >
                            {{ clinicalMetrics.totalPatients }}
                        </span>
                        <span class="dash-kpi-label clinic-text-base">
                            Pacientes registrados
                        </span>
                        <p
                            class="dash-kpi-caption clinic-text-xs clinic-tabular mb-0"
                        >
                            {{ patientActiveRate }}% activos
                        </p>
                    </div>
                    <span
                        class="dash-kpi-watermark is-primary"
                        aria-hidden="true"
                    >
                        <Users :size="68" :stroke-width="1.5" />
                    </span>
                </article>

                <article class="app-surface-card dash-kpi-card">
                    <div class="dash-kpi-content">
                        <span
                            class="dash-kpi-metric clinic-text-hero clinic-tabular is-success"
                        >
                            {{ clinicalMetrics.activePatients }}
                        </span>
                        <span class="dash-kpi-label clinic-text-base">
                            Pacientes activos
                        </span>
                        <p class="dash-kpi-caption clinic-text-xs mb-0">
                            habilitados en plataforma
                        </p>
                    </div>
                    <span
                        class="dash-kpi-watermark is-success"
                        aria-hidden="true"
                    >
                        <UserCheck :size="68" :stroke-width="1.5" />
                    </span>
                </article>

                <article class="app-surface-card dash-kpi-card">
                    <div class="dash-kpi-content">
                        <span
                            class="dash-kpi-metric clinic-text-hero clinic-tabular"
                        >
                            {{ clinicalMetrics.profilesWithLocation }}
                        </span>
                        <span class="dash-kpi-label clinic-text-base">
                            Fichas con geolocalización
                        </span>
                        <p
                            class="dash-kpi-caption clinic-text-xs clinic-tabular mb-0"
                        >
                            de {{ clinicalMetrics.totalProfiles }} perfiles
                        </p>
                    </div>
                    <span
                        class="dash-kpi-watermark is-neutral"
                        aria-hidden="true"
                    >
                        <Map :size="68" :stroke-width="1.5" />
                    </span>
                </article>

                <article class="app-surface-card dash-kpi-card">
                    <div class="dash-kpi-content">
                        <span
                            class="dash-kpi-metric clinic-text-hero clinic-tabular"
                        >
                            {{ clinicalMetrics.activeStates }}
                        </span>
                        <span class="dash-kpi-label clinic-text-base">
                            Cobertura activa
                        </span>
                        <p
                            class="dash-kpi-caption clinic-text-xs clinic-tabular mb-0"
                        >
                            estados · {{ clinicalMetrics.activeMunicipalities }}
                            municipios
                        </p>
                    </div>
                    <span
                        class="dash-kpi-watermark is-neutral"
                        aria-hidden="true"
                    >
                        <Activity :size="68" :stroke-width="1.5" />
                    </span>
                </article>
            </section>

            <div class="dash-main-grid">
                <section
                    class="app-surface-card dash-section dash-primary-col"
                >
                    <div class="dash-section-head">
                        <div class="dash-section-titles">
                            <h2
                                class="dash-section-title clinic-text-title mb-0"
                            >
                                Pacientes recientes
                            </h2>
                            <p
                                class="dash-section-subtitle clinic-text-xs mb-0"
                            >
                                Últimas fichas de pacientes incorporadas al
                                directorio
                            </p>
                        </div>
                        <Button
                            v-if="canAccessUsers"
                            variant="ghost"
                            size="sm"
                            class="dash-link-btn"
                            as-child
                        >
                            <Link :href="moduleUrl('users')">
                                <span>Abrir directorio</span>
                                <ArrowUpRight :size="14" aria-hidden="true" />
                            </Link>
                        </Button>
                    </div>

                    <div class="dash-list">
                        <div
                            v-for="patient in recentPatients"
                            :key="patient.id"
                            class="dash-list-row"
                        >
                            <div class="dash-list-identity">
                                <span class="dash-avatar" aria-hidden="true">
                                    {{ getInitials(patient.name) }}
                                </span>
                                <div class="dash-list-text">
                                    <p
                                        class="dash-item-title clinic-text-sm mb-0"
                                    >
                                        {{ patient.name }}
                                    </p>
                                    <p
                                        class="dash-item-subtitle clinic-text-xs mb-0"
                                    >
                                        {{ patient.location ?? patient.email }}
                                    </p>
                                </div>
                            </div>

                            <div class="dash-list-trailing">
                                <div
                                    class="dash-progress-group"
                                    :title="`Perfil ${patient.profileCompletion}% completo`"
                                >
                                    <div
                                        class="dash-meter"
                                        role="progressbar"
                                        :aria-label="`Completitud de ficha de ${patient.name}`"
                                        :aria-valuenow="patient.profileCompletion"
                                        aria-valuemin="0"
                                        aria-valuemax="100"
                                    >
                                        <div
                                            class="dash-meter-fill"
                                            :class="
                                                resolveProgressTone(
                                                    patient.profileCompletion,
                                                )
                                            "
                                            :style="{
                                                transform: `scaleX(${Math.min(100, Math.max(0, patient.profileCompletion)) / 100})`,
                                            }"
                                        ></div>
                                    </div>
                                    <span
                                        class="dash-item-meta clinic-text-xs clinic-tabular"
                                    >
                                        {{ patient.profileCompletion }}%
                                    </span>
                                </div>

                                <span
                                    v-if="patient.status"
                                    class="dash-status-pill clinic-text-xs"
                                    :class="resolveStatusTone(patient.status)"
                                >
                                    {{ patient.statusLabel ?? patient.status }}
                                </span>
                            </div>
                        </div>

                        <div
                            v-if="recentPatients.length === 0"
                            class="dash-empty clinic-text-sm"
                        >
                            Aún no hay pacientes registrados en el sistema.
                        </div>
                    </div>
                </section>

                <section
                    class="app-surface-card dash-section dash-aside-col"
                >
                    <div class="dash-section-head">
                        <div class="dash-section-titles">
                            <h2
                                class="dash-section-title clinic-text-title mb-0"
                            >
                                Accesos rápidos
                            </h2>
                            <p
                                class="dash-section-subtitle clinic-text-xs mb-0"
                            >
                                Módulos disponibles y configuración de tu cuenta
                            </p>
                        </div>
                    </div>

                    <div class="dash-list">
                        <Link
                            v-for="mod in quickModules"
                            :key="mod.name"
                            :href="mod.href"
                            class="dash-shortcut-link"
                        >
                            <span
                                class="dash-shortcut-icon is-primary"
                                aria-hidden="true"
                            >
                                <component :is="mod.icon" :size="17" />
                            </span>
                            <div class="dash-list-text">
                                <p class="dash-item-title clinic-text-sm mb-0">
                                    {{ mod.title }}
                                </p>
                                <p
                                    class="dash-item-subtitle dash-clamp-2 clinic-text-xs mb-0"
                                >
                                    {{ mod.description }}
                                </p>
                            </div>
                            <ArrowUpRight
                                :size="16"
                                class="dash-shortcut-arrow"
                                aria-hidden="true"
                            />
                        </Link>

                        <Link
                            v-for="shortcut in accountShortcuts"
                            :key="shortcut.name"
                            :href="shortcut.href"
                            class="dash-shortcut-link"
                        >
                            <span
                                class="dash-shortcut-icon is-neutral"
                                aria-hidden="true"
                            >
                                <component :is="shortcut.icon" :size="17" />
                            </span>
                            <div class="dash-list-text">
                                <p class="dash-item-title clinic-text-sm mb-0">
                                    {{ shortcut.title }}
                                </p>
                                <p
                                    class="dash-item-subtitle clinic-text-xs mb-0"
                                >
                                    {{ shortcut.description }}
                                </p>
                            </div>
                            <ArrowUpRight
                                :size="16"
                                class="dash-shortcut-arrow"
                                aria-hidden="true"
                            />
                        </Link>
                    </div>
                </section>
            </div>
        </template>

        <!-- VISTA PERSONAL (Paciente / Fallback) -->
        <template v-else-if="patientSummary">
            <section
                aria-label="Resumen de tu cuenta personal"
                class="dash-kpi-grid"
            >
                <article class="app-surface-card dash-kpi-card">
                    <div class="dash-kpi-content">
                        <span
                            class="dash-status-pill clinic-text-xs dash-kpi-pill"
                            :class="
                                resolvePatientSummaryStatusTone(
                                    patientSummary.statusLabel,
                                )
                            "
                        >
                            {{ patientSummary.statusLabel }}
                        </span>
                        <span class="dash-kpi-label clinic-text-base">
                            Estado de tu cuenta
                        </span>
                        <p
                            v-if="patientSummary.memberSince"
                            class="dash-kpi-caption clinic-text-xs clinic-tabular mb-0"
                        >
                            Desde {{ patientSummary.memberSince }}
                        </p>
                    </div>
                    <span
                        class="dash-kpi-watermark is-success"
                        aria-hidden="true"
                    >
                        <UserCheck :size="68" :stroke-width="1.5" />
                    </span>
                </article>

                <article class="app-surface-card dash-kpi-card">
                    <div class="dash-kpi-content">
                        <span
                            class="dash-kpi-metric clinic-text-hero clinic-tabular is-primary"
                        >
                            {{ patientSummary.profileCompletion }}%
                        </span>
                        <span class="dash-kpi-label clinic-text-base">
                            Completitud de tu ficha
                        </span>
                        <p class="dash-kpi-caption clinic-text-xs mb-0">
                            {{
                                patientSummary.profileCompletion === 100
                                    ? 'datos completos'
                                    : `${patientSummary.missingFields.length} campos pendientes`
                            }}
                        </p>
                    </div>
                    <span
                        class="dash-kpi-watermark is-primary"
                        aria-hidden="true"
                    >
                        <Activity :size="68" :stroke-width="1.5" />
                    </span>
                </article>

                <article class="app-surface-card dash-kpi-card">
                    <div class="dash-kpi-content">
                        <span
                            class="dash-kpi-metric clinic-text-section"
                        >
                            {{
                                patientSummary.twoFactorEnabled
                                    ? '2FA'
                                    : 'Estándar'
                            }}
                        </span>
                        <span class="dash-kpi-label clinic-text-base">
                            Seguridad de acceso
                        </span>
                        <p
                            class="dash-kpi-caption clinic-text-xs clinic-tabular mb-0"
                        >
                            {{ patientSummary.passkeysCount }} llaves de acceso
                        </p>
                    </div>
                    <span
                        class="dash-kpi-watermark is-neutral"
                        aria-hidden="true"
                    >
                        <ShieldCheck :size="68" :stroke-width="1.5" />
                    </span>
                </article>

                <article class="app-surface-card dash-kpi-card">
                    <div class="dash-kpi-content">
                        <span
                            class="dash-kpi-label clinic-text-base dash-kpi-value-text"
                        >
                            {{
                                patientSummary.profile?.location ??
                                'Sin registrar'
                            }}
                        </span>
                        <span class="dash-kpi-label clinic-text-base">
                            Ubicación registrada
                        </span>
                        <p class="dash-kpi-caption clinic-text-xs mb-0">
                            {{
                                patientSummary.emailVerified
                                    ? 'Correo verificado'
                                    : 'Verificación de correo pendiente'
                            }}
                        </p>
                    </div>
                    <span
                        class="dash-kpi-watermark is-neutral"
                        aria-hidden="true"
                    >
                        <MapPin :size="68" :stroke-width="1.5" />
                    </span>
                </article>
            </section>

            <div class="dash-main-grid">
                <section
                    class="app-surface-card dash-section dash-primary-col"
                >
                    <div class="dash-section-head">
                        <div class="dash-section-titles">
                            <h2
                                class="dash-section-title clinic-text-title mb-0"
                            >
                                Resumen de tu perfil personal
                            </h2>
                            <p
                                class="dash-section-subtitle clinic-text-xs mb-0"
                            >
                                Información vinculada a tu cuenta en {{ appName }}
                            </p>
                        </div>
                        <Button
                            variant="ghost"
                            size="sm"
                            class="dash-link-btn"
                            as-child
                        >
                            <Link :href="editProfile()">
                                <span>Editar cuenta</span>
                                <ArrowUpRight :size="14" aria-hidden="true" />
                            </Link>
                        </Button>
                    </div>

                    <div class="dash-profile-body">
                        <div class="dash-profile-progress">
                            <div class="dash-profile-progress-head clinic-text-xs">
                                <span class="dash-progress-label">
                                    Progreso de ficha personal
                                </span>
                                <span
                                    class="dash-progress-value clinic-tabular"
                                >
                                    {{ patientSummary.profileCompletion }}%
                                </span>
                            </div>
                            <div
                                class="dash-meter dash-meter--full"
                                role="progressbar"
                                aria-label="Progreso de ficha personal"
                                :aria-valuenow="patientSummary.profileCompletion"
                                aria-valuemin="0"
                                aria-valuemax="100"
                            >
                                <div
                                    class="dash-meter-fill"
                                    :class="
                                        resolveProgressTone(
                                            patientSummary.profileCompletion,
                                        )
                                    "
                                    :style="{
                                        transform: `scaleX(${Math.min(100, Math.max(0, patientSummary.profileCompletion)) / 100})`,
                                    }"
                                ></div>
                            </div>
                        </div>

                        <dl class="dash-dl-grid clinic-text-sm mb-0">
                            <div class="dash-dl-card">
                                <dt class="dash-dl-label clinic-text-xs">
                                    Nombre completo
                                </dt>
                                <dd class="dash-dl-value mb-0">
                                    {{
                                        patientSummary.profile?.fullName ||
                                        authUser?.name ||
                                        '—'
                                    }}
                                </dd>
                            </div>
                            <div class="dash-dl-card">
                                <dt class="dash-dl-label clinic-text-xs">
                                    Correo electrónico
                                </dt>
                                <dd
                                    class="dash-dl-value dash-truncate mb-0"
                                >
                                    {{ authUser?.email ?? '—' }}
                                </dd>
                            </div>
                            <div class="dash-dl-card">
                                <dt class="dash-dl-label clinic-text-xs">
                                    Documento de identidad
                                </dt>
                                <dd class="dash-dl-value clinic-tabular mb-0">
                                    {{
                                        patientSummary.profile?.document ??
                                        'Sin registrar'
                                    }}
                                </dd>
                            </div>
                            <div class="dash-dl-card">
                                <dt class="dash-dl-label clinic-text-xs">
                                    Teléfono móvil
                                </dt>
                                <dd class="dash-dl-value clinic-tabular mb-0">
                                    {{
                                        patientSummary.profile?.phoneMobile ??
                                        'Sin registrar'
                                    }}
                                </dd>
                            </div>
                            <div class="dash-dl-card">
                                <dt class="dash-dl-label clinic-text-xs">
                                    Fecha de nacimiento
                                </dt>
                                <dd class="dash-dl-value clinic-tabular mb-0">
                                    {{
                                        patientSummary.profile?.birthDate ??
                                        'Sin registrar'
                                    }}
                                </dd>
                            </div>
                            <div class="dash-dl-card">
                                <dt class="dash-dl-label clinic-text-xs">
                                    Dirección registrada
                                </dt>
                                <dd class="dash-dl-value mb-0">
                                    {{
                                        patientSummary.profile?.address ??
                                        patientSummary.profile?.location ??
                                        'Sin registrar'
                                    }}
                                </dd>
                            </div>
                        </dl>
                    </div>
                </section>

                <section
                    class="app-surface-card dash-section dash-aside-col"
                >
                    <div class="dash-section-head">
                        <div class="dash-section-titles">
                            <h2
                                class="dash-section-title clinic-text-title mb-0"
                            >
                                Tu cuenta y accesos
                            </h2>
                            <p
                                class="dash-section-subtitle clinic-text-xs mb-0"
                            >
                                Opciones disponibles para tu perfil
                            </p>
                        </div>
                    </div>

                    <div class="dash-list">
                        <Link
                            v-for="mod in quickModules"
                            :key="mod.name"
                            :href="mod.href"
                            class="dash-shortcut-link"
                        >
                            <span
                                class="dash-shortcut-icon is-primary"
                                aria-hidden="true"
                            >
                                <component :is="mod.icon" :size="17" />
                            </span>
                            <div class="dash-list-text">
                                <p class="dash-item-title clinic-text-sm mb-0">
                                    {{ mod.title }}
                                </p>
                                <p
                                    class="dash-item-subtitle dash-clamp-2 clinic-text-xs mb-0"
                                >
                                    {{ mod.description }}
                                </p>
                            </div>
                            <ArrowUpRight
                                :size="16"
                                class="dash-shortcut-arrow"
                                aria-hidden="true"
                            />
                        </Link>

                        <Link
                            v-for="shortcut in accountShortcuts"
                            :key="shortcut.name"
                            :href="shortcut.href"
                            class="dash-shortcut-link"
                        >
                            <span
                                class="dash-shortcut-icon is-neutral"
                                aria-hidden="true"
                            >
                                <component :is="shortcut.icon" :size="17" />
                            </span>
                            <div class="dash-list-text">
                                <p class="dash-item-title clinic-text-sm mb-0">
                                    {{ shortcut.title }}
                                </p>
                                <p
                                    class="dash-item-subtitle clinic-text-xs mb-0"
                                >
                                    {{ shortcut.description }}
                                </p>
                            </div>
                            <ArrowUpRight
                                :size="16"
                                class="dash-shortcut-arrow"
                                aria-hidden="true"
                            />
                        </Link>
                    </div>
                </section>
            </div>
        </template>
    </div>
</template>

<style scoped>
.dash-page {
    display: flex;
    flex: 1 1 auto;
    flex-direction: column;
    gap: 1.25rem;
    padding: clamp(1rem, 2vw, 1.5rem);
    min-width: 0;
}

/* Header */
.dash-header {
    display: flex;
    flex-direction: column;
    gap: 1rem;
}

@media (min-width: 640px) {
    .dash-header {
        flex-direction: row;
        align-items: flex-end;
        justify-content: space-between;
    }
}

.dash-header-actions {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.5rem;
}

.dash-touch-btn {
    min-height: 2.75rem;
    white-space: nowrap;
}

.dash-btn-icon {
    flex-shrink: 0;
}

.dash-spin {
    animation: dash-spin-kf 0.85s linear infinite;
}

@keyframes dash-spin-kf {
    to {
        transform: rotate(360deg);
    }
}

/* Error Banner */
.dash-error-banner {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.65rem;
    padding: 0.75rem 1rem;
    border-radius: var(--bs-border-radius-lg);
    border: 2px dashed var(--bs-danger-border-subtle);
    background-color: var(--bs-danger-bg-subtle);
    color: var(--bs-danger-text-emphasis);
}

.dash-error-icon {
    flex-shrink: 0;
}

.dash-error-text {
    flex: 1 1 14rem;
    min-width: 0;
    font-weight: 500;
}

.dash-error-retry {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-height: 2.25rem;
    padding: 0.25rem 0.75rem;
    border-radius: 9999px;
    border: 1px solid var(--bs-danger-border-subtle);
    background-color: var(--clinic-surface);
    color: var(--bs-danger-text-emphasis);
    font-weight: 600;
    cursor: pointer;
    transition:
        background-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        border-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        transform 120ms var(--clinic-ease-out);
}

.dash-error-retry:hover:not(:disabled) {
    background-color: var(--bs-danger-bg-subtle);
    border-color: var(--bs-danger);
}

.dash-error-retry:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.dash-error-retry:active:not(:disabled) {
    transform: scale(0.985);
}

.dash-error-retry:disabled {
    cursor: not-allowed;
    background-color: var(--bs-secondary-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-secondary-color);
}

/* KPI Grid */
.dash-kpi-grid {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 0.875rem;
}

@media (min-width: 640px) {
    .dash-kpi-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (min-width: 1200px) {
    .dash-kpi-grid {
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 1rem;
    }
}

.dash-kpi-card {
    position: relative;
    display: flex;
    min-width: 0;
    min-height: 7.25rem;
    align-items: center;
    overflow: hidden;
    padding: 1.125rem 1.25rem;
    border-radius: var(--bs-border-radius-xl);
    border: 1px solid var(--bs-border-color);
    box-shadow: var(--clinic-shadow-xs);
    transition:
        border-color 280ms var(--clinic-ease-smooth),
        box-shadow 280ms var(--clinic-ease-smooth),
        transform 280ms var(--clinic-ease-out);
}

.dash-kpi-card:hover {
    border-color: var(--bs-primary-border-subtle);
    box-shadow: var(--clinic-shadow-sm);
    transform: translate3d(0, -1px, 0);
}

.dash-kpi-content {
    position: relative;
    z-index: 1;
    display: flex;
    width: 100%;
    min-width: 0;
    flex-direction: column;
    gap: 0.25rem;
    padding-inline-end: 3.5rem;
}

.dash-kpi-metric {
    display: inline-flex;
    align-items: baseline;
    font-weight: 700;
    line-height: 1.05;
    color: var(--bs-emphasis-color);
    letter-spacing: -0.025em;
}

.dash-kpi-metric.is-primary {
    color: var(--bs-primary-text-emphasis);
}

.dash-kpi-metric.is-success {
    color: var(--bs-success-text-emphasis);
}

.dash-kpi-label {
    color: var(--bs-body-color);
    font-weight: 600;
    line-height: 1.25;
}

.dash-kpi-value-text {
    color: var(--bs-emphasis-color);
    overflow-wrap: anywhere;
}

.dash-kpi-caption {
    color: var(--bs-secondary-color);
    line-height: 1.3;
}

.dash-kpi-pill {
    align-self: flex-start;
    margin-bottom: 0.2rem;
}

.dash-kpi-watermark {
    position: absolute;
    top: 50%;
    inset-inline-end: 1rem;
    z-index: 0;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    pointer-events: none;
    color: var(--bs-secondary-color);
    opacity: 0.14;
    transform: translate3d(0, -50%, 0) scale(1);
    transform-origin: center;
    transition:
        transform 360ms var(--clinic-ease-smooth),
        opacity 320ms var(--clinic-ease-smooth);
}

.dash-kpi-watermark.is-primary {
    color: var(--bs-primary-text-emphasis);
}

.dash-kpi-watermark.is-success {
    color: var(--bs-success-text-emphasis);
}

.dash-kpi-card:hover .dash-kpi-watermark {
    opacity: 0.22;
    transform: translate3d(0, -50%, 0) scale(1.15);
}

/* Main 2-column grid */
.dash-main-grid {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 1.25rem;
    align-items: start;
}

@media (min-width: 992px) {
    .dash-main-grid {
        grid-template-columns: minmax(0, 8fr) minmax(0, 4fr);
    }
}

.dash-primary-col {
    display: flex;
    min-width: 0;
    flex-direction: column;
    gap: 1.25rem;
}

.dash-aside-col {
    min-width: 0;
}

/* Sections */
.dash-section {
    display: flex;
    flex-direction: column;
    overflow: hidden;
    border-radius: var(--bs-border-radius-xl);
    border: 1px solid var(--bs-border-color);
}

.dash-section-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    padding: 1rem 1.25rem;
    border-bottom: 1px solid var(--bs-border-color);
}

.dash-section-titles {
    display: flex;
    min-width: 0;
    flex-direction: column;
    gap: 0.1rem;
}

.dash-section-title {
    font-weight: 700;
    color: var(--bs-emphasis-color);
    letter-spacing: -0.015em;
}

.dash-section-subtitle {
    color: var(--bs-secondary-color);
}

.dash-link-btn {
    flex-shrink: 0;
    min-height: 2.25rem;
    white-space: nowrap;
}

.dash-list {
    display: flex;
    flex-direction: column;
}

.dash-list > * + * {
    border-top: 1px solid var(--bs-border-color);
}

.dash-list-row {
    display: flex;
    min-width: 0;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem 1rem;
    padding: 0.875rem 1.25rem;
    transition: background-color var(--clinic-duration-fast)
        var(--clinic-ease-smooth);
}

.dash-list-row:hover {
    background-color: var(--clinic-glass-subtle-bg);
}

.dash-list-identity {
    display: flex;
    min-width: 0;
    flex: 1 1 12rem;
    align-items: center;
    gap: 0.75rem;
}

.dash-list-text {
    display: flex;
    min-width: 0;
    flex: 1 1 0%;
    flex-direction: column;
    gap: 0.1rem;
}

.dash-item-title {
    font-weight: 600;
    color: var(--bs-emphasis-color);
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.dash-item-subtitle {
    color: var(--bs-secondary-color);
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.dash-clamp-2 {
    white-space: normal;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
}

.dash-truncate {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.dash-item-meta {
    color: var(--bs-secondary-color);
    white-space: nowrap;
}

.dash-list-trailing {
    display: flex;
    flex-shrink: 0;
    align-items: center;
    gap: 0.5rem;
}

.dash-avatar {
    display: inline-flex;
    width: 2.25rem;
    height: 2.25rem;
    flex-shrink: 0;
    align-items: center;
    justify-content: center;
    border-radius: 9999px;
    border: 1px solid var(--bs-primary-border-subtle);
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    font-size: var(--clinic-text-xs);
    font-weight: 700;
}

.dash-role-chip {
    display: none;
    font-weight: 600;
}

@media (min-width: 640px) {
    .dash-role-chip {
        display: inline-flex;
    }
}

.dash-status-pill,
.dash-action-pill {
    display: inline-flex;
    flex-shrink: 0;
    align-items: center;
    padding: 0.175rem 0.6rem;
    border-radius: 9999px;
    border: 1px solid transparent;
    font-weight: 600;
    line-height: 1.2;
    white-space: nowrap;
}

.dash-status-pill.is-active,
.dash-action-pill.is-insert {
    background-color: var(--bs-success-bg-subtle);
    border-color: var(--bs-success-border-subtle);
    color: var(--bs-success-text-emphasis);
}

.dash-status-pill.is-inactive {
    background-color: var(--bs-warning-bg-subtle);
    border-color: var(--bs-warning-border-subtle);
    color: var(--bs-warning-text-emphasis);
}

.dash-action-pill.is-update {
    background-color: var(--bs-primary-bg-subtle);
    border-color: var(--bs-primary-border-subtle);
    color: var(--bs-primary-text-emphasis);
}

.dash-action-pill.is-delete {
    background-color: var(--bs-danger-bg-subtle);
    border-color: var(--bs-danger-border-subtle);
    color: var(--bs-danger-text-emphasis);
}

.dash-status-pill.is-archived,
.dash-status-pill.is-neutral,
.dash-action-pill.is-neutral {
    background-color: var(--bs-secondary-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-secondary-color);
}

/* Shortcuts */
.dash-shortcut-link {
    display: flex;
    min-width: 0;
    align-items: center;
    gap: 0.75rem;
    padding: 0.875rem 1.25rem;
    text-decoration: none;
    color: inherit;
    transition:
        background-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        transform 120ms var(--clinic-ease-out);
}

.dash-shortcut-link:hover {
    background-color: var(--clinic-glass-subtle-bg);
}

.dash-shortcut-link:focus-visible {
    outline: 0;
    box-shadow: inset 0 0 0 2px var(--bs-primary);
}

.dash-shortcut-link:active {
    transform: scale(0.995);
}

.dash-shortcut-icon {
    display: inline-flex;
    width: 2.25rem;
    height: 2.25rem;
    flex-shrink: 0;
    align-items: center;
    justify-content: center;
    border-radius: var(--bs-border-radius-lg);
    transition:
        background-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        color var(--clinic-duration-fast) var(--clinic-ease-smooth);
}

.dash-shortcut-icon.is-primary {
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
}

.dash-shortcut-icon.is-neutral {
    background-color: var(--bs-secondary-bg);
    color: var(--bs-secondary-color);
}

.dash-shortcut-link:hover .dash-shortcut-icon.is-primary {
    background-color: var(--bs-primary);
    color: var(--clinic-primary-fg);
}

.dash-shortcut-link:hover .dash-shortcut-icon.is-neutral {
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
}

.dash-shortcut-arrow {
    flex-shrink: 0;
    color: var(--bs-secondary-color);
    transition:
        transform var(--clinic-duration-fast) var(--clinic-ease-out),
        color var(--clinic-duration-fast) var(--clinic-ease-smooth);
}

.dash-shortcut-link:hover .dash-shortcut-arrow {
    color: var(--bs-emphasis-color);
    transform: translate3d(2px, -2px, 0);
}

/* Meters */
.dash-progress-group {
    display: none;
    align-items: center;
    gap: 0.5rem;
}

@media (min-width: 640px) {
    .dash-progress-group {
        display: flex;
    }
}

.dash-meter {
    width: 4.5rem;
    height: 0.375rem;
    overflow: hidden;
    border-radius: 9999px;
    background-color: var(--bs-secondary-bg);
    border: 1px solid var(--bs-border-color);
}

.dash-meter--full {
    width: 100%;
    height: 0.5rem;
}

.dash-meter-fill {
    width: 100%;
    height: 100%;
    border-radius: 9999px;
    transform-origin: left center;
    background-color: var(--bs-primary);
    transition: transform 280ms var(--clinic-ease-out);
}

.dash-meter-fill.is-complete {
    background-color: var(--bs-success);
}

.dash-meter-fill.is-progress {
    background-color: var(--bs-primary);
}

.dash-meter-fill.is-low {
    background-color: var(--bs-warning);
}

/* Patient Profile Body */
.dash-profile-body {
    display: flex;
    flex-direction: column;
    gap: 1.25rem;
    padding: 1.25rem;
}

.dash-profile-progress {
    display: flex;
    flex-direction: column;
    gap: 0.45rem;
}

.dash-profile-progress-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
}

.dash-progress-label {
    font-weight: 500;
    color: var(--bs-body-color);
}

.dash-progress-value {
    font-weight: 700;
    color: var(--bs-emphasis-color);
}

.dash-dl-grid {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 0.875rem;
}

@media (min-width: 640px) {
    .dash-dl-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

.dash-dl-card {
    padding: 0.875rem 1rem;
    border-radius: var(--bs-border-radius-lg);
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-glass-subtle-bg);
}

.dash-dl-label {
    color: var(--bs-secondary-color);
    font-weight: 500;
}

.dash-dl-value {
    margin-top: 0.2rem;
    font-weight: 600;
    color: var(--bs-emphasis-color);
}

/* Empty & Skeletons */
.dash-empty {
    padding: 2.5rem 1.25rem;
    text-align: center;
    color: var(--bs-secondary-color);
}

.dash-skel-metric {
    width: 3.5rem;
    height: 2.1rem;
}

.dash-skel-label {
    width: 66%;
    height: 1rem;
}

.dash-skel-caption {
    width: 78%;
    height: 0.85rem;
}

.dash-skel-watermark {
    position: absolute;
    top: 50%;
    inset-inline-end: 1rem;
    width: 3.75rem;
    height: 3.75rem;
    border-radius: var(--bs-border-radius-lg);
    transform: translate3d(0, -50%, 0);
}

/* Vue Transitions */
.dash-fade-enter-active,
.dash-fade-leave-active {
    transition:
        opacity 180ms var(--clinic-ease-out),
        transform 180ms var(--clinic-ease-out);
}

.dash-fade-enter-from,
.dash-fade-leave-to {
    opacity: 0;
    transform: translate3d(0, -4px, 0);
}

/* Transparency fallbacks */
@supports not (backdrop-filter: blur(1px)) {
    .dash-dl-card,
    .dash-list-row:hover,
    .dash-shortcut-link:hover {
        background-color: var(--clinic-surface);
    }
}

@media (prefers-reduced-transparency: reduce) {
    .dash-dl-card,
    .dash-list-row:hover,
    .dash-shortcut-link:hover {
        background-color: var(--clinic-surface);
    }
}

/* Reduced motion */
@media (prefers-reduced-motion: reduce) {
    .dash-kpi-card,
    .dash-kpi-watermark,
    .dash-list-row,
    .dash-shortcut-link,
    .dash-shortcut-icon,
    .dash-shortcut-arrow,
    .dash-meter-fill,
    .dash-error-retry,
    .dash-fade-enter-active,
    .dash-fade-leave-active {
        transition: none !important;
        animation: none !important;
    }

    .dash-kpi-card:hover,
    .dash-shortcut-link:hover .dash-shortcut-arrow,
    .dash-shortcut-link:active,
    .dash-error-retry:active:not(:disabled) {
        transform: none;
    }

    .dash-kpi-card:hover .dash-kpi-watermark {
        transform: translate3d(0, -50%, 0) scale(1);
    }

    .dash-spin {
        animation: none !important;
    }

    .clinic-skeleton {
        animation: none !important;
        opacity: 0.72;
    }
}
</style>
