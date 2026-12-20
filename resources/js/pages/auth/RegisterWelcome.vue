<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import {
    ArrowRight,
    Check,
    LayoutDashboard,
    LogIn,
    ShieldCheck,
    Sparkles,
    UserCheck,
} from '@lucide/vue';
import { ref } from 'vue';
import AppBackground from '@/components/AppBackground.vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { Spinner } from '@/components/ui/spinner';
import { useAppName } from '@/composables/useAppName';
import { complete as completeProfile } from '@/routes/patient/profile';
import { login as logoutToLogin } from '@/routes/register/welcome';

defineProps<{
    userName: string;
    userEmail: string;
}>();

const { appName } = useAppName();
const navigatingTo = ref<'dashboard' | 'login' | null>(null);

function goToPatientProfile(): void {
    if (navigatingTo.value !== null) {
        return;
    }

    router.visit(completeProfile().url, {
        onStart: () => {
            navigatingTo.value = 'dashboard';
        },
        onFinish: () => {
            navigatingTo.value = null;
        },
    });
}

function goToLogin(): void {
    if (navigatingTo.value !== null) {
        return;
    }

    router.post(
        logoutToLogin().url,
        {},
        {
            preserveScroll: true,
            preserveState: false,
            onStart: () => {
                navigatingTo.value = 'login';
            },
            onFinish: () => {
                navigatingTo.value = null;
            },
        },
    );
}
</script>

<template>
    <div class="welcome-stage">
        <Head title="Cuenta creada" />
        <AppBackground />

        <main class="welcome-viewport">
            <header class="welcome-topbar">
                <div class="welcome-brand">
                    <span class="welcome-brand-mark" aria-hidden="true">
                        <AppLogoIcon class="welcome-brand-svg" />
                    </span>
                    <span class="welcome-brand-name">{{ appName }}</span>
                </div>
            </header>

            <section
                class="welcome-shell"
                aria-labelledby="register-welcome-heading"
            >
                <nav
                    aria-label="Progreso de registro de paciente"
                    class="welcome-stepper-wrap"
                >
                    <ol class="welcome-stepper">
                        <li class="welcome-step">
                            <span
                                class="welcome-step-dot welcome-step-dot--done"
                                aria-hidden="true"
                            >
                                <Check class="welcome-step-icon" />
                            </span>
                            <span
                                class="welcome-step-label welcome-step-label--done"
                            >
                                Cuenta creada
                            </span>
                        </li>

                        <li class="welcome-step-line welcome-step-line--active" aria-hidden="true" />

                        <li class="welcome-step" aria-current="step">
                            <span
                                class="welcome-step-dot welcome-step-dot--active"
                                aria-hidden="true"
                            >
                                2
                            </span>
                            <span
                                class="welcome-step-label welcome-step-label--active"
                            >
                                Siguiente paso
                            </span>
                        </li>

                        <li class="welcome-step-line" aria-hidden="true" />

                        <li class="welcome-step">
                            <span class="welcome-step-dot" aria-hidden="true">
                                3
                            </span>
                            <span class="welcome-step-label">Perfil</span>
                        </li>

                        <li class="welcome-step-line" aria-hidden="true" />

                        <li class="welcome-step">
                            <span class="welcome-step-dot" aria-hidden="true">
                                4
                            </span>
                            <span class="welcome-step-label">Dashboard</span>
                        </li>
                    </ol>
                </nav>

                <header class="welcome-header">
                    <span class="welcome-badge">
                        <Sparkles class="welcome-badge-icon" aria-hidden="true" />
                        <span>Registro completado como Paciente</span>
                    </span>

                    <h1 id="register-welcome-heading" class="welcome-title">
                        ¡Bienvenido, {{ userName }}!
                    </h1>

                    <p class="welcome-subtitle">
                        Tu cuenta <strong class="welcome-email">{{ userEmail }}</strong> está activa.
                        ¿Cómo deseas continuar ahora?
                    </p>
                </header>

                <div
                    class="welcome-choices"
                    role="group"
                    aria-label="Opciones después del registro"
                >
                    <button
                        type="button"
                        class="welcome-card welcome-card--primary"
                        :disabled="navigatingTo !== null"
                        data-test="welcome-go-dashboard"
                        @click="goToPatientProfile"
                    >
                        <span class="welcome-card-top">
                            <span
                                class="welcome-card-icon welcome-card-icon--primary"
                                aria-hidden="true"
                            >
                                <LayoutDashboard class="welcome-icon-md" />
                            </span>
                            <span class="welcome-pill">Recomendado</span>
                        </span>

                        <span class="welcome-card-body">
                            <span class="welcome-card-title">
                                Ir a mi perfil y Dashboard de Pacientes
                            </span>
                            <span class="welcome-card-desc">
                                Completa primero los datos de tu perfil de
                                paciente para agendar citas, gestionar
                                familiares y entrar sin problemas a tu panel.
                            </span>
                        </span>

                        <span class="welcome-card-footer">
                            <span class="welcome-card-action">
                                <Spinner v-if="navigatingTo === 'dashboard'" />
                                <UserCheck
                                    v-else
                                    class="welcome-icon-sm"
                                    aria-hidden="true"
                                />
                                <span>Completar perfil e ir al dashboard</span>
                            </span>
                            <ArrowRight
                                class="welcome-card-arrow"
                                aria-hidden="true"
                            />
                        </span>
                    </button>

                    <button
                        type="button"
                        class="welcome-card welcome-card--secondary"
                        :disabled="navigatingTo !== null"
                        data-test="welcome-go-login"
                        @click="goToLogin"
                    >
                        <span class="welcome-card-top">
                            <span
                                class="welcome-card-icon welcome-card-icon--secondary"
                                aria-hidden="true"
                            >
                                <LogIn class="welcome-icon-md" />
                            </span>
                        </span>

                        <span class="welcome-card-body">
                            <span class="welcome-card-title">
                                Ir al inicio de sesión
                            </span>
                            <span class="welcome-card-desc">
                                Cierra esta sesión para ingresar más tarde desde
                                el login. Al volver a iniciar sesión podrás
                                completar los datos de tu perfil.
                            </span>
                        </span>

                        <span class="welcome-card-footer">
                            <span class="welcome-card-action">
                                <Spinner v-if="navigatingTo === 'login'" />
                                <LogIn
                                    v-else
                                    class="welcome-icon-sm"
                                    aria-hidden="true"
                                />
                                <span>Ir al login</span>
                            </span>
                            <ArrowRight
                                class="welcome-card-arrow"
                                aria-hidden="true"
                            />
                        </span>
                    </button>
                </div>

                <footer class="welcome-footnote">
                    <ShieldCheck class="welcome-footnote-icon" aria-hidden="true" />
                    <span>
                        Tus credenciales están protegidas. Solo solicitaremos tus
                        datos clínicos básicos una vez para habilitar tu
                        experiencia como paciente.
                    </span>
                </footer>
            </section>
        </main>
    </div>
</template>

<style scoped>
.welcome-stage {
    position: relative;
    min-height: 100dvh;
    width: 100%;
    overflow-x: hidden;
    display: flex;
    flex-direction: column;
}

.welcome-viewport {
    position: relative;
    z-index: 1;
    flex: 1 1 auto;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 1.5rem;
    padding: clamp(1.25rem, 3.5vw, 2.5rem) clamp(0.875rem, 3vw, 2rem);
}

.welcome-topbar {
    width: 100%;
    max-width: 54rem;
    display: flex;
    align-items: center;
    justify-content: center;
}

.welcome-brand {
    display: inline-flex;
    align-items: center;
    gap: 0.75rem;
    padding: 0.45rem 0.9rem;
    border-radius: 999px;
    background: var(--clinic-glass-shell-bg);
    border: 1px solid var(--clinic-glass-shell-border);
    box-shadow: var(--clinic-shadow-xs);
    -webkit-backdrop-filter: blur(14px);
    backdrop-filter: blur(14px);
}

.welcome-brand-mark {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2rem;
    height: 2rem;
    border-radius: 0.55rem;
    background: var(--bs-primary);
    color: var(--clinic-primary-fg);
}

.welcome-brand-svg {
    width: 1.125rem;
    height: 1.125rem;
}

.welcome-brand-name {
    font-size: var(--clinic-text-base);
    font-weight: 600;
    color: var(--bs-body-color);
    letter-spacing: -0.015em;
}

.welcome-shell {
    width: 100%;
    max-width: 54rem;
    padding: clamp(1.375rem, 4vw, 2.5rem);
    border-radius: 1.375rem;
    background: var(--clinic-glass-surface-bg);
    border: 1px solid var(--clinic-glass-surface-border);
    box-shadow:
        var(--clinic-shadow-glass),
        inset 0 1px 0 var(--clinic-glass-specular);
    -webkit-backdrop-filter: blur(16px) saturate(140%);
    backdrop-filter: blur(16px) saturate(140%);
    display: flex;
    flex-direction: column;
    gap: 1.75rem;
    animation: welcome-enter 260ms var(--clinic-ease-page) both;
}

@supports not (backdrop-filter: blur(1px)) {
    .welcome-brand,
    .welcome-shell {
        background: var(--clinic-glass-overlay-bg);
    }
}

@media (prefers-reduced-transparency: reduce) {
    .welcome-brand,
    .welcome-shell {
        background: var(--clinic-glass-overlay-bg);
        -webkit-backdrop-filter: none;
        backdrop-filter: none;
    }
}

.welcome-stepper-wrap {
    display: flex;
    justify-content: center;
}

.welcome-stepper {
    list-style: none;
    margin: 0;
    padding: 0.5rem 0.875rem;
    display: inline-flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    border-radius: 999px;
    background: var(--clinic-glass-subtle-bg);
    border: 1px solid var(--bs-border-color);
}

.welcome-step {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
}

.welcome-step-dot {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 1.5rem;
    height: 1.5rem;
    border-radius: 999px;
    font-size: var(--clinic-text-xs);
    font-weight: 600;
    background: var(--bs-secondary-bg);
    color: var(--bs-secondary-color);
    border: 1px solid var(--bs-border-color);
}

.welcome-step-dot--done {
    background: var(--bs-success-bg-subtle);
    color: var(--bs-success-text-emphasis);
    border-color: var(--bs-success-border-subtle);
}

.welcome-step-dot--active {
    background: var(--bs-primary);
    color: var(--clinic-primary-fg);
    border-color: var(--bs-primary);
}

.welcome-step-icon {
    width: 0.875rem;
    height: 0.875rem;
}

.welcome-step-label {
    font-size: var(--clinic-text-xs);
    font-weight: 500;
    color: var(--bs-secondary-color);
}

.welcome-step-label--done {
    color: var(--bs-success-text-emphasis);
}

.welcome-step-label--active {
    color: var(--bs-body-color);
    font-weight: 600;
}

.welcome-step-line {
    width: 1.25rem;
    height: 2px;
    border-radius: 999px;
    background: var(--bs-border-color);
}

.welcome-step-line--active {
    background: var(--bs-primary);
}

.welcome-header {
    text-align: center;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 0.625rem;
}

.welcome-badge {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    padding: 0.35rem 0.85rem;
    border-radius: 999px;
    font-size: var(--clinic-text-xs);
    font-weight: 600;
    background: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    border: 1px solid var(--bs-primary-border-subtle);
}

.welcome-badge-icon {
    width: 0.9375rem;
    height: 0.9375rem;
}

.welcome-title {
    margin: 0;
    font-size: var(--clinic-text-hero);
    font-weight: 700;
    letter-spacing: -0.025em;
    color: var(--bs-body-color);
    line-height: 1.2;
}

.welcome-subtitle {
    margin: 0;
    max-width: 38rem;
    font-size: var(--clinic-text-base);
    color: var(--bs-secondary-color);
    line-height: 1.55;
}

.welcome-email {
    color: var(--bs-body-color);
    font-weight: 600;
    word-break: break-word;
}

.welcome-choices {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 1rem;
}

@media (min-width: 768px) {
    .welcome-choices {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 1.25rem;
    }
}

.welcome-card {
    position: relative;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    gap: 1.125rem;
    padding: 1.375rem;
    text-align: left;
    border-radius: 1rem;
    background: var(--clinic-glass-subtle-bg);
    border: 1px solid var(--bs-border-color);
    color: var(--bs-body-color);
    cursor: pointer;
    transition:
        transform var(--clinic-duration-fast) var(--clinic-ease-out),
        border-color var(--clinic-duration-fast) var(--clinic-ease-out),
        background-color var(--clinic-duration-fast) var(--clinic-ease-out),
        box-shadow var(--clinic-duration-fast) var(--clinic-ease-out);
}

.welcome-card--primary {
    border-color: var(--bs-primary-border-subtle);
    background: color-mix(
        in srgb,
        var(--bs-primary-bg-subtle) 42%,
        var(--clinic-surface)
    );
}

:global([data-bs-theme='dark']) .welcome-card--primary,
:global(.dark) .welcome-card--primary {
    background: color-mix(
        in srgb,
        var(--bs-primary-bg-subtle) 55%,
        var(--clinic-surface)
    );
}

.welcome-card:hover:not(:disabled) {
    transform: translate3d(0, -2px, 0);
    border-color: var(--bs-primary);
    box-shadow: var(--clinic-shadow-glass);
}

.welcome-card:active:not(:disabled) {
    transform: scale(0.985);
}

.welcome-card:focus-visible {
    outline: 2px solid transparent;
    border-color: var(--bs-primary);
    box-shadow: 0 0 0 3px var(--bs-focus-ring-color);
}

.welcome-card:disabled {
    cursor: not-allowed;
    background: var(--bs-secondary-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-secondary-color);
    transform: none;
    box-shadow: none;
}

.welcome-card-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
}

.welcome-card-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2.75rem;
    height: 2.75rem;
    border-radius: 0.75rem;
    flex-shrink: 0;
}

.welcome-card-icon--primary {
    background: var(--bs-primary);
    color: var(--clinic-primary-fg);
}

.welcome-card-icon--secondary {
    background: var(--bs-secondary-bg);
    color: var(--bs-body-color);
    border: 1px solid var(--bs-border-color);
}

.welcome-pill {
    display: inline-flex;
    align-items: center;
    padding: 0.25rem 0.65rem;
    border-radius: 999px;
    font-size: var(--clinic-text-xs);
    font-weight: 600;
    background: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    border: 1px solid var(--bs-primary-border-subtle);
}

.welcome-card-body {
    display: flex;
    flex-direction: column;
    gap: 0.45rem;
}

.welcome-card-title {
    font-size: var(--clinic-text-title);
    font-weight: 600;
    color: var(--bs-body-color);
    line-height: 1.3;
}

.welcome-card-desc {
    font-size: var(--clinic-text-sm);
    color: var(--bs-secondary-color);
    line-height: 1.5;
}

.welcome-card-footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    padding-top: 0.75rem;
    border-top: 1px solid var(--bs-border-color);
    font-size: var(--clinic-text-sm);
    font-weight: 600;
    color: var(--bs-primary-text-emphasis);
}

.welcome-card--secondary .welcome-card-footer {
    color: var(--bs-body-color);
}

.welcome-card-action {
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
}

.welcome-card-arrow {
    width: 1rem;
    height: 1rem;
    flex-shrink: 0;
    transition: transform var(--clinic-duration-fast) var(--clinic-ease-out);
}

.welcome-card:hover:not(:disabled) .welcome-card-arrow {
    transform: translate3d(3px, 0, 0);
}

.welcome-icon-md {
    width: 1.375rem;
    height: 1.375rem;
}

.welcome-icon-sm {
    width: 1rem;
    height: 1rem;
}

.welcome-footnote {
    display: flex;
    align-items: flex-start;
    justify-content: center;
    gap: 0.5rem;
    padding-top: 0.25rem;
    font-size: var(--clinic-text-xs);
    color: var(--bs-secondary-color);
    line-height: 1.5;
    text-align: center;
}

.welcome-footnote-icon {
    width: 1rem;
    height: 1rem;
    flex-shrink: 0;
    color: var(--bs-primary);
    margin-top: 0.1rem;
}

@keyframes welcome-enter {
    from {
        opacity: 0;
        transform: translate3d(0, 12px, 0) scale(0.99);
    }
    to {
        opacity: 1;
        transform: translate3d(0, 0, 0) scale(1);
    }
}

@media (prefers-reduced-motion: reduce) {
    .welcome-shell {
        animation: none;
    }

    .welcome-card,
    .welcome-card-arrow {
        transition: none;
    }
}
</style>
