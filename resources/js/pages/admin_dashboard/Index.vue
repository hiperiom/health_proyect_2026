<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    Activity,
    AlertTriangle,
    ArrowUpRight,
    BookOpenText,
    Building2,
    CalendarClock,
    CalendarDays,
    CheckCircle2,
    ClipboardList,
    ExternalLink,
    Eye,
    FileHeart,
    Hospital,
    Info,
    MapPin,
    Search,
    ShieldAlert,
    Stethoscope,
    UserCheck,
    Users,
} from '@lucide/vue';
import type { Component } from 'vue';
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Sheet,
    SheetClose,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { getInitials } from '@/composables/useInitials';
import type {
    AdminAppointmentRow,
    AdminBranchRow,
    AdminClinicalOpsMetrics,
    AdminDashboardKpis,
    AdminDashboardRange,
    AdminHealthCenterOption,
    AdminInfrastructureMetrics,
    AdminOperationalAlert,
    AdminOperationalShortcut,
    AdminOperationalUserRow,
    AdminScopeNotice,
    AdminShiftRow,
    AdminSpecialtyCoverageRow,
    AdminWorkforceMetrics,
} from '@/types/admin_dashboard';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: '/dashboard' },
            { title: 'Dashboard Administrador', href: '/admin-dashboard' },
        ],
    }),
});

const props = defineProps<{
    filters: {
        health_center_id: number | null;
        range: AdminDashboardRange;
    };
    healthCenterOptions: AdminHealthCenterOption[];
    kpis: AdminDashboardKpis;
    infrastructure: AdminInfrastructureMetrics;
    workforce: AdminWorkforceMetrics;
    clinicalOps: AdminClinicalOpsMetrics;
    branches: AdminBranchRow[];
    upcomingAppointments: AdminAppointmentRow[];
    activeShifts: AdminShiftRow[];
    specialtyCoverage: AdminSpecialtyCoverageRow[];
    recentOperationalUsers: AdminOperationalUserRow[];
    alerts: AdminOperationalAlert[];
    shortcuts: AdminOperationalShortcut[];
    scopeNotice: AdminScopeNotice;
}>();

const selectedCenter = ref<string>(
    props.filters.health_center_id
        ? String(props.filters.health_center_id)
        : 'all',
);
const activeRange = ref<AdminDashboardRange>(props.filters.range ?? '7d');
const branchSearch = ref('');
const branchStatusFilter = ref<'all' | 'active' | 'inactive'>('all');
const operationsTab = ref<'appointments' | 'shifts'>('appointments');

const detailSheetOpen = ref(false);
const selectedBranch = ref<AdminBranchRow | null>(null);

const RANGE_OPTIONS: Array<{ value: AdminDashboardRange; label: string }> = [
    { value: 'today', label: 'Hoy' },
    { value: '7d', label: '7 días' },
    { value: '30d', label: '30 días' },
];

const SHORTCUT_ICONS: Record<string, Component> = {
    'health-centers': Hospital,
    ambulatories: Building2,
    'consulting-rooms': Building2,
    doctors: UserCheck,
    nurses: Activity,
    'assistance-staff': ClipboardList,
    'appointment-organizer': CalendarDays,
    'staff-shifts': CalendarClock,
    'medical-records': FileHeart,
    users: Users,
    icd11: BookOpenText,
};

const selectedCenterLabel = computed(() => {
    if (selectedCenter.value === 'all') {
        return 'Todos los Centros de Salud';
    }

    const found = props.healthCenterOptions.find(
        (c) => String(c.id) === selectedCenter.value,
    );

    return found ? found.name : 'Todos los Centros de Salud';
});

const filteredBranches = computed(() => {
    const query = branchSearch.value.trim().toLowerCase();

    return props.branches.filter((branch) => {
        if (branchStatusFilter.value === 'active' && !branch.is_active) {
            return false;
        }
        if (branchStatusFilter.value === 'inactive' && branch.is_active) {
            return false;
        }
        if (query === '') {
            return true;
        }

        return (
            branch.name.toLowerCase().includes(query) ||
            (branch.health_center_name ?? '').toLowerCase().includes(query) ||
            (branch.description ?? '').toLowerCase().includes(query)
        );
    });
});

const maxSpecialtyDoctors = computed(() =>
    Math.max(1, ...props.specialtyCoverage.map((item) => item.doctors_count)),
);

const consultingRoomRate = computed(() => {
    if (props.kpis.total_consulting_rooms === 0) {
        return 0;
    }

    return Math.round(
        (props.kpis.active_consulting_rooms /
            props.kpis.total_consulting_rooms) *
            100,
    );
});

const staffActiveRate = computed(() => {
    if (props.kpis.total_clinical_staff === 0) {
        return 0;
    }

    return Math.round(
        (props.kpis.active_clinical_staff / props.kpis.total_clinical_staff) *
            100,
    );
});

function applyFilters(
    nextCenter: string = selectedCenter.value,
    nextRange: AdminDashboardRange = activeRange.value,
): void {
    selectedCenter.value = nextCenter;
    activeRange.value = nextRange;

    const params: Record<string, string | number> = {
        range: nextRange,
    };

    if (nextCenter !== 'all') {
        params.health_center_id = Number(nextCenter);
    }

    router.get('/admin-dashboard', params, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

function openBranchDetail(branch: AdminBranchRow): void {
    selectedBranch.value = branch;
    detailSheetOpen.value = true;
}

function alertStyle(severity: AdminOperationalAlert['severity']): {
    icon: Component;
    badgeClass: string;
    iconClass: string;
} {
    if (severity === 'critical') {
        return {
            icon: AlertTriangle,
            badgeClass: 'bg-destructive/10 text-destructive',
            iconClass: 'text-destructive',
        };
    }

    if (severity === 'warning') {
        return {
            icon: ShieldAlert,
            badgeClass: 'bg-amber-500/15 text-amber-700 dark:text-amber-300',
            iconClass: 'text-amber-600 dark:text-amber-400',
        };
    }

    return {
        icon: Info,
        badgeClass: 'bg-primary/10 text-primary',
        iconClass: 'text-primary',
    };
}

function appointmentStatusBadge(status: string): {
    label: string;
    classes: string;
} {
    switch (status) {
        case 'confirmed':
            return {
                label: 'Confirmada',
                classes:
                    'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300',
            };
        case 'completed':
            return {
                label: 'Completada',
                classes: 'bg-primary/10 text-primary',
            };
        case 'cancelled':
            return {
                label: 'Cancelada',
                classes: 'bg-destructive/10 text-destructive',
            };
        default:
            return {
                label: 'Pendiente',
                classes: 'bg-amber-500/15 text-amber-700 dark:text-amber-300',
            };
    }
}

function shiftStatusBadge(status: string): { label: string; classes: string } {
    switch (status) {
        case 'active':
        case 'in_progress':
            return {
                label: 'En curso',
                classes:
                    'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300',
            };
        case 'completed':
        case 'handed_over':
            return {
                label: 'Relevada',
                classes: 'bg-muted text-muted-foreground',
            };
        default:
            return {
                label: 'Programada',
                classes: 'bg-primary/10 text-primary',
            };
    }
}
</script>

<template>
    <div class="flex flex-1 flex-col gap-6 px-4 py-6 sm:px-6">
        <Head title="Dashboard Administrador" />

        <!-- Encabezado y controles globales -->
        <div
            class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between"
        >
            <Heading
                variant="page"
                title="Dashboard Administrador"
                description="Control operativo de la red de salud, consultorios, equipo clínico, agendas y guardias institucionales."
            />

            <div class="flex flex-wrap items-center gap-2.5">
                <div class="w-full sm:w-64">
                    <Label for="admin_dash_center" class="sr-only">
                        Filtrar por Centro de Salud
                    </Label>
                    <Select
                        :model-value="selectedCenter"
                        name="health_center_id"
                        @update:model-value="
                            applyFilters(String($event), activeRange)
                        "
                    >
                        <SelectTrigger
                            id="admin_dash_center"
                            class="w-full bg-card"
                        >
                            <SelectValue
                                placeholder="Todos los Centros de Salud"
                            >
                                {{ selectedCenterLabel }}
                            </SelectValue>
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">
                                Todos los Centros de Salud
                            </SelectItem>
                            <SelectItem
                                v-for="center in healthCenterOptions"
                                :key="center.id"
                                :value="String(center.id)"
                            >
                                {{ center.name }} ({{
                                    center.center_type_label
                                }})
                            </SelectItem>
                        </SelectContent>
                    </Select>
                </div>

                <div
                    role="group"
                    aria-label="Rango de análisis operativo"
                    class="inline-flex w-full rounded-lg border border-border bg-muted/40 p-0.5 sm:w-auto"
                >
                    <button
                        v-for="opt in RANGE_OPTIONS"
                        :key="opt.value"
                        type="button"
                        class="flex-1 rounded-md px-3 py-1.5 min-h-11 sm:min-h-8 sm:flex-none text-xs font-medium whitespace-nowrap transition-colors"
                        :class="
                            activeRange === opt.value
                                ? 'bg-card text-foreground shadow-2xs'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                        @click="applyFilters(selectedCenter, opt.value)"
                    >
                        {{ opt.label }}
                    </button>
                </div>
            </div>
        </div>

        <!-- Franja de telemetría operativa (4 columnas unificadas) -->
        <section
            aria-label="Indicadores operativos clave"
            class="app-surface-card grid grid-cols-2 xl:grid-cols-4"
        >
            <div class="border-b border-border p-4 sm:border-r xl:border-b-0">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-medium text-muted-foreground">
                        Sedes y consultorios activos
                    </span>
                    <Hospital class="size-4 text-primary" />
                </div>
                <div class="mt-2 flex items-baseline gap-2">
                    <span
                        class="text-2xl font-semibold tracking-tight text-foreground tabular-nums"
                    >
                        {{ kpis.active_branches }}/{{ kpis.total_branches }}
                    </span>
                    <span class="text-xs text-muted-foreground">
                        sucursales
                    </span>
                </div>
                <p class="mt-1 text-xs text-muted-foreground tabular-nums">
                    {{ kpis.active_health_centers }} centros ·
                    {{ kpis.active_consulting_rooms }}/{{
                        kpis.total_consulting_rooms
                    }}
                    consultorios ({{ consultingRoomRate }}%)
                </p>
            </div>

            <div class="border-b border-border p-4 xl:border-r xl:border-b-0">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-medium text-muted-foreground">
                        Equipo de salud activo
                    </span>
                    <Stethoscope class="size-4 text-primary" />
                </div>
                <div class="mt-2 flex items-baseline gap-2">
                    <span
                        class="text-2xl font-semibold tracking-tight text-foreground tabular-nums"
                    >
                        {{ kpis.active_clinical_staff }}
                    </span>
                    <span class="text-xs text-muted-foreground tabular-nums">
                        de {{ kpis.total_clinical_staff }} ({{
                            staffActiveRate
                        }}%)
                    </span>
                </div>
                <p class="mt-1 text-xs text-muted-foreground tabular-nums">
                    {{ workforce.doctors_active }} médicos ·
                    {{ workforce.nurses_active }} enfermería ·
                    {{ workforce.assistance_active }} asistencial
                </p>
            </div>

            <div class="border-b border-border p-4 sm:border-r sm:border-b-0">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-medium text-muted-foreground">
                        Citas y guardias
                    </span>
                    <CalendarDays class="size-4 text-primary" />
                </div>
                <div class="mt-2 flex items-baseline gap-2">
                    <span
                        class="text-2xl font-semibold tracking-tight text-foreground tabular-nums"
                    >
                        {{ kpis.appointments_in_range }}
                    </span>
                    <span class="text-xs text-muted-foreground">
                        citas en periodo
                    </span>
                </div>
                <p class="mt-1 text-xs text-muted-foreground tabular-nums">
                    {{ kpis.appointments_today }} citas hoy ·
                    {{ kpis.active_shifts_today }} guardias activas
                </p>
            </div>

            <div class="p-4">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-medium text-muted-foreground">
                        Episodios HCE y cuentas
                    </span>
                    <FileHeart class="size-4 text-primary" />
                </div>
                <div class="mt-2 flex items-baseline gap-2">
                    <span
                        class="text-2xl font-semibold tracking-tight text-foreground tabular-nums"
                    >
                        {{ kpis.open_episodes }}
                    </span>
                    <span
                        class="text-xs font-medium whitespace-nowrap tabular-nums"
                        :class="
                            kpis.open_emergencies > 0
                                ? 'text-destructive'
                                : 'text-muted-foreground'
                        "
                    >
                        {{ kpis.open_emergencies }} emergencias
                    </span>
                </div>
                <p class="mt-1 text-xs text-muted-foreground tabular-nums">
                    {{ kpis.operational_users_active }}/{{
                        kpis.operational_users_total
                    }}
                    cuentas operativas activas
                </p>
            </div>
        </section>

        <!-- Cuadrícula operativa principal 8 / 4 -->
        <div class="grid grid-cols-1 items-start gap-6 xl:grid-cols-12">
            <!-- Columna izquierda: Red de sedes, operación clínica y plantilla -->
            <div class="space-y-6 xl:col-span-8">
                <!-- 1. Red de Salud y Sucursales -->
                <section class="app-surface-card overflow-hidden">
                    <div
                        class="flex flex-col gap-3 border-b border-border px-5 py-4 sm:flex-row sm:items-center sm:justify-between"
                    >
                        <div>
                            <h2
                                class="text-base font-semibold tracking-tight text-foreground"
                            >
                                Red de Salud y Sucursales
                            </h2>
                            <p class="text-xs text-muted-foreground">
                                Estado operativo de sedes, vinculación a centros
                                y episodios clínicos activos
                            </p>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            <div class="relative w-full sm:w-52">
                                <Label
                                    for="admin_branch_search"
                                    class="sr-only"
                                >
                                    Buscar sucursal
                                </Label>
                                <Search
                                    class="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground"
                                />
                                <Input
                                    id="admin_branch_search"
                                    v-model="branchSearch"
                                    name="branch_search"
                                    type="search"
                                    placeholder="Filtrar sucursal..."
                                    class="min-h-11 sm:min-h-8 pl-8 text-base sm:text-xs"
                                />
                            </div>

                            <div
                                class="inline-flex rounded-md border border-border bg-muted/40 p-0.5 text-[11px]"
                            >
                                <button
                                    type="button"
                                    class="rounded px-2 py-1 font-medium transition-colors"
                                    :class="
                                        branchStatusFilter === 'all'
                                            ? 'bg-card text-foreground shadow-2xs'
                                            : 'text-muted-foreground hover:text-foreground'
                                    "
                                    @click="branchStatusFilter = 'all'"
                                >
                                    Todas
                                </button>
                                <button
                                    type="button"
                                    class="rounded px-2 py-1 font-medium transition-colors"
                                    :class="
                                        branchStatusFilter === 'active'
                                            ? 'bg-card text-foreground shadow-2xs'
                                            : 'text-muted-foreground hover:text-foreground'
                                    "
                                    @click="branchStatusFilter = 'active'"
                                >
                                    Activas
                                </button>
                                <button
                                    type="button"
                                    class="rounded px-2 py-1 font-medium transition-colors"
                                    :class="
                                        branchStatusFilter === 'inactive'
                                            ? 'bg-card text-foreground shadow-2xs'
                                            : 'text-muted-foreground hover:text-foreground'
                                    "
                                    @click="branchStatusFilter = 'inactive'"
                                >
                                    Inactivas
                                </button>
                            </div>
                        </div>
                    </div>

                    <div
                        v-if="filteredBranches.length > 0"
                        class="divide-y divide-border"
                    >
                        <div
                            v-for="branch in filteredBranches"
                            :key="branch.id"
                            class="flex flex-col gap-3 px-5 py-3.5 transition-colors hover:bg-muted/35 sm:flex-row sm:items-center sm:justify-between"
                        >
                            <div class="min-w-0 space-y-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <p
                                        class="truncate text-sm font-medium text-foreground"
                                    >
                                        {{ branch.name }}
                                    </p>
                                    <span
                                        class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-medium whitespace-nowrap"
                                        :class="
                                            branch.is_active
                                                ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300'
                                                : 'bg-muted text-muted-foreground'
                                        "
                                    >
                                        {{
                                            branch.is_active
                                                ? 'Operativa'
                                                : 'Inactiva'
                                        }}
                                    </span>
                                    <span
                                        v-if="branch.open_episodes_count > 0"
                                        class="inline-flex items-center rounded-full bg-primary/10 px-2 py-0.5 text-[11px] font-medium whitespace-nowrap text-primary tabular-nums"
                                    >
                                        {{ branch.open_episodes_count }}
                                        episodios abiertos
                                    </span>
                                </div>
                                <p
                                    class="truncate text-xs text-muted-foreground"
                                >
                                    <template v-if="branch.health_center_name">
                                        {{ branch.health_center_name }}
                                        <span v-if="branch.health_center_type">
                                            · {{ branch.health_center_type }}
                                        </span>
                                    </template>
                                    <template v-else>
                                        Sucursal independiente (sin centro de
                                        salud padre)
                                    </template>
                                </p>
                            </div>

                            <div class="flex shrink-0 items-center gap-2">
                                <a
                                    v-if="branch.google_maps_url"
                                    :href="branch.google_maps_url"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="inline-flex min-h-11 sm:min-h-8 items-center gap-1 rounded-md border border-border bg-card px-2.5 text-xs font-medium text-muted-foreground transition-colors hover:text-foreground"
                                >
                                    <MapPin class="size-3.5" />
                                    Mapa
                                </a>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    class="min-h-11 sm:min-h-8 bg-card text-xs"
                                    @click="openBranchDetail(branch)"
                                >
                                    <Eye class="size-3.5" />
                                    Ver detalle
                                </Button>
                            </div>
                        </div>
                    </div>

                    <div
                        v-else
                        class="px-5 py-10 text-center text-xs text-muted-foreground"
                    >
                        No hay sucursales que coincidan con el filtro actual.
                    </div>
                </section>

                <!-- 2. Operación Clínica: Citas y Guardias -->
                <section class="app-surface-card overflow-hidden">
                    <div
                        class="flex flex-col gap-3 border-b border-border px-5 py-4 sm:flex-row sm:items-center sm:justify-between"
                    >
                        <div>
                            <h2
                                class="text-base font-semibold tracking-tight text-foreground"
                            >
                                Operación Clínica y Cobertura de Turnos
                            </h2>
                            <p class="text-xs text-muted-foreground">
                                Seguimiento de citas programadas y guardias del
                                equipo asistencial
                            </p>
                        </div>

                        <div
                            class="inline-flex rounded-lg border border-border bg-muted/40 p-0.5 text-xs"
                        >
                            <button
                                type="button"
                                class="rounded-md px-3 py-1 font-medium whitespace-nowrap transition-colors"
                                :class="
                                    operationsTab === 'appointments'
                                        ? 'bg-card text-foreground shadow-2xs'
                                        : 'text-muted-foreground hover:text-foreground'
                                "
                                @click="operationsTab = 'appointments'"
                            >
                                Citas ({{ upcomingAppointments.length }})
                            </button>
                            <button
                                type="button"
                                class="rounded-md px-3 py-1 font-medium whitespace-nowrap transition-colors"
                                :class="
                                    operationsTab === 'shifts'
                                        ? 'bg-card text-foreground shadow-2xs'
                                        : 'text-muted-foreground hover:text-foreground'
                                "
                                @click="operationsTab = 'shifts'"
                            >
                                Guardias ({{ activeShifts.length }})
                            </button>
                        </div>
                    </div>

                    <!-- Tab Citas -->
                    <div v-if="operationsTab === 'appointments'">
                        <div
                            v-if="upcomingAppointments.length > 0"
                            class="divide-y divide-border"
                        >
                            <div
                                v-for="appt in upcomingAppointments"
                                :key="appt.id"
                                class="flex flex-col gap-2 px-5 py-3.5 transition-colors hover:bg-muted/35 sm:flex-row sm:items-center sm:justify-between"
                            >
                                <div class="min-w-0 space-y-0.5">
                                    <div
                                        class="flex flex-wrap items-center gap-2"
                                    >
                                        <span
                                            class="rounded bg-primary/10 px-1.5 py-0.5 font-mono text-[11px] font-semibold whitespace-nowrap text-primary tabular-nums"
                                        >
                                            {{ appt.code }}
                                        </span>
                                        <p
                                            class="truncate text-sm font-medium text-foreground"
                                        >
                                            {{ appt.patient_name }}
                                        </p>
                                    </div>
                                    <p
                                        class="truncate text-xs text-muted-foreground"
                                    >
                                        {{ appt.specialty_name }} ·
                                        {{ appt.doctor_name }} ·
                                        {{ appt.outpatient_center }}
                                    </p>
                                </div>

                                <div
                                    class="flex shrink-0 items-center gap-2.5 text-xs"
                                >
                                    <span
                                        class="text-muted-foreground tabular-nums"
                                    >
                                        {{ appt.appointment_date }} ·
                                        {{ appt.appointment_time }}
                                    </span>
                                    <span
                                        class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-medium whitespace-nowrap"
                                        :class="
                                            appointmentStatusBadge(appt.status)
                                                .classes
                                        "
                                    >
                                        {{
                                            appointmentStatusBadge(appt.status)
                                                .label
                                        }}
                                    </span>
                                </div>
                            </div>
                        </div>
                        <div
                            v-else
                            class="px-5 py-10 text-center text-xs text-muted-foreground"
                        >
                            No hay citas registradas en el rango seleccionado.
                        </div>
                    </div>

                    <!-- Tab Guardias -->
                    <div v-else>
                        <div
                            v-if="activeShifts.length > 0"
                            class="divide-y divide-border"
                        >
                            <div
                                v-for="shift in activeShifts"
                                :key="shift.id"
                                class="flex flex-col gap-2 px-5 py-3.5 transition-colors hover:bg-muted/35 sm:flex-row sm:items-center sm:justify-between"
                            >
                                <div class="min-w-0 space-y-0.5">
                                    <div
                                        class="flex flex-wrap items-center gap-2"
                                    >
                                        <span
                                            class="rounded bg-muted px-1.5 py-0.5 font-mono text-[11px] font-semibold whitespace-nowrap text-foreground tabular-nums"
                                        >
                                            {{ shift.code }}
                                        </span>
                                        <p
                                            class="truncate text-sm font-medium text-foreground"
                                        >
                                            {{ shift.staff_name }}
                                        </p>
                                    </div>
                                    <p
                                        class="truncate text-xs text-muted-foreground"
                                    >
                                        {{ shift.service_area }} ·
                                        {{
                                            shift.role_label ||
                                            shift.staff_category
                                        }}
                                    </p>
                                </div>

                                <div
                                    class="flex shrink-0 items-center gap-2.5 text-xs"
                                >
                                    <span
                                        class="text-muted-foreground tabular-nums"
                                    >
                                        {{ shift.shift_date }} ·
                                        {{ shift.time_window }}
                                    </span>
                                    <span
                                        class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-medium whitespace-nowrap"
                                        :class="
                                            shiftStatusBadge(shift.status)
                                                .classes
                                        "
                                    >
                                        {{
                                            shiftStatusBadge(shift.status).label
                                        }}
                                    </span>
                                </div>
                            </div>
                        </div>
                        <div
                            v-else
                            class="px-5 py-10 text-center text-xs text-muted-foreground"
                        >
                            Aún no hay guardias registradas en el sistema.
                        </div>
                    </div>
                </section>

                <!-- 3. Cobertura de Especialidades y Plantilla -->
                <section class="app-surface-card overflow-hidden">
                    <div
                        class="flex items-center justify-between border-b border-border px-5 py-4"
                    >
                        <div>
                            <h2
                                class="text-base font-semibold tracking-tight text-foreground"
                            >
                                Cobertura por Especialidad Médica
                            </h2>
                            <p class="text-xs text-muted-foreground">
                                Distribución de médicos activos sobre el
                                catálogo de especialidades
                            </p>
                        </div>
                        <span
                            class="rounded bg-muted px-2 py-0.5 text-xs font-medium text-muted-foreground tabular-nums"
                        >
                            {{ workforce.specialties_total }} especialidades
                        </span>
                    </div>

                    <div
                        class="grid grid-cols-2 gap-3 border-b border-border bg-muted/30 px-5 py-3 text-xs sm:grid-cols-4"
                    >
                        <div>
                            <p class="text-muted-foreground">Doctores</p>
                            <p
                                class="mt-0.5 font-semibold text-foreground tabular-nums"
                            >
                                {{ workforce.doctors_active }}/{{
                                    workforce.doctors_total
                                }}
                            </p>
                        </div>
                        <div>
                            <p class="text-muted-foreground">Enfermería</p>
                            <p
                                class="mt-0.5 font-semibold text-foreground tabular-nums"
                            >
                                {{ workforce.nurses_active }}/{{
                                    workforce.nurses_total
                                }}
                            </p>
                        </div>
                        <div>
                            <p class="text-muted-foreground">Asistencial</p>
                            <p
                                class="mt-0.5 font-semibold text-foreground tabular-nums"
                            >
                                {{ workforce.assistance_active }}/{{
                                    workforce.assistance_total
                                }}
                            </p>
                        </div>
                        <div>
                            <p class="text-muted-foreground">
                                Historias Médicas
                            </p>
                            <p
                                class="mt-0.5 font-semibold text-foreground tabular-nums"
                            >
                                {{ infrastructure.total_medical_records }}
                            </p>
                        </div>
                    </div>

                    <div
                        v-if="specialtyCoverage.length > 0"
                        class="divide-y divide-border"
                    >
                        <div
                            v-for="spec in specialtyCoverage"
                            :key="spec.id"
                            class="flex items-center gap-4 px-5 py-3"
                        >
                            <div class="w-44 shrink-0 truncate text-xs font-medium text-foreground">
                                {{ spec.name }}
                            </div>
                            <div
                                class="h-2 flex-1 overflow-hidden rounded-full bg-muted"
                            >
                                <div
                                    class="h-full rounded-full transition-[width] duration-300"
                                    :class="
                                        spec.doctors_count > 0
                                            ? 'bg-primary'
                                            : 'bg-amber-500/40'
                                    "
                                    :style="{
                                        width: `${Math.max(
                                            spec.doctors_count > 0 ? 12 : 4,
                                            Math.round(
                                                (spec.doctors_count /
                                                    maxSpecialtyDoctors) *
                                                    100,
                                            ),
                                        )}%`,
                                    }"
                                />
                            </div>
                            <span
                                class="w-20 shrink-0 text-right text-xs tabular-nums"
                                :class="
                                    spec.doctors_count > 0
                                        ? 'font-medium text-foreground'
                                        : 'text-amber-700 dark:text-amber-300'
                                "
                            >
                                {{ spec.doctors_count }}
                                {{
                                    spec.doctors_count === 1
                                        ? 'médico'
                                        : 'médicos'
                                }}
                            </span>
                        </div>
                    </div>
                </section>
            </div>

            <!-- Columna derecha: Alertas, accesos operativos y cuentas recientes -->
            <div class="space-y-6 xl:col-span-4">
                <!-- 1. Bandeja de Alertas Operativas -->
                <section class="app-surface-card overflow-hidden">
                    <div
                        class="flex items-center justify-between border-b border-border px-5 py-4"
                    >
                        <div>
                            <h2
                                class="text-base font-semibold tracking-tight text-foreground"
                            >
                                Alertas Operativas
                            </h2>
                            <p class="text-xs text-muted-foreground">
                                Incidencias que requieren gestión administrativa
                            </p>
                        </div>
                        <span
                            class="rounded-full px-2 py-0.5 text-xs font-semibold tabular-nums"
                            :class="
                                alerts.length > 0
                                    ? 'bg-amber-500/15 text-amber-700 dark:text-amber-300'
                                    : 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300'
                            "
                        >
                            {{ alerts.length }}
                        </span>
                    </div>

                    <div
                        v-if="alerts.length > 0"
                        class="divide-y divide-border"
                    >
                        <div
                            v-for="alert in alerts"
                            :key="alert.id"
                            class="space-y-2 px-5 py-3.5"
                        >
                            <div class="flex items-start gap-2.5">
                                <component
                                    :is="alertStyle(alert.severity).icon"
                                    class="mt-0.5 size-4 shrink-0"
                                    :class="alertStyle(alert.severity).iconClass"
                                />
                                <div class="min-w-0 flex-1 space-y-1">
                                    <p
                                        class="text-xs font-semibold text-foreground"
                                    >
                                        {{ alert.title }}
                                    </p>
                                    <p
                                        class="text-xs leading-relaxed text-muted-foreground"
                                    >
                                        {{ alert.detail }}
                                    </p>
                                    <Link
                                        :href="alert.href"
                                        class="inline-flex items-center gap-1 pt-0.5 text-xs font-medium text-primary hover:underline"
                                    >
                                        {{ alert.action_label }}
                                        <ArrowUpRight class="size-3" />
                                    </Link>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div
                        v-else
                        class="flex items-center gap-3 px-5 py-6 text-xs text-muted-foreground"
                    >
                        <CheckCircle2
                            class="size-5 shrink-0 text-emerald-600 dark:text-emerald-400"
                        />
                        <span>
                            Sin alertas operativas pendientes. Todas las sedes y
                            consultorios reportan estado nominal.
                        </span>
                    </div>
                </section>

                <!-- 2. Accesos Operativos (sin gobernanza de Superusuario) -->
                <section class="app-surface-card overflow-hidden">
                    <div class="border-b border-border px-5 py-4">
                        <h2
                            class="text-base font-semibold tracking-tight text-foreground"
                        >
                            Accesos Operativos
                        </h2>
                        <p class="text-xs text-muted-foreground">
                            Módulos administrativos habilitados para tu rol
                        </p>
                    </div>

                    <div
                        v-if="shortcuts.length > 0"
                        class="divide-y divide-border"
                    >
                        <Link
                            v-for="shortcut in shortcuts.slice(0, 7)"
                            :key="shortcut.slug"
                            :href="shortcut.href"
                            class="group flex items-center gap-3 px-5 py-3 transition-colors hover:bg-muted/40"
                        >
                            <span
                                class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary transition-colors group-hover:bg-primary group-hover:text-primary-foreground"
                            >
                                <component
                                    :is="
                                        SHORTCUT_ICONS[shortcut.slug] ??
                                        ClipboardList
                                    "
                                    class="size-4"
                                />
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

                    <div
                        v-else
                        class="px-5 py-6 text-center text-xs text-muted-foreground"
                    >
                        No hay módulos operativos adicionales asignados a este
                        rol.
                    </div>

                    <!-- Aviso claro de alcance no-superusuario -->
                    <div
                        class="border-t border-border bg-muted/35 px-5 py-3 text-[11px] leading-relaxed text-muted-foreground"
                    >
                        <strong class="font-medium text-foreground">
                            Ámbito operativo ({{ scopeNotice.role_label }}):
                        </strong>
                        la configuración de
                        {{ scopeNotice.excluded_governance.join(', ') }} está
                        reservada al rol Superusuario.
                    </div>
                </section>

                <!-- 3. Cuentas Operativas Recientes (excluyendo Superusuario) -->
                <section class="app-surface-card overflow-hidden">
                    <div class="border-b border-border px-5 py-4">
                        <h2
                            class="text-base font-semibold tracking-tight text-foreground"
                        >
                            Cuentas Operativas Recientes
                        </h2>
                        <p class="text-xs text-muted-foreground">
                            Personal clínico y pacientes incorporados
                            (excluyendo Superusuario)
                        </p>
                    </div>

                    <div
                        v-if="recentOperationalUsers.length > 0"
                        class="divide-y divide-border"
                    >
                        <div
                            v-for="account in recentOperationalUsers"
                            :key="account.id"
                            class="flex items-center justify-between gap-3 px-5 py-3 transition-colors hover:bg-muted/35"
                        >
                            <div class="flex min-w-0 items-center gap-2.5">
                                <Avatar class="size-8 shrink-0">
                                    <AvatarFallback
                                        class="bg-primary/10 text-[11px] font-semibold text-primary"
                                    >
                                        {{ getInitials(account.name) }}
                                    </AvatarFallback>
                                </Avatar>
                                <div class="min-w-0">
                                    <p
                                        class="truncate text-xs font-medium text-foreground"
                                    >
                                        {{ account.name }}
                                    </p>
                                    <p
                                        class="truncate text-[11px] text-muted-foreground"
                                    >
                                        {{
                                            account.roles[0]?.name ??
                                            'Sin rol asignado'
                                        }}
                                        · {{ account.created_at_human }}
                                    </p>
                                </div>
                            </div>

                            <span
                                class="shrink-0 rounded-full px-2 py-0.5 text-[11px] font-medium whitespace-nowrap"
                                :class="
                                    account.status === 'active'
                                        ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300'
                                        : 'bg-amber-500/15 text-amber-700 dark:text-amber-300'
                                "
                            >
                                {{ account.status_label }}
                            </span>
                        </div>
                    </div>

                    <div
                        v-else
                        class="px-5 py-8 text-center text-xs text-muted-foreground"
                    >
                        No hay cuentas operativas recientes registradas.
                    </div>
                </section>
            </div>
        </div>

        <!-- Ficha de solo lectura de Sucursal / Sede -->
        <Sheet v-model:open="detailSheetOpen">
            <SheetContent class="flex w-full flex-col sm:max-w-md">
                <SheetHeader class="border-b border-border pb-4">
                    <div class="flex items-center gap-2">
                        <SheetTitle
                            class="text-base font-semibold text-foreground"
                        >
                            Detalle de Sucursal
                        </SheetTitle>
                        <span
                            class="rounded bg-muted px-2 py-0.5 text-[11px] font-medium text-muted-foreground"
                        >
                            Solo lectura
                        </span>
                    </div>
                    <SheetDescription class="text-xs text-muted-foreground">
                        Resumen operativo de la sede seleccionada.
                    </SheetDescription>
                </SheetHeader>

                <div
                    v-if="selectedBranch"
                    class="flex-1 space-y-4 overflow-y-auto px-4 py-4 text-xs"
                >
                    <div class="space-y-1">
                        <p class="text-base font-semibold text-foreground">
                            {{ selectedBranch.name }}
                        </p>
                        <span
                            class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-medium"
                            :class="
                                selectedBranch.is_active
                                    ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300'
                                    : 'bg-muted text-muted-foreground'
                            "
                        >
                            {{
                                selectedBranch.is_active
                                    ? 'Operativa'
                                    : 'Inactiva'
                            }}
                        </span>
                    </div>

                    <div class="space-y-2 rounded-lg bg-muted/35 p-3.5">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-muted-foreground">
                                Centro de Salud padre
                            </span>
                            <span class="font-medium text-foreground">
                                {{
                                    selectedBranch.health_center_name ??
                                    'Independiente'
                                }}
                            </span>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-muted-foreground">
                                Episodios HCE abiertos
                            </span>
                            <span
                                class="font-semibold text-primary tabular-nums"
                            >
                                {{ selectedBranch.open_episodes_count }}
                            </span>
                        </div>
                    </div>

                    <div
                        v-if="selectedBranch.description"
                        class="space-y-1"
                    >
                        <p
                            class="text-[11px] font-semibold tracking-wide text-muted-foreground uppercase"
                        >
                            Descripción operativa
                        </p>
                        <p class="leading-relaxed text-foreground/90">
                            {{ selectedBranch.description }}
                        </p>
                    </div>

                    <a
                        v-if="selectedBranch.google_maps_url"
                        :href="selectedBranch.google_maps_url"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="inline-flex items-center gap-1.5 font-medium text-primary hover:underline"
                    >
                        <MapPin class="size-3.5" />
                        Abrir ubicación en Google Maps
                        <ExternalLink class="size-3" />
                    </a>
                </div>

                <SheetFooter class="border-t border-border pt-3">
                    <SheetClose as-child>
                        <Button type="button" variant="outline">Cerrar</Button>
                    </SheetClose>
                    <Button as-child>
                        <Link href="/health-centers?tab=branches">
                            Administrar sucursales
                        </Link>
                    </Button>
                </SheetFooter>
            </SheetContent>
        </Sheet>
    </div>
</template>
