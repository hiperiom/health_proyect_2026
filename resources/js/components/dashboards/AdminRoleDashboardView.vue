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
    Map,
    MapPin,
    Monitor,
    PawPrint,
    RefreshCw,
    Scan,
    Search,
    Shield,
    SlidersHorizontal,
    Smile,
    Stethoscope,
    Tag,
    Ticket,
    UserCheck,
    Users,
    Video,
} from '@lucide/vue';
import type { Component } from 'vue';
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { getInitials } from '@/composables/useInitials';
import { useRoleRouting } from '@/composables/useRoleRouting';
import { resolveRoleBadgeClasses } from '@/lib/roleBadge';

export type AdminDashboardRole = {
    slug: string;
    name: string;
    color_class?: string | null;
    text_class?: string | null;
    icon_svg?: string | null;
};

export type AdminRecentUser = {
    id: number;
    name: string;
    email: string;
    status: string | null;
    statusLabel: string | null;
    statusColorClass: string | null;
    roles: AdminDashboardRole[];
    createdAt: string | null;
};

export type AdminRecentAuditLog = {
    id: number;
    action: string;
    targetResource: string;
    userName: string;
    ipAddress: string | null;
    performedAt: string | null;
};

export type AdminMetrics = {
    totalUsers: number;
    activeUsers: number;
    totalRoles: number;
    totalModules: number;
    totalStates: number;
    totalMunicipalities: number;
    totalAuditLogs: number;
    todayAuditLogs: number;
};

const props = withDefaults(
    defineProps<{
        metrics?: AdminMetrics;
        recentUsers?: AdminRecentUser[];
        recentAuditLogs?: AdminRecentAuditLog[];
    }>(),
    {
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

const quickModules = computed(() =>
    accessibleModules.value.slice(0, 7).map((name) => ({
        name,
        title:
            moduleDisplayNames.value[name] ??
            name.charAt(0).toUpperCase() + name.slice(1),
        href: moduleUrl(name),
        icon: MODULE_ICONS[name] ?? FileText,
    })),
);

const activeRate = computed(() => {
    if (props.metrics.totalUsers === 0) {
        return 0;
    }

    return Math.round(
        (props.metrics.activeUsers / props.metrics.totalUsers) * 100,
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

    return `${prefix}Resumen administrativo y trazabilidad de la plataforma`;
});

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

function handleRefresh(): void {
    if (isRefreshing.value) {
        return;
    }

    refreshError.value = null;

    router.reload({
        only: ['metrics', 'recentUsers', 'recentAuditLogs'],
        onStart: () => {
            isRefreshing.value = true;
        },
        onError: () => {
            refreshError.value =
                'No se pudo actualizar el resumen administrativo. Intenta nuevamente.';
        },
        onFinish: () => {
            isRefreshing.value = false;
        },
    });
}
</script>

<template>
    <div class="crud-page clinic-overflow-x-clip role-admin-page">
        <Head title="Panel Principal" />

        <header class="role-admin-header">
            <Heading
                variant="page"
                :title="`Hola, ${authUser?.name ?? 'Usuario'}`"
                :description="headerDescription"
            />
            <div class="role-admin-header-actions">
                <Button
                    variant="outline"
                    class="role-admin-touch-btn"
                    :disabled="isRefreshing"
                    :aria-busy="isRefreshing"
                    @click="handleRefresh"
                >
                    <RefreshCw
                        :size="16"
                        class="role-admin-btn-icon"
                        :class="{ 'role-admin-spin': isRefreshing }"
                        aria-hidden="true"
                    />
                    <span>Actualizar</span>
                </Button>

                <Button
                    v-if="canAccessAuditLogs"
                    variant="outline"
                    class="role-admin-touch-btn"
                    as-child
                >
                    <Link :href="moduleUrl('audit-logs')">
                        <ClipboardList
                            :size="16"
                            class="role-admin-btn-icon"
                            aria-hidden="true"
                        />
                        <span>Ver auditoría</span>
                    </Link>
                </Button>

                <Button
                    v-if="canAccessUsers"
                    class="role-admin-touch-btn"
                    as-child
                >
                    <Link :href="moduleUrl('users')">
                        <Users
                            :size="16"
                            class="role-admin-btn-icon"
                            aria-hidden="true"
                        />
                        <span>Gestionar usuarios</span>
                    </Link>
                </Button>
            </div>
        </header>

        <Transition name="role-admin-fade">
            <div
                v-if="refreshError"
                role="alert"
                class="role-admin-error-banner clinic-text-sm"
            >
                <AlertCircle
                    :size="18"
                    class="role-admin-error-icon"
                    aria-hidden="true"
                />
                <span class="role-admin-error-text">{{ refreshError }}</span>
                <button
                    type="button"
                    class="role-admin-error-retry clinic-text-xs"
                    :disabled="isRefreshing"
                    @click="handleRefresh"
                >
                    Reintentar
                </button>
            </div>
        </Transition>

        <section
            aria-label="Indicadores administrativos de la plataforma"
            :aria-busy="isRefreshing"
            class="role-admin-kpi-grid"
        >
            <template v-if="isRefreshing">
                <div
                    v-for="idx in 4"
                    :key="`admin-kpi-skel-${idx}`"
                    class="app-surface-card role-admin-kpi-card"
                    aria-hidden="true"
                >
                    <div class="role-admin-kpi-content">
                        <span class="clinic-skeleton role-admin-skel-metric"></span>
                        <span class="clinic-skeleton role-admin-skel-label"></span>
                        <span class="clinic-skeleton role-admin-skel-caption"></span>
                    </div>
                    <span class="clinic-skeleton role-admin-skel-watermark"></span>
                </div>
            </template>

            <template v-else>
                <article class="app-surface-card role-admin-kpi-card">
                    <div class="role-admin-kpi-content">
                        <span
                            class="role-admin-kpi-metric clinic-text-hero clinic-tabular is-primary"
                        >
                            {{ metrics.totalUsers }}
                        </span>
                        <span class="role-admin-kpi-label clinic-text-base">
                            Usuarios registrados
                        </span>
                        <p
                            class="role-admin-kpi-caption clinic-text-xs clinic-tabular mb-0"
                        >
                            {{ activeRate }}% activos
                        </p>
                    </div>
                    <span
                        class="role-admin-kpi-watermark is-primary"
                        aria-hidden="true"
                    >
                        <Users :size="68" :stroke-width="1.5" />
                    </span>
                </article>

                <article class="app-surface-card role-admin-kpi-card">
                    <div class="role-admin-kpi-content">
                        <span
                            class="role-admin-kpi-metric clinic-text-hero clinic-tabular is-success"
                        >
                            {{ metrics.activeUsers }}
                        </span>
                        <span class="role-admin-kpi-label clinic-text-base">
                            Cuentas activas
                        </span>
                        <p class="role-admin-kpi-caption clinic-text-xs mb-0">
                            con acceso vigente
                        </p>
                    </div>
                    <span
                        class="role-admin-kpi-watermark is-success"
                        aria-hidden="true"
                    >
                        <UserCheck :size="68" :stroke-width="1.5" />
                    </span>
                </article>

                <article class="app-surface-card role-admin-kpi-card">
                    <div class="role-admin-kpi-content">
                        <span
                            class="role-admin-kpi-metric clinic-text-hero clinic-tabular"
                        >
                            {{ metrics.totalRoles }}
                        </span>
                        <span class="role-admin-kpi-label clinic-text-base">
                            Roles y módulos
                        </span>
                        <p
                            class="role-admin-kpi-caption clinic-text-xs clinic-tabular mb-0"
                        >
                            roles · {{ metrics.totalModules }} módulos
                        </p>
                    </div>
                    <span
                        class="role-admin-kpi-watermark is-neutral"
                        aria-hidden="true"
                    >
                        <Shield :size="68" :stroke-width="1.5" />
                    </span>
                </article>

                <article class="app-surface-card role-admin-kpi-card">
                    <div class="role-admin-kpi-content">
                        <span
                            class="role-admin-kpi-metric clinic-text-hero clinic-tabular"
                        >
                            {{ metrics.totalAuditLogs }}
                        </span>
                        <span class="role-admin-kpi-label clinic-text-base">
                            Eventos de auditoría
                        </span>
                        <p
                            class="role-admin-kpi-caption clinic-text-xs clinic-tabular mb-0"
                        >
                            {{ metrics.todayAuditLogs }} hoy ·
                            {{ metrics.totalStates }} estados
                        </p>
                    </div>
                    <span
                        class="role-admin-kpi-watermark is-neutral"
                        aria-hidden="true"
                    >
                        <ClipboardList :size="68" :stroke-width="1.5" />
                    </span>
                </article>
            </template>
        </section>

        <div class="role-admin-main-grid">
            <div class="role-admin-primary-col">
                <section class="app-surface-card role-admin-section">
                    <div class="role-admin-section-head">
                        <div class="role-admin-section-titles">
                            <h2
                                class="role-admin-section-title clinic-text-title mb-0"
                            >
                                Usuarios recientes
                            </h2>
                            <p
                                class="role-admin-section-subtitle clinic-text-xs mb-0"
                            >
                                Últimas cuentas incorporadas al sistema
                            </p>
                        </div>
                        <Button
                            v-if="canAccessUsers"
                            variant="ghost"
                            size="sm"
                            class="role-admin-link-btn"
                            as-child
                        >
                            <Link :href="moduleUrl('users')">
                                <span>Ver todos</span>
                                <ArrowUpRight :size="14" aria-hidden="true" />
                            </Link>
                        </Button>
                    </div>

                    <div class="role-admin-list">
                        <div
                            v-for="user in recentUsers"
                            :key="user.id"
                            class="role-admin-list-row"
                        >
                            <div class="role-admin-list-identity">
                                <span
                                    class="role-admin-avatar"
                                    aria-hidden="true"
                                >
                                    {{ getInitials(user.name) }}
                                </span>
                                <div class="role-admin-list-text">
                                    <p
                                        class="role-admin-item-title clinic-text-sm mb-0"
                                    >
                                        {{ user.name }}
                                    </p>
                                    <p
                                        class="role-admin-item-subtitle clinic-text-xs mb-0"
                                    >
                                        {{ user.email }}
                                    </p>
                                </div>
                            </div>

                            <div class="role-admin-list-trailing">
                                <span
                                    v-for="role in user.roles.slice(0, 2)"
                                    :key="role.slug"
                                    class="role-badge role-admin-role-chip clinic-text-xs"
                                    :class="resolveRoleBadgeClasses(role)"
                                >
                                    {{ role.name }}
                                </span>
                                <span
                                    v-if="user.status"
                                    class="role-admin-status-pill clinic-text-xs"
                                    :class="resolveStatusTone(user.status)"
                                >
                                    {{ user.statusLabel ?? user.status }}
                                </span>
                            </div>
                        </div>

                        <div
                            v-if="recentUsers.length === 0"
                            class="role-admin-empty clinic-text-sm"
                        >
                            Aún no hay usuarios registrados.
                        </div>
                    </div>
                </section>

                <section
                    v-if="recentAuditLogs.length > 0"
                    class="app-surface-card role-admin-section"
                >
                    <div class="role-admin-section-head">
                        <div class="role-admin-section-titles">
                            <h2
                                class="role-admin-section-title clinic-text-title mb-0"
                            >
                                Actividad reciente de auditoría
                            </h2>
                            <p
                                class="role-admin-section-subtitle clinic-text-xs mb-0"
                            >
                                Últimos eventos registrados automáticamente
                            </p>
                        </div>
                        <Button
                            v-if="canAccessAuditLogs"
                            variant="ghost"
                            size="sm"
                            class="role-admin-link-btn"
                            as-child
                        >
                            <Link :href="moduleUrl('audit-logs')">
                                <span>Explorar registros</span>
                                <ArrowUpRight :size="14" aria-hidden="true" />
                            </Link>
                        </Button>
                    </div>

                    <div class="role-admin-list">
                        <div
                            v-for="log in recentAuditLogs"
                            :key="log.id"
                            class="role-admin-list-row"
                        >
                            <div class="role-admin-list-identity">
                                <span
                                    class="role-admin-action-pill clinic-text-xs"
                                    :class="resolveActionTone(log.action)"
                                >
                                    {{ log.action }}
                                </span>
                                <div class="role-admin-list-text">
                                    <p
                                        class="role-admin-item-title clinic-text-sm mb-0"
                                    >
                                        {{ log.targetResource }}
                                    </p>
                                    <p
                                        class="role-admin-item-subtitle clinic-text-xs mb-0"
                                    >
                                        {{ log.userName }}
                                        <template v-if="log.ipAddress">
                                            · {{ log.ipAddress }}
                                        </template>
                                    </p>
                                </div>
                            </div>
                            <span
                                class="role-admin-item-meta clinic-text-xs clinic-tabular"
                            >
                                {{ log.performedAt ?? '—' }}
                            </span>
                        </div>
                    </div>
                </section>
            </div>

            <section class="app-surface-card role-admin-section role-admin-aside-col">
                <div class="role-admin-section-head">
                    <div class="role-admin-section-titles">
                        <h2
                            class="role-admin-section-title clinic-text-title mb-0"
                        >
                            Accesos rápidos
                        </h2>
                        <p
                            class="role-admin-section-subtitle clinic-text-xs mb-0"
                        >
                            Módulos habilitados para tu rol actual
                        </p>
                    </div>
                </div>

                <div class="role-admin-list">
                    <Link
                        v-for="mod in quickModules"
                        :key="mod.name"
                        :href="mod.href"
                        class="role-admin-shortcut-link"
                    >
                        <span
                            class="role-admin-shortcut-icon"
                            aria-hidden="true"
                        >
                            <component :is="mod.icon" :size="17" />
                        </span>
                        <div class="role-admin-list-text">
                            <p class="role-admin-item-title clinic-text-sm mb-0">
                                {{ mod.title }}
                            </p>
                        </div>
                        <ArrowUpRight
                            :size="16"
                            class="role-admin-shortcut-arrow"
                            aria-hidden="true"
                        />
                    </Link>

                    <div
                        v-if="quickModules.length === 0"
                        class="role-admin-empty clinic-text-sm"
                    >
                        No hay módulos asignados a tu rol.
                    </div>
                </div>
            </section>
        </div>
    </div>
</template>

<style scoped>
.role-admin-page {
    display: flex;
    flex-direction: column;
    gap: 1.25rem;
    padding: clamp(1rem, 2vw, 1.5rem);
    min-width: 0;
}

.role-admin-header {
    display: flex;
    flex-direction: column;
    gap: 1rem;
}

@media (min-width: 640px) {
    .role-admin-header {
        flex-direction: row;
        align-items: flex-end;
        justify-content: space-between;
    }
}

.role-admin-header-actions {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.5rem;
}

.role-admin-touch-btn {
    min-height: 2.75rem;
    white-space: nowrap;
}

.role-admin-btn-icon {
    flex-shrink: 0;
}

.role-admin-spin {
    animation: role-admin-spin-kf 0.85s linear infinite;
}

@keyframes role-admin-spin-kf {
    to {
        transform: rotate(360deg);
    }
}

.role-admin-error-banner {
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

.role-admin-error-icon {
    flex-shrink: 0;
}

.role-admin-error-text {
    flex: 1 1 14rem;
    min-width: 0;
    font-weight: 500;
}

.role-admin-error-retry {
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

.role-admin-error-retry:hover:not(:disabled) {
    background-color: var(--bs-danger-bg-subtle);
    border-color: var(--bs-danger);
}

.role-admin-error-retry:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.role-admin-error-retry:active:not(:disabled) {
    transform: scale(0.985);
}

.role-admin-error-retry:disabled {
    cursor: not-allowed;
    background-color: var(--bs-secondary-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-secondary-color);
}

.role-admin-kpi-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.625rem;
}

@media (max-width: 639.98px) {
    .role-admin-kpi-card {
        min-height: 6rem;
        padding: 0.875rem 0.9rem;
    }

    .role-admin-kpi-content {
        padding-inline-end: 0;
    }

    .role-admin-kpi-watermark {
        opacity: 0.09;
        inset-inline-end: 0.5rem;
    }
}

@media (max-width: 767.98px) {
    .role-admin-error-retry {
        min-height: 2.75rem;
    }
}

@media (min-width: 640px) {
    .role-admin-kpi-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 0.875rem;
    }
}

@media (min-width: 1200px) {
    .role-admin-kpi-grid {
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 1rem;
    }
}

.role-admin-kpi-card {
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

.role-admin-kpi-card:hover {
    border-color: var(--bs-primary-border-subtle);
    box-shadow: var(--clinic-shadow-sm);
    transform: translate3d(0, -1px, 0);
}

.role-admin-kpi-content {
    position: relative;
    z-index: 1;
    display: flex;
    width: 100%;
    min-width: 0;
    flex-direction: column;
    gap: 0.25rem;
    padding-inline-end: 3.5rem;
}

.role-admin-kpi-metric {
    font-weight: 700;
    line-height: 1.05;
    color: var(--bs-emphasis-color);
    letter-spacing: -0.025em;
}

.role-admin-kpi-metric.is-primary {
    color: var(--bs-primary-text-emphasis);
}

.role-admin-kpi-metric.is-success {
    color: var(--bs-success-text-emphasis);
}

.role-admin-kpi-label {
    color: var(--bs-body-color);
    font-weight: 600;
    line-height: 1.25;
}

.role-admin-kpi-caption {
    color: var(--bs-secondary-color);
    line-height: 1.3;
}

.role-admin-kpi-watermark {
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

.role-admin-kpi-watermark.is-primary {
    color: var(--bs-primary-text-emphasis);
}

.role-admin-kpi-watermark.is-success {
    color: var(--bs-success-text-emphasis);
}

.role-admin-kpi-card:hover .role-admin-kpi-watermark {
    opacity: 0.22;
    transform: translate3d(0, -50%, 0) scale(1.15);
}

.role-admin-main-grid {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 1.25rem;
    align-items: start;
}

@media (min-width: 992px) {
    .role-admin-main-grid {
        grid-template-columns: minmax(0, 8fr) minmax(0, 4fr);
    }
}

.role-admin-primary-col {
    display: flex;
    min-width: 0;
    flex-direction: column;
    gap: 1.25rem;
}

.role-admin-aside-col {
    min-width: 0;
}

.role-admin-section {
    display: flex;
    flex-direction: column;
    overflow: hidden;
    border-radius: var(--bs-border-radius-xl);
    border: 1px solid var(--bs-border-color);
}

.role-admin-section-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    padding: 1rem 1.25rem;
    border-bottom: 1px solid var(--bs-border-color);
}

.role-admin-section-titles {
    display: flex;
    min-width: 0;
    flex-direction: column;
    gap: 0.1rem;
}

.role-admin-section-title {
    font-weight: 700;
    color: var(--bs-emphasis-color);
}

.role-admin-section-subtitle {
    color: var(--bs-secondary-color);
}

.role-admin-link-btn {
    flex-shrink: 0;
    min-height: 2.25rem;
    white-space: nowrap;
}

.role-admin-list {
    display: flex;
    flex-direction: column;
}

.role-admin-list > * + * {
    border-top: 1px solid var(--bs-border-color);
}

.role-admin-list-row {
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

.role-admin-list-row:hover {
    background-color: var(--clinic-glass-subtle-bg);
}

.role-admin-list-identity {
    display: flex;
    min-width: 0;
    flex: 1 1 12rem;
    align-items: center;
    gap: 0.75rem;
}

.role-admin-list-text {
    display: flex;
    min-width: 0;
    flex: 1 1 0%;
    flex-direction: column;
    gap: 0.1rem;
}

.role-admin-item-title {
    font-weight: 600;
    color: var(--bs-emphasis-color);
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.role-admin-item-subtitle {
    color: var(--bs-secondary-color);
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.role-admin-item-meta {
    color: var(--bs-secondary-color);
    white-space: nowrap;
}

.role-admin-list-trailing {
    display: flex;
    flex-shrink: 0;
    align-items: center;
    gap: 0.5rem;
}

.role-admin-avatar {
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

.role-admin-role-chip {
    display: none;
    font-weight: 600;
}

@media (min-width: 640px) {
    .role-admin-role-chip {
        display: inline-flex;
    }
}

.role-admin-status-pill,
.role-admin-action-pill {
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

.role-admin-status-pill.is-active,
.role-admin-action-pill.is-insert {
    background-color: var(--bs-success-bg-subtle);
    border-color: var(--bs-success-border-subtle);
    color: var(--bs-success-text-emphasis);
}

.role-admin-status-pill.is-inactive {
    background-color: var(--bs-warning-bg-subtle);
    border-color: var(--bs-warning-border-subtle);
    color: var(--bs-warning-text-emphasis);
}

.role-admin-action-pill.is-update {
    background-color: var(--bs-primary-bg-subtle);
    border-color: var(--bs-primary-border-subtle);
    color: var(--bs-primary-text-emphasis);
}

.role-admin-action-pill.is-delete {
    background-color: var(--bs-danger-bg-subtle);
    border-color: var(--bs-danger-border-subtle);
    color: var(--bs-danger-text-emphasis);
}

.role-admin-status-pill.is-archived,
.role-admin-status-pill.is-neutral,
.role-admin-action-pill.is-neutral {
    background-color: var(--bs-secondary-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-secondary-color);
}

.role-admin-shortcut-link {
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

.role-admin-shortcut-link:hover {
    background-color: var(--clinic-glass-subtle-bg);
}

.role-admin-shortcut-link:focus-visible {
    outline: 0;
    box-shadow: inset 0 0 0 2px var(--bs-primary);
}

.role-admin-shortcut-link:active {
    transform: scale(0.995);
}

.role-admin-shortcut-icon {
    display: inline-flex;
    width: 2.25rem;
    height: 2.25rem;
    flex-shrink: 0;
    align-items: center;
    justify-content: center;
    border-radius: var(--bs-border-radius-lg);
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    transition:
        background-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        color var(--clinic-duration-fast) var(--clinic-ease-smooth);
}

.role-admin-shortcut-link:hover .role-admin-shortcut-icon {
    background-color: var(--bs-primary);
    color: var(--clinic-primary-fg);
}

.role-admin-shortcut-arrow {
    flex-shrink: 0;
    color: var(--bs-secondary-color);
    transition:
        transform var(--clinic-duration-fast) var(--clinic-ease-out),
        color var(--clinic-duration-fast) var(--clinic-ease-smooth);
}

.role-admin-shortcut-link:hover .role-admin-shortcut-arrow {
    color: var(--bs-emphasis-color);
    transform: translate3d(2px, -2px, 0);
}

.role-admin-empty {
    padding: 2.5rem 1.25rem;
    text-align: center;
    color: var(--bs-secondary-color);
}

.role-admin-skel-metric {
    width: 3.5rem;
    height: 2.1rem;
}

.role-admin-skel-label {
    width: 66%;
    height: 1rem;
}

.role-admin-skel-caption {
    width: 78%;
    height: 0.85rem;
}

.role-admin-skel-watermark {
    position: absolute;
    top: 50%;
    inset-inline-end: 1rem;
    width: 3.75rem;
    height: 3.75rem;
    border-radius: var(--bs-border-radius-lg);
    transform: translate3d(0, -50%, 0);
}

.role-admin-fade-enter-active,
.role-admin-fade-leave-active {
    transition:
        opacity 180ms var(--clinic-ease-out),
        transform 180ms var(--clinic-ease-out);
}

.role-admin-fade-enter-from,
.role-admin-fade-leave-to {
    opacity: 0;
    transform: translate3d(0, -4px, 0);
}

@supports not (backdrop-filter: blur(1px)) {
    .role-admin-list-row:hover,
    .role-admin-shortcut-link:hover {
        background-color: var(--clinic-surface);
    }
}

@media (prefers-reduced-transparency: reduce) {
    .role-admin-list-row:hover,
    .role-admin-shortcut-link:hover {
        background-color: var(--clinic-surface);
    }
}

@media (prefers-reduced-motion: reduce) {
    .role-admin-kpi-card,
    .role-admin-kpi-watermark,
    .role-admin-list-row,
    .role-admin-shortcut-link,
    .role-admin-shortcut-icon,
    .role-admin-shortcut-arrow,
    .role-admin-error-retry,
    .role-admin-fade-enter-active,
    .role-admin-fade-leave-active,
    .role-admin-spin,
    .clinic-skeleton {
        transition: none !important;
        animation: none !important;
    }

    .role-admin-kpi-card:hover,
    .role-admin-shortcut-link:hover .role-admin-shortcut-arrow,
    .role-admin-shortcut-link:active,
    .role-admin-error-retry:active:not(:disabled) {
        transform: none;
    }

    .role-admin-kpi-card:hover .role-admin-kpi-watermark {
        transform: translate3d(0, -50%, 0) scale(1);
    }
}
</style>
