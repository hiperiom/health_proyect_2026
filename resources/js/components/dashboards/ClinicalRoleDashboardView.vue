<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    Activity,
    AlertCircle,
    ArrowUpRight,
    FileText,
    Lock,
    Map,
    Palette,
    RefreshCw,
    Stethoscope,
    UserCheck,
    UserCog,
    Users,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { getInitials } from '@/composables/useInitials';
import { useRoleRouting } from '@/composables/useRoleRouting';
import { edit as editAppearance } from '@/routes/appearance';
import { edit as editProfile } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';

export type ClinicalMetrics = {
    totalPatients: number;
    activePatients: number;
    totalProfiles: number;
    profilesWithLocation: number;
    activeStates: number;
    activeMunicipalities: number;
    ownProfileCompletion: number;
};

export type ClinicalRecentPatient = {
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

const props = withDefaults(
    defineProps<{
        clinicalMetrics?: ClinicalMetrics;
        recentPatients?: ClinicalRecentPatient[];
    }>(),
    {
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
    },
);

const page = usePage();
const { moduleUrl } = useRoleRouting();
const isRefreshing = ref(false);
const refreshError = ref<string | null>(null);

const authUser = computed(
    () =>
        (
            page.props.auth as
                | { user?: { name?: string; email?: string } | null }
                | undefined
        )?.user,
);

const activeRoleName = computed(
    () =>
        (
            page.props.auth as
                | { activeRole?: { name?: string | null } | null }
                | undefined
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
                | { moduleDisplayNames?: Record<string, string> }
                | undefined
        )?.moduleDisplayNames ?? {},
);

const canAccessUsers = computed(() =>
    accessibleModules.value.includes('users'),
);

const quickModules = computed(() =>
    accessibleModules.value.slice(0, 7).map((name) => ({
        name,
        title:
            moduleDisplayNames.value[name] ??
            name.charAt(0).toUpperCase() + name.slice(1),
        href: moduleUrl(name),
        icon: name.includes('doctor') ? Stethoscope : FileText,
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

const headerDescription = computed(() => {
    const prefix = activeRoleName.value
        ? `Sesión activa como ${activeRoleName.value} · `
        : '';

    return `${prefix}Seguimiento operativo de pacientes y cobertura del sistema`;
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

function handleRefresh(): void {
    if (isRefreshing.value) {
        return;
    }

    refreshError.value = null;

    router.reload({
        only: ['clinicalMetrics', 'recentPatients'],
        onStart: () => {
            isRefreshing.value = true;
        },
        onError: () => {
            refreshError.value =
                'No se pudo actualizar el resumen clínico. Intenta nuevamente.';
        },
        onFinish: () => {
            isRefreshing.value = false;
        },
    });
}
</script>

<template>
    <div class="crud-page clinic-overflow-x-clip role-clin-page">
        <Head title="Panel Principal" />

        <header class="role-clin-header">
            <Heading
                variant="page"
                :title="`Hola, ${authUser?.name ?? 'Usuario'}`"
                :description="headerDescription"
            />
            <div class="role-clin-header-actions">
                <Button
                    variant="outline"
                    class="role-clin-touch-btn"
                    :disabled="isRefreshing"
                    :aria-busy="isRefreshing"
                    @click="handleRefresh"
                >
                    <RefreshCw
                        :size="16"
                        class="role-clin-btn-icon"
                        :class="{ 'role-clin-spin': isRefreshing }"
                        aria-hidden="true"
                    />
                    <span>Actualizar</span>
                </Button>

                <Button
                    v-if="canAccessUsers"
                    class="role-clin-touch-btn"
                    as-child
                >
                    <Link :href="moduleUrl('users')">
                        <Users
                            :size="16"
                            class="role-clin-btn-icon"
                            aria-hidden="true"
                        />
                        <span>Gestionar usuarios</span>
                    </Link>
                </Button>
            </div>
        </header>

        <Transition name="role-clin-fade">
            <div
                v-if="refreshError"
                role="alert"
                class="role-clin-error-banner clinic-text-sm"
            >
                <AlertCircle
                    :size="18"
                    class="role-clin-error-icon"
                    aria-hidden="true"
                />
                <span class="role-clin-error-text">{{ refreshError }}</span>
                <button
                    type="button"
                    class="role-clin-error-retry clinic-text-xs"
                    :disabled="isRefreshing"
                    @click="handleRefresh"
                >
                    Reintentar
                </button>
            </div>
        </Transition>

        <section
            aria-label="Indicadores clínicos y de cobertura"
            :aria-busy="isRefreshing"
            class="role-clin-kpi-grid"
        >
            <template v-if="isRefreshing">
                <div
                    v-for="idx in 4"
                    :key="`clin-kpi-skel-${idx}`"
                    class="app-surface-card role-clin-kpi-card"
                    aria-hidden="true"
                >
                    <div class="role-clin-kpi-content">
                        <span class="clinic-skeleton role-clin-skel-metric"></span>
                        <span class="clinic-skeleton role-clin-skel-label"></span>
                        <span class="clinic-skeleton role-clin-skel-caption"></span>
                    </div>
                    <span class="clinic-skeleton role-clin-skel-watermark"></span>
                </div>
            </template>

            <template v-else>
                <article class="app-surface-card role-clin-kpi-card">
                    <div class="role-clin-kpi-content">
                        <span
                            class="role-clin-kpi-metric clinic-text-hero clinic-tabular is-primary"
                        >
                            {{ clinicalMetrics.totalPatients }}
                        </span>
                        <span class="role-clin-kpi-label clinic-text-base">
                            Pacientes registrados
                        </span>
                        <p
                            class="role-clin-kpi-caption clinic-text-xs clinic-tabular mb-0"
                        >
                            {{ patientActiveRate }}% activos
                        </p>
                    </div>
                    <span
                        class="role-clin-kpi-watermark is-primary"
                        aria-hidden="true"
                    >
                        <Users :size="68" :stroke-width="1.5" />
                    </span>
                </article>

                <article class="app-surface-card role-clin-kpi-card">
                    <div class="role-clin-kpi-content">
                        <span
                            class="role-clin-kpi-metric clinic-text-hero clinic-tabular is-success"
                        >
                            {{ clinicalMetrics.activePatients }}
                        </span>
                        <span class="role-clin-kpi-label clinic-text-base">
                            Pacientes activos
                        </span>
                        <p class="role-clin-kpi-caption clinic-text-xs mb-0">
                            habilitados en plataforma
                        </p>
                    </div>
                    <span
                        class="role-clin-kpi-watermark is-success"
                        aria-hidden="true"
                    >
                        <UserCheck :size="68" :stroke-width="1.5" />
                    </span>
                </article>

                <article class="app-surface-card role-clin-kpi-card">
                    <div class="role-clin-kpi-content">
                        <span
                            class="role-clin-kpi-metric clinic-text-hero clinic-tabular"
                        >
                            {{ clinicalMetrics.profilesWithLocation }}
                        </span>
                        <span class="role-clin-kpi-label clinic-text-base">
                            Fichas con geolocalización
                        </span>
                        <p
                            class="role-clin-kpi-caption clinic-text-xs clinic-tabular mb-0"
                        >
                            de {{ clinicalMetrics.totalProfiles }} perfiles
                        </p>
                    </div>
                    <span
                        class="role-clin-kpi-watermark is-neutral"
                        aria-hidden="true"
                    >
                        <Map :size="68" :stroke-width="1.5" />
                    </span>
                </article>

                <article class="app-surface-card role-clin-kpi-card">
                    <div class="role-clin-kpi-content">
                        <span
                            class="role-clin-kpi-metric clinic-text-hero clinic-tabular"
                        >
                            {{ clinicalMetrics.activeStates }}
                        </span>
                        <span class="role-clin-kpi-label clinic-text-base">
                            Cobertura activa
                        </span>
                        <p
                            class="role-clin-kpi-caption clinic-text-xs clinic-tabular mb-0"
                        >
                            estados · {{ clinicalMetrics.activeMunicipalities }}
                            municipios
                        </p>
                    </div>
                    <span
                        class="role-clin-kpi-watermark is-neutral"
                        aria-hidden="true"
                    >
                        <Activity :size="68" :stroke-width="1.5" />
                    </span>
                </article>
            </template>
        </section>

        <div class="role-clin-main-grid">
            <section class="app-surface-card role-clin-section">
                <div class="role-clin-section-head">
                    <div class="role-clin-section-titles">
                        <h2
                            class="role-clin-section-title clinic-text-title mb-0"
                        >
                            Pacientes recientes
                        </h2>
                        <p
                            class="role-clin-section-subtitle clinic-text-xs mb-0"
                        >
                            Últimas fichas de pacientes incorporadas al directorio
                        </p>
                    </div>
                    <Button
                        v-if="canAccessUsers"
                        variant="ghost"
                        size="sm"
                        class="role-clin-link-btn"
                        as-child
                    >
                        <Link :href="moduleUrl('users')">
                            <span>Abrir directorio</span>
                            <ArrowUpRight :size="14" aria-hidden="true" />
                        </Link>
                    </Button>
                </div>

                <div class="role-clin-list">
                    <div
                        v-for="patient in recentPatients"
                        :key="patient.id"
                        class="role-clin-list-row"
                    >
                        <div class="role-clin-list-identity">
                            <span class="role-clin-avatar" aria-hidden="true">
                                {{ getInitials(patient.name) }}
                            </span>
                            <div class="role-clin-list-text">
                                <p
                                    class="role-clin-item-title clinic-text-sm mb-0"
                                >
                                    {{ patient.name }}
                                </p>
                                <p
                                    class="role-clin-item-subtitle clinic-text-xs mb-0"
                                >
                                    {{ patient.location ?? patient.email }}
                                </p>
                            </div>
                        </div>

                        <div class="role-clin-list-trailing">
                            <div
                                class="role-clin-progress-group"
                                :title="`Perfil ${patient.profileCompletion}% completo`"
                            >
                                <div
                                    class="role-clin-meter"
                                    role="progressbar"
                                    :aria-label="`Completitud de ficha de ${patient.name}`"
                                    :aria-valuenow="patient.profileCompletion"
                                    aria-valuemin="0"
                                    aria-valuemax="100"
                                >
                                    <div
                                        class="role-clin-meter-fill"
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
                                    class="role-clin-item-meta clinic-text-xs clinic-tabular"
                                >
                                    {{ patient.profileCompletion }}%
                                </span>
                            </div>

                            <span
                                v-if="patient.status"
                                class="role-clin-status-pill clinic-text-xs"
                                :class="resolveStatusTone(patient.status)"
                            >
                                {{ patient.statusLabel ?? patient.status }}
                            </span>
                        </div>
                    </div>

                    <div
                        v-if="recentPatients.length === 0"
                        class="role-clin-empty clinic-text-sm"
                    >
                        Aún no hay pacientes registrados en el sistema.
                    </div>
                </div>
            </section>

            <section class="app-surface-card role-clin-section">
                <div class="role-clin-section-head">
                    <div class="role-clin-section-titles">
                        <h2
                            class="role-clin-section-title clinic-text-title mb-0"
                        >
                            Accesos rápidos
                        </h2>
                        <p
                            class="role-clin-section-subtitle clinic-text-xs mb-0"
                        >
                            Módulos disponibles y configuración de tu cuenta
                        </p>
                    </div>
                </div>

                <div class="role-clin-list">
                    <Link
                        v-for="mod in quickModules"
                        :key="mod.name"
                        :href="mod.href"
                        class="role-clin-shortcut-link"
                    >
                        <span
                            class="role-clin-shortcut-icon is-primary"
                            aria-hidden="true"
                        >
                            <component :is="mod.icon" :size="17" />
                        </span>
                        <div class="role-clin-list-text">
                            <p class="role-clin-item-title clinic-text-sm mb-0">
                                {{ mod.title }}
                            </p>
                        </div>
                        <ArrowUpRight
                            :size="16"
                            class="role-clin-shortcut-arrow"
                            aria-hidden="true"
                        />
                    </Link>

                    <Link
                        v-for="shortcut in accountShortcuts"
                        :key="shortcut.name"
                        :href="shortcut.href"
                        class="role-clin-shortcut-link"
                    >
                        <span
                            class="role-clin-shortcut-icon is-neutral"
                            aria-hidden="true"
                        >
                            <component :is="shortcut.icon" :size="17" />
                        </span>
                        <div class="role-clin-list-text">
                            <p class="role-clin-item-title clinic-text-sm mb-0">
                                {{ shortcut.title }}
                            </p>
                            <p
                                class="role-clin-item-subtitle clinic-text-xs mb-0"
                            >
                                {{ shortcut.description }}
                            </p>
                        </div>
                        <ArrowUpRight
                            :size="16"
                            class="role-clin-shortcut-arrow"
                            aria-hidden="true"
                        />
                    </Link>
                </div>
            </section>
        </div>
    </div>
</template>

<style scoped>
.role-clin-page {
    display: flex;
    flex-direction: column;
    gap: 1.25rem;
    padding: clamp(1rem, 2vw, 1.5rem);
    min-width: 0;
}

.role-clin-header {
    display: flex;
    flex-direction: column;
    gap: 1rem;
}

@media (min-width: 640px) {
    .role-clin-header {
        flex-direction: row;
        align-items: flex-end;
        justify-content: space-between;
    }
}

.role-clin-header-actions {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.5rem;
}

.role-clin-touch-btn {
    min-height: 2.75rem;
    white-space: nowrap;
}

.role-clin-btn-icon {
    flex-shrink: 0;
}

.role-clin-spin {
    animation: role-clin-spin-kf 0.85s linear infinite;
}

@keyframes role-clin-spin-kf {
    to {
        transform: rotate(360deg);
    }
}

.role-clin-error-banner {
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

.role-clin-error-icon {
    flex-shrink: 0;
}

.role-clin-error-text {
    flex: 1 1 14rem;
    min-width: 0;
    font-weight: 500;
}

.role-clin-error-retry {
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

.role-clin-error-retry:hover:not(:disabled) {
    background-color: var(--bs-danger-bg-subtle);
    border-color: var(--bs-danger);
}

.role-clin-error-retry:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.role-clin-error-retry:active:not(:disabled) {
    transform: scale(0.985);
}

.role-clin-error-retry:disabled {
    cursor: not-allowed;
    background-color: var(--bs-secondary-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-secondary-color);
}

.role-clin-kpi-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.625rem;
}

@media (max-width: 639.98px) {
    .role-clin-kpi-card {
        min-height: 6rem;
        padding: 0.875rem 0.9rem;
    }

    .role-clin-kpi-content {
        padding-inline-end: 0;
    }

    .role-clin-kpi-watermark {
        opacity: 0.09;
        inset-inline-end: 0.5rem;
    }
}

@media (max-width: 767.98px) {
    .role-clin-error-retry {
        min-height: 2.75rem;
    }
}

@media (min-width: 640px) {
    .role-clin-kpi-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 0.875rem;
    }
}

@media (min-width: 1200px) {
    .role-clin-kpi-grid {
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 1rem;
    }
}

.role-clin-kpi-card {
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

.role-clin-kpi-card:hover {
    border-color: var(--bs-primary-border-subtle);
    box-shadow: var(--clinic-shadow-sm);
    transform: translate3d(0, -1px, 0);
}

.role-clin-kpi-content {
    position: relative;
    z-index: 1;
    display: flex;
    width: 100%;
    min-width: 0;
    flex-direction: column;
    gap: 0.25rem;
    padding-inline-end: 3.5rem;
}

.role-clin-kpi-metric {
    font-weight: 700;
    line-height: 1.05;
    color: var(--bs-emphasis-color);
    letter-spacing: -0.025em;
}

.role-clin-kpi-metric.is-primary {
    color: var(--bs-primary-text-emphasis);
}

.role-clin-kpi-metric.is-success {
    color: var(--bs-success-text-emphasis);
}

.role-clin-kpi-label {
    color: var(--bs-body-color);
    font-weight: 600;
    line-height: 1.25;
}

.role-clin-kpi-caption {
    color: var(--bs-secondary-color);
    line-height: 1.3;
}

.role-clin-kpi-watermark {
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
    transition:
        transform 360ms var(--clinic-ease-smooth),
        opacity 320ms var(--clinic-ease-smooth);
}

.role-clin-kpi-watermark.is-primary {
    color: var(--bs-primary-text-emphasis);
}

.role-clin-kpi-watermark.is-success {
    color: var(--bs-success-text-emphasis);
}

.role-clin-kpi-card:hover .role-clin-kpi-watermark {
    opacity: 0.22;
    transform: translate3d(0, -50%, 0) scale(1.15);
}

.role-clin-main-grid {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 1.25rem;
    align-items: start;
}

@media (min-width: 992px) {
    .role-clin-main-grid {
        grid-template-columns: minmax(0, 8fr) minmax(0, 4fr);
    }
}

.role-clin-section {
    display: flex;
    min-width: 0;
    flex-direction: column;
    overflow: hidden;
    border-radius: var(--bs-border-radius-xl);
    border: 1px solid var(--bs-border-color);
}

.role-clin-section-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    padding: 1rem 1.25rem;
    border-bottom: 1px solid var(--bs-border-color);
}

.role-clin-section-titles {
    display: flex;
    min-width: 0;
    flex-direction: column;
    gap: 0.1rem;
}

.role-clin-section-title {
    font-weight: 700;
    color: var(--bs-emphasis-color);
}

.role-clin-section-subtitle {
    color: var(--bs-secondary-color);
}

.role-clin-link-btn {
    flex-shrink: 0;
    min-height: 2.25rem;
    white-space: nowrap;
}

.role-clin-list {
    display: flex;
    flex-direction: column;
}

.role-clin-list > * + * {
    border-top: 1px solid var(--bs-border-color);
}

.role-clin-list-row {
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

.role-clin-list-row:hover {
    background-color: var(--clinic-glass-subtle-bg);
}

.role-clin-list-identity {
    display: flex;
    min-width: 0;
    flex: 1 1 12rem;
    align-items: center;
    gap: 0.75rem;
}

.role-clin-list-text {
    display: flex;
    min-width: 0;
    flex: 1 1 0%;
    flex-direction: column;
    gap: 0.1rem;
}

.role-clin-item-title {
    font-weight: 600;
    color: var(--bs-emphasis-color);
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.role-clin-item-subtitle {
    color: var(--bs-secondary-color);
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.role-clin-item-meta {
    color: var(--bs-secondary-color);
    white-space: nowrap;
}

.role-clin-list-trailing {
    display: flex;
    flex-shrink: 0;
    align-items: center;
    gap: 0.5rem;
}

.role-clin-avatar {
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

.role-clin-progress-group {
    display: none;
    align-items: center;
    gap: 0.5rem;
}

@media (min-width: 640px) {
    .role-clin-progress-group {
        display: flex;
    }
}

.role-clin-meter {
    width: 4.5rem;
    height: 0.375rem;
    overflow: hidden;
    border-radius: 9999px;
    background-color: var(--bs-secondary-bg);
    border: 1px solid var(--bs-border-color);
}

.role-clin-meter-fill {
    width: 100%;
    height: 100%;
    border-radius: 9999px;
    transform-origin: left center;
    background-color: var(--bs-primary);
    transition: transform 280ms var(--clinic-ease-out);
}

.role-clin-meter-fill.is-complete {
    background-color: var(--bs-success);
}

.role-clin-meter-fill.is-progress {
    background-color: var(--bs-primary);
}

.role-clin-meter-fill.is-low {
    background-color: var(--bs-warning);
}

.role-clin-status-pill {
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

.role-clin-status-pill.is-active {
    background-color: var(--bs-success-bg-subtle);
    border-color: var(--bs-success-border-subtle);
    color: var(--bs-success-text-emphasis);
}

.role-clin-status-pill.is-inactive {
    background-color: var(--bs-warning-bg-subtle);
    border-color: var(--bs-warning-border-subtle);
    color: var(--bs-warning-text-emphasis);
}

.role-clin-status-pill.is-archived,
.role-clin-status-pill.is-neutral {
    background-color: var(--bs-secondary-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-secondary-color);
}

.role-clin-shortcut-link {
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

.role-clin-shortcut-link:hover {
    background-color: var(--clinic-glass-subtle-bg);
}

.role-clin-shortcut-link:focus-visible {
    outline: 0;
    box-shadow: inset 0 0 0 2px var(--bs-primary);
}

.role-clin-shortcut-link:active {
    transform: scale(0.995);
}

.role-clin-shortcut-icon {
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

.role-clin-shortcut-icon.is-primary {
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
}

.role-clin-shortcut-icon.is-neutral {
    background-color: var(--bs-secondary-bg);
    color: var(--bs-secondary-color);
}

.role-clin-shortcut-link:hover .role-clin-shortcut-icon.is-primary {
    background-color: var(--bs-primary);
    color: var(--clinic-primary-fg);
}

.role-clin-shortcut-link:hover .role-clin-shortcut-icon.is-neutral {
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
}

.role-clin-shortcut-arrow {
    flex-shrink: 0;
    color: var(--bs-secondary-color);
    transition:
        transform var(--clinic-duration-fast) var(--clinic-ease-out),
        color var(--clinic-duration-fast) var(--clinic-ease-smooth);
}

.role-clin-shortcut-link:hover .role-clin-shortcut-arrow {
    color: var(--bs-emphasis-color);
    transform: translate3d(2px, -2px, 0);
}

.role-clin-empty {
    padding: 2.5rem 1.25rem;
    text-align: center;
    color: var(--bs-secondary-color);
}

.role-clin-skel-metric {
    width: 3.5rem;
    height: 2.1rem;
}

.role-clin-skel-label {
    width: 66%;
    height: 1rem;
}

.role-clin-skel-caption {
    width: 78%;
    height: 0.85rem;
}

.role-clin-skel-watermark {
    position: absolute;
    top: 50%;
    inset-inline-end: 1rem;
    width: 3.75rem;
    height: 3.75rem;
    border-radius: var(--bs-border-radius-lg);
    transform: translate3d(0, -50%, 0);
}

.role-clin-fade-enter-active,
.role-clin-fade-leave-active {
    transition:
        opacity 180ms var(--clinic-ease-out),
        transform 180ms var(--clinic-ease-out);
}

.role-clin-fade-enter-from,
.role-clin-fade-leave-to {
    opacity: 0;
    transform: translate3d(0, -4px, 0);
}

@supports not (backdrop-filter: blur(1px)) {
    .role-clin-list-row:hover,
    .role-clin-shortcut-link:hover {
        background-color: var(--clinic-surface);
    }
}

@media (prefers-reduced-transparency: reduce) {
    .role-clin-list-row:hover,
    .role-clin-shortcut-link:hover {
        background-color: var(--clinic-surface);
    }
}

@media (prefers-reduced-motion: reduce) {
    .role-clin-kpi-card,
    .role-clin-kpi-watermark,
    .role-clin-list-row,
    .role-clin-shortcut-link,
    .role-clin-shortcut-icon,
    .role-clin-shortcut-arrow,
    .role-clin-meter-fill,
    .role-clin-error-retry,
    .role-clin-fade-enter-active,
    .role-clin-fade-leave-active,
    .role-clin-spin,
    .clinic-skeleton {
        transition: none !important;
        animation: none !important;
    }

    .role-clin-kpi-card:hover,
    .role-clin-shortcut-link:hover .role-clin-shortcut-arrow,
    .role-clin-shortcut-link:active,
    .role-clin-error-retry:active:not(:disabled) {
        transform: none;
    }

    .role-clin-kpi-card:hover .role-clin-kpi-watermark {
        transform: translate3d(0, -50%, 0) scale(1);
    }
}
</style>
