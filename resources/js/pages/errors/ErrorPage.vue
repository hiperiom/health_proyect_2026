<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    Home,
    LogIn,
    LogOut,
    RotateCcw,
    SearchX,
    ShieldAlert,
    WifiOff,
    Wrench,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import type { Component } from 'vue';
import AppBackground from '@/components/AppBackground.vue';
import AppLogo from '@/components/AppLogo.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { dashboard, home, logout } from '@/routes';

const props = withDefaults(
    defineProps<{
        status?: number;
        message?: string | null;
    }>(),
    {
        message: null,
    },
);

interface SharedProps {
    [key: string]: unknown;
    name?: string;
    auth?: {
        user?: {
            name?: string;
            email?: string;
        } | null;
    } | null;
}

const page = usePage<SharedProps>();
const isLoggingOut = ref(false);

const activeUser = computed(() => page.props.auth?.user ?? null);
const isAuthenticated = computed(() => Boolean(activeUser.value?.name));
const activeAccountLabel = computed<string | null>(() => {
    if (!activeUser.value) {
        return null;
    }

    return activeUser.value.email || activeUser.value.name || null;
});

type ErrorContent = {
    code: string;
    title: string;
    description: string;
    icon: Component;
    tone: 'danger' | 'warning' | 'primary' | 'info';
};

const CONTENT: Record<number, ErrorContent> = {
    403: {
        code: '403',
        title: 'Acceso restringido',
        description:
            'No cuentas con los permisos necesarios para acceder a este módulo.',
        icon: ShieldAlert,
        tone: 'danger',
    },
    404: {
        code: '404',
        title: 'Página no encontrada',
        description:
            'La página que estás buscando no existe o fue movida de lugar.',
        icon: SearchX,
        tone: 'warning',
    },
    500: {
        code: '500',
        title: 'Error interno del servidor',
        description:
            'Ocurrió un problema inesperado. Por favor, inténtalo de nuevo en unos momentos.',
        icon: Wrench,
        tone: 'primary',
    },
    503: {
        code: '503',
        title: 'Servicio no disponible',
        description:
            'Estamos realizando tareas de mantenimiento. Vuelve a intentarlo más tarde.',
        icon: WifiOff,
        tone: 'info',
    },
};

const content = computed<ErrorContent>(
    () => CONTENT[props.status ?? 500] ?? CONTENT[500],
);

const pageTitle = computed(
    () => `${content.value.title} · Código ${content.value.code}`,
);

const description = computed(() => {
    if (props.status === 403 && props.message) {
        return props.message;
    }

    return content.value.description;
});

const homeUrl = computed(() =>
    isAuthenticated.value ? dashboard().url : home().url,
);

const homeLabel = computed(() =>
    isAuthenticated.value ? 'Ir al tablero' : 'Iniciar sesión',
);

const showLogoutAction = computed(() => isAuthenticated.value);

const showSessionBanner = computed(
    () =>
        Boolean(activeAccountLabel.value) &&
        [403, 500, 503].includes(props.status ?? 500),
);

function goBack(): void {
    if (window.history.length > 1) {
        window.history.back();
    } else {
        window.location.href = homeUrl.value;
    }
}

function handleLogout(): void {
    if (isLoggingOut.value) {
        return;
    }

    router.post(
        logout.url(),
        {},
        {
            onStart: () => {
                isLoggingOut.value = true;
            },
            onFinish: () => {
                isLoggingOut.value = false;
            },
        },
    );
}
</script>

<template>
    <div class="error-stage">
        <Head :title="pageTitle" />
        <AppBackground />

        <main class="error-viewport">
            <div class="error-shell-wrap">
                <Link :href="home().url" class="error-brand-link">
                    <AppLogo variant="compact" />
                </Link>

                <section
                    class="error-card"
                    aria-labelledby="error-page-heading"
                >
                    <span
                        class="error-code-badge"
                        :class="`error-tone--${content.tone}`"
                    >
                        Código {{ content.code }}
                    </span>

                    <div
                        class="error-icon-box"
                        :class="`error-tone--${content.tone}`"
                        aria-hidden="true"
                    >
                        <component :is="content.icon" class="error-hero-icon" />
                    </div>

                    <h1 id="error-page-heading" class="error-title">
                        {{ content.title }}
                    </h1>

                    <p class="error-description">
                        {{ description }}
                    </p>

                    <div
                        v-if="showSessionBanner"
                        class="error-session-banner"
                        role="status"
                    >
                        <span class="error-session-label"
                            >Sesión activa:</span
                        >
                        <strong class="error-session-value">{{
                            activeAccountLabel
                        }}</strong>
                    </div>

                    <div class="error-actions">
                        <Button
                            v-if="showLogoutAction && status === 403"
                            type="button"
                            class="error-btn error-btn--primary"
                            :disabled="isLoggingOut"
                            :aria-disabled="isLoggingOut || undefined"
                            :aria-busy="isLoggingOut"
                            data-test="error-logout-button"
                            @click="handleLogout"
                        >
                            <Spinner v-if="isLoggingOut" />
                            <LogOut
                                v-else
                                class="error-btn-icon"
                                aria-hidden="true"
                            />
                            <span>{{
                                isLoggingOut
                                    ? 'Cerrando sesión...'
                                    : 'Cerrar sesión'
                            }}</span>
                        </Button>

                        <Button
                            v-else
                            as-child
                            class="error-btn error-btn--primary"
                        >
                            <Link :href="homeUrl">
                                <component
                                    :is="isAuthenticated ? Home : LogIn"
                                    class="error-btn-icon"
                                    aria-hidden="true"
                                />
                                <span>{{ homeLabel }}</span>
                            </Link>
                        </Button>

                        <Button
                            v-if="showLogoutAction && status !== 403"
                            type="button"
                            variant="outline"
                            class="error-btn error-btn--outline"
                            :disabled="isLoggingOut"
                            :aria-disabled="isLoggingOut || undefined"
                            data-test="error-logout-button"
                            @click="handleLogout"
                        >
                            <Spinner v-if="isLoggingOut" />
                            <LogOut
                                v-else
                                class="error-btn-icon"
                                aria-hidden="true"
                            />
                            <span>{{
                                isLoggingOut
                                    ? 'Cerrando sesión...'
                                    : 'Cerrar sesión'
                            }}</span>
                        </Button>

                        <Button
                            v-if="isAuthenticated && status === 403"
                            as-child
                            variant="outline"
                            class="error-btn error-btn--outline"
                        >
                            <Link :href="homeUrl">
                                <Home
                                    class="error-btn-icon"
                                    aria-hidden="true"
                                />
                                <span>{{ homeLabel }}</span>
                            </Link>
                        </Button>

                        <Button
                            type="button"
                            variant="outline"
                            class="error-btn error-btn--outline"
                            @click="goBack"
                        >
                            <RotateCcw
                                class="error-btn-icon"
                                aria-hidden="true"
                            />
                            <span>Volver atrás</span>
                        </Button>
                    </div>
                </section>

                <footer class="error-footnote">
                    © {{ new Date().getFullYear() }}
                    {{ page.props.name ?? 'MedicAraguaney' }}. Todos los derechos
                    reservados.
                </footer>
            </div>
        </main>
    </div>
</template>

<style scoped>
.error-stage {
    --error-ease-spring: cubic-bezier(0.22, 1, 0.36, 1);
    --error-ease-smooth: cubic-bezier(0.4, 0, 0.2, 1);
    position: relative;
    min-height: 100dvh;
    width: 100%;
    overflow-x: hidden;
    display: flex;
    flex-direction: column;
}

.error-viewport {
    position: relative;
    z-index: 1;
    flex: 1 1 auto;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: clamp(1rem, 3vw, 2.25rem) clamp(0.875rem, 3vw, 1.5rem);
}

.error-shell-wrap {
    width: 100%;
    max-width: 30rem;
    min-width: 0;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 1.5rem;
    animation: error-enter 280ms var(--error-ease-spring) both;
}

.error-brand-link {
    display: inline-flex;
    align-items: center;
    gap: 0.625rem;
    min-height: 2.75rem;
    padding: 0.25rem 0.625rem 0.25rem 0.25rem;
    border-radius: 0.75rem;
    text-decoration: none;
    color: var(--bs-body-color);
    transition:
        transform 180ms var(--error-ease-spring),
        background-color 160ms var(--error-ease-smooth);
}

.error-brand-link:hover {
    transform: translate3d(0, -1px, 0);
    background-color: var(--clinic-glass-shell-bg);
}

.error-brand-link:active {
    transform: scale(0.985);
}

.error-brand-link:focus-visible {
    outline: 2px solid transparent;
    box-shadow: 0 0 0 3px var(--bs-focus-ring-color);
}

.error-brand-mark {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2.375rem;
    height: 2.375rem;
    flex-shrink: 0;
    border-radius: 0.75rem;
    background-color: var(--bs-primary);
    color: var(--clinic-primary-fg);
    box-shadow: var(--clinic-shadow-xs);
}

.error-brand-svg {
    width: 1.25rem;
    height: 1.25rem;
}

.error-brand-name {
    font-size: var(--clinic-text-title);
    font-weight: 600;
    letter-spacing: -0.015em;
}

.error-card {
    width: 100%;
    min-width: 0;
    display: flex;
    flex-direction: column;
    align-items: center;
    text-align: center;
    gap: 1rem;
    padding: clamp(1.75rem, 4vw, 2.5rem);
    border-radius: 1.375rem;
    background-color: var(--clinic-glass-surface-bg);
    border: 1px solid var(--clinic-glass-surface-border);
    box-shadow:
        var(--clinic-shadow-glass),
        inset 0 1px 0 var(--clinic-glass-specular);
    -webkit-backdrop-filter: blur(16px) saturate(140%);
    backdrop-filter: blur(16px) saturate(140%);
}

@supports not (backdrop-filter: blur(1px)) {
    .error-card {
        background-color: var(--clinic-glass-overlay-bg);
    }
}

@media (prefers-reduced-transparency: reduce) {
    .error-card {
        background-color: var(--clinic-glass-overlay-bg);
        -webkit-backdrop-filter: none;
        backdrop-filter: none;
    }
}

.error-tone--danger {
    --error-tone-bg: var(--bs-danger-bg-subtle);
    --error-tone-border: var(--bs-danger-border-subtle);
    --error-tone-fg: var(--bs-danger-text-emphasis);
}

.error-tone--warning {
    --error-tone-bg: var(--bs-warning-bg-subtle);
    --error-tone-border: var(--bs-warning-border-subtle);
    --error-tone-fg: var(--bs-warning-text-emphasis);
}

.error-tone--primary {
    --error-tone-bg: var(--bs-primary-bg-subtle);
    --error-tone-border: var(--bs-primary-border-subtle);
    --error-tone-fg: var(--bs-primary-text-emphasis);
}

.error-tone--info {
    --error-tone-bg: var(--bs-primary-bg-subtle);
    --error-tone-border: var(--bs-primary-border-subtle);
    --error-tone-fg: var(--bs-primary-text-emphasis);
}

.error-code-badge {
    display: inline-flex;
    align-items: center;
    padding: 0.25rem 0.75rem;
    border-radius: 9999px;
    font-size: var(--clinic-text-xs);
    font-weight: 600;
    font-variant-numeric: tabular-nums;
    background-color: var(--error-tone-bg);
    border: 1px solid var(--error-tone-border);
    color: var(--error-tone-fg);
}

.error-icon-box {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 4rem;
    height: 4rem;
    margin-top: 0.25rem;
    border-radius: 1rem;
    background-color: var(--error-tone-bg);
    border: 1px solid var(--error-tone-border);
    color: var(--error-tone-fg);
}

.error-hero-icon {
    width: 2rem;
    height: 2rem;
}

.error-title {
    margin: 0.25rem 0 0;
    font-size: var(--clinic-text-page);
    font-weight: 600;
    letter-spacing: -0.02em;
    line-height: 1.24;
    color: var(--bs-body-color);
}

.error-description {
    margin: 0;
    max-width: 25rem;
    font-size: var(--clinic-text-sm);
    line-height: 1.55;
    color: var(--bs-secondary-color);
}

.error-session-banner {
    width: 100%;
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: center;
    gap: 0.25rem 0.375rem;
    padding: 0.625rem 0.875rem;
    border-radius: 0.75rem;
    background-color: var(--bs-secondary-bg);
    border: 1px solid var(--bs-border-color);
    font-size: var(--clinic-text-xs);
    color: var(--bs-secondary-color);
}

.error-session-value {
    color: var(--bs-body-color);
    font-weight: 600;
    word-break: break-word;
}

.error-actions {
    width: 100%;
    margin-top: 0.5rem;
    display: flex;
    flex-direction: column;
    gap: 0.625rem;
}

.error-btn {
    width: 100%;
    min-height: 2.875rem;
    border-radius: 0.75rem;
    font-size: var(--clinic-text-sm);
    font-weight: 600;
    transition:
        transform 160ms var(--error-ease-spring),
        background-color 160ms var(--error-ease-smooth),
        border-color 160ms var(--error-ease-smooth),
        color 160ms var(--error-ease-smooth),
        box-shadow 180ms var(--error-ease-smooth);
}

.error-btn--primary {
    --bs-btn-bg: var(--bs-link-hover-color);
    --bs-btn-border-color: var(--bs-link-hover-color);
    --bs-btn-color: var(--clinic-primary-fg);
    --bs-btn-hover-bg: var(--bs-primary-text-emphasis);
    --bs-btn-hover-border-color: var(--bs-primary-text-emphasis);
    --bs-btn-hover-color: var(--clinic-primary-fg);
    --bs-btn-active-bg: var(--bs-primary-text-emphasis);
    --bs-btn-active-border-color: var(--bs-primary-text-emphasis);
    --bs-btn-active-color: var(--clinic-primary-fg);
    --bs-btn-disabled-bg: var(--bs-secondary-bg);
    --bs-btn-disabled-border-color: var(--bs-border-color);
    --bs-btn-disabled-color: var(--bs-secondary-color);
    --bs-btn-disabled-opacity: 1;
    box-shadow: 0 6px 16px rgba(var(--bs-primary-rgb), 0.2);
}

:global([data-bs-theme='dark']) .error-btn--primary,
:global(.dark) .error-btn--primary {
    --bs-btn-bg: var(--bs-primary);
    --bs-btn-border-color: var(--bs-primary);
    --bs-btn-color: var(--clinic-primary-fg);
    --bs-btn-hover-bg: var(--bs-link-hover-color);
    --bs-btn-hover-border-color: var(--bs-link-hover-color);
    --bs-btn-hover-color: var(--clinic-primary-fg);
}

.error-btn--outline {
    background-color: var(--clinic-input-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-body-color);
}

.error-btn--outline:hover:not(:disabled) {
    background-color: var(--bs-secondary-bg);
    border-color: rgba(var(--bs-primary-rgb), 0.45);
    color: var(--bs-body-color);
}

.error-btn:hover:not(:disabled):not([aria-disabled='true']) {
    transform: translate3d(0, -1px, 0);
}

.error-btn:active:not(:disabled):not([aria-disabled='true']) {
    transform: scale(0.985);
}

.error-btn:focus-visible {
    outline: 2px solid transparent;
    box-shadow: 0 0 0 3px var(--bs-focus-ring-color);
}

.error-btn:disabled,
.error-btn[aria-disabled='true'] {
    opacity: 1;
    background-color: var(--bs-secondary-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-secondary-color);
    box-shadow: none;
    transform: none;
    cursor: not-allowed;
}

.error-btn-icon {
    width: 1rem;
    height: 1rem;
    flex-shrink: 0;
}

.error-footnote {
    text-align: center;
    font-size: var(--clinic-text-xs);
    color: var(--bs-secondary-color);
    line-height: 1.5;
}

@media (min-width: 640px) {
    .error-actions {
        flex-direction: row;
        flex-wrap: wrap;
        justify-content: center;
    }

    .error-btn {
        width: auto;
        min-width: 9.5rem;
    }
}

@keyframes error-enter {
    from {
        opacity: 0;
        transform: translate3d(0, 10px, 0) scale(0.99);
    }
    to {
        opacity: 1;
        transform: translate3d(0, 0, 0) scale(1);
    }
}

@media (prefers-reduced-motion: reduce) {
    .error-shell-wrap {
        animation: none;
    }

    .error-brand-link,
    .error-btn {
        transition: none;
    }

    .error-brand-link:hover,
    .error-brand-link:active,
    .error-btn:hover:not(:disabled):not([aria-disabled='true']),
    .error-btn:active:not(:disabled):not([aria-disabled='true']) {
        transform: none;
    }
}
</style>
