<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import {
    Calendar,
    HeartPulse,
    Lock,
    Mail,
    Shield,
    ShieldCheck,
    User,
    Users,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import AppBackground from '@/components/AppBackground.vue';
import AppLogo from '@/components/AppLogo.vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import PasswordStrengthChecklist from '@/components/PasswordStrengthChecklist.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { evaluatePasswordStrength } from '@/lib/passwordStrength';
import { home, login } from '@/routes';
import { store } from '@/routes/register';

defineProps<{
    passwordRules: string;
}>();

const password = ref('');
const passwordConfirmation = ref('');

const passwordEvaluation = computed(() =>
    evaluatePasswordStrength(password.value, passwordConfirmation.value),
);

const hasConfirmationMismatch = computed(
    () =>
        passwordConfirmation.value.length > 0 &&
        password.value !== passwordConfirmation.value,
);

function resetPasswordFields(): void {
    password.value = '';
    passwordConfirmation.value = '';
}
</script>

<template>
    <div class="register-stage">
        <Head title="Crear cuenta" />
        <AppBackground />

        <main class="register-viewport">
            <section class="register-shell" aria-labelledby="register-heading">
                <aside class="register-brand-panel">
                    <div class="register-brand-top">
                        <Link :href="home()" class="register-brand-link">
                            <AppLogo variant="hero" tone="on-brand" />
                        </Link>

                        <div class="register-brand-copy">
                            <h2 class="register-brand-title">
                                Bienvenido a tu centro de salud digital
                            </h2>
                            <p class="register-brand-subtitle">
                                Gestiona usuarios, roles clínicos y el
                                seguimiento asistencial desde una plataforma
                                unificada.
                            </p>
                        </div>
                    </div>

                    <ul class="register-brand-highlights">
                        <li class="register-highlight-item">
                            <span
                                class="register-highlight-icon"
                                aria-hidden="true"
                            >
                                <Users class="register-icon-sm" />
                            </span>
                            <span
                                >Gestión integral de personal y pacientes</span
                            >
                        </li>
                        <li class="register-highlight-item">
                            <span
                                class="register-highlight-icon"
                                aria-hidden="true"
                            >
                                <Calendar class="register-icon-sm" />
                            </span>
                            <span>Control de accesos y módulos por rol</span>
                        </li>
                        <li class="register-highlight-item">
                            <span
                                class="register-highlight-icon"
                                aria-hidden="true"
                            >
                                <HeartPulse class="register-icon-sm" />
                            </span>
                            <span>Trazabilidad clínica y auditoría segura</span>
                        </li>
                    </ul>
                </aside>

                <div class="register-form-panel">
                    <div class="register-form-container">
                        <div class="register-mobile-brand">
                            <Link
                                :href="home()"
                                class="register-mobile-brand-link"
                            >
                                <AppLogo variant="compact" />
                            </Link>
                        </div>

                        <header class="register-header">
                            <h1 id="register-heading" class="register-title">
                                Crear cuenta
                            </h1>
                            <p class="register-description">
                                Completa tus datos para crear tu cuenta
                            </p>
                        </header>

                        <Form
                            v-bind="store.form()"
                            :reset-on-success="[
                                'password',
                                'password_confirmation',
                            ]"
                            @success="resetPasswordFields"
                            v-slot="{ errors, processing }"
                            class="register-form"
                        >
                            <div class="register-fields">
                                <div class="register-field">
                                    <Label for="name" class="register-label">
                                        Nombre completo
                                    </Label>
                                    <div class="register-input-wrap">
                                        <span
                                            class="register-input-icon"
                                            aria-hidden="true"
                                        >
                                            <User class="register-icon-sm" />
                                        </span>
                                        <Input
                                            id="name"
                                            type="text"
                                            required
                                            autofocus
                                            :tabindex="1"
                                            autocomplete="name"
                                            name="name"
                                            placeholder="Tu nombre completo"
                                            class="register-control"
                                        />
                                    </div>
                                    <Transition name="register-error">
                                        <InputError
                                            v-if="errors.name"
                                            :message="errors.name"
                                        />
                                    </Transition>
                                </div>

                                <div class="register-field">
                                    <Label for="email" class="register-label">
                                        Correo electrónico
                                    </Label>
                                    <div class="register-input-wrap">
                                        <span
                                            class="register-input-icon"
                                            aria-hidden="true"
                                        >
                                            <Mail class="register-icon-sm" />
                                        </span>
                                        <Input
                                            id="email"
                                            type="email"
                                            required
                                            :tabindex="2"
                                            autocomplete="email"
                                            name="email"
                                            placeholder="tu@correo.com"
                                            class="register-control"
                                        />
                                    </div>
                                    <Transition name="register-error">
                                        <InputError
                                            v-if="errors.email"
                                            :message="errors.email"
                                        />
                                    </Transition>
                                </div>

                                <div class="register-field">
                                    <Label
                                        for="password"
                                        class="register-label"
                                    >
                                        Contraseña
                                    </Label>
                                    <div
                                        class="register-input-wrap register-input-wrap--password"
                                    >
                                        <span
                                            class="register-input-icon"
                                            aria-hidden="true"
                                        >
                                            <Lock class="register-icon-sm" />
                                        </span>
                                        <PasswordInput
                                            id="password"
                                            v-model="password"
                                            required
                                            :tabindex="3"
                                            autocomplete="new-password"
                                            name="password"
                                            placeholder="Mínimo 8 caracteres"
                                            aria-describedby="register-password-requirements"
                                            :passwordrules="passwordRules"
                                            class="register-control"
                                        />
                                    </div>
                                    <Transition name="register-error">
                                        <InputError
                                            v-if="errors.password"
                                            :message="errors.password"
                                        />
                                    </Transition>
                                </div>

                                <PasswordStrengthChecklist
                                    id="register-password-requirements"
                                    :password="password"
                                    :confirmation="passwordConfirmation"
                                />

                                <div class="register-field">
                                    <Label
                                        for="password_confirmation"
                                        class="register-label"
                                    >
                                        Confirmar contraseña
                                    </Label>
                                    <div
                                        class="register-input-wrap register-input-wrap--password"
                                    >
                                        <span
                                            class="register-input-icon"
                                            :class="{
                                                'register-input-icon--matched':
                                                    passwordEvaluation.matchesConfirmation,
                                            }"
                                            aria-hidden="true"
                                        >
                                            <ShieldCheck
                                                v-if="
                                                    passwordEvaluation.matchesConfirmation
                                                "
                                                class="register-icon-sm"
                                            />
                                            <Shield
                                                v-else
                                                class="register-icon-sm"
                                            />
                                        </span>
                                        <PasswordInput
                                            id="password_confirmation"
                                            v-model="passwordConfirmation"
                                            required
                                            :tabindex="4"
                                            autocomplete="new-password"
                                            name="password_confirmation"
                                            placeholder="Repite tu contraseña"
                                            :passwordrules="passwordRules"
                                            class="register-control"
                                        />
                                    </div>
                                    <Transition name="register-error">
                                        <InputError
                                            v-if="errors.password_confirmation"
                                            :message="
                                                errors.password_confirmation
                                            "
                                        />
                                        <p
                                            v-else-if="hasConfirmationMismatch"
                                            class="register-mismatch-hint"
                                            role="status"
                                        >
                                            Las contraseñas no coinciden.
                                        </p>
                                    </Transition>
                                </div>

                                <Button
                                    type="submit"
                                    class="register-submit-btn"
                                    :tabindex="5"
                                    :disabled="
                                        processing ||
                                        (password.length > 0 &&
                                            !passwordEvaluation.isReady)
                                    "
                                    data-test="register-user-button"
                                >
                                    <Spinner v-if="processing" />
                                    <span>Crear cuenta</span>
                                </Button>
                            </div>

                            <p class="register-login-prompt">
                                ¿Ya tienes cuenta?
                                <TextLink
                                    :href="login()"
                                    class="register-login-link"
                                >
                                    Inicia sesión aquí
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
.register-stage {
    --register-ease-spring: cubic-bezier(0.22, 1, 0.36, 1);
    --register-ease-smooth: cubic-bezier(0.4, 0, 0.2, 1);
    position: relative;
    min-height: 100dvh;
    width: 100%;
    overflow-x: hidden;
    display: flex;
    flex-direction: column;
}

.register-viewport {
    position: relative;
    z-index: 1;
    flex: 1 1 auto;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: clamp(1rem, 3vw, 2.25rem) clamp(0.875rem, 3vw, 2rem);
}

.register-shell {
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
    animation: register-shell-enter 360ms var(--register-ease-spring) both;
}

@supports not (backdrop-filter: blur(1px)) {
    .register-shell {
        background: var(--clinic-glass-overlay-bg);
    }
}

@media (prefers-reduced-transparency: reduce) {
    .register-shell {
        background: var(--clinic-glass-overlay-bg);
        -webkit-backdrop-filter: none;
        backdrop-filter: none;
    }
}

.register-brand-panel {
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

.register-brand-top {
    display: flex;
    flex-direction: column;
    gap: 2rem;
}

.register-brand-link {
    display: inline-flex;
    align-items: center;
    gap: 0.75rem;
    width: fit-content;
    min-height: 2.5rem;
    color: var(--bs-white);
    text-decoration: none;
    border-radius: 0.65rem;
    padding: 0.25rem 0.5rem 0.25rem 0.25rem;
    margin: -0.25rem 0 0 -0.25rem;
    transition:
        transform 180ms var(--register-ease-spring),
        background-color 180ms var(--register-ease-smooth);
}

.register-brand-link:hover {
    background-color: rgba(var(--bs-white-rgb), 0.12);
    transform: translate3d(0, -1px, 0);
}

.register-brand-link:active {
    transform: scale(0.985);
}

.register-brand-link:focus-visible {
    outline: 2px solid rgba(var(--bs-white-rgb), 0.8);
    outline-offset: 2px;
}

.register-brand-mark {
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

.register-brand-svg {
    width: 1.25rem;
    height: 1.25rem;
}

.register-brand-name {
    font-size: 1.125rem;
    font-weight: 600;
    letter-spacing: -0.015em;
}

.register-brand-copy {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
}

.register-brand-title {
    margin: 0;
    font-size: clamp(1.375rem, 1.18rem + 0.5vw, 1.625rem);
    font-weight: 600;
    line-height: 1.28;
    letter-spacing: -0.02em;
    color: var(--bs-white);
}

.register-brand-subtitle {
    margin: 0;
    font-size: 0.90625rem;
    line-height: 1.58;
    color: rgba(var(--bs-white-rgb), 0.9);
}

.register-brand-highlights {
    margin: 0;
    padding: 1.5rem 0 0;
    list-style: none;
    display: flex;
    flex-direction: column;
    gap: 0.875rem;
    border-top: 1px solid rgba(var(--bs-white-rgb), 0.2);
}

.register-highlight-item {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    font-size: 0.875rem;
    line-height: 1.4;
    color: rgba(var(--bs-white-rgb), 0.95);
    transition: transform 200ms var(--register-ease-spring);
}

.register-highlight-item:hover {
    transform: translate3d(3px, 0, 0);
}

.register-highlight-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 1.75rem;
    height: 1.75rem;
    flex-shrink: 0;
    border-radius: 0.5rem;
    background: rgba(var(--bs-white-rgb), 0.14);
    border: 1px solid rgba(var(--bs-white-rgb), 0.22);
}

.register-icon-sm {
    width: 1rem;
    height: 1rem;
}

.register-form-panel {
    display: flex;
    align-items: center;
    justify-content: center;
    padding: clamp(1.375rem, 4vw, 2.5rem) clamp(1.125rem, 4vw, 2.5rem);
    background: linear-gradient(
        180deg,
        rgba(var(--bs-white-rgb), 0.14) 0%,
        rgba(var(--bs-white-rgb), 0.03) 100%
    );
}

:global([data-bs-theme='dark']) .register-form-panel,
:global(.dark) .register-form-panel {
    background: linear-gradient(
        180deg,
        rgba(var(--bs-white-rgb), 0.03) 0%,
        rgba(0, 0, 0, 0.08) 100%
    );
}

.register-form-container {
    width: 100%;
    max-width: 26.5rem;
    min-width: 0;
    display: flex;
    flex-direction: column;
    animation: register-content-enter 300ms var(--register-ease-spring) 60ms
        both;
}

.register-mobile-brand {
    margin-bottom: 1.375rem;
}

.register-mobile-brand-link {
    display: inline-flex;
    align-items: center;
    gap: 0.625rem;
    min-height: 2.5rem;
    padding: 0.125rem 0.25rem;
    margin-left: -0.25rem;
    text-decoration: none;
    color: var(--bs-body-color);
    border-radius: 0.625rem;
    transition:
        transform 180ms var(--register-ease-spring),
        color 160ms var(--register-ease-smooth);
}

.register-mobile-brand-link:hover {
    transform: translate3d(0, -1px, 0);
}

.register-mobile-brand-link:active {
    transform: scale(0.985);
}

.register-mobile-brand-link:focus-visible {
    outline: 2px solid transparent;
    box-shadow: 0 0 0 3px var(--bs-focus-ring-color);
}

.register-mobile-mark {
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

.register-mobile-name {
    font-size: 1rem;
    font-weight: 600;
    letter-spacing: -0.015em;
}

.register-header {
    margin-bottom: 1.375rem;
    display: flex;
    flex-direction: column;
    gap: 0.375rem;
}

.register-title {
    margin: 0;
    font-size: clamp(1.375rem, 1.25rem + 0.45vw, 1.625rem);
    font-weight: 600;
    letter-spacing: -0.02em;
    color: var(--bs-body-color);
}

.register-description {
    margin: 0;
    font-size: var(--clinic-text-sm);
    line-height: 1.5;
    color: var(--bs-secondary-color);
}

.register-form {
    display: flex;
    flex-direction: column;
    gap: 1.25rem;
}

.register-fields {
    display: grid;
    gap: 1.0625rem;
}

.register-field {
    display: grid;
    gap: 0.425rem;
    min-width: 0;
}

.register-label {
    font-size: var(--clinic-text-sm);
    font-weight: 500;
    color: var(--bs-body-color);
}

.register-input-wrap {
    position: relative;
}

.register-input-icon {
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
        color 180ms var(--register-ease-smooth),
        transform 220ms var(--register-ease-spring);
}

.register-input-wrap:focus-within .register-input-icon {
    color: var(--bs-primary);
    transform: scale(1.06);
}

.register-input-icon--matched,
.register-input-wrap:focus-within .register-input-icon--matched {
    color: var(--bs-success);
}

.register-mismatch-hint {
    margin: 0;
    font-size: var(--clinic-text-xs);
    line-height: 1.35;
    color: var(--bs-danger-text-emphasis);
}

.register-input-wrap :deep([data-slot='input']) {
    min-height: 2.875rem;
    padding-left: 2.55rem;
    border-radius: 0.75rem;
    background-color: var(--clinic-input-bg);
    border: 1px solid var(--clinic-input-border);
    color: var(--bs-body-color);
    font-size: 0.9375rem;
    transition:
        border-color 180ms var(--register-ease-smooth),
        background-color 180ms var(--register-ease-smooth),
        box-shadow 200ms var(--register-ease-smooth);
}

.register-input-wrap--password :deep([data-slot='input']) {
    padding-right: 2.85rem;
}

.register-input-wrap
    :deep([data-slot='input']:hover:not(:focus):not(:disabled)) {
    border-color: rgba(var(--bs-primary-rgb), 0.45);
}

.register-input-wrap :deep([data-slot='input']:focus) {
    border-color: var(--bs-primary);
    box-shadow: 0 0 0 3px var(--bs-focus-ring-color);
    outline: none;
}

.register-input-wrap :deep([data-slot='input']:disabled) {
    opacity: 0.72;
    cursor: not-allowed;
}

.register-input-wrap :deep(button) {
    min-width: 2.75rem;
    min-height: 2.75rem;
    border-radius: 0 0.75rem 0.75rem 0;
    transition:
        color 160ms var(--register-ease-smooth),
        background-color 160ms var(--register-ease-smooth),
        transform 140ms var(--register-ease-spring);
}

.register-input-wrap :deep(button:hover) {
    color: var(--bs-body-color);
}

.register-input-wrap :deep(button:active) {
    transform: scale(0.95);
}

.register-input-wrap :deep(button:focus-visible) {
    outline: 2px solid transparent;
    box-shadow: 0 0 0 3px var(--bs-focus-ring-color);
}

.register-submit-btn {
    margin-top: 0.25rem;
    width: 100%;
    min-height: 2.9375rem;
    border-radius: 0.75rem;
    font-size: 0.9375rem;
    font-weight: 600;
    letter-spacing: 0.005em;
    box-shadow: 0 8px 20px rgba(var(--bs-primary-rgb), 0.24);
    transition:
        transform 180ms var(--register-ease-spring),
        box-shadow 200ms var(--register-ease-smooth),
        background-color 180ms var(--register-ease-smooth),
        opacity 160ms var(--register-ease-smooth);
}

.register-submit-btn:hover:not(:disabled) {
    transform: translate3d(0, -1px, 0);
    box-shadow: 0 12px 26px rgba(var(--bs-primary-rgb), 0.32);
}

.register-submit-btn:active:not(:disabled) {
    transform: scale(0.985);
    box-shadow: 0 4px 12px rgba(var(--bs-primary-rgb), 0.22);
    transition-duration: 120ms;
}

.register-submit-btn:focus-visible {
    outline: 2px solid transparent;
    box-shadow: 0 0 0 3px var(--bs-focus-ring-color);
}

.register-submit-btn:disabled {
    opacity: 1;
    background-color: var(--bs-secondary-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-secondary-color);
    cursor: not-allowed;
    transform: none;
    box-shadow: none;
}

.register-login-prompt {
    margin: 0;
    padding-top: 0.25rem;
    text-align: center;
    font-size: var(--clinic-text-sm);
    color: var(--bs-secondary-color);
}

.register-login-link {
    display: inline-block;
    padding: 0.25rem 0.25rem;
    font-weight: 600;
    color: var(--bs-link-color);
    text-decoration: none;
    border-radius: 0.375rem;
    transition:
        color 160ms var(--register-ease-smooth),
        background-color 160ms var(--register-ease-smooth);
}

.register-login-link:hover {
    color: var(--bs-link-hover-color);
    text-decoration: underline;
    text-underline-offset: 3px;
}

.register-login-link:focus-visible {
    outline: 2px solid transparent;
    box-shadow: 0 0 0 3px var(--bs-focus-ring-color);
}

/* Tablet breakpoint: balanced breathing room */
@media (min-width: 640px) {
    .register-shell {
        max-width: 33rem;
    }
}

/* Desktop breakpoint: asymmetric clinical split layout */
@media (min-width: 992px) {
    .register-shell {
        max-width: 60rem;
        grid-template-columns: minmax(0, 5fr) minmax(0, 7fr);
    }

    .register-brand-panel {
        display: flex;
    }

    .register-mobile-brand {
        display: none;
    }
}

/* Vue Transitions */
.register-error-enter-active,
.register-error-leave-active {
    transition:
        opacity 200ms var(--register-ease-spring),
        transform 200ms var(--register-ease-spring);
}

.register-error-enter-from,
.register-error-leave-to {
    opacity: 0;
    transform: translate3d(0, -4px, 0);
}

@keyframes register-shell-enter {
    from {
        opacity: 0;
        transform: translate3d(0, 14px, 0) scale(0.985);
    }
    to {
        opacity: 1;
        transform: translate3d(0, 0, 0) scale(1);
    }
}

@keyframes register-content-enter {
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
    .register-shell,
    .register-form-container {
        animation: none;
    }

    .register-brand-link,
    .register-highlight-item,
    .register-mobile-brand-link,
    .register-input-icon,
    .register-input-wrap :deep([data-slot='input']),
    .register-input-wrap :deep(button),
    .register-submit-btn,
    .register-login-link,
    .register-error-enter-active,
    .register-error-leave-active {
        transition: none;
    }
}
</style>
