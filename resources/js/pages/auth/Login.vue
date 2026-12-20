<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { Calendar, HeartPulse, Lock, Mail, Users } from '@lucide/vue';
import AppBackground from '@/components/AppBackground.vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import InputError from '@/components/InputError.vue';
import PasskeyVerify from '@/components/PasskeyVerify.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useAppName } from '@/composables/useAppName';
import { home, register } from '@/routes';
import { store } from '@/routes/login';
import { request } from '@/routes/password';

defineProps<{
    status?: string;
    canResetPassword: boolean;
}>();

const { appName } = useAppName();
</script>

<template>
    <div class="login-stage">
        <Head title="Iniciar sesión" />
        <AppBackground />

        <main class="login-viewport">
            <section class="login-shell" aria-labelledby="login-heading">
                <aside class="login-brand-panel">
                    <div class="login-brand-top">
                        <Link :href="home()" class="login-brand-link">
                            <span class="login-brand-mark">
                                <AppLogoIcon class="login-brand-svg" />
                            </span>
                            <span class="login-brand-name">{{ appName }}</span>
                        </Link>

                        <div class="login-brand-copy">
                            <h2 class="login-brand-title">
                                Bienvenido a tu centro de salud digital
                            </h2>
                            <p class="login-brand-subtitle">
                                Gestiona usuarios, roles clínicos y el seguimiento
                                asistencial desde una plataforma unificada.
                            </p>
                        </div>
                    </div>

                    <ul class="login-brand-highlights">
                        <li class="login-highlight-item">
                            <span class="login-highlight-icon" aria-hidden="true">
                                <Users class="login-icon-sm" />
                            </span>
                            <span>Gestión integral de personal y pacientes</span>
                        </li>
                        <li class="login-highlight-item">
                            <span class="login-highlight-icon" aria-hidden="true">
                                <Calendar class="login-icon-sm" />
                            </span>
                            <span>Control de accesos y módulos por rol</span>
                        </li>
                        <li class="login-highlight-item">
                            <span class="login-highlight-icon" aria-hidden="true">
                                <HeartPulse class="login-icon-sm" />
                            </span>
                            <span>Trazabilidad clínica y auditoría segura</span>
                        </li>
                    </ul>
                </aside>

                <div class="login-form-panel">
                    <div class="login-form-container">
                        <div class="login-mobile-brand">
                            <Link :href="home()" class="login-mobile-brand-link">
                                <span class="login-mobile-mark">
                                    <AppLogoIcon class="login-icon-sm" />
                                </span>
                                <span class="login-mobile-name">{{ appName }}</span>
                            </Link>
                        </div>

                        <header class="login-header">
                            <h1 id="login-heading" class="login-title">
                                Iniciar sesión
                            </h1>
                            <p class="login-description">
                                Ingresa tus credenciales para acceder a tu cuenta
                            </p>
                        </header>

                        <Transition name="login-alert">
                            <div
                                v-if="status"
                                class="login-status-banner"
                                role="status"
                                aria-live="polite"
                            >
                                {{ status }}
                            </div>
                        </Transition>

                        <div class="login-passkey">
                            <PasskeyVerify />
                        </div>

                        <Form
                            v-bind="store.form()"
                            :reset-on-success="['password']"
                            v-slot="{ errors, processing }"
                            class="login-form"
                        >
                            <div class="login-fields">
                                <div class="login-field">
                                    <Label for="email" class="login-label">
                                        Correo electrónico
                                    </Label>
                                    <div class="login-input-wrap">
                                        <span
                                            class="login-input-icon"
                                            aria-hidden="true"
                                        >
                                            <Mail class="login-icon-sm" />
                                        </span>
                                        <Input
                                            id="email"
                                            type="email"
                                            name="email"
                                            required
                                            autofocus
                                            :tabindex="1"
                                            autocomplete="email"
                                            placeholder="tu@email.com"
                                            class="login-control"
                                        />
                                    </div>
                                    <Transition name="login-error">
                                        <InputError
                                            v-if="errors.email"
                                            :message="errors.email"
                                        />
                                    </Transition>
                                </div>

                                <div class="login-field">
                                    <div class="login-password-row">
                                        <Label for="password" class="login-label">
                                            Contraseña
                                        </Label>
                                        <TextLink
                                            v-if="canResetPassword"
                                            :href="request()"
                                            class="login-forgot-link"
                                            :tabindex="5"
                                        >
                                            ¿Olvidaste tu contraseña?
                                        </TextLink>
                                    </div>
                                    <div class="login-input-wrap">
                                        <span
                                            class="login-input-icon"
                                            aria-hidden="true"
                                        >
                                            <Lock class="login-icon-sm" />
                                        </span>
                                        <PasswordInput
                                            id="password"
                                            name="password"
                                            required
                                            :tabindex="2"
                                            autocomplete="current-password"
                                            placeholder="••••••••"
                                            class="login-control"
                                        />
                                    </div>
                                    <Transition name="login-error">
                                        <InputError
                                            v-if="errors.password"
                                            :message="errors.password"
                                        />
                                    </Transition>
                                </div>

                                <div class="login-remember-row">
                                    <Label for="remember" class="login-remember-label">
                                        <Checkbox
                                            id="remember"
                                            name="remember"
                                            :tabindex="3"
                                        />
                                        <span>Recordarme</span>
                                    </Label>
                                </div>

                                <Button
                                    type="submit"
                                    class="login-submit-btn"
                                    :tabindex="4"
                                    :disabled="processing"
                                    data-test="login-button"
                                >
                                    <Spinner v-if="processing" />
                                    <span>Iniciar sesión</span>
                                </Button>
                            </div>

                            <p class="login-register-prompt">
                                ¿No tienes cuenta?
                                <TextLink :href="register()" class="login-register-link">
                                    Regístrate aquí
                                </TextLink>
                            </p>
                        </Form>
                    </div>
                </div>
            </section>
        </main>
    </div>
</template>

<style scoped>
.login-stage {
    --login-ease-spring: cubic-bezier(0.22, 1, 0.36, 1);
    --login-ease-smooth: cubic-bezier(0.4, 0, 0.2, 1);
    position: relative;
    min-height: 100dvh;
    width: 100%;
    overflow-x: hidden;
    display: flex;
    flex-direction: column;
}

.login-viewport {
    position: relative;
    z-index: 1;
    flex: 1 1 auto;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: clamp(1rem, 3vw, 2.25rem) clamp(0.875rem, 3vw, 2rem);
}

.login-shell {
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
    -webkit-backdrop-filter: blur(18px) saturate(140%);
    backdrop-filter: blur(18px) saturate(140%);
    animation: login-shell-enter 380ms var(--login-ease-spring) both;
}

@supports not (backdrop-filter: blur(1px)) {
    .login-shell {
        background: var(--clinic-glass-overlay-bg);
    }
}

.login-brand-panel {
    display: none;
    position: relative;
    flex-direction: column;
    justify-content: space-between;
    gap: 2rem;
    padding: 2.5rem;
    color: var(--clinic-primary-fg);
    background:
        radial-gradient(
            circle at 12% 10%,
            rgba(255, 255, 255, 0.16),
            transparent 48%
        ),
        linear-gradient(
            155deg,
            rgba(var(--bs-primary-rgb), 0.94) 0%,
            color-mix(in srgb, var(--clinic-banner-end) 92%, transparent) 100%
        );
    border-right: 1px solid rgba(255, 255, 255, 0.16);
}

.login-brand-top {
    display: flex;
    flex-direction: column;
    gap: 2rem;
}

.login-brand-link {
    display: inline-flex;
    align-items: center;
    gap: 0.75rem;
    width: fit-content;
    color: var(--clinic-primary-fg);
    text-decoration: none;
    border-radius: 0.65rem;
    padding: 0.25rem 0.45rem 0.25rem 0.25rem;
    margin: -0.25rem 0 0 -0.25rem;
    transition:
        transform 180ms var(--login-ease-spring),
        background-color 180ms var(--login-ease-smooth);
}

.login-brand-link:hover {
    background-color: rgba(255, 255, 255, 0.1);
    transform: translate3d(0, -1px, 0);
}

.login-brand-link:focus-visible {
    outline: 2px solid rgba(255, 255, 255, 0.75);
    outline-offset: 2px;
}

.login-brand-mark {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2.375rem;
    height: 2.375rem;
    flex-shrink: 0;
    border-radius: 0.6875rem;
    background: rgba(255, 255, 255, 0.14);
    border: 1px solid rgba(255, 255, 255, 0.28);
    box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.24);
}

.login-brand-svg {
    width: 1.25rem;
    height: 1.25rem;
}

.login-brand-name {
    font-size: 1.125rem;
    font-weight: 600;
    letter-spacing: -0.015em;
}

.login-brand-copy {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
}

.login-brand-title {
    margin: 0;
    font-size: clamp(1.375rem, 1.18rem + 0.5vw, 1.625rem);
    font-weight: 600;
    line-height: 1.28;
    letter-spacing: -0.02em;
}

.login-brand-subtitle {
    margin: 0;
    font-size: 0.90625rem;
    line-height: 1.58;
    color: rgba(255, 255, 255, 0.9);
}

.login-brand-highlights {
    margin: 0;
    padding: 1.5rem 0 0;
    list-style: none;
    display: flex;
    flex-direction: column;
    gap: 0.875rem;
    border-top: 1px solid rgba(255, 255, 255, 0.2);
}

.login-highlight-item {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    font-size: 0.875rem;
    line-height: 1.4;
    color: rgba(255, 255, 255, 0.95);
}

.login-highlight-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 1.75rem;
    height: 1.75rem;
    flex-shrink: 0;
    border-radius: 0.5rem;
    background: rgba(255, 255, 255, 0.14);
    border: 1px solid rgba(255, 255, 255, 0.2);
}

.login-icon-sm {
    width: 1rem;
    height: 1rem;
}

.login-form-panel {
    display: flex;
    align-items: center;
    justify-content: center;
    padding: clamp(1.5rem, 4vw, 2.75rem) clamp(1.25rem, 4vw, 2.5rem);
    background: linear-gradient(
        180deg,
        rgba(255, 255, 255, 0.16) 0%,
        rgba(255, 255, 255, 0.04) 100%
    );
}

:global([data-bs-theme='dark']) .login-form-panel,
:global(.dark) .login-form-panel {
    background: linear-gradient(
        180deg,
        rgba(255, 255, 255, 0.03) 0%,
        rgba(0, 0, 0, 0.06) 100%
    );
}

.login-form-container {
    width: 100%;
    max-width: 24.5rem;
    display: flex;
    flex-direction: column;
    animation: login-content-enter 320ms var(--login-ease-spring) 70ms both;
}

.login-mobile-brand {
    margin-bottom: 1.5rem;
}

.login-mobile-brand-link {
    display: inline-flex;
    align-items: center;
    gap: 0.625rem;
    min-height: 2.5rem;
    text-decoration: none;
    color: var(--bs-body-color);
    border-radius: 0.625rem;
    transition: transform 180ms var(--login-ease-spring);
}

.login-mobile-brand-link:hover {
    transform: translate3d(0, -1px, 0);
}

.login-mobile-mark {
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

.login-mobile-name {
    font-size: 1rem;
    font-weight: 600;
    letter-spacing: -0.015em;
}

.login-header {
    margin-bottom: 1.5rem;
    display: flex;
    flex-direction: column;
    gap: 0.375rem;
}

.login-title {
    margin: 0;
    font-size: clamp(1.375rem, 1.25rem + 0.45vw, 1.625rem);
    font-weight: 600;
    letter-spacing: -0.02em;
    color: var(--bs-body-color);
}

.login-description {
    margin: 0;
    font-size: var(--clinic-text-sm);
    line-height: 1.5;
    color: var(--bs-secondary-color);
}

.login-status-banner {
    margin-bottom: 1.125rem;
    border-radius: 0.75rem;
    border: 1px solid rgba(var(--bs-success-rgb), 0.32);
    background: rgba(var(--bs-success-rgb), 0.12);
    padding: 0.6875rem 0.875rem;
    text-align: center;
    font-size: var(--clinic-text-sm);
    font-weight: 500;
    color: var(--bs-success-text-emphasis);
}

.login-passkey :deep([data-slot='button']) {
    min-height: 2.875rem;
    border-radius: 0.75rem;
    background: var(--clinic-glass-subtle-bg);
    border-color: var(--clinic-glass-surface-border);
    transition:
        transform 180ms var(--login-ease-spring),
        background-color 180ms var(--login-ease-smooth),
        border-color 180ms var(--login-ease-smooth),
        box-shadow 180ms var(--login-ease-smooth);
}

.login-passkey :deep([data-slot='button']:hover:not(:disabled)) {
    transform: translate3d(0, -1px, 0);
    border-color: rgba(var(--bs-primary-rgb), 0.42);
    box-shadow: 0 6px 16px rgba(var(--bs-primary-rgb), 0.1);
}

.login-passkey :deep([data-slot='button']:active:not(:disabled)) {
    transform: scale(0.985);
}

.login-passkey :deep(.bg-card) {
    background-color: color-mix(
        in srgb,
        var(--clinic-surface) 88%,
        var(--bs-body-bg) 12%
    );
    border: 1px solid var(--clinic-glass-surface-border);
    border-radius: 9999px;
    padding: 0.15rem 0.75rem;
}

.login-form {
    display: flex;
    flex-direction: column;
    gap: 1.25rem;
}

.login-fields {
    display: grid;
    gap: 1.125rem;
}

.login-field {
    display: grid;
    gap: 0.45rem;
}

.login-label {
    font-size: var(--clinic-text-sm);
    font-weight: 500;
    color: var(--bs-body-color);
}

.login-password-row {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.375rem 0.75rem;
}

.login-forgot-link {
    font-size: 0.84375rem;
    font-weight: 500;
    color: var(--bs-link-color);
    text-decoration: none;
    padding: 0.25rem 0;
    transition:
        color 160ms var(--login-ease-smooth),
        transform 160ms var(--login-ease-spring);
}

.login-forgot-link:hover {
    color: var(--bs-link-hover-color);
    text-decoration: underline;
    text-underline-offset: 3px;
}

.login-input-wrap {
    position: relative;
}

.login-input-icon {
    position: absolute;
    inset-block: 0;
    left: 0;
    z-index: 2;
    display: flex;
    align-items: center;
    padding-left: 0.875rem;
    pointer-events: none;
    color: var(--bs-secondary-color);
    transition:
        color 180ms var(--login-ease-smooth),
        transform 220ms var(--login-ease-spring);
}

.login-input-wrap:focus-within .login-input-icon {
    color: var(--bs-primary);
    transform: scale(1.06);
}

.login-input-wrap :deep([data-slot='input']) {
    min-height: 2.875rem;
    padding-left: 2.55rem;
    border-radius: 0.75rem;
    background-color: var(--clinic-input-bg);
    border: 1px solid var(--clinic-input-border);
    color: var(--bs-body-color);
    font-size: 0.9375rem;
    transition:
        border-color 180ms var(--login-ease-smooth),
        background-color 180ms var(--login-ease-smooth),
        box-shadow 200ms var(--login-ease-smooth);
}

.login-input-wrap :deep([data-slot='input']:hover:not(:focus)) {
    border-color: rgba(var(--bs-primary-rgb), 0.45);
}

.login-input-wrap :deep([data-slot='input']:focus) {
    border-color: var(--bs-primary);
    box-shadow: 0 0 0 3px var(--bs-focus-ring-color);
    outline: none;
}

.login-input-wrap :deep(button) {
    min-width: 2.75rem;
    border-radius: 0 0.75rem 0.75rem 0;
    transition: color 160ms var(--login-ease-smooth);
}

.login-remember-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding-top: 0.125rem;
}

.login-remember-label {
    display: inline-flex;
    align-items: center;
    gap: 0.625rem;
    min-height: 2.5rem;
    cursor: pointer;
    font-size: var(--clinic-text-sm);
    font-weight: 400;
    color: var(--bs-body-color);
    user-select: none;
}

.login-submit-btn {
    margin-top: 0.25rem;
    width: 100%;
    min-height: 2.9375rem;
    border-radius: 0.75rem;
    font-size: 0.9375rem;
    font-weight: 600;
    letter-spacing: 0.005em;
    box-shadow: 0 8px 20px rgba(var(--bs-primary-rgb), 0.24);
    transition:
        transform 180ms var(--login-ease-spring),
        box-shadow 200ms var(--login-ease-smooth),
        background-color 180ms var(--login-ease-smooth),
        opacity 160ms var(--login-ease-smooth);
}

.login-submit-btn:hover:not(:disabled) {
    transform: translate3d(0, -1px, 0);
    box-shadow: 0 12px 26px rgba(var(--bs-primary-rgb), 0.32);
}

.login-submit-btn:active:not(:disabled) {
    transform: scale(0.985);
    box-shadow: 0 4px 12px rgba(var(--bs-primary-rgb), 0.22);
    transition-duration: 120ms;
}

.login-register-prompt {
    margin: 0;
    padding-top: 0.375rem;
    text-align: center;
    font-size: var(--clinic-text-sm);
    color: var(--bs-secondary-color);
}

.login-register-link {
    display: inline-block;
    padding: 0.25rem 0.2rem;
    font-weight: 600;
    color: var(--bs-link-color);
    text-decoration: none;
    transition: color 160ms var(--login-ease-smooth);
}

.login-register-link:hover {
    color: var(--bs-link-hover-color);
    text-decoration: underline;
    text-underline-offset: 3px;
}

/* Tablet breakpoint: balanced breathing room */
@media (min-width: 640px) {
    .login-shell {
        max-width: 30.5rem;
    }
}

/* Desktop breakpoint: asymmetric clinical split layout */
@media (min-width: 992px) {
    .login-shell {
        max-width: 58rem;
        grid-template-columns: minmax(0, 5fr) minmax(0, 7fr);
    }

    .login-brand-panel {
        display: flex;
    }

    .login-mobile-brand {
        display: none;
    }
}

/* Vue Transitions */
.login-alert-enter-active,
.login-alert-leave-active,
.login-error-enter-active,
.login-error-leave-active {
    transition:
        opacity 220ms var(--login-ease-spring),
        transform 220ms var(--login-ease-spring);
}

.login-alert-enter-from,
.login-alert-leave-to,
.login-error-enter-from,
.login-error-leave-to {
    opacity: 0;
    transform: translate3d(0, -4px, 0);
}

@keyframes login-shell-enter {
    from {
        opacity: 0;
        transform: translate3d(0, 14px, 0) scale(0.985);
    }
    to {
        opacity: 1;
        transform: translate3d(0, 0, 0) scale(1);
    }
}

@keyframes login-content-enter {
    from {
        opacity: 0;
        transform: translate3d(0, 8px, 0);
    }
    to {
        opacity: 1;
        transform: translate3d(0, 0, 0);
    }
}

@media (prefers-reduced-motion: reduce) {
    .login-shell,
    .login-form-container {
        animation: none;
    }

    .login-brand-link,
    .login-mobile-brand-link,
    .login-passkey :deep([data-slot='button']),
    .login-forgot-link,
    .login-input-icon,
    .login-input-wrap :deep([data-slot='input']),
    .login-input-wrap :deep(button),
    .login-submit-btn,
    .login-register-link,
    .login-alert-enter-active,
    .login-alert-leave-active,
    .login-error-enter-active,
    .login-error-leave-active {
        transition: none;
    }
}
</style>
