<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    Bell,
    CalendarClock,
    CheckCircle2,
    ChevronDown,
    FlaskConical,
    FolderOpen,
    HeartPulse,
    Home,
    Moon,
    Search,
    Shield,
    Sun,
    User,
    Video,
    X,
} from '@lucide/vue';
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    watch,
} from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Separator } from '@/components/ui/separator';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { useAppearance } from '@/composables/useAppearance';
import {
    computeDomFormProgress,
    useFormProgressState,
} from '@/composables/useFormProgress';
import { usePatientDashboardState } from '@/composables/usePatientDashboard';
import { index as patientDocumentsIndex } from '@/routes/patient-dashboard/documents';
import { index as patientHomeCareIndex } from '@/routes/patient-dashboard/home-care';
import { edit as editProfile } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';
import type { BreadcrumbItem } from '@/types';

const props = withDefaults(
    defineProps<{
        breadcrumbs?: BreadcrumbItem[];
    }>(),
    {
        breadcrumbs: () => [],
    },
);

type HeaderAuthProps = {
    auth?: {
        user?: {
            name?: string | null;
            email?: string | null;
        } | null;
        activeRole?: {
            name?: string | null;
            slug?: string | null;
        } | null;
        moduleDisplayNames?: Record<string, string>;
    };
};

const page = usePage<HeaderAuthProps>();
const { resolvedAppearance, updateAppearance } = useAppearance();
const { formProgress, setAutoFormProgress } = useFormProgressState();
const {
    patientSearchQuery,
    openHealthSummary,
    toggleMobileSearch,
    clearSearch,
} = usePatientDashboardState();

const progressAriaLabel = computed(
    () =>
        formProgress.value.label ||
        'Avance de campos obligatorios del formulario',
);

const progressValueText = computed(
    () =>
        `${formProgress.value.percentage}% completado (${formProgress.value.completed} de ${formProgress.value.total} campos obligatorios)`,
);

const progressStageClass = computed(() => `is-${formProgress.value.stage}`);

const progressFillStyle = computed(() => ({
    transform: `scaleX(${formProgress.value.percentage / 100})`,
}));

let scanRafId: number | null = null;
let domObserver: MutationObserver | null = null;
let scanRoot: HTMLElement | null = null;

function runAutoScan(): void {
    if (typeof document === 'undefined') {
        return;
    }

    const root =
        scanRoot ??
        document.querySelector<HTMLElement>('main[data-slot="sidebar-inset"], main') ??
        document.body;

    if (!root) {
        setAutoFormProgress(null);

        return;
    }

    setAutoFormProgress(computeDomFormProgress(root));
}

function scheduleAutoScan(): void {
    if (typeof window === 'undefined') {
        return;
    }

    if (scanRafId !== null) {
        window.cancelAnimationFrame(scanRafId);
    }

    scanRafId = window.requestAnimationFrame(() => {
        scanRafId = null;
        runAutoScan();
    });
}

function handleDomFormChange(): void {
    scheduleAutoScan();
}

onMounted(() => {
    if (typeof document === 'undefined' || typeof window === 'undefined') {
        return;
    }

    scanRoot =
        document.querySelector<HTMLElement>(
            'main[data-slot="sidebar-inset"], main',
        ) ?? document.body;

    if (!scanRoot) {
        return;
    }

    runAutoScan();

    scanRoot.addEventListener('input', handleDomFormChange, true);
    scanRoot.addEventListener('change', handleDomFormChange, true);
    scanRoot.addEventListener('reset', handleDomFormChange, true);

    if (typeof MutationObserver !== 'undefined') {
        domObserver = new MutationObserver(() => {
            scheduleAutoScan();
        });

        domObserver.observe(scanRoot, {
            childList: true,
            subtree: true,
            attributes: true,
            attributeFilter: [
                'required',
                'aria-required',
                'disabled',
                'aria-disabled',
                'hidden',
                'class',
                'data-state',
                'data-value',
                'aria-checked',
            ],
        });
    }
});

watch(
    () => [page.component, page.url],
    () => {
        void nextTick(() => {
            scheduleAutoScan();
        });
    },
);

onBeforeUnmount(() => {
    if (typeof window !== 'undefined' && scanRafId !== null) {
        window.cancelAnimationFrame(scanRafId);
        scanRafId = null;
    }

    if (scanRoot) {
        scanRoot.removeEventListener('input', handleDomFormChange, true);
        scanRoot.removeEventListener('change', handleDomFormChange, true);
        scanRoot.removeEventListener('reset', handleDomFormChange, true);
        scanRoot = null;
    }

    if (domObserver) {
        domObserver.disconnect();
        domObserver = null;
    }

    setAutoFormProgress(null);
});

const STATIC_SECTION_LABELS: Record<string, string> = {
    dashboard: 'Panel Principal',
    users: 'Usuarios',
    roles: 'Roles',
    permissions: 'Permisos',
    modules: 'Módulos',
    states: 'Estados',
    municipalities: 'Municipios',
    settings: 'Configuración',
};

const isPatientDashboard = computed(
    () => page.component === 'patient_dashboard/Index',
);

const resolvedBreadcrumbs = computed<BreadcrumbItem[]>(() => {
    if (props.breadcrumbs.length > 0) {
        return props.breadcrumbs;
    }

    const rawPath = ((page.url as string | undefined) ?? '').split('?')[0] ?? '';
    const segments = rawPath.split('/').filter(Boolean);
    const primarySegment = segments[0] ?? 'dashboard';
    const moduleNames = page.props.auth?.moduleDisplayNames ?? {};

    const label =
        moduleNames[primarySegment] ??
        STATIC_SECTION_LABELS[primarySegment] ??
        primarySegment.charAt(0).toUpperCase() + primarySegment.slice(1);

    if (primarySegment === 'dashboard') {
        return [{ title: 'Panel Principal', href: '/dashboard' }];
    }

    return [
        { title: 'Panel Principal', href: '/dashboard' },
        { title: label, href: `/${primarySegment}` },
    ];
});

const activeRoleName = computed<string | null>(
    () => page.props.auth?.activeRole?.name ?? null,
);

const userDisplayName = computed<string>(
    () => page.props.auth?.user?.name?.trim() || 'Paciente',
);

const userInitial = computed<string>(
    () => userDisplayName.value.charAt(0).toUpperCase() || 'P',
);

const PATIENT_NOTIFICATIONS = [
    {
        id: 'notif-video',
        icon: Video,
        title: 'Videoconsulta hoy a las 10:30 AM',
        detail: 'Dra. Elena Rostova · Medicina General',
    },
    {
        id: 'notif-cardio',
        icon: CalendarClock,
        title: 'Consulta presencial mañana 09:15 AM',
        detail: 'Dr. Lucas Mendoza · Consultorio 304',
    },
    {
        id: 'notif-lab',
        icon: FlaskConical,
        title: 'Recordatorio de ayuno (8 horas)',
        detail: 'Exámenes de Sangre Completos · Jue 17 Dic',
    },
];

function toggleAppearance(): void {
    updateAppearance(resolvedAppearance.value === 'dark' ? 'light' : 'dark');
}
</script>

<template>
    <header class="app-header-bar">
        <div class="d-flex align-items-center gap-2 min-w-0">
            <SidebarTrigger aria-label="Alternar barra lateral" />
            <Separator
                orientation="vertical"
                class="clinic-header-sep me-1"
                :class="{ 'd-none d-md-block': isPatientDashboard }"
            />
            <div v-if="isPatientDashboard" class="d-md-none min-w-0">
                <AppLogo />
            </div>
            <Breadcrumbs
                :breadcrumbs="resolvedBreadcrumbs"
                :class="{ 'd-none d-md-flex': isPatientDashboard }"
            />
        </div>

        <div class="d-flex align-items-center gap-2">
            <!-- Indicador compacto de avance de formulario obligatorio -->
            <div
                v-if="formProgress.active"
                class="app-header-progress-pill clinic-tabular"
                :class="progressStageClass"
                :title="progressValueText"
            >
                <CheckCircle2
                    v-if="formProgress.stage === 'complete'"
                    :size="14"
                    aria-hidden="true"
                />
                <span
                    v-else
                    class="app-header-progress-dot"
                    aria-hidden="true"
                />
                <span class="d-none d-md-inline"
                    >{{ formProgress.completed }}/{{ formProgress.total }} ·</span
                >
                <span class="fw-semibold">{{ formProgress.percentage }}%</span>
            </div>

            <!-- Controles de cabecera específicos del Dashboard de Pacientes -->
            <template v-if="isPatientDashboard">
                <!-- Búsqueda rápida -->
                <div class="patient-topbar-search d-none d-md-flex">
                    <Search
                        :size="15"
                        class="patient-topbar-search-icon"
                        aria-hidden="true"
                    />
                    <input
                        id="patient-quick-search"
                        v-model="patientSearchQuery"
                        name="patient_quick_search"
                        type="search"
                        class="form-control form-control-sm patient-topbar-search-input"
                        placeholder="Buscar médicos, citas..."
                        aria-label="Buscar médicos, citas o laboratorios"
                    />
                    <button
                        v-if="patientSearchQuery"
                        type="button"
                        class="patient-topbar-search-clear"
                        aria-label="Limpiar búsqueda"
                        @click="clearSearch"
                    >
                        <X :size="14" aria-hidden="true" />
                    </button>
                </div>

                <!-- Botón búsqueda rápida en móvil -->
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    class="rounded-circle d-md-none"
                    aria-label="Buscar médicos o citas"
                    title="Buscar"
                    @click="toggleMobileSearch"
                >
                    <Search
                        :size="17"
                        class="text-body-secondary"
                        aria-hidden="true"
                    />
                </Button>

                <!-- Notificaciones -->
                <DropdownMenu>
                    <DropdownMenuTrigger as-child>
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            class="rounded-circle position-relative"
                            aria-label="Notificaciones de citas"
                            title="Notificaciones"
                        >
                            <Bell
                                :size="17"
                                class="text-body-secondary"
                                aria-hidden="true"
                            />
                            <span
                                class="patient-notif-dot"
                                aria-hidden="true"
                            />
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent
                        align="end"
                        style="min-width: 19rem; max-width: 22rem"
                    >
                        <DropdownMenuLabel
                            class="d-flex align-items-center justify-content-between py-2"
                        >
                            <span>Notificaciones</span>
                            <span
                                class="badge rounded-pill bg-primary-subtle text-primary-emphasis"
                            >
                                {{ PATIENT_NOTIFICATIONS.length }} nuevas
                            </span>
                        </DropdownMenuLabel>
                        <DropdownMenuSeparator />
                        <DropdownMenuGroup>
                            <DropdownMenuItem
                                v-for="item in PATIENT_NOTIFICATIONS"
                                :key="item.id"
                                class="align-items-start py-2"
                            >
                                <component
                                    :is="item.icon"
                                    :size="16"
                                    class="text-primary mt-1 flex-shrink-0"
                                    aria-hidden="true"
                                />
                                <div class="min-w-0">
                                    <div
                                        class="clinic-text-xs fw-semibold text-body"
                                    >
                                        {{ item.title }}
                                    </div>
                                    <div
                                        class="clinic-text-xs text-body-secondary"
                                    >
                                        {{ item.detail }}
                                    </div>
                                </div>
                            </DropdownMenuItem>
                        </DropdownMenuGroup>
                    </DropdownMenuContent>
                </DropdownMenu>

                <!-- Dropdown de usuario (Paciente) -->
                <DropdownMenu>
                    <DropdownMenuTrigger as-child>
                        <button
                            type="button"
                            class="patient-user-trigger"
                            aria-label="Menú de cuenta del paciente"
                        >
                            <span
                                class="patient-user-avatar"
                                aria-hidden="true"
                            >
                                {{ userInitial }}
                            </span>
                            <span
                                class="d-none d-sm-inline clinic-text-sm fw-semibold text-body text-truncate"
                                style="max-width: 9rem"
                            >
                                {{ userDisplayName }}
                            </span>
                            <ChevronDown
                                :size="15"
                                class="text-body-secondary flex-shrink-0"
                                aria-hidden="true"
                            />
                        </button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent
                        align="end"
                        style="min-width: 14.5rem"
                    >
                        <DropdownMenuGroup>
                            <DropdownMenuItem :as-child="true">
                                <Link
                                    :href="patientHomeCareIndex()"
                                    class="d-flex align-items-center gap-2 w-100"
                                >
                                    <Home :size="16" aria-hidden="true" />
                                    <span>Atención domiciliaria</span>
                                </Link>
                            </DropdownMenuItem>
                            <DropdownMenuItem :as-child="true">
                                <Link
                                    :href="patientDocumentsIndex()"
                                    class="d-flex align-items-center gap-2 w-100"
                                >
                                    <FolderOpen :size="16" aria-hidden="true" />
                                    <span>Mis documentos</span>
                                </Link>
                            </DropdownMenuItem>
                            <DropdownMenuItem :as-child="true">
                                <Link
                                    :href="editProfile()"
                                    class="d-flex align-items-center gap-2 w-100"
                                >
                                    <User :size="16" aria-hidden="true" />
                                    <span>Perfil</span>
                                </Link>
                            </DropdownMenuItem>
                            <DropdownMenuItem :as-child="true">
                                <Link
                                    :href="editSecurity()"
                                    class="d-flex align-items-center gap-2 w-100"
                                >
                                    <Shield :size="16" aria-hidden="true" />
                                    <span>Seguridad</span>
                                </Link>
                            </DropdownMenuItem>
                            <DropdownMenuItem
                                class="d-flex align-items-center gap-2"
                                @select="openHealthSummary"
                            >
                                <HeartPulse :size="16" aria-hidden="true" />
                                <span>Resumen de salud</span>
                            </DropdownMenuItem>
                        </DropdownMenuGroup>
                    </DropdownMenuContent>
                </DropdownMenu>
            </template>

            <!-- Píldora de rol en el resto de módulos -->
            <span
                v-else-if="activeRoleName"
                class="d-none d-sm-inline-flex align-items-center rounded-pill clinic-glass-subtle px-3 py-1 clinic-text-xs fw-medium text-body"
            >
                {{ activeRoleName }}
            </span>

            <Button
                type="button"
                variant="ghost"
                size="icon"
                class="rounded-circle"
                :aria-label="
                    resolvedAppearance === 'dark'
                        ? 'Cambiar a modo claro'
                        : 'Cambiar a modo oscuro'
                "
                :title="
                    resolvedAppearance === 'dark'
                        ? 'Cambiar a modo claro'
                        : 'Cambiar a modo oscuro'
                "
                @click="toggleAppearance"
            >
                <Sun
                    v-if="resolvedAppearance === 'dark'"
                    :size="16"
                    class="text-body-secondary"
                    aria-hidden="true"
                />
                <Moon
                    v-else
                    :size="16"
                    class="text-body-secondary"
                    aria-hidden="true"
                />
            </Button>
        </div>

        <div
            v-if="formProgress.active"
            class="app-header-progress-track"
            role="progressbar"
            :aria-label="progressAriaLabel"
            aria-valuemin="0"
            aria-valuemax="100"
            :aria-valuenow="formProgress.percentage"
            :aria-valuetext="progressValueText"
            :data-stage="formProgress.stage"
            :title="progressValueText"
        >
            <span
                class="app-header-progress-fill"
                :class="progressStageClass"
                :style="progressFillStyle"
            />
        </div>
    </header>
</template>

<style scoped>
.patient-topbar-search {
    position: relative;
    align-items: center;
    width: clamp(12.5rem, 18vw, 17.5rem);
}

.patient-topbar-search-icon {
    position: absolute;
    left: 0.75rem;
    color: var(--bs-secondary-color);
    pointer-events: none;
}

.patient-topbar-search-input {
    padding-left: 2.15rem;
    padding-right: 1.9rem;
    border-radius: var(--bs-border-radius);
    font-size: var(--clinic-text-xs);
}

.patient-topbar-search-clear {
    position: absolute;
    right: 0.45rem;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 1.35rem;
    height: 1.35rem;
    padding: 0;
    border: 0;
    border-radius: 9999px;
    background: transparent;
    color: var(--bs-secondary-color);
    cursor: pointer;
}

.patient-topbar-search-clear:hover {
    background-color: var(--bs-secondary-bg);
    color: var(--bs-body-color);
}

.patient-notif-dot {
    position: absolute;
    top: 0.48rem;
    right: 0.52rem;
    width: 0.45rem;
    height: 0.45rem;
    border-radius: 9999px;
    background-color: var(--bs-primary);
    box-shadow: 0 0 0 2px var(--clinic-surface);
}

.patient-user-trigger {
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    padding: 0.25rem 0.65rem 0.25rem 0.35rem;
    border-radius: 9999px;
    border: 1px solid var(--clinic-glass-surface-border);
    background-color: var(--clinic-glass-subtle-bg);
    color: var(--bs-body-color);
    cursor: pointer;
    transition:
        background-color var(--clinic-duration-fast) var(--clinic-ease-out),
        border-color var(--clinic-duration-fast) var(--clinic-ease-out),
        box-shadow var(--clinic-duration-fast) var(--clinic-ease-out);
}

.patient-user-trigger:hover {
    border-color: rgba(var(--bs-primary-rgb), 0.38);
    background-color: var(--bs-primary-bg-subtle);
}

.patient-user-trigger:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.patient-user-avatar {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 1.75rem;
    height: 1.75rem;
    border-radius: 9999px;
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    font-size: var(--clinic-text-xs);
    font-weight: 700;
    flex-shrink: 0;
}
</style>
