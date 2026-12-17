<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    Activity,
    ArrowUpRight,
    BedDouble,
    Blocks,
    BookOpenText,
    Building2,
    CalendarClock,
    CalendarDays,
    CalendarOff,
    CalendarPlus,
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
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { useAppName } from '@/composables/useAppName';
import { getInitials } from '@/composables/useInitials';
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
    'assistance-dashboard':
        'Admisiones, check-in, disponibilidad de consultorios y logística hospitalaria',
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
        href: `/${name}`,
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

function progressBarClass(percent: number): string {
    if (percent >= 100) {
        return 'bg-emerald-500';
    }

    if (percent >= 40) {
        return 'bg-primary';
    }

    return 'bg-amber-500';
}

function actionBadgeClass(action: string): string {
    switch (action) {
        case 'INSERT':
            return 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300';
        case 'UPDATE':
            return 'bg-sky-100 text-sky-800 dark:bg-sky-950/60 dark:text-sky-300';
        case 'DELETE':
            return 'bg-rose-100 text-rose-800 dark:bg-rose-950/60 dark:text-rose-300';
        default:
            return 'bg-muted text-muted-foreground';
    }
}
</script>

<template>
    <div class="flex flex-1 flex-col gap-6 px-4 py-6 sm:px-6">
        <Head title="Panel Principal" />

        <div
            class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between"
        >
            <Heading
                variant="page"
                :title="`Hola, ${authUser?.name ?? 'Usuario'}`"
                :description="headerDescription"
            />
            <div class="flex flex-wrap items-center gap-2">
                <Button
                    v-if="dashboardMode === 'admin' && canAccessAuditLogs"
                    variant="outline"
                    class="bg-card"
                    as-child
                >
                    <Link href="/audit-logs">
                        <ClipboardList class="size-4" />
                        Ver auditoría
                    </Link>
                </Button>
                <Button v-if="canAccessUsers" as-child>
                    <Link href="/users">
                        <Users class="size-4" />
                        Gestionar usuarios
                    </Link>
                </Button>
                <Button
                    v-else-if="dashboardMode === 'patient'"
                    variant="outline"
                    class="bg-card"
                    as-child
                >
                    <Link :href="editProfile()">
                        <UserCog class="size-4" />
                        Configurar cuenta
                    </Link>
                </Button>
            </div>
        </div>

        <!-- VISTA ADMINISTRATIVA (Superusuario / Administrador) -->
        <template v-if="dashboardMode === 'admin'">
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <div class="app-surface-card p-5">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-medium text-muted-foreground">
                            Usuarios registrados
                        </span>
                        <Users class="size-4 text-primary" />
                    </div>
                    <div class="mt-3 flex items-baseline gap-2">
                        <span
                            class="text-3xl font-semibold tracking-tight text-foreground tabular-nums"
                        >
                            {{ metrics.totalUsers }}
                        </span>
                        <span
                            class="text-xs text-muted-foreground tabular-nums"
                        >
                            {{ activeRate }}% activos
                        </span>
                    </div>
                </div>

                <div class="app-surface-card p-5">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-medium text-muted-foreground">
                            Cuentas activas
                        </span>
                        <UserCheck class="size-4 text-primary" />
                    </div>
                    <div class="mt-3 flex items-baseline gap-2">
                        <span
                            class="text-3xl font-semibold tracking-tight text-foreground tabular-nums"
                        >
                            {{ metrics.activeUsers }}
                        </span>
                        <span class="text-xs text-muted-foreground">
                            con acceso vigente
                        </span>
                    </div>
                </div>

                <div class="app-surface-card p-5">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-medium text-muted-foreground">
                            Roles y módulos
                        </span>
                        <Shield class="size-4 text-primary" />
                    </div>
                    <div class="mt-3 flex items-baseline gap-2">
                        <span
                            class="text-3xl font-semibold tracking-tight text-foreground tabular-nums"
                        >
                            {{ metrics.totalRoles }}
                        </span>
                        <span
                            class="text-xs text-muted-foreground tabular-nums"
                        >
                            roles · {{ metrics.totalModules }} módulos
                        </span>
                    </div>
                </div>

                <div class="app-surface-card p-5">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-medium text-muted-foreground">
                            Eventos de auditoría
                        </span>
                        <ClipboardList class="size-4 text-primary" />
                    </div>
                    <div class="mt-3 flex items-baseline gap-2">
                        <span
                            class="text-3xl font-semibold tracking-tight text-foreground tabular-nums"
                        >
                            {{ metrics.totalAuditLogs }}
                        </span>
                        <span
                            class="text-xs text-muted-foreground tabular-nums"
                        >
                            {{ metrics.todayAuditLogs }} hoy ·
                            {{ metrics.totalStates }} estados
                        </span>
                    </div>
                </div>
            </div>

            <div class="grid items-start gap-6 lg:grid-cols-12">
                <div class="flex flex-col gap-6 lg:col-span-8">
                    <section class="app-surface-card flex flex-col">
                        <div
                            class="flex items-center justify-between border-b border-border px-5 py-4"
                        >
                            <div>
                                <h2
                                    class="text-base font-semibold tracking-tight text-foreground"
                                >
                                    Usuarios recientes
                                </h2>
                                <p class="text-xs text-muted-foreground">
                                    Últimas cuentas incorporadas al sistema
                                </p>
                            </div>
                            <Button
                                v-if="canAccessUsers"
                                variant="ghost"
                                size="sm"
                                as-child
                            >
                                <Link href="/users">
                                    Ver todos
                                    <ArrowUpRight class="size-3.5" />
                                </Link>
                            </Button>
                        </div>

                        <div class="divide-y divide-border">
                            <div
                                v-for="user in recentUsers"
                                :key="user.id"
                                class="flex items-center justify-between gap-4 px-5 py-3.5 transition-colors hover:bg-muted/40"
                            >
                                <div class="flex min-w-0 items-center gap-3">
                                    <Avatar class="size-9 shrink-0">
                                        <AvatarFallback
                                            class="bg-primary/10 text-xs font-semibold text-primary"
                                        >
                                            {{ getInitials(user.name) }}
                                        </AvatarFallback>
                                    </Avatar>
                                    <div class="min-w-0">
                                        <p
                                            class="truncate text-sm font-medium text-foreground"
                                        >
                                            {{ user.name }}
                                        </p>
                                        <p
                                            class="truncate text-xs text-muted-foreground"
                                        >
                                            {{ user.email }}
                                        </p>
                                    </div>
                                </div>

                                <div class="flex shrink-0 items-center gap-2">
                                    <span
                                        v-for="role in user.roles.slice(0, 2)"
                                        :key="role.slug"
                                        class="role-badge hidden font-medium sm:inline-flex"
                                        :class="resolveRoleBadgeClasses(role)"
                                    >
                                        {{ role.name }}
                                    </span>
                                    <span
                                        v-if="user.status"
                                        class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium"
                                        :class="
                                            user.statusColorClass ??
                                            'bg-muted text-muted-foreground'
                                        "
                                    >
                                        {{ user.statusLabel ?? user.status }}
                                    </span>
                                </div>
                            </div>

                            <div
                                v-if="recentUsers.length === 0"
                                class="px-5 py-10 text-center text-sm text-muted-foreground"
                            >
                                Aún no hay usuarios registrados.
                            </div>
                        </div>
                    </section>

                    <section
                        v-if="recentAuditLogs.length > 0"
                        class="app-surface-card flex flex-col"
                    >
                        <div
                            class="flex items-center justify-between border-b border-border px-5 py-4"
                        >
                            <div>
                                <h2
                                    class="text-base font-semibold tracking-tight text-foreground"
                                >
                                    Actividad reciente de auditoría
                                </h2>
                                <p class="text-xs text-muted-foreground">
                                    Últimos eventos registrados automáticamente
                                </p>
                            </div>
                            <Button
                                v-if="canAccessAuditLogs"
                                variant="ghost"
                                size="sm"
                                as-child
                            >
                                <Link href="/audit-logs">
                                    Explorar registros
                                    <ArrowUpRight class="size-3.5" />
                                </Link>
                            </Button>
                        </div>

                        <div class="divide-y divide-border">
                            <div
                                v-for="log in recentAuditLogs"
                                :key="log.id"
                                class="flex items-center justify-between gap-4 px-5 py-3 text-sm transition-colors hover:bg-muted/40"
                            >
                                <div class="flex min-w-0 items-center gap-3">
                                    <span
                                        class="inline-flex shrink-0 items-center rounded-full px-2 py-0.5 text-[11px] font-semibold"
                                        :class="actionBadgeClass(log.action)"
                                    >
                                        {{ log.action }}
                                    </span>
                                    <div class="min-w-0">
                                        <p
                                            class="truncate font-medium text-foreground"
                                        >
                                            {{ log.targetResource }}
                                        </p>
                                        <p
                                            class="truncate text-xs text-muted-foreground"
                                        >
                                            {{ log.userName }}
                                            <template v-if="log.ipAddress">
                                                · {{ log.ipAddress }}
                                            </template>
                                        </p>
                                    </div>
                                </div>
                                <span
                                    class="shrink-0 text-xs text-muted-foreground tabular-nums"
                                >
                                    {{ log.performedAt ?? '—' }}
                                </span>
                            </div>
                        </div>
                    </section>
                </div>

                <section
                    class="app-surface-card flex flex-col self-start lg:col-span-4"
                >
                    <div class="border-b border-border px-5 py-4">
                        <h2
                            class="text-base font-semibold tracking-tight text-foreground"
                        >
                            Accesos rápidos
                        </h2>
                        <p class="text-xs text-muted-foreground">
                            Módulos habilitados para tu rol actual
                        </p>
                    </div>

                    <div class="divide-y divide-border">
                        <Link
                            v-for="mod in quickModules"
                            :key="mod.name"
                            :href="mod.href"
                            class="group flex items-center gap-3 px-5 py-3.5 transition-colors hover:bg-muted/40"
                        >
                            <span
                                class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary transition-colors group-hover:bg-primary group-hover:text-primary-foreground"
                            >
                                <component :is="mod.icon" class="size-4" />
                            </span>
                            <div class="min-w-0 flex-1">
                                <p
                                    class="truncate text-sm font-medium text-foreground"
                                >
                                    {{ mod.title }}
                                </p>
                                <p
                                    class="line-clamp-2 text-xs leading-snug text-muted-foreground"
                                >
                                    {{ mod.description }}
                                </p>
                            </div>
                            <ArrowUpRight
                                class="size-4 shrink-0 text-muted-foreground transition-transform group-hover:translate-x-0.5 group-hover:-translate-y-0.5 group-hover:text-foreground"
                            />
                        </Link>

                        <div
                            v-if="quickModules.length === 0"
                            class="px-5 py-10 text-center text-sm text-muted-foreground"
                        >
                            No hay módulos asignados a tu rol.
                        </div>
                    </div>
                </section>
            </div>
        </template>

        <!-- VISTA CLÍNICA / ASISTENCIAL (Doctor, Enfermería, Asistencial) -->
        <template v-else-if="dashboardMode === 'clinical'">
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <div class="app-surface-card p-5">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-medium text-muted-foreground">
                            Pacientes registrados
                        </span>
                        <Users class="size-4 text-primary" />
                    </div>
                    <div class="mt-3 flex items-baseline gap-2">
                        <span
                            class="text-3xl font-semibold tracking-tight text-foreground tabular-nums"
                        >
                            {{ clinicalMetrics.totalPatients }}
                        </span>
                        <span
                            class="text-xs text-muted-foreground tabular-nums"
                        >
                            {{ patientActiveRate }}% activos
                        </span>
                    </div>
                </div>

                <div class="app-surface-card p-5">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-medium text-muted-foreground">
                            Pacientes activos
                        </span>
                        <UserCheck class="size-4 text-primary" />
                    </div>
                    <div class="mt-3 flex items-baseline gap-2">
                        <span
                            class="text-3xl font-semibold tracking-tight text-foreground tabular-nums"
                        >
                            {{ clinicalMetrics.activePatients }}
                        </span>
                        <span class="text-xs text-muted-foreground">
                            habilitados en plataforma
                        </span>
                    </div>
                </div>

                <div class="app-surface-card p-5">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-medium text-muted-foreground">
                            Fichas con geolocalización
                        </span>
                        <Map class="size-4 text-primary" />
                    </div>
                    <div class="mt-3 flex items-baseline gap-2">
                        <span
                            class="text-3xl font-semibold tracking-tight text-foreground tabular-nums"
                        >
                            {{ clinicalMetrics.profilesWithLocation }}
                        </span>
                        <span
                            class="text-xs text-muted-foreground tabular-nums"
                        >
                            de {{ clinicalMetrics.totalProfiles }} perfiles
                        </span>
                    </div>
                </div>

                <div class="app-surface-card p-5">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-medium text-muted-foreground">
                            Cobertura activa
                        </span>
                        <Activity class="size-4 text-primary" />
                    </div>
                    <div class="mt-3 flex items-baseline gap-2">
                        <span
                            class="text-3xl font-semibold tracking-tight text-foreground tabular-nums"
                        >
                            {{ clinicalMetrics.activeStates }}
                        </span>
                        <span
                            class="text-xs text-muted-foreground tabular-nums"
                        >
                            estados · {{ clinicalMetrics.activeMunicipalities }}
                            municipios
                        </span>
                    </div>
                </div>
            </div>

            <div class="grid items-start gap-6 lg:grid-cols-12">
                <section class="app-surface-card flex flex-col lg:col-span-8">
                    <div
                        class="flex items-center justify-between border-b border-border px-5 py-4"
                    >
                        <div>
                            <h2
                                class="text-base font-semibold tracking-tight text-foreground"
                            >
                                Pacientes recientes
                            </h2>
                            <p class="text-xs text-muted-foreground">
                                Últimas fichas de pacientes incorporadas al
                                directorio
                            </p>
                        </div>
                        <Button
                            v-if="canAccessUsers"
                            variant="ghost"
                            size="sm"
                            as-child
                        >
                            <Link href="/users">
                                Abrir directorio
                                <ArrowUpRight class="size-3.5" />
                            </Link>
                        </Button>
                    </div>

                    <div class="divide-y divide-border">
                        <div
                            v-for="patient in recentPatients"
                            :key="patient.id"
                            class="flex items-center justify-between gap-4 px-5 py-3.5 transition-colors hover:bg-muted/40"
                        >
                            <div class="flex min-w-0 items-center gap-3">
                                <Avatar class="size-9 shrink-0">
                                    <AvatarFallback
                                        class="bg-primary/10 text-xs font-semibold text-primary"
                                    >
                                        {{ getInitials(patient.name) }}
                                    </AvatarFallback>
                                </Avatar>
                                <div class="min-w-0">
                                    <p
                                        class="truncate text-sm font-medium text-foreground"
                                    >
                                        {{ patient.name }}
                                    </p>
                                    <p
                                        class="truncate text-xs text-muted-foreground"
                                    >
                                        {{ patient.location ?? patient.email }}
                                    </p>
                                </div>
                            </div>

                            <div class="flex shrink-0 items-center gap-3">
                                <div
                                    class="hidden items-center gap-2 sm:flex"
                                    :title="`Perfil ${patient.profileCompletion}% completo`"
                                >
                                    <div
                                        class="h-1.5 w-16 overflow-hidden rounded-full bg-muted"
                                    >
                                        <div
                                            class="h-full rounded-full"
                                            :class="
                                                progressBarClass(
                                                    patient.profileCompletion,
                                                )
                                            "
                                            :style="{
                                                width: `${patient.profileCompletion}%`,
                                            }"
                                        />
                                    </div>
                                    <span
                                        class="w-8 text-right text-xs text-muted-foreground tabular-nums"
                                    >
                                        {{ patient.profileCompletion }}%
                                    </span>
                                </div>
                                <span
                                    v-if="patient.status"
                                    class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium"
                                    :class="
                                        patient.statusColorClass ??
                                        'bg-muted text-muted-foreground'
                                    "
                                >
                                    {{ patient.statusLabel ?? patient.status }}
                                </span>
                            </div>
                        </div>

                        <div
                            v-if="recentPatients.length === 0"
                            class="px-5 py-10 text-center text-sm text-muted-foreground"
                        >
                            Aún no hay pacientes registrados en el sistema.
                        </div>
                    </div>
                </section>

                <section
                    class="app-surface-card flex flex-col self-start lg:col-span-4"
                >
                    <div class="border-b border-border px-5 py-4">
                        <h2
                            class="text-base font-semibold tracking-tight text-foreground"
                        >
                            Accesos rápidos
                        </h2>
                        <p class="text-xs text-muted-foreground">
                            Módulos disponibles y configuración de tu cuenta
                        </p>
                    </div>

                    <div class="divide-y divide-border">
                        <Link
                            v-for="mod in quickModules"
                            :key="mod.name"
                            :href="mod.href"
                            class="group flex items-center gap-3 px-5 py-3.5 transition-colors hover:bg-muted/40"
                        >
                            <span
                                class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary transition-colors group-hover:bg-primary group-hover:text-primary-foreground"
                            >
                                <component :is="mod.icon" class="size-4" />
                            </span>
                            <div class="min-w-0 flex-1">
                                <p
                                    class="truncate text-sm font-medium text-foreground"
                                >
                                    {{ mod.title }}
                                </p>
                                <p
                                    class="line-clamp-2 text-xs leading-snug text-muted-foreground"
                                >
                                    {{ mod.description }}
                                </p>
                            </div>
                            <ArrowUpRight
                                class="size-4 shrink-0 text-muted-foreground transition-transform group-hover:translate-x-0.5 group-hover:-translate-y-0.5 group-hover:text-foreground"
                            />
                        </Link>

                        <Link
                            v-for="shortcut in accountShortcuts"
                            :key="shortcut.name"
                            :href="shortcut.href"
                            class="group flex items-center gap-3 px-5 py-3.5 transition-colors hover:bg-muted/40"
                        >
                            <span
                                class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-muted text-muted-foreground transition-colors group-hover:bg-primary/10 group-hover:text-primary"
                            >
                                <component :is="shortcut.icon" class="size-4" />
                            </span>
                            <div class="min-w-0 flex-1">
                                <p
                                    class="truncate text-sm font-medium text-foreground"
                                >
                                    {{ shortcut.title }}
                                </p>
                                <p
                                    class="truncate text-xs text-muted-foreground"
                                >
                                    {{ shortcut.description }}
                                </p>
                            </div>
                            <ArrowUpRight
                                class="size-4 shrink-0 text-muted-foreground transition-transform group-hover:translate-x-0.5 group-hover:-translate-y-0.5 group-hover:text-foreground"
                            />
                        </Link>
                    </div>
                </section>
            </div>
        </template>

        <!-- VISTA PERSONAL (Paciente) -->
        <template v-else-if="patientSummary">
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <div class="app-surface-card p-5">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-medium text-muted-foreground">
                            Estado de tu cuenta
                        </span>
                        <UserCheck class="size-4 text-primary" />
                    </div>
                    <div class="mt-3 flex items-center gap-2">
                        <span
                            class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold"
                            :class="patientSummary.statusColorClass"
                        >
                            {{ patientSummary.statusLabel }}
                        </span>
                        <span
                            v-if="patientSummary.memberSince"
                            class="text-xs text-muted-foreground tabular-nums"
                        >
                            Desde {{ patientSummary.memberSince }}
                        </span>
                    </div>
                </div>

                <div class="app-surface-card p-5">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-medium text-muted-foreground">
                            Completitud de tu ficha
                        </span>
                        <Activity class="size-4 text-primary" />
                    </div>
                    <div class="mt-3 flex items-baseline gap-2">
                        <span
                            class="text-3xl font-semibold tracking-tight text-foreground tabular-nums"
                        >
                            {{ patientSummary.profileCompletion }}%
                        </span>
                        <span class="text-xs text-muted-foreground">
                            {{
                                patientSummary.profileCompletion === 100
                                    ? 'datos completos'
                                    : `${patientSummary.missingFields.length} campos pendientes`
                            }}
                        </span>
                    </div>
                </div>

                <div class="app-surface-card p-5">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-medium text-muted-foreground">
                            Seguridad de acceso
                        </span>
                        <ShieldCheck class="size-4 text-primary" />
                    </div>
                    <div class="mt-3 flex items-baseline gap-2">
                        <span
                            class="text-3xl font-semibold tracking-tight text-foreground"
                        >
                            {{
                                patientSummary.twoFactorEnabled
                                    ? '2FA'
                                    : 'Estándar'
                            }}
                        </span>
                        <span
                            class="text-xs text-muted-foreground tabular-nums"
                        >
                            {{ patientSummary.passkeysCount }} llaves de acceso
                        </span>
                    </div>
                </div>

                <div class="app-surface-card p-5">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-medium text-muted-foreground">
                            Ubicación registrada
                        </span>
                        <MapPin class="size-4 text-primary" />
                    </div>
                    <div class="mt-3">
                        <p
                            class="truncate text-base font-semibold text-foreground"
                        >
                            {{
                                patientSummary.profile?.location ??
                                'Sin registrar'
                            }}
                        </p>
                        <p class="mt-0.5 text-xs text-muted-foreground">
                            {{
                                patientSummary.emailVerified
                                    ? 'Correo verificado'
                                    : 'Verificación de correo pendiente'
                            }}
                        </p>
                    </div>
                </div>
            </div>

            <div class="grid items-start gap-6 lg:grid-cols-12">
                <section class="app-surface-card flex flex-col lg:col-span-8">
                    <div
                        class="flex items-center justify-between border-b border-border px-5 py-4"
                    >
                        <div>
                            <h2
                                class="text-base font-semibold tracking-tight text-foreground"
                            >
                                Resumen de tu perfil personal
                            </h2>
                            <p class="text-xs text-muted-foreground">
                                Información vinculada a tu cuenta en {{ appName }}
                            </p>
                        </div>
                        <Button variant="ghost" size="sm" as-child>
                            <Link :href="editProfile()">
                                Editar cuenta
                                <ArrowUpRight class="size-3.5" />
                            </Link>
                        </Button>
                    </div>

                    <div class="space-y-6 p-5">
                        <div class="space-y-2">
                            <div
                                class="flex items-center justify-between text-xs"
                            >
                                <span class="font-medium text-foreground">
                                    Progreso de ficha personal
                                </span>
                                <span
                                    class="font-semibold text-foreground tabular-nums"
                                >
                                    {{ patientSummary.profileCompletion }}%
                                </span>
                            </div>
                            <div
                                class="h-2 w-full overflow-hidden rounded-full bg-muted"
                            >
                                <div
                                    class="h-full rounded-full transition-[width] duration-200"
                                    :class="
                                        progressBarClass(
                                            patientSummary.profileCompletion,
                                        )
                                    "
                                    :style="{
                                        width: `${patientSummary.profileCompletion}%`,
                                    }"
                                />
                            </div>
                        </div>

                        <dl class="grid gap-4 text-sm sm:grid-cols-2">
                            <div
                                class="rounded-lg border border-border/70 p-3.5"
                            >
                                <dt class="text-xs text-muted-foreground">
                                    Nombre completo
                                </dt>
                                <dd class="mt-1 font-medium text-foreground">
                                    {{
                                        patientSummary.profile?.fullName ||
                                        authUser?.name ||
                                        '—'
                                    }}
                                </dd>
                            </div>
                            <div
                                class="rounded-lg border border-border/70 p-3.5"
                            >
                                <dt class="text-xs text-muted-foreground">
                                    Correo electrónico
                                </dt>
                                <dd
                                    class="mt-1 truncate font-medium text-foreground"
                                >
                                    {{ authUser?.email ?? '—' }}
                                </dd>
                            </div>
                            <div
                                class="rounded-lg border border-border/70 p-3.5"
                            >
                                <dt class="text-xs text-muted-foreground">
                                    Documento de identidad
                                </dt>
                                <dd
                                    class="mt-1 font-medium text-foreground tabular-nums"
                                >
                                    {{
                                        patientSummary.profile?.document ??
                                        'Sin registrar'
                                    }}
                                </dd>
                            </div>
                            <div
                                class="rounded-lg border border-border/70 p-3.5"
                            >
                                <dt class="text-xs text-muted-foreground">
                                    Teléfono móvil
                                </dt>
                                <dd
                                    class="mt-1 font-medium text-foreground tabular-nums"
                                >
                                    {{
                                        patientSummary.profile?.phoneMobile ??
                                        'Sin registrar'
                                    }}
                                </dd>
                            </div>
                            <div
                                class="rounded-lg border border-border/70 p-3.5"
                            >
                                <dt class="text-xs text-muted-foreground">
                                    Fecha de nacimiento
                                </dt>
                                <dd
                                    class="mt-1 font-medium text-foreground tabular-nums"
                                >
                                    {{
                                        patientSummary.profile?.birthDate ??
                                        'Sin registrar'
                                    }}
                                </dd>
                            </div>
                            <div
                                class="rounded-lg border border-border/70 p-3.5"
                            >
                                <dt class="text-xs text-muted-foreground">
                                    Dirección registrada
                                </dt>
                                <dd class="mt-1 font-medium text-foreground">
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
                    class="app-surface-card flex flex-col self-start lg:col-span-4"
                >
                    <div class="border-b border-border px-5 py-4">
                        <h2
                            class="text-base font-semibold tracking-tight text-foreground"
                        >
                            Tu cuenta y accesos
                        </h2>
                        <p class="text-xs text-muted-foreground">
                            Opciones disponibles para tu perfil
                        </p>
                    </div>

                    <div class="divide-y divide-border">
                        <Link
                            v-for="mod in quickModules"
                            :key="mod.name"
                            :href="mod.href"
                            class="group flex items-center gap-3 px-5 py-3.5 transition-colors hover:bg-muted/40"
                        >
                            <span
                                class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary transition-colors group-hover:bg-primary group-hover:text-primary-foreground"
                            >
                                <component :is="mod.icon" class="size-4" />
                            </span>
                            <div class="min-w-0 flex-1">
                                <p
                                    class="truncate text-sm font-medium text-foreground"
                                >
                                    {{ mod.title }}
                                </p>
                                <p
                                    class="line-clamp-2 text-xs leading-snug text-muted-foreground"
                                >
                                    {{ mod.description }}
                                </p>
                            </div>
                            <ArrowUpRight
                                class="size-4 shrink-0 text-muted-foreground transition-transform group-hover:translate-x-0.5 group-hover:-translate-y-0.5 group-hover:text-foreground"
                            />
                        </Link>

                        <Link
                            v-for="shortcut in accountShortcuts"
                            :key="shortcut.name"
                            :href="shortcut.href"
                            class="group flex items-center gap-3 px-5 py-3.5 transition-colors hover:bg-muted/40"
                        >
                            <span
                                class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-muted text-muted-foreground transition-colors group-hover:bg-primary/10 group-hover:text-primary"
                            >
                                <component :is="shortcut.icon" class="size-4" />
                            </span>
                            <div class="min-w-0 flex-1">
                                <p
                                    class="truncate text-sm font-medium text-foreground"
                                >
                                    {{ shortcut.title }}
                                </p>
                                <p
                                    class="truncate text-xs text-muted-foreground"
                                >
                                    {{ shortcut.description }}
                                </p>
                            </div>
                            <ArrowUpRight
                                class="size-4 shrink-0 text-muted-foreground transition-transform group-hover:translate-x-0.5 group-hover:-translate-y-0.5 group-hover:text-foreground"
                            />
                        </Link>
                    </div>
                </section>
            </div>
        </template>
    </div>
</template>
