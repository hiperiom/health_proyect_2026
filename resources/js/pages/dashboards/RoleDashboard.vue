<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    ArrowUpRight,
    Blocks,
    FileText,
    KeyRound,
    Lock,
    Palette,
    RefreshCw,
    ShieldCheck,
    UserCheck,
    UserCog,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import { useRoleRouting } from '@/composables/useRoleRouting';
import { edit as editAppearance } from '@/routes/appearance';
import { edit as editProfile } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            {
                title: 'Panel Principal',
                href: '/dashboard',
            },
        ],
    }),
});

type CustomRoleMeta = {
    id: number;
    name: string;
    slug: string;
    color_class?: string | null;
    text_class?: string | null;
};

type AssignedModuleItem = {
    id: number;
    name: string;
    displayName: string;
    description?: string | null;
    type?: string | null;
    href: string;
};

type RoleStats = {
    assignedModulesCount: number;
    assignedPermissionsCount: number;
    accountStatusLabel: string;
};

const props = withDefaults(
    defineProps<{
        role?: CustomRoleMeta | null;
        stats?: RoleStats;
        assignedModules?: AssignedModuleItem[];
    }>(),
    {
        role: null,
        stats: () => ({
            assignedModulesCount: 0,
            assignedPermissionsCount: 0,
            accountStatusLabel: 'Activo',
        }),
        assignedModules: () => [],
    },
);

const page = usePage();
const { roleSlug, moduleUrl } = useRoleRouting();

const authUser = computed(
    () =>
        (
            page.props.auth as
                | { user?: { name?: string | null } | null }
                | undefined
        )?.user,
);

const effectiveRoleName = computed(
    () => props.role?.name ?? roleSlug.value,
);

const isRefreshing = ref(false);

function handleRefresh(): void {
    if (isRefreshing.value) {
        return;
    }

    isRefreshing.value = true;
    router.reload({
        onFinish: () => {
            isRefreshing.value = false;
        },
    });
}

const accountShortcuts = [
    {
        key: 'profile',
        title: 'Mi perfil',
        description: 'Actualiza tus datos personales y de contacto',
        href: editProfile().url,
        icon: UserCog,
    },
    {
        key: 'security',
        title: 'Seguridad y 2FA',
        description: 'Contraseña, verificación en dos pasos y llaves',
        href: editSecurity().url,
        icon: Lock,
    },
    {
        key: 'appearance',
        title: 'Apariencia',
        description: 'Alterna entre modo claro, oscuro o del sistema',
        href: editAppearance().url,
        icon: Palette,
    },
];

function resolveModuleHref(item: AssignedModuleItem): string {
    return item.href && item.href.startsWith('/dashboard/')
        ? item.href
        : moduleUrl(item.name);
}
</script>

<template>
    <div class="crud-page clinic-overflow-x-clip custom-role-page">
        <Head :title="`Panel · ${effectiveRoleName}`" />

        <header class="custom-role-header">
            <Heading
                variant="page"
                :title="`Hola, ${authUser?.name ?? 'Usuario'}`"
                :description="`Sesión activa como ${effectiveRoleName} · Módulos y permisos gestionados desde Roles y Permisos.`"
            />
            <button
                type="button"
                class="btn custom-role-refresh-btn"
                :disabled="isRefreshing"
                @click="handleRefresh"
            >
                <RefreshCw
                    :size="14"
                    :class="{ 'custom-role-spin': isRefreshing }"
                    aria-hidden="true"
                />
                <span>{{ isRefreshing ? 'Actualizando…' : 'Actualizar' }}</span>
            </button>
        </header>

        <section
            aria-label="Resumen del rol"
            class="custom-role-kpi-grid"
        >
            <article class="app-surface-card custom-role-kpi-card">
                <div class="custom-role-kpi-content">
                    <span
                        class="custom-role-kpi-metric clinic-text-hero clinic-tabular is-primary"
                    >
                        {{ stats.assignedModulesCount }}
                    </span>
                    <span class="custom-role-kpi-label clinic-text-base">
                        Módulos habilitados
                    </span>
                    <p class="custom-role-kpi-caption clinic-text-xs mb-0">
                        asignados a {{ effectiveRoleName }}
                    </p>
                </div>
                <span
                    class="custom-role-kpi-watermark is-primary"
                    aria-hidden="true"
                >
                    <Blocks :size="68" :stroke-width="1.5" />
                </span>
            </article>

            <article class="app-surface-card custom-role-kpi-card">
                <div class="custom-role-kpi-content">
                    <span
                        class="custom-role-kpi-metric clinic-text-hero clinic-tabular"
                    >
                        {{ stats.assignedPermissionsCount }}
                    </span>
                    <span class="custom-role-kpi-label clinic-text-base">
                        Permisos activos
                    </span>
                    <p class="custom-role-kpi-caption clinic-text-xs mb-0">
                        configurados por Superusuario
                    </p>
                </div>
                <span
                    class="custom-role-kpi-watermark is-neutral"
                    aria-hidden="true"
                >
                    <KeyRound :size="68" :stroke-width="1.5" />
                </span>
            </article>

            <article class="app-surface-card custom-role-kpi-card">
                <div class="custom-role-kpi-content">
                    <span
                        class="custom-role-kpi-metric clinic-text-section is-success"
                    >
                        {{ stats.accountStatusLabel }}
                    </span>
                    <span class="custom-role-kpi-label clinic-text-base">
                        Estado de la cuenta
                    </span>
                    <p class="custom-role-kpi-caption clinic-text-xs mb-0">
                        acceso validado bajo /dashboard/{{ role?.slug ?? roleSlug }}
                    </p>
                </div>
                <span
                    class="custom-role-kpi-watermark is-success"
                    aria-hidden="true"
                >
                    <UserCheck :size="68" :stroke-width="1.5" />
                </span>
            </article>
        </section>

        <section
            aria-labelledby="custom-role-modules-heading"
            class="app-surface-card custom-role-section"
        >
            <div class="custom-role-section-head">
                <div class="custom-role-section-titles">
                    <h2
                        id="custom-role-modules-heading"
                        class="custom-role-section-title clinic-text-section mb-0"
                    >
                        Módulos disponibles
                    </h2>
                    <p class="custom-role-section-subtitle clinic-text-sm mb-0">
                        Opciones asignadas a tu rol activo
                    </p>
                </div>
                <span class="custom-role-count-pill clinic-text-xs clinic-tabular">
                    {{ assignedModules.length }} módulos
                </span>
            </div>

            <div class="custom-role-section-body">
                <div
                    v-if="isRefreshing"
                    class="custom-role-modules-grid"
                    aria-busy="true"
                    aria-label="Actualizando módulos disponibles"
                >
                    <div
                        v-for="idx in 3"
                        :key="`mod-skel-${idx}`"
                        class="clinic-skeleton custom-role-skeleton-card"
                    />
                </div>

                <div
                    v-else-if="assignedModules.length > 0"
                    class="custom-role-modules-grid"
                >
                    <Link
                        v-for="mod in assignedModules"
                        :key="mod.id"
                        :href="resolveModuleHref(mod)"
                        class="custom-role-module-card"
                    >
                        <span
                            class="custom-role-module-icon"
                            aria-hidden="true"
                        >
                            <FileText :size="18" />
                        </span>
                        <div class="custom-role-module-text">
                            <h3
                                class="custom-role-module-title clinic-text-title mb-0"
                            >
                                {{ mod.displayName }}
                            </h3>
                            <p
                                class="custom-role-module-desc clinic-text-xs mb-0"
                            >
                                {{
                                    mod.description ||
                                    `Acceder a /dashboard/${role?.slug ?? roleSlug}/${mod.name}`
                                }}
                            </p>
                        </div>
                        <ArrowUpRight
                            :size="16"
                            class="custom-role-module-arrow"
                            aria-hidden="true"
                        />
                    </Link>
                </div>

                <div v-else class="custom-role-empty">
                    <span class="custom-role-empty-icon" aria-hidden="true">
                        <ShieldCheck :size="22" />
                    </span>
                    <h3 class="custom-role-empty-title clinic-text-title mb-0">
                        Sin módulos asignados todavía
                    </h3>
                    <p class="custom-role-empty-desc clinic-text-sm mb-0">
                        Un superusuario debe asignar módulos y permisos a este
                        rol desde el módulo de Roles.
                    </p>
                </div>
            </div>
        </section>

        <section
            aria-labelledby="custom-role-account-heading"
            class="app-surface-card custom-role-section"
        >
            <div class="custom-role-section-head">
                <h2
                    id="custom-role-account-heading"
                    class="custom-role-section-title clinic-text-title mb-0"
                >
                    Configuración de tu cuenta
                </h2>
            </div>

            <div class="custom-role-section-body">
                <div class="custom-role-modules-grid">
                    <Link
                        v-for="shortcut in accountShortcuts"
                        :key="shortcut.key"
                        :href="shortcut.href"
                        class="custom-role-module-card"
                    >
                        <span
                            class="custom-role-module-icon is-neutral"
                            aria-hidden="true"
                        >
                            <component :is="shortcut.icon" :size="18" />
                        </span>
                        <div class="custom-role-module-text">
                            <h3
                                class="custom-role-module-title clinic-text-title mb-0"
                            >
                                {{ shortcut.title }}
                            </h3>
                            <p
                                class="custom-role-module-desc clinic-text-xs mb-0"
                            >
                                {{ shortcut.description }}
                            </p>
                        </div>
                        <ArrowUpRight
                            :size="16"
                            class="custom-role-module-arrow"
                            aria-hidden="true"
                        />
                    </Link>
                </div>
            </div>
        </section>
    </div>
</template>

<style scoped>
.custom-role-page {
    display: flex;
    flex-direction: column;
    gap: 1.25rem;
    padding: clamp(1rem, 2vw, 1.5rem);
    min-width: 0;
}

.custom-role-header {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-start;
    justify-content: space-between;
    gap: 0.75rem;
}

.custom-role-refresh-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    min-height: 2.375rem;
    padding: 0.4rem 0.85rem;
    border-radius: var(--bs-border-radius-lg);
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-glass-subtle-bg);
    color: var(--bs-body-color);
    font-weight: 600;
    transition:
        background-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        border-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        transform 160ms var(--clinic-ease-out);
}

.custom-role-refresh-btn:hover:not(:disabled) {
    border-color: var(--bs-primary-border-subtle);
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
}

.custom-role-refresh-btn:focus-visible {
    outline: 0;
    border-color: var(--bs-primary);
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.custom-role-refresh-btn:active:not(:disabled) {
    transform: scale(0.98);
}

.custom-role-refresh-btn:disabled {
    opacity: 0.6;
    cursor: not-allowed;
}

.custom-role-spin {
    animation: custom-role-rotate 0.85s linear infinite;
}

.custom-role-skeleton-card {
    height: 4.75rem;
    border-radius: var(--bs-border-radius-lg);
}

@keyframes custom-role-rotate {
    to {
        transform: rotate(360deg);
    }
}

.custom-role-kpi-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.625rem;
}

@media (max-width: 639.98px) {
    .custom-role-kpi-card {
        min-height: 6rem;
        padding: 0.875rem 0.9rem;
    }

    .custom-role-kpi-card:nth-child(3) {
        grid-column: 1 / -1;
    }

    .custom-role-kpi-content {
        padding-inline-end: 0;
    }

    .custom-role-kpi-watermark {
        opacity: 0.09;
        inset-inline-end: 0.5rem;
    }
}

@media (max-width: 767.98px) {
    .custom-role-refresh-btn {
        min-height: 2.75rem;
    }
}

@media (min-width: 640px) {
    .custom-role-kpi-grid {
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 1rem;
    }
}

.custom-role-kpi-card {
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

.custom-role-kpi-card:hover {
    border-color: var(--bs-primary-border-subtle);
    box-shadow: var(--clinic-shadow-sm);
    transform: translate3d(0, -1px, 0);
}

.custom-role-kpi-content {
    position: relative;
    z-index: 1;
    display: flex;
    width: 100%;
    min-width: 0;
    flex-direction: column;
    gap: 0.2rem;
    padding-inline-end: 3.5rem;
}

.custom-role-kpi-metric {
    font-weight: 700;
    line-height: 1.05;
    color: var(--bs-emphasis-color);
}

.custom-role-kpi-metric.is-primary {
    color: var(--bs-primary-text-emphasis);
}

.custom-role-kpi-metric.is-success {
    color: var(--bs-success-text-emphasis);
}

.custom-role-kpi-label {
    color: var(--bs-body-color);
    font-weight: 600;
}

.custom-role-kpi-caption {
    color: var(--bs-secondary-color);
}

.custom-role-kpi-watermark {
    position: absolute;
    top: 50%;
    inset-inline-end: 1rem;
    z-index: 0;
    display: inline-flex;
    pointer-events: none;
    color: var(--bs-secondary-color);
    opacity: 0.14;
    transform: translate3d(0, -50%, 0) scale(1);
    transition:
        transform 360ms var(--clinic-ease-smooth),
        opacity 320ms var(--clinic-ease-smooth);
}

.custom-role-kpi-watermark.is-primary {
    color: var(--bs-primary-text-emphasis);
}

.custom-role-kpi-watermark.is-success {
    color: var(--bs-success-text-emphasis);
}

.custom-role-kpi-card:hover .custom-role-kpi-watermark {
    opacity: 0.22;
    transform: translate3d(0, -50%, 0) scale(1.15);
}

.custom-role-section {
    overflow: hidden;
    border-radius: var(--bs-border-radius-xl);
    border: 1px solid var(--bs-border-color);
}

.custom-role-section-head {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    padding: 1rem 1.25rem;
    border-bottom: 1px solid var(--bs-border-color);
}

.custom-role-section-titles {
    display: flex;
    min-width: 0;
    flex-direction: column;
    gap: 0.15rem;
}

.custom-role-section-title {
    font-weight: 700;
    color: var(--bs-emphasis-color);
}

.custom-role-section-subtitle {
    color: var(--bs-secondary-color);
}

.custom-role-count-pill {
    padding: 0.2rem 0.65rem;
    border-radius: 9999px;
    border: 1px solid var(--bs-primary-border-subtle);
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    font-weight: 600;
}

.custom-role-section-body {
    padding: 1.125rem 1.25rem;
}

.custom-role-modules-grid {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 0.875rem;
}

@media (min-width: 640px) {
    .custom-role-modules-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (min-width: 1200px) {
    .custom-role-modules-grid {
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 1rem;
    }
}

.custom-role-module-card {
    display: flex;
    min-width: 0;
    align-items: center;
    gap: 0.8rem;
    padding: 1rem;
    border-radius: var(--bs-border-radius-lg);
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-glass-subtle-bg);
    text-decoration: none;
    color: inherit;
    transition:
        border-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        background-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        transform 180ms var(--clinic-ease-out);
}

.custom-role-module-card:hover {
    border-color: var(--bs-primary-border-subtle);
    background-color: var(--bs-primary-bg-subtle);
    transform: translate3d(0, -1px, 0);
}

.custom-role-module-card:focus-visible {
    outline: 0;
    border-color: var(--bs-primary);
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.custom-role-module-card:active {
    transform: scale(0.99);
}

.custom-role-module-icon {
    display: inline-flex;
    width: 2.5rem;
    height: 2.5rem;
    flex-shrink: 0;
    align-items: center;
    justify-content: center;
    border-radius: var(--bs-border-radius-lg);
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
}

.custom-role-module-icon.is-neutral {
    background-color: var(--bs-secondary-bg);
    color: var(--bs-secondary-color);
}

.custom-role-module-text {
    display: flex;
    min-width: 0;
    flex: 1 1 0%;
    flex-direction: column;
    gap: 0.15rem;
}

.custom-role-module-title {
    font-weight: 600;
    color: var(--bs-emphasis-color);
    overflow-wrap: anywhere;
}

.custom-role-module-desc {
    color: var(--bs-secondary-color);
    overflow-wrap: anywhere;
}

.custom-role-module-arrow {
    flex-shrink: 0;
    color: var(--bs-secondary-color);
    transition: transform var(--clinic-duration-fast) var(--clinic-ease-out);
}

.custom-role-module-card:hover .custom-role-module-arrow {
    transform: translate3d(2px, -2px, 0);
}

.custom-role-empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 0.5rem;
    padding: 2.5rem 1.25rem;
    text-align: center;
}

.custom-role-empty-icon {
    display: inline-flex;
    width: 2.75rem;
    height: 2.75rem;
    align-items: center;
    justify-content: center;
    border-radius: 9999px;
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-glass-subtle-bg);
    color: var(--bs-secondary-color);
}

.custom-role-empty-title {
    font-weight: 600;
    color: var(--bs-emphasis-color);
}

.custom-role-empty-desc {
    max-width: 28rem;
    color: var(--bs-secondary-color);
}

@supports not (backdrop-filter: blur(1px)) {
    .custom-role-module-card,
    .custom-role-refresh-btn {
        background-color: var(--clinic-surface);
    }
}

@media (prefers-reduced-transparency: reduce) {
    .custom-role-module-card,
    .custom-role-refresh-btn {
        background-color: var(--clinic-surface);
    }
}

@media (prefers-reduced-motion: reduce) {
    .custom-role-kpi-card,
    .custom-role-kpi-watermark,
    .custom-role-module-card,
    .custom-role-module-arrow,
    .custom-role-refresh-btn {
        transition: none !important;
        animation: none !important;
    }

    .custom-role-spin {
        animation: none !important;
    }

    .custom-role-kpi-card:hover,
    .custom-role-module-card:hover,
    .custom-role-module-card:active,
    .custom-role-refresh-btn:active:not(:disabled),
    .custom-role-module-card:hover .custom-role-module-arrow {
        transform: none;
    }

    .custom-role-kpi-card:hover .custom-role-kpi-watermark {
        transform: translate3d(0, -50%, 0) scale(1);
    }
}
</style>
