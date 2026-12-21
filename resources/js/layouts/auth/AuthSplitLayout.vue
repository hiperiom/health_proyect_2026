<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Calendar, HeartPulse, Users } from '@lucide/vue';
import AppBackground from '@/components/AppBackground.vue';
import AppLogo from '@/components/AppLogo.vue';
import PageTransition from '@/components/PageTransition.vue';
import { home } from '@/routes';

defineProps<{
    title?: string;
    description?: string;
    brandingTitle?: string;
    brandingSubtitle?: string;
}>();
</script>

<template>
    <div class="auth-split-stage">
        <AppBackground />

        <main class="auth-split-viewport">
            <section
                class="auth-split-shell"
                :aria-labelledby="title ? 'auth-split-heading' : undefined"
            >
                <aside
                    class="auth-split-brand-panel"
                    aria-label="Información de la plataforma"
                >
                    <div class="auth-split-brand-top">
                        <Link :href="home()" class="auth-split-brand-link">
                            <AppLogo variant="hero" tone="on-brand" />
                        </Link>

                        <div class="auth-split-brand-copy">
                            <h2 class="auth-split-brand-title">
                                {{
                                    brandingTitle ||
                                    'Bienvenido a tu centro de salud digital'
                                }}
                            </h2>
                            <p class="auth-split-brand-subtitle">
                                {{
                                    brandingSubtitle ||
                                    'Gestiona usuarios, roles clínicos y el seguimiento asistencial desde una plataforma unificada.'
                                }}
                            </p>
                        </div>
                    </div>

                    <ul class="auth-split-brand-highlights">
                        <li class="auth-split-highlight-item">
                            <span
                                class="auth-split-highlight-icon"
                                aria-hidden="true"
                            >
                                <Users class="auth-split-icon-sm" />
                            </span>
                            <span
                                >Gestión integral de personal y pacientes</span
                            >
                        </li>
                        <li class="auth-split-highlight-item">
                            <span
                                class="auth-split-highlight-icon"
                                aria-hidden="true"
                            >
                                <Calendar class="auth-split-icon-sm" />
                            </span>
                            <span>Control de accesos y módulos por rol</span>
                        </li>
                        <li class="auth-split-highlight-item">
                            <span
                                class="auth-split-highlight-icon"
                                aria-hidden="true"
                            >
                                <HeartPulse class="auth-split-icon-sm" />
                            </span>
                            <span>Trazabilidad clínica y auditoría segura</span>
                        </li>
                    </ul>
                </aside>

                <div class="auth-split-form-panel">
                    <PageTransition :fill="false">
                        <div class="auth-split-form-container">
                            <div class="auth-split-mobile-brand">
                                <Link
                                    :href="home()"
                                    class="auth-split-mobile-brand-link"
                                >
                                    <AppLogo variant="compact" />
                                </Link>
                            </div>

                            <header v-if="title" class="auth-split-header">
                                <h1
                                    id="auth-split-heading"
                                    class="auth-split-title"
                                >
                                    {{ title }}
                                </h1>
                                <p
                                    v-if="description"
                                    class="auth-split-description"
                                >
                                    {{ description }}
                                </p>
                            </header>

                            <slot />
                        </div>
                    </PageTransition>
                </div>
            </section>
        </main>
    </div>
</template>

<style scoped>
.auth-split-stage {
    --auth-split-ease-spring: cubic-bezier(0.22, 1, 0.36, 1);
    --auth-split-ease-smooth: cubic-bezier(0.4, 0, 0.2, 1);
    position: relative;
    min-height: 100dvh;
    width: 100%;
    overflow-x: hidden;
    display: flex;
    flex-direction: column;
}

.auth-split-viewport {
    position: relative;
    z-index: 1;
    flex: 1 1 auto;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: clamp(1rem, 3vw, 2.25rem) clamp(0.875rem, 3vw, 2rem);
}

.auth-split-shell {
    width: 100%;
    max-width: 28rem;
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    border-radius: 1.375rem;
    overflow: hidden;
    background: var(--clinic-glass-surface-bg);
    border: 1px solid var(--clinic-glass-surface-border);
    box-shadow:
        var(--clinic-shadow-glass),
        inset 0 1px 0 var(--clinic-glass-specular);
    -webkit-backdrop-filter: blur(16px) saturate(140%);
    backdrop-filter: blur(16px) saturate(140%);
    animation: auth-split-shell-enter 340ms var(--auth-split-ease-spring) both;
}

@supports not (backdrop-filter: blur(1px)) {
    .auth-split-shell {
        background: var(--clinic-glass-overlay-bg);
    }
}

@media (prefers-reduced-transparency: reduce) {
    .auth-split-shell {
        background: var(--clinic-glass-overlay-bg);
        -webkit-backdrop-filter: none;
        backdrop-filter: none;
    }
}

.auth-split-brand-panel {
    display: none;
    position: relative;
    flex-direction: column;
    justify-content: space-between;
    gap: 2rem;
    padding: 2.5rem;
    color: var(--bs-white);
    background:
        radial-gradient(
            circle at 12% 10%,
            rgba(var(--bs-white-rgb), 0.14),
            transparent 48%
        ),
        linear-gradient(
            155deg,
            color-mix(in srgb, var(--clinic-banner-start) 95%, transparent) 0%,
            color-mix(in srgb, var(--clinic-banner-end) 94%, transparent) 100%
        );
    border-right: 1px solid rgba(var(--bs-white-rgb), 0.16);
}

.auth-split-brand-top {
    display: flex;
    flex-direction: column;
    gap: 2rem;
}

.auth-split-brand-link {
    display: inline-flex;
    align-items: center;
    gap: 0.75rem;
    width: fit-content;
    min-height: 2.75rem;
    color: var(--bs-white);
    text-decoration: none;
    border-radius: 0.65rem;
    padding: 0.25rem 0.625rem 0.25rem 0.25rem;
    margin: -0.25rem 0 0 -0.25rem;
    transition:
        transform 180ms var(--auth-split-ease-spring),
        background-color 180ms var(--auth-split-ease-smooth);
}

.auth-split-brand-link:hover {
    background-color: rgba(var(--bs-white-rgb), 0.12);
    transform: translate3d(0, -1px, 0);
}

.auth-split-brand-link:active {
    transform: scale(0.985);
}

.auth-split-brand-link:focus-visible {
    outline: 2px solid rgba(var(--bs-white-rgb), 0.85);
    outline-offset: 2px;
}

.auth-split-brand-mark {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2.375rem;
    height: 2.375rem;
    flex-shrink: 0;
    border-radius: 0.6875rem;
    background: rgba(var(--bs-white-rgb), 0.14);
    border: 1px solid rgba(var(--bs-white-rgb), 0.28);
    box-shadow: inset 0 1px 0 rgba(var(--bs-white-rgb), 0.24);
}

.auth-split-brand-svg {
    width: 1.25rem;
    height: 1.25rem;
}

.auth-split-brand-name {
    font-size: 1.125rem;
    font-weight: 600;
    letter-spacing: -0.015em;
}

.auth-split-brand-copy {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
}

.auth-split-brand-title {
    margin: 0;
    font-size: clamp(1.375rem, 1.18rem + 0.5vw, 1.625rem);
    font-weight: 600;
    line-height: 1.28;
    letter-spacing: -0.02em;
    color: var(--bs-white);
}

.auth-split-brand-subtitle {
    margin: 0;
    font-size: var(--clinic-text-sm);
    line-height: 1.58;
    color: rgba(var(--bs-white-rgb), 0.92);
}

.auth-split-brand-highlights {
    margin: 0;
    padding: 1.5rem 0 0;
    list-style: none;
    display: flex;
    flex-direction: column;
    gap: 0.875rem;
    border-top: 1px solid rgba(var(--bs-white-rgb), 0.2);
}

.auth-split-highlight-item {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    font-size: var(--clinic-text-sm);
    line-height: 1.4;
    color: rgba(var(--bs-white-rgb), 0.95);
    transition: transform 200ms var(--auth-split-ease-spring);
}

.auth-split-highlight-item:hover {
    transform: translate3d(3px, 0, 0);
}

.auth-split-highlight-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 1.875rem;
    height: 1.875rem;
    flex-shrink: 0;
    border-radius: 0.5rem;
    background: rgba(var(--bs-white-rgb), 0.14);
    border: 1px solid rgba(var(--bs-white-rgb), 0.22);
}

.auth-split-icon-sm {
    width: 1rem;
    height: 1rem;
}

.auth-split-form-panel {
    display: flex;
    align-items: center;
    justify-content: center;
    padding: clamp(1.5rem, 4vw, 2.75rem) clamp(1.25rem, 4vw, 2.5rem);
    background: linear-gradient(
        180deg,
        rgba(var(--bs-white-rgb), 0.14) 0%,
        rgba(var(--bs-white-rgb), 0.03) 100%
    );
}

:global([data-bs-theme='dark']) .auth-split-form-panel,
:global(.dark) .auth-split-form-panel {
    background: linear-gradient(
        180deg,
        rgba(var(--bs-white-rgb), 0.03) 0%,
        rgba(0, 0, 0, 0.08) 100%
    );
}

.auth-split-form-panel > :deep(.page-enter) {
    width: 100%;
    display: flex;
    justify-content: center;
}

.auth-split-form-container {
    width: 100%;
    max-width: 24.5rem;
    min-width: 0;
    display: flex;
    flex-direction: column;
}

.auth-split-mobile-brand {
    margin-bottom: 1.5rem;
}

.auth-split-mobile-brand-link {
    display: inline-flex;
    align-items: center;
    gap: 0.625rem;
    min-height: 2.75rem;
    padding: 0.25rem 0.5rem 0.25rem 0.25rem;
    margin-left: -0.25rem;
    text-decoration: none;
    color: var(--bs-body-color);
    border-radius: 0.625rem;
    transition:
        transform 180ms var(--auth-split-ease-spring),
        background-color 160ms var(--auth-split-ease-smooth);
}

.auth-split-mobile-brand-link:hover {
    transform: translate3d(0, -1px, 0);
    background-color: var(--clinic-glass-subtle-bg);
}

.auth-split-mobile-brand-link:active {
    transform: scale(0.985);
}

.auth-split-mobile-brand-link:focus-visible {
    outline: 2px solid transparent;
    box-shadow: 0 0 0 3px var(--bs-focus-ring-color);
}

.auth-split-mobile-mark {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2.125rem;
    height: 2.125rem;
    flex-shrink: 0;
    border-radius: 0.625rem;
    background: var(--bs-primary);
    color: var(--clinic-primary-fg);
    box-shadow: 0 6px 14px rgba(var(--bs-primary-rgb), 0.25);
}

.auth-split-mobile-name {
    font-size: var(--clinic-text-title);
    font-weight: 600;
    letter-spacing: -0.015em;
}

.auth-split-header {
    margin-bottom: 1.5rem;
    display: flex;
    flex-direction: column;
    gap: 0.375rem;
}

.auth-split-title {
    margin: 0;
    font-size: var(--clinic-text-page);
    font-weight: 600;
    letter-spacing: -0.02em;
    color: var(--bs-body-color);
    line-height: 1.24;
}

.auth-split-description {
    margin: 0;
    font-size: var(--clinic-text-sm);
    line-height: 1.5;
    color: var(--bs-secondary-color);
}

@media (min-width: 640px) {
    .auth-split-shell {
        max-width: 30.5rem;
    }
}

@media (min-width: 992px) {
    .auth-split-shell {
        max-width: 58rem;
        grid-template-columns: minmax(0, 5fr) minmax(0, 7fr);
    }

    .auth-split-brand-panel {
        display: flex;
    }

    .auth-split-mobile-brand {
        display: none;
    }
}

@keyframes auth-split-shell-enter {
    from {
        opacity: 0;
        transform: translate3d(0, 12px, 0) scale(0.988);
    }
    to {
        opacity: 1;
        transform: translate3d(0, 0, 0) scale(1);
    }
}

@media (prefers-reduced-motion: reduce) {
    .auth-split-shell {
        animation: none;
    }

    .auth-split-brand-link,
    .auth-split-highlight-item,
    .auth-split-mobile-brand-link {
        transition: none;
    }

    .auth-split-brand-link:hover,
    .auth-split-brand-link:active,
    .auth-split-highlight-item:hover,
    .auth-split-mobile-brand-link:hover,
    .auth-split-mobile-brand-link:active {
        transform: none;
    }
}
</style>
