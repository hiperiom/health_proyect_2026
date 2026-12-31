<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import {
    CheckCircle2,
    ChevronDown,
    Eye,
    Moon,
    Sun,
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
import PatientNotificationBell from '@/components/notifications/PatientNotificationBell.vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Separator } from '@/components/ui/separator';
import { SidebarTrigger } from '@/components/ui/sidebar';
import UserMenuContent from '@/components/UserMenuContent.vue';
import { useAppearance } from '@/composables/useAppearance';
import {
    computeDomFormProgress,
    useFormProgressState,
} from '@/composables/useFormProgress';
import { roleHomePath } from '@/composables/useRoleRouting';
import { useSidebarRolePreview } from '@/composables/useSidebarRolePreview';
import type { BreadcrumbItem, User as UserType } from '@/types';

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
        user?: UserType | null;
        isSuperuser?: boolean;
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
const { isSuperuser, activePreviewRole, clearPreviewRole } =
    useSidebarRolePreview();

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

const isPatientRole = computed(
    () =>
        Boolean(page.props.auth?.user) &&
        page.props.auth?.activeRole?.slug === 'paciente',
);

const isPatientExperience = computed(
    () =>
        isPatientRole.value ||
        page.component === 'patient_dashboard/Index' ||
        page.component.startsWith('patient_relatives/') ||
        page.component.startsWith('patient_documents/') ||
        page.component.startsWith('patient_home_care/'),
);

const hasMobileBottomNav = computed(
    () => Boolean(page.props.auth?.user) || isPatientExperience.value,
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

const authUser = computed<UserType | null>(
    () => (page.props.auth?.user as UserType | null) ?? null,
);

const userDisplayName = computed<string>(
    () => authUser.value?.name?.trim() || 'Paciente',
);

const userInitial = computed<string>(
    () => userDisplayName.value.charAt(0).toUpperCase() || 'P',
);

function handleExitRolePreview(): void {
    clearPreviewRole();
    router.visit(roleHomePath('superusuario'));
}

function toggleAppearance(): void {
    updateAppearance(resolvedAppearance.value === 'dark' ? 'light' : 'dark');
}
</script>

<template>
    <header class="app-header-bar">
        <div class="d-flex align-items-center gap-2 min-w-0 flex-grow-1">
            <SidebarTrigger
                aria-label="Alternar barra lateral"
                :class="{ 'd-none d-md-inline-flex': hasMobileBottomNav }"
            />
            <Separator
                orientation="vertical"
                class="clinic-header-sep me-1"
                :class="{ 'd-none d-md-block': hasMobileBottomNav }"
            />
            <div v-if="isPatientDashboard" class="d-md-none min-w-0">
                <AppLogo variant="compact" :show-subtitle="false" />
            </div>
            <Breadcrumbs
                :breadcrumbs="resolvedBreadcrumbs"
                :class="['min-w-0', { 'd-none d-md-flex': isPatientDashboard }]"
            />
        </div>

        <div class="d-flex align-items-center gap-2 flex-shrink-0">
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

            <Transition name="clinic-sidebar-fade">
                <div
                    v-if="isSuperuser && activePreviewRole"
                    id="header-role-preview-pill"
                    class="clinic-header-preview-pill"
                    role="status"
                >
                    <Eye :size="14" class="flex-shrink-0" aria-hidden="true" />
                    <span class="text-truncate">
                        <span class="d-none d-lg-inline">Vista menú: </span>{{ activePreviewRole.name }}
                    </span>
                    <button
                        type="button"
                        class="clinic-header-preview-close"
                        aria-label="Volver a la vista de Superusuario"
                        title="Volver a la vista de Superusuario"
                        @click="handleExitRolePreview"
                    >
                        <X :size="13" aria-hidden="true" />
                    </button>
                </div>
            </Transition>

            <!-- Campanita de notificaciones en todas las vistas cuando el rol activo es paciente -->
            <PatientNotificationBell v-if="isPatientRole" />

            <!-- Controles de cabecera específicos de la experiencia Paciente -->
            <template v-if="isPatientExperience">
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
                        :side-offset="4"
                        class="rounded-3"
                        style="min-width: 14.5rem"
                    >
                        <UserMenuContent v-if="authUser" :user="authUser" />
                    </DropdownMenuContent>
                </DropdownMenu>
            </template>

            <!-- Píldora de rol y menú compacto de cuenta/sede en móvil para el resto de módulos -->
            <template v-else>
                <span
                    v-if="activeRoleName"
                    class="d-none d-sm-inline-flex align-items-center rounded-pill clinic-glass-subtle px-3 py-1 clinic-text-xs fw-medium text-body"
                >
                    {{ activeRoleName }}
                </span>

                <DropdownMenu v-if="authUser">
                    <DropdownMenuTrigger as-child>
                        <button
                            type="button"
                            class="mobile-account-trigger d-inline-flex d-md-none"
                            aria-label="Menú de cuenta y sede"
                            :title="`${userDisplayName}${activeRoleName ? ` · ${activeRoleName}` : ''}`"
                        >
                            <span
                                class="patient-user-avatar"
                                aria-hidden="true"
                            >
                                {{ userInitial }}
                            </span>
                            <ChevronDown
                                :size="14"
                                class="text-body-secondary flex-shrink-0"
                                aria-hidden="true"
                            />
                        </button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent
                        align="end"
                        :side-offset="4"
                        class="rounded-3"
                        style="min-width: 15rem"
                    >
                        <UserMenuContent :user="authUser" />
                    </DropdownMenuContent>
                </DropdownMenu>
            </template>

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
.patient-user-trigger,
.mobile-account-trigger {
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
        box-shadow var(--clinic-duration-fast) var(--clinic-ease-out),
        transform var(--clinic-duration-fast) var(--clinic-ease-out);
}

.mobile-account-trigger {
    min-height: 2.75rem;
    padding: 0.25rem 0.55rem 0.25rem 0.3rem;
}

.patient-user-trigger:hover,
.mobile-account-trigger:hover {
    border-color: rgba(var(--bs-primary-rgb), 0.38);
    background-color: var(--bs-primary-bg-subtle);
}

.mobile-account-trigger:active {
    transform: scale(0.97);
}

.patient-user-trigger:focus-visible,
.mobile-account-trigger:focus-visible {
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
