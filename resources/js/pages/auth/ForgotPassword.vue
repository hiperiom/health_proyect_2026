<script setup lang="ts">
import { Form, Head, Link, router } from '@inertiajs/vue3';
import {
    ArrowLeft,
    Check,
    CheckCircle2,
    CircleAlert,
    KeyRound,
    Lock,
    Mail,
    RefreshCw,
    Shield,
} from '@lucide/vue';
import { computed, onUnmounted, ref, watch } from 'vue';
import AppBackground from '@/components/AppBackground.vue';
import AppLogo from '@/components/AppLogo.vue';
import OtpCodeInput from '@/components/auth/OtpCodeInput.vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { home, login } from '@/routes';
import { email as emailRoute } from '@/routes/password';
import {
    resend as resendRoute,
    reset as resetRoute,
    restart as restartRoute,
    verify as verifyRoute,
} from '@/routes/password/code';

type RecoveryStep = 'request' | 'verify' | 'reset';

const props = withDefaults(
    defineProps<{
        status?: string;
        step?: RecoveryStep;
        maskedEmail?: string | null;
        resendCooldownSeconds?: number;
        expiresInMinutes?: number;
    }>(),
    {
        step: 'request',
        maskedEmail: null,
        resendCooldownSeconds: 0,
        expiresInMinutes: 15,
    },
);


const otpCode = ref('');
const newPassword = ref('');
const confirmPassword = ref('');
const isResending = ref(false);
const isRestarting = ref(false);
const cooldown = ref(Math.max(0, props.resendCooldownSeconds));
let cooldownTimer: ReturnType<typeof setInterval> | null = null;

function stopCooldownTimer(): void {
    if (cooldownTimer !== null) {
        clearInterval(cooldownTimer);
        cooldownTimer = null;
    }
}

function startCooldownTimer(seconds: number): void {
    stopCooldownTimer();
    cooldown.value = Math.max(0, seconds);

    if (cooldown.value <= 0) {
        return;
    }

    cooldownTimer = setInterval(() => {
        if (cooldown.value <= 1) {
            cooldown.value = 0;
            stopCooldownTimer();

            return;
        }

        cooldown.value -= 1;
    }, 1000);
}

watch(
    () => props.resendCooldownSeconds,
    (nextSeconds) => {
        startCooldownTimer(nextSeconds);
    },
    { immediate: true },
);

watch(
    () => props.step,
    (nextStep) => {
        if (nextStep === 'verify') {
            otpCode.value = '';
        } else if (nextStep === 'reset') {
            newPassword.value = '';
            confirmPassword.value = '';
        } else {
            otpCode.value = '';
            newPassword.value = '';
            confirmPassword.value = '';
        }
    },
);

onUnmounted(() => {
    stopCooldownTimer();
});

const brandingCopy = computed<{ title: string; subtitle: string }>(() => {
    if (props.step === 'verify') {
        return {
            title: 'Verifica tu identidad',
            subtitle:
                'Ingresa el código que enviamos a tu correo y crea una nueva contraseña segura.',
        };
    }

    if (props.step === 'reset') {
        return {
            title: 'Asegura tu cuenta',
            subtitle:
                'Crea una contraseña segura para proteger tu información médica personal.',
        };
    }

    return {
        title: 'Recupera tu acceso',
        subtitle:
            'Ingresa tu correo registrado para recibir un código de verificación de 6 dígitos.',
    };
});

const pageTitle = computed<string>(() => {
    if (props.step === 'verify') {
        return 'Código de verificación';
    }

    if (props.step === 'reset') {
        return 'Crear nueva contraseña';
    }

    return 'Recuperar contraseña';
});

const passwordRules = computed(() => {
    const value = newPassword.value;

    return [
        { key: 'length', label: 'Al menos 8 caracteres', met: value.length >= 8 },
        { key: 'upper', label: 'Una letra mayúscula', met: /[A-Z]/.test(value) },
        { key: 'lower', label: 'Una letra minúscula', met: /[a-z]/.test(value) },
        { key: 'number', label: 'Un número', met: /\d/.test(value) },
        {
            key: 'symbol',
            label: 'Un carácter especial (!@#$%)',
            met: /[^A-Za-z0-9]/.test(value),
        },
    ];
});

const metRulesCount = computed<number>(
    () => passwordRules.value.filter((rule) => rule.met).length,
);

const strengthRatio = computed<number>(() => metRulesCount.value / 5);

const strengthTone = computed<'idle' | 'weak' | 'medium' | 'strong'>(() => {
    if (newPassword.value.length === 0) {
        return 'idle';
    }

    if (metRulesCount.value <= 2) {
        return 'weak';
    }

    if (metRulesCount.value <= 4) {
        return 'medium';
    }

    return 'strong';
});

const passwordsMatchState = computed<'idle' | 'match' | 'mismatch'>(() => {
    if (confirmPassword.value.length === 0) {
        return 'idle';
    }

    return newPassword.value === confirmPassword.value ? 'match' : 'mismatch';
});

function isSamePasswordServerError(message?: string): boolean {
    if (!message) {
        return false;
    }

    return message.toLowerCase().includes('diferente');
}

function handleResend(): void {
    if (cooldown.value > 0 || isResending.value) {
        return;
    }

    router.post(
        resendRoute.url(),
        {},
        {
            preserveScroll: true,
            preserveState: true,
            onStart: () => {
                isResending.value = true;
            },
            onFinish: () => {
                isResending.value = false;
            },
        },
    );
}

function handleRestart(): void {
    if (isRestarting.value) {
        return;
    }

    router.post(
        restartRoute.url(),
        {},
        {
            preserveScroll: true,
            onStart: () => {
                isRestarting.value = true;
            },
            onFinish: () => {
                isRestarting.value = false;
            },
        },
    );
}
</script>

<template>
    <div class="recovery-stage">
        <Head :title="pageTitle" />
        <AppBackground />

        <main class="recovery-viewport">
            <section
                class="recovery-shell"
                :aria-labelledby="`recovery-heading-${step}`"
            >
                <aside
                    class="recovery-brand-panel"
                    aria-label="Progreso de recuperación de cuenta"
                >
                    <div class="recovery-brand-top">
                        <Link :href="home()" class="recovery-brand-link">
                            <AppLogo variant="hero" tone="on-brand" />
                        </Link>
                    </div>

                    <Transition name="recovery-step" mode="out-in">
                        <div :key="step" class="recovery-brand-copy">
                            <h2 class="recovery-brand-title">
                                {{ brandingCopy.title }}
                            </h2>
                            <p class="recovery-brand-subtitle">
                                {{ brandingCopy.subtitle }}
                            </p>
                        </div>
                    </Transition>

                    <ol class="recovery-stepper" aria-label="Pasos">
                        <li
                            :class="[
                                'recovery-step-item',
                                {
                                    'recovery-step-item--active':
                                        step === 'verify',
                                    'recovery-step-item--done':
                                        step === 'reset',
                                },
                            ]"
                        >
                            <span
                                class="recovery-step-icon-box"
                                aria-hidden="true"
                            >
                                <KeyRound class="recovery-icon-sm" />
                                <span
                                    v-if="step === 'reset'"
                                    class="recovery-step-check"
                                >
                                    <Check class="recovery-check-xs" />
                                </span>
                            </span>
                            <span class="recovery-step-text">
                                <span class="recovery-step-label">
                                    {{
                                        step === 'reset'
                                            ? 'Código verificado'
                                            : 'Código de verificación'
                                    }}
                                </span>
                                <span class="recovery-step-desc">
                                    {{
                                        step === 'reset'
                                            ? 'Identidad confirmada'
                                            : 'Ingresa el código recibido'
                                    }}
                                </span>
                            </span>
                        </li>

                        <li
                            :class="[
                                'recovery-step-item',
                                {
                                    'recovery-step-item--active':
                                        step === 'reset',
                                },
                            ]"
                        >
                            <span
                                class="recovery-step-icon-box"
                                aria-hidden="true"
                            >
                                <Lock class="recovery-icon-sm" />
                            </span>
                            <span class="recovery-step-text">
                                <span class="recovery-step-label"
                                    >Nueva contraseña</span
                                >
                                <span class="recovery-step-desc"
                                    >Crea una contraseña segura</span
                                >
                            </span>
                        </li>
                    </ol>
                </aside>

                <div class="recovery-form-panel">
                    <div class="recovery-form-container">
                        <div class="recovery-mobile-header">
                            <Link
                                :href="home()"
                                class="recovery-mobile-brand-link"
                            >
                                <AppLogo variant="compact" />
                            </Link>

                            <div
                                v-if="step !== 'request'"
                                class="recovery-mobile-pills"
                                aria-label="Progreso"
                            >
                                <span
                                    :class="[
                                        'recovery-pill',
                                        step === 'reset'
                                            ? 'recovery-pill--done'
                                            : 'recovery-pill--active',
                                    ]"
                                >
                                    <Check
                                        v-if="step === 'reset'"
                                        class="recovery-pill-icon"
                                        aria-hidden="true"
                                    />
                                    <span>1. Código</span>
                                </span>
                                <span
                                    :class="[
                                        'recovery-pill',
                                        {
                                            'recovery-pill--active':
                                                step === 'reset',
                                        },
                                    ]"
                                >
                                    <span>2. Contraseña</span>
                                </span>
                            </div>
                        </div>

                        <Transition name="recovery-step" mode="out-in">
                            <!-- STEP 1: Request 6-digit code -->
                            <div
                                v-if="step === 'request'"
                                key="step-request"
                                class="recovery-step-panel"
                            >
                                <header class="recovery-header">
                                    <span
                                        class="recovery-hero-badge"
                                        aria-hidden="true"
                                    >
                                        <Mail class="recovery-hero-icon" />
                                    </span>
                                    <h1
                                        id="recovery-heading-request"
                                        class="recovery-title"
                                    >
                                        Recuperar contraseña
                                    </h1>
                                    <p class="recovery-description">
                                        Ingresa tu correo para recibir un código
                                        de verificación de 6 dígitos
                                    </p>
                                </header>

                                <Transition name="recovery-alert">
                                    <div
                                        v-if="status"
                                        class="recovery-status-banner"
                                        role="status"
                                        aria-live="polite"
                                    >
                                        <CheckCircle2
                                            class="recovery-status-icon"
                                            aria-hidden="true"
                                        />
                                        <span>{{ status }}</span>
                                    </div>
                                </Transition>

                                <Form
                                    v-bind="emailRoute.form()"
                                    v-slot="{ errors, processing }"
                                    class="recovery-form"
                                >
                                    <div
                                        class="recovery-form-body"
                                        :aria-busy="processing"
                                    >
                                        <Transition name="recovery-alert">
                                            <div
                                                v-if="processing"
                                                class="recovery-loading-bar"
                                                role="progressbar"
                                                aria-label="Enviando código de verificación"
                                                aria-valuetext="Enviando"
                                            >
                                                <span
                                                    class="recovery-loading-bar-fill"
                                                />
                                            </div>
                                        </Transition>

                                        <div class="recovery-field">
                                            <Label
                                                for="email"
                                                class="recovery-label"
                                            >
                                                Correo electrónico
                                            </Label>
                                            <div
                                                class="recovery-input-wrap"
                                                :class="{
                                                    'recovery-input-wrap--invalid':
                                                        Boolean(errors.email),
                                                    'recovery-input-wrap--disabled':
                                                        processing,
                                                }"
                                            >
                                                <span
                                                    class="recovery-input-icon"
                                                    aria-hidden="true"
                                                >
                                                    <Mail
                                                        class="recovery-icon-sm"
                                                    />
                                                </span>
                                                <Input
                                                    id="email"
                                                    type="email"
                                                    name="email"
                                                    required
                                                    autocomplete="email"
                                                    autofocus
                                                    :disabled="processing"
                                                    :aria-invalid="
                                                        Boolean(errors.email)
                                                    "
                                                    :aria-describedby="
                                                        errors.email
                                                            ? 'forgot-email-error'
                                                            : 'forgot-email-hint'
                                                    "
                                                    placeholder="tu@correo.com"
                                                    class="recovery-control"
                                                />
                                            </div>
                                            <p
                                                v-if="!errors.email"
                                                id="forgot-email-hint"
                                                class="recovery-hint"
                                            >
                                                Te enviaremos un código temporal
                                                válido por
                                                {{ expiresInMinutes }} minutos.
                                            </p>
                                            <Transition name="recovery-error">
                                                <InputError
                                                    v-if="errors.email"
                                                    id="forgot-email-error"
                                                    :message="errors.email"
                                                />
                                            </Transition>
                                        </div>

                                        <Button
                                            type="submit"
                                            class="recovery-submit-btn"
                                            :disabled="processing"
                                            :aria-disabled="
                                                processing || undefined
                                            "
                                            :aria-busy="processing"
                                            data-test="email-password-reset-link-button"
                                        >
                                            <Spinner v-if="processing" />
                                            <span>{{
                                                processing
                                                    ? 'Enviando código...'
                                                    : 'Enviar código de verificación'
                                            }}</span>
                                        </Button>
                                    </div>
                                </Form>

                                <div class="recovery-footer">
                                    <TextLink
                                        :href="login()"
                                        class="recovery-back-link"
                                    >
                                        <ArrowLeft
                                            class="recovery-back-icon"
                                            aria-hidden="true"
                                        />
                                        <span>Volver al inicio de sesión</span>
                                    </TextLink>
                                </div>
                            </div>

                            <!-- STEP 2: Verify 6-digit OTP code (Image 1 reference) -->
                            <div
                                v-else-if="step === 'verify'"
                                key="step-verify"
                                class="recovery-step-panel"
                            >
                                <header class="recovery-header">
                                    <span
                                        class="recovery-hero-badge"
                                        aria-hidden="true"
                                    >
                                        <KeyRound class="recovery-hero-icon" />
                                    </span>
                                    <h1
                                        id="recovery-heading-verify"
                                        class="recovery-title"
                                    >
                                        Código de verificación
                                    </h1>
                                    <p class="recovery-description">
                                        Hemos enviado un código de 6 dígitos a
                                        <strong class="recovery-masked-email">{{
                                            maskedEmail
                                        }}</strong>
                                    </p>
                                </header>

                                <Transition name="recovery-alert">
                                    <div
                                        v-if="status"
                                        class="recovery-status-banner"
                                        role="status"
                                        aria-live="polite"
                                    >
                                        <CheckCircle2
                                            class="recovery-status-icon"
                                            aria-hidden="true"
                                        />
                                        <span>{{ status }}</span>
                                    </div>
                                </Transition>

                                <Form
                                    v-bind="verifyRoute.form()"
                                    v-slot="{ errors, processing }"
                                    class="recovery-form"
                                >
                                    <div
                                        class="recovery-form-body"
                                        :aria-busy="processing"
                                    >
                                        <input
                                            type="hidden"
                                            name="otp_code"
                                            :value="otpCode"
                                        />

                                        <Transition name="recovery-alert">
                                            <div
                                                v-if="processing"
                                                class="recovery-loading-bar"
                                                role="progressbar"
                                                aria-label="Verificando código"
                                                aria-valuetext="Verificando"
                                            >
                                                <span
                                                    class="recovery-loading-bar-fill"
                                                />
                                            </div>
                                        </Transition>

                                        <div class="recovery-otp-field">
                                            <OtpCodeInput
                                                v-model="otpCode"
                                                input-id="otp_code"
                                                :length="6"
                                                :disabled="processing"
                                                :invalid="
                                                    Boolean(errors.otp_code)
                                                "
                                                :described-by="
                                                    errors.otp_code
                                                        ? 'otp-code-error'
                                                        : 'otp-code-hint'
                                                "
                                            />
                                            <p
                                                v-if="!errors.otp_code"
                                                id="otp-code-hint"
                                                class="recovery-hint recovery-hint--centered"
                                            >
                                                Copia el código de tu correo y
                                                pégalo en cualquier casilla.
                                            </p>
                                            <Transition name="recovery-error">
                                                <InputError
                                                    v-if="errors.otp_code"
                                                    id="otp-code-error"
                                                    class="recovery-otp-error"
                                                    :message="errors.otp_code"
                                                />
                                            </Transition>
                                        </div>

                                        <Button
                                            type="submit"
                                            class="recovery-submit-btn"
                                            :disabled="
                                                processing ||
                                                otpCode.length !== 6
                                            "
                                            :aria-disabled="
                                                processing ||
                                                otpCode.length !== 6 ||
                                                undefined
                                            "
                                            :aria-busy="processing"
                                            data-test="verify-password-reset-code-button"
                                        >
                                            <Spinner v-if="processing" />
                                            <span>{{
                                                processing
                                                    ? 'Verificando código...'
                                                    : 'Verificar código'
                                            }}</span>
                                            <Check
                                                v-if="!processing"
                                                class="recovery-icon-sm"
                                                aria-hidden="true"
                                            />
                                        </Button>
                                    </div>
                                </Form>

                                <div class="recovery-resend-row">
                                    <span class="recovery-resend-text"
                                        >¿No recibiste el código?</span
                                    >
                                    <span
                                        v-if="cooldown > 0"
                                        class="recovery-countdown"
                                        aria-live="off"
                                    >
                                        ({{ cooldown }}s)
                                    </span>
                                    <button
                                        v-else
                                        type="button"
                                        class="recovery-inline-btn"
                                        :disabled="isResending"
                                        data-test="resend-password-reset-code-button"
                                        @click="handleResend"
                                    >
                                        <Spinner
                                            v-if="isResending"
                                            class="recovery-resend-spinner"
                                        />
                                        <RefreshCw
                                            v-else
                                            class="recovery-resend-icon"
                                            aria-hidden="true"
                                        />
                                        <span>{{
                                            isResending
                                                ? 'Reenviando...'
                                                : 'Reenviar código'
                                        }}</span>
                                    </button>
                                </div>

                                <div
                                    class="recovery-footer recovery-footer--split"
                                >
                                    <button
                                        type="button"
                                        class="recovery-restart-btn"
                                        :disabled="isRestarting"
                                        data-test="change-recovery-email-button"
                                        @click="handleRestart"
                                    >
                                        Cambiar correo
                                    </button>
                                    <TextLink
                                        :href="login()"
                                        class="recovery-back-link"
                                    >
                                        <ArrowLeft
                                            class="recovery-back-icon"
                                            aria-hidden="true"
                                        />
                                        <span>Volver al inicio de sesión</span>
                                    </TextLink>
                                </div>
                            </div>

                            <!-- STEP 3: Create new password (Image 2 reference) -->
                            <div
                                v-else
                                key="step-reset"
                                class="recovery-step-panel"
                            >
                                <header class="recovery-header">
                                    <span
                                        class="recovery-hero-badge"
                                        aria-hidden="true"
                                    >
                                        <Lock class="recovery-hero-icon" />
                                    </span>
                                    <h1
                                        id="recovery-heading-reset"
                                        class="recovery-title"
                                    >
                                        Crear nueva contraseña
                                    </h1>
                                    <p class="recovery-description">
                                        Tu contraseña debe ser segura y
                                        diferente a las anteriores.
                                    </p>
                                </header>

                                <Form
                                    v-bind="resetRoute.form()"
                                    :reset-on-success="[
                                        'password',
                                        'password_confirmation',
                                    ]"
                                    v-slot="{ errors, processing }"
                                    class="recovery-form"
                                >
                                    <div
                                        class="recovery-form-body"
                                        :aria-busy="processing"
                                    >
                                        <Transition name="recovery-alert">
                                            <div
                                                v-if="processing"
                                                class="recovery-loading-bar"
                                                role="progressbar"
                                                aria-label="Restableciendo contraseña"
                                                aria-valuetext="Actualizando"
                                            >
                                                <span
                                                    class="recovery-loading-bar-fill"
                                                />
                                            </div>
                                        </Transition>

                                        <div class="recovery-field">
                                            <Label
                                                for="password"
                                                class="recovery-label"
                                            >
                                                Nueva contraseña
                                            </Label>
                                            <div
                                                class="recovery-input-wrap"
                                                :class="{
                                                    'recovery-input-wrap--invalid':
                                                        Boolean(
                                                            errors.password,
                                                        ),
                                                    'recovery-input-wrap--disabled':
                                                        processing,
                                                }"
                                            >
                                                <span
                                                    class="recovery-input-icon"
                                                    aria-hidden="true"
                                                >
                                                    <Lock
                                                        class="recovery-icon-sm"
                                                    />
                                                </span>
                                                <PasswordInput
                                                    id="password"
                                                    v-model="newPassword"
                                                    name="password"
                                                    required
                                                    autocomplete="new-password"
                                                    autofocus
                                                    :disabled="processing"
                                                    :aria-invalid="
                                                        Boolean(errors.password)
                                                    "
                                                    :aria-describedby="
                                                        errors.password
                                                            ? 'reset-password-error'
                                                            : 'reset-password-rules'
                                                    "
                                                    placeholder="Mínimo 8 caracteres"
                                                    class="recovery-control"
                                                />
                                            </div>

                                            <div
                                                class="recovery-strength-track"
                                                aria-hidden="true"
                                            >
                                                <span
                                                    :class="[
                                                        'recovery-strength-fill',
                                                        `recovery-strength-fill--${strengthTone}`,
                                                    ]"
                                                    :style="{
                                                        transform: `scaleX(${strengthRatio})`,
                                                    }"
                                                />
                                            </div>

                                            <ul
                                                id="reset-password-rules"
                                                class="recovery-rules-grid"
                                                aria-label="Requisitos de contraseña"
                                            >
                                                <li
                                                    v-for="rule in passwordRules"
                                                    :key="rule.key"
                                                    :class="[
                                                        'recovery-rule-item',
                                                        {
                                                            'recovery-rule-item--met':
                                                                rule.met,
                                                        },
                                                    ]"
                                                >
                                                    <span
                                                        class="recovery-rule-dot"
                                                        aria-hidden="true"
                                                    >
                                                        <Check
                                                            v-if="rule.met"
                                                            class="recovery-rule-check"
                                                        />
                                                    </span>
                                                    <span>{{
                                                        rule.label
                                                    }}</span>
                                                </li>
                                                <li
                                                    :class="[
                                                        'recovery-rule-item',
                                                        {
                                                            'recovery-rule-item--error':
                                                                isSamePasswordServerError(
                                                                    errors.password,
                                                                ),
                                                        },
                                                    ]"
                                                >
                                                    <span
                                                        class="recovery-rule-dot"
                                                        aria-hidden="true"
                                                    >
                                                        <CircleAlert
                                                            v-if="
                                                                isSamePasswordServerError(
                                                                    errors.password,
                                                                )
                                                            "
                                                            class="recovery-rule-check"
                                                        />
                                                    </span>
                                                    <span
                                                        >Diferente a la
                                                        anterior</span
                                                    >
                                                </li>
                                            </ul>

                                            <Transition name="recovery-error">
                                                <InputError
                                                    v-if="errors.password"
                                                    id="reset-password-error"
                                                    :message="errors.password"
                                                />
                                            </Transition>
                                        </div>

                                        <div class="recovery-field">
                                            <Label
                                                for="password_confirmation"
                                                class="recovery-label"
                                            >
                                                Confirmar contraseña
                                            </Label>
                                            <div
                                                class="recovery-input-wrap"
                                                :class="{
                                                    'recovery-input-wrap--invalid':
                                                        Boolean(
                                                            errors.password_confirmation,
                                                        ) ||
                                                        passwordsMatchState ===
                                                            'mismatch',
                                                    'recovery-input-wrap--disabled':
                                                        processing,
                                                }"
                                            >
                                                <span
                                                    class="recovery-input-icon"
                                                    aria-hidden="true"
                                                >
                                                    <Shield
                                                        class="recovery-icon-sm"
                                                    />
                                                </span>
                                                <PasswordInput
                                                    id="password_confirmation"
                                                    v-model="confirmPassword"
                                                    name="password_confirmation"
                                                    required
                                                    autocomplete="new-password"
                                                    :disabled="processing"
                                                    :aria-invalid="
                                                        Boolean(
                                                            errors.password_confirmation,
                                                        ) ||
                                                        passwordsMatchState ===
                                                            'mismatch'
                                                    "
                                                    placeholder="Repite tu contraseña"
                                                    class="recovery-control"
                                                />
                                            </div>
                                            <p
                                                v-if="
                                                    passwordsMatchState ===
                                                    'match'
                                                "
                                                class="recovery-match-hint recovery-match-hint--ok"
                                                role="status"
                                            >
                                                <Check
                                                    class="recovery-rule-check"
                                                    aria-hidden="true"
                                                />
                                                <span
                                                    >Las contraseñas
                                                    coinciden</span
                                                >
                                            </p>
                                            <p
                                                v-else-if="
                                                    passwordsMatchState ===
                                                        'mismatch' &&
                                                    !errors.password_confirmation
                                                "
                                                class="recovery-match-hint recovery-match-hint--error"
                                                role="alert"
                                            >
                                                Las contraseñas aún no coinciden
                                            </p>
                                            <Transition name="recovery-error">
                                                <InputError
                                                    v-if="
                                                        errors.password_confirmation
                                                    "
                                                    :message="
                                                        errors.password_confirmation
                                                    "
                                                />
                                            </Transition>
                                        </div>

                                        <Button
                                            type="submit"
                                            class="recovery-submit-btn"
                                            :disabled="processing"
                                            :aria-disabled="
                                                processing || undefined
                                            "
                                            :aria-busy="processing"
                                            data-test="reset-password-with-code-button"
                                        >
                                            <Spinner v-if="processing" />
                                            <span>{{
                                                processing
                                                    ? 'Restableciendo...'
                                                    : 'Restablecer contraseña'
                                            }}</span>
                                            <Check
                                                v-if="!processing"
                                                class="recovery-icon-sm"
                                                aria-hidden="true"
                                            />
                                        </Button>
                                    </div>
                                </Form>

                                <div class="recovery-footer">
                                    <TextLink
                                        :href="login()"
                                        class="recovery-back-link"
                                    >
                                        <ArrowLeft
                                            class="recovery-back-icon"
                                            aria-hidden="true"
                                        />
                                        <span>Volver al inicio de sesión</span>
                                    </TextLink>
                                </div>
                            </div>
                        </Transition>
                    </div>
                </div>
            </section>
        </main>
    </div>
</template>

<style scoped>
.recovery-stage {
    --recovery-ease-spring: cubic-bezier(0.22, 1, 0.36, 1);
    --recovery-ease-smooth: cubic-bezier(0.4, 0, 0.2, 1);
    position: relative;
    min-height: 100dvh;
    width: 100%;
    overflow-x: hidden;
    display: flex;
    flex-direction: column;
}

.recovery-viewport {
    position: relative;
    z-index: 1;
    flex: 1 1 auto;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: clamp(1rem, 3vw, 2.25rem) clamp(0.875rem, 3vw, 2rem);
}

.recovery-shell {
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
    animation: recovery-shell-enter 340ms var(--recovery-ease-spring) both;
}

@supports not (backdrop-filter: blur(1px)) {
    .recovery-shell {
        background: var(--clinic-glass-overlay-bg);
    }
}

@media (prefers-reduced-transparency: reduce) {
    .recovery-shell {
        background: var(--clinic-glass-overlay-bg);
        -webkit-backdrop-filter: none;
        backdrop-filter: none;
    }
}

/* Left dynamic clinical brand & stepper panel */
.recovery-brand-panel {
    display: none;
    position: relative;
    flex-direction: column;
    justify-content: space-between;
    gap: 2rem;
    padding: 2.5rem;
    color: var(--bs-white);
    background:
        radial-gradient(
            circle at 92% 8%,
            rgba(var(--bs-white-rgb), 0.14),
            transparent 42%
        ),
        radial-gradient(
            circle at 8% 92%,
            rgba(var(--bs-white-rgb), 0.1),
            transparent 38%
        ),
        linear-gradient(
            155deg,
            color-mix(in srgb, var(--clinic-banner-start) 96%, transparent) 0%,
            color-mix(in srgb, var(--clinic-banner-end) 95%, transparent) 100%
        );
    border-right: 1px solid rgba(var(--bs-white-rgb), 0.16);
}

.recovery-brand-link {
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
        transform 180ms var(--recovery-ease-spring),
        background-color 180ms var(--recovery-ease-smooth);
}

.recovery-brand-link:hover {
    background-color: rgba(var(--bs-white-rgb), 0.12);
    transform: translate3d(0, -1px, 0);
}

.recovery-brand-link:active {
    transform: scale(0.985);
}

.recovery-brand-link:focus-visible {
    outline: 2px solid rgba(var(--bs-white-rgb), 0.85);
    outline-offset: 2px;
}

.recovery-brand-mark {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2.5rem;
    height: 2.5rem;
    flex-shrink: 0;
    border-radius: 0.75rem;
    background: rgba(var(--bs-white-rgb), 0.16);
    border: 1px solid rgba(var(--bs-white-rgb), 0.3);
    box-shadow: inset 0 1px 0 rgba(var(--bs-white-rgb), 0.26);
}

.recovery-brand-svg {
    width: 1.3rem;
    height: 1.3rem;
}

.recovery-brand-text {
    display: flex;
    flex-direction: column;
    gap: 0.1rem;
}

.recovery-brand-name {
    font-size: 1.125rem;
    font-weight: 600;
    line-height: 1.2;
    letter-spacing: -0.015em;
}

.recovery-brand-tagline {
    font-size: var(--clinic-text-xs);
    color: rgba(var(--bs-white-rgb), 0.88);
    line-height: 1.25;
}

.recovery-brand-copy {
    display: flex;
    flex-direction: column;
    gap: 0.65rem;
}

.recovery-brand-title {
    margin: 0;
    font-size: clamp(1.45rem, 1.25rem + 0.5vw, 1.75rem);
    font-weight: 600;
    line-height: 1.24;
    letter-spacing: -0.02em;
    color: var(--bs-white);
}

.recovery-brand-subtitle {
    margin: 0;
    font-size: var(--clinic-text-sm);
    line-height: 1.56;
    color: rgba(var(--bs-white-rgb), 0.92);
}

.recovery-stepper {
    list-style: none;
    margin: 0;
    padding: 1.5rem 0 0;
    border-top: 1px solid rgba(var(--bs-white-rgb), 0.2);
    display: flex;
    flex-direction: column;
    gap: 1rem;
}

.recovery-step-item {
    display: flex;
    align-items: center;
    gap: 0.875rem;
    opacity: 0.62;
    transition: opacity 220ms var(--recovery-ease-smooth);
}

.recovery-step-item--active,
.recovery-step-item--done {
    opacity: 1;
}

.recovery-step-icon-box {
    position: relative;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2.5rem;
    height: 2.5rem;
    flex-shrink: 0;
    border-radius: 0.75rem;
    background: rgba(var(--bs-white-rgb), 0.14);
    border: 1px solid rgba(var(--bs-white-rgb), 0.24);
}

.recovery-step-item--active .recovery-step-icon-box {
    background: rgba(var(--bs-white-rgb), 0.24);
    border-color: rgba(var(--bs-white-rgb), 0.44);
}

.recovery-step-check {
    position: absolute;
    inset-block-start: -0.25rem;
    inset-inline-end: -0.25rem;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 1.125rem;
    height: 1.125rem;
    border-radius: 9999px;
    background-color: var(--bs-success);
    color: var(--bs-white);
    border: 2px solid var(--clinic-banner-end);
}

.recovery-check-xs {
    width: 0.65rem;
    height: 0.65rem;
    stroke-width: 3;
}

.recovery-step-text {
    display: flex;
    flex-direction: column;
    gap: 0.1rem;
    min-width: 0;
}

.recovery-step-label {
    font-size: var(--clinic-text-sm);
    font-weight: 600;
    line-height: 1.25;
    color: var(--bs-white);
}

.recovery-step-desc {
    font-size: var(--clinic-text-xs);
    line-height: 1.3;
    color: rgba(var(--bs-white-rgb), 0.88);
}

/* Right form panel */
.recovery-form-panel {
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

:global([data-bs-theme='dark']) .recovery-form-panel,
:global(.dark) .recovery-form-panel {
    background: linear-gradient(
        180deg,
        rgba(var(--bs-white-rgb), 0.03) 0%,
        rgba(0, 0, 0, 0.08) 100%
    );
}

.recovery-form-container {
    width: 100%;
    max-width: 26.5rem;
    min-width: 0;
    display: flex;
    flex-direction: column;
}

.recovery-mobile-header {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    margin-bottom: 1.375rem;
}

.recovery-mobile-brand-link {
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
        transform 180ms var(--recovery-ease-spring),
        background-color 160ms var(--recovery-ease-smooth);
}

.recovery-mobile-brand-link:hover {
    transform: translate3d(0, -1px, 0);
    background-color: var(--clinic-glass-subtle-bg);
}

.recovery-mobile-brand-link:active {
    transform: scale(0.985);
}

.recovery-mobile-brand-link:focus-visible {
    outline: 2px solid transparent;
    box-shadow: 0 0 0 3px var(--bs-focus-ring-color);
}

.recovery-mobile-mark {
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

.recovery-mobile-name {
    font-size: var(--clinic-text-title);
    font-weight: 600;
    letter-spacing: -0.015em;
}

.recovery-mobile-pills {
    display: inline-flex;
    align-items: center;
    gap: 0.375rem;
}

.recovery-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    padding: 0.25rem 0.625rem;
    border-radius: 9999px;
    font-size: var(--clinic-text-xs);
    font-weight: 600;
    color: var(--bs-secondary-color);
    background-color: var(--bs-secondary-bg);
    border: 1px solid var(--bs-border-color);
}

.recovery-pill--active {
    color: var(--bs-primary-text-emphasis);
    background-color: var(--bs-primary-bg-subtle);
    border-color: var(--bs-primary-border-subtle);
}

.recovery-pill--done {
    color: var(--bs-success-text-emphasis);
    background-color: var(--bs-success-bg-subtle);
    border-color: var(--bs-success-border-subtle);
}

.recovery-pill-icon {
    width: 0.75rem;
    height: 0.75rem;
}

.recovery-step-panel {
    display: flex;
    flex-direction: column;
    gap: 1.375rem;
    min-width: 0;
}

.recovery-header {
    display: flex;
    flex-direction: column;
    align-items: center;
    text-align: center;
    gap: 0.5rem;
}

.recovery-hero-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 3.5rem;
    height: 3.5rem;
    margin-bottom: 0.25rem;
    border-radius: 1rem;
    background-color: var(--bs-primary-bg-subtle);
    border: 1px solid var(--bs-primary-border-subtle);
    color: var(--bs-primary-text-emphasis);
}

.recovery-hero-icon {
    width: 1.625rem;
    height: 1.625rem;
}

.recovery-title {
    margin: 0;
    font-size: var(--clinic-text-page);
    font-weight: 600;
    letter-spacing: -0.02em;
    color: var(--bs-body-color);
    line-height: 1.24;
}

.recovery-description {
    margin: 0;
    max-width: 24rem;
    font-size: var(--clinic-text-sm);
    line-height: 1.5;
    color: var(--bs-secondary-color);
}

.recovery-masked-email {
    color: var(--bs-primary-text-emphasis);
    font-weight: 600;
    word-break: break-word;
}

.recovery-status-banner {
    display: flex;
    align-items: flex-start;
    gap: 0.625rem;
    border-radius: 0.75rem;
    border: 1px solid var(--bs-success-border-subtle);
    background-color: var(--bs-success-bg-subtle);
    padding: 0.75rem 0.9375rem;
    font-size: var(--clinic-text-sm);
    font-weight: 500;
    line-height: 1.48;
    color: var(--bs-success-text-emphasis);
}

.recovery-status-icon {
    width: 1.125rem;
    height: 1.125rem;
    flex-shrink: 0;
    margin-top: 0.1rem;
}

.recovery-form {
    display: flex;
    flex-direction: column;
    min-width: 0;
}

.recovery-form-body {
    display: flex;
    flex-direction: column;
    gap: 1.25rem;
    min-width: 0;
}

.recovery-loading-bar {
    position: relative;
    height: var(--clinic-form-progress-height, 0.25rem);
    width: 100%;
    overflow: hidden;
    border-radius: 9999px;
    background-color: var(--clinic-form-progress-track);
}

.recovery-loading-bar-fill {
    display: block;
    height: 100%;
    width: 100%;
    border-radius: 9999px;
    background-color: var(--bs-primary);
    transform-origin: left center;
    animation: recovery-loading-slide 1.15s var(--recovery-ease-smooth) infinite;
}

.recovery-field,
.recovery-otp-field {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
    min-width: 0;
}

.recovery-label {
    font-size: var(--clinic-text-sm);
    font-weight: 500;
    color: var(--bs-body-color);
}

.recovery-input-wrap {
    position: relative;
    min-width: 0;
}

.recovery-input-icon {
    position: absolute;
    inset-block: 0;
    inset-inline-start: 0;
    z-index: 2;
    display: flex;
    align-items: center;
    padding-inline-start: 0.875rem;
    pointer-events: none;
    color: var(--bs-secondary-color);
    transition:
        color 180ms var(--recovery-ease-smooth),
        transform 220ms var(--recovery-ease-spring);
}

.recovery-input-wrap:focus-within .recovery-input-icon {
    color: var(--bs-primary);
    transform: scale(1.06);
}

.recovery-input-wrap--invalid .recovery-input-icon,
.recovery-input-wrap--invalid:focus-within .recovery-input-icon {
    color: var(--bs-danger);
}

.recovery-icon-sm {
    width: 1rem;
    height: 1rem;
    flex-shrink: 0;
}

.recovery-input-wrap :deep([data-slot='input']) {
    width: 100%;
    min-height: 2.875rem;
    padding-inline-start: 2.6rem;
    border-radius: 0.75rem;
    background-color: var(--clinic-input-bg);
    border: 1px solid var(--clinic-input-border);
    color: var(--bs-body-color);
    font-size: var(--clinic-text-base);
    transition:
        border-color 180ms var(--recovery-ease-smooth),
        background-color 180ms var(--recovery-ease-smooth),
        box-shadow 200ms var(--recovery-ease-smooth);
}

.recovery-input-wrap :deep([data-slot='input']::placeholder) {
    color: var(--bs-secondary-color);
    opacity: 0.92;
}

.recovery-input-wrap
    :deep([data-slot='input']:hover:not(:focus):not(:disabled)) {
    border-color: rgba(var(--bs-primary-rgb), 0.5);
}

.recovery-input-wrap :deep([data-slot='input']:focus),
.recovery-input-wrap :deep([data-slot='input']:focus-visible) {
    background-color: var(--clinic-surface);
    border-color: var(--bs-primary);
    box-shadow: 0 0 0 3px var(--bs-focus-ring-color);
    outline: none;
}

.recovery-input-wrap--invalid :deep([data-slot='input']) {
    border-color: var(--bs-danger);
}

.recovery-input-wrap--invalid
    :deep([data-slot='input']:hover:not(:focus):not(:disabled)) {
    border-color: var(--bs-danger);
}

.recovery-input-wrap--invalid :deep([data-slot='input']:focus),
.recovery-input-wrap--invalid :deep([data-slot='input']:focus-visible) {
    border-color: var(--bs-danger);
    box-shadow: 0 0 0 3px rgba(var(--bs-danger-rgb), 0.28);
}

.recovery-input-wrap :deep([data-slot='input']:disabled) {
    opacity: 1;
    background-color: var(--bs-secondary-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-secondary-color);
    box-shadow: none;
    cursor: not-allowed;
}

.recovery-hint {
    margin: 0;
    font-size: var(--clinic-text-xs);
    line-height: 1.48;
    color: var(--bs-secondary-color);
}

.recovery-hint--centered,
.recovery-otp-error {
    text-align: center;
}

/* Password strength bar & 6-item checklist (Image 2 reference) */
.recovery-strength-track {
    height: 0.25rem;
    width: 100%;
    margin-top: 0.25rem;
    overflow: hidden;
    border-radius: 9999px;
    background-color: var(--clinic-form-progress-track);
}

.recovery-strength-fill {
    display: block;
    height: 100%;
    width: 100%;
    border-radius: 9999px;
    transform-origin: left center;
    background-color: var(--bs-secondary-color);
    transition:
        transform 220ms var(--recovery-ease-spring),
        background-color 200ms var(--recovery-ease-smooth);
}

.recovery-strength-fill--weak {
    background-color: var(--bs-warning);
}

.recovery-strength-fill--medium {
    background-color: var(--bs-primary);
}

.recovery-strength-fill--strong {
    background-color: var(--bs-success);
}

.recovery-rules-grid {
    list-style: none;
    margin: 0;
    padding: 0.625rem 0 0;
    border-top: 1px solid var(--bs-border-color);
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 0.45rem 0.875rem;
}

.recovery-rule-item {
    display: flex;
    align-items: center;
    gap: 0.45rem;
    font-size: var(--clinic-text-xs);
    line-height: 1.35;
    color: var(--bs-secondary-color);
    transition: color 160ms var(--recovery-ease-smooth);
}

.recovery-rule-item--met {
    color: var(--bs-success-text-emphasis);
    font-weight: 500;
}

.recovery-rule-item--error {
    color: var(--bs-danger-text-emphasis);
    font-weight: 500;
}

.recovery-rule-dot {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 1rem;
    height: 1rem;
    flex-shrink: 0;
    border-radius: 9999px;
    background-color: var(--bs-secondary-bg);
    border: 1px solid var(--bs-border-color);
    color: var(--bs-secondary-color);
    transition:
        background-color 160ms var(--recovery-ease-smooth),
        border-color 160ms var(--recovery-ease-smooth),
        color 160ms var(--recovery-ease-smooth);
}

.recovery-rule-item--met .recovery-rule-dot {
    background-color: var(--bs-success-bg-subtle);
    border-color: var(--bs-success-border-subtle);
    color: var(--bs-success-text-emphasis);
}

.recovery-rule-item--error .recovery-rule-dot {
    background-color: var(--bs-danger-bg-subtle);
    border-color: var(--bs-danger-border-subtle);
    color: var(--bs-danger-text-emphasis);
}

.recovery-rule-check {
    width: 0.7rem;
    height: 0.7rem;
    flex-shrink: 0;
}

.recovery-match-hint {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    margin: 0;
    font-size: var(--clinic-text-xs);
    font-weight: 500;
    line-height: 1.4;
}

.recovery-match-hint--ok {
    color: var(--bs-success-text-emphasis);
}

.recovery-match-hint--error {
    color: var(--bs-danger-text-emphasis);
}

/* Primary CTA with verified AA/AAA contrast across light/dark */
.recovery-submit-btn {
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
    width: 100%;
    min-height: 2.9375rem;
    border-radius: 0.75rem;
    font-size: var(--clinic-text-base);
    font-weight: 600;
    letter-spacing: 0.005em;
    box-shadow: 0 8px 20px rgba(var(--bs-primary-rgb), 0.22);
    transition:
        transform 180ms var(--recovery-ease-spring),
        box-shadow 200ms var(--recovery-ease-smooth),
        background-color 180ms var(--recovery-ease-smooth),
        border-color 180ms var(--recovery-ease-smooth),
        color 160ms var(--recovery-ease-smooth);
}

:global([data-bs-theme='dark']) .recovery-submit-btn,
:global(.dark) .recovery-submit-btn {
    --bs-btn-bg: var(--bs-primary);
    --bs-btn-border-color: var(--bs-primary);
    --bs-btn-color: var(--clinic-primary-fg);
    --bs-btn-hover-bg: var(--bs-link-hover-color);
    --bs-btn-hover-border-color: var(--bs-link-hover-color);
    --bs-btn-hover-color: var(--clinic-primary-fg);
    --bs-btn-active-bg: var(--bs-link-hover-color);
    --bs-btn-active-border-color: var(--bs-link-hover-color);
    --bs-btn-active-color: var(--clinic-primary-fg);
}

.recovery-submit-btn:hover:not(:disabled):not([aria-disabled='true']) {
    transform: translate3d(0, -1px, 0);
    box-shadow: 0 10px 24px rgba(var(--bs-primary-rgb), 0.28);
}

.recovery-submit-btn:active:not(:disabled):not([aria-disabled='true']) {
    transform: scale(0.985);
    box-shadow: 0 4px 12px rgba(var(--bs-primary-rgb), 0.2);
    transition-duration: 120ms;
}

.recovery-submit-btn:focus-visible {
    outline: 2px solid transparent;
    box-shadow: 0 0 0 3px var(--bs-focus-ring-color);
}

.recovery-submit-btn:disabled,
.recovery-submit-btn[aria-disabled='true'] {
    opacity: 1;
    background-color: var(--bs-secondary-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-secondary-color);
    box-shadow: none;
    transform: none;
    cursor: not-allowed;
}

/* Resend & footer controls */
.recovery-resend-row {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: center;
    gap: 0.25rem 0.375rem;
    font-size: var(--clinic-text-sm);
    color: var(--bs-secondary-color);
}

.recovery-countdown {
    font-weight: 600;
    font-variant-numeric: tabular-nums;
    color: var(--bs-primary-text-emphasis);
}

.recovery-inline-btn,
.recovery-restart-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    min-height: 2.75rem;
    padding: 0.375rem 0.5rem;
    border: 0;
    border-radius: 0.5rem;
    background-color: transparent;
    font-size: var(--clinic-text-sm);
    font-weight: 600;
    color: var(--bs-primary-text-emphasis);
    cursor: pointer;
    transition:
        color 160ms var(--recovery-ease-smooth),
        background-color 160ms var(--recovery-ease-smooth),
        transform 140ms var(--recovery-ease-spring);
}

.recovery-restart-btn {
    color: var(--bs-secondary-color);
    font-weight: 500;
}

.recovery-inline-btn:hover:not(:disabled),
.recovery-restart-btn:hover:not(:disabled) {
    color: var(--bs-body-color);
    background-color: var(--clinic-glass-subtle-bg);
    text-decoration: underline;
    text-underline-offset: 0.22em;
}

.recovery-inline-btn:active:not(:disabled),
.recovery-restart-btn:active:not(:disabled) {
    transform: scale(0.985);
}

.recovery-inline-btn:focus-visible,
.recovery-restart-btn:focus-visible {
    outline: 2px solid transparent;
    box-shadow: 0 0 0 3px var(--bs-focus-ring-color);
}

.recovery-inline-btn:disabled,
.recovery-restart-btn:disabled {
    opacity: 1;
    color: var(--bs-secondary-color);
    cursor: not-allowed;
}

.recovery-resend-icon,
.recovery-resend-spinner {
    width: 0.875rem;
    height: 0.875rem;
    flex-shrink: 0;
}

.recovery-footer {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: center;
    gap: 0.25rem 0.75rem;
}

.recovery-footer--split {
    justify-content: space-between;
    padding-top: 0.25rem;
    border-top: 1px solid var(--bs-border-color);
}

.recovery-back-link {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    min-height: 2.75rem;
    padding: 0.5rem 0.5rem;
    border-radius: 0.5rem;
    font-size: var(--clinic-text-sm);
    font-weight: 600;
    color: var(--bs-primary-text-emphasis);
    text-decoration: none;
    transition:
        color 160ms var(--recovery-ease-smooth),
        background-color 160ms var(--recovery-ease-smooth),
        transform 160ms var(--recovery-ease-spring);
}

.recovery-back-link:hover {
    color: var(--bs-body-color);
    background-color: var(--clinic-glass-subtle-bg);
    text-decoration: underline;
    text-underline-offset: 0.22em;
}

.recovery-back-link:active {
    transform: scale(0.985);
}

.recovery-back-link:focus-visible {
    outline: 2px solid transparent;
    box-shadow: 0 0 0 3px var(--bs-focus-ring-color);
}

.recovery-back-icon {
    width: 0.9375rem;
    height: 0.9375rem;
    flex-shrink: 0;
    transition: transform 180ms var(--recovery-ease-spring);
}

.recovery-back-link:hover .recovery-back-icon {
    transform: translate3d(-2px, 0, 0);
}

/* Breakpoints */
@media (min-width: 640px) {
    .recovery-shell {
        max-width: 32rem;
    }

    .recovery-rules-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (min-width: 992px) {
    .recovery-shell {
        max-width: 60rem;
        grid-template-columns: minmax(0, 5fr) minmax(0, 7fr);
    }

    .recovery-brand-panel {
        display: flex;
    }

    .recovery-mobile-header {
        display: none;
    }
}

/* Vue Transitions */
.recovery-step-enter-active,
.recovery-step-leave-active {
    transition:
        opacity 220ms var(--recovery-ease-spring),
        transform 220ms var(--recovery-ease-spring);
}

.recovery-step-enter-from {
    opacity: 0;
    transform: translate3d(0, 8px, 0);
}

.recovery-step-leave-to {
    opacity: 0;
    transform: translate3d(0, -6px, 0);
}

.recovery-alert-enter-active,
.recovery-alert-leave-active,
.recovery-error-enter-active,
.recovery-error-leave-active {
    transition:
        opacity 200ms var(--recovery-ease-spring),
        transform 200ms var(--recovery-ease-spring);
}

.recovery-alert-enter-from,
.recovery-alert-leave-to,
.recovery-error-enter-from,
.recovery-error-leave-to {
    opacity: 0;
    transform: translate3d(0, -4px, 0);
}

@keyframes recovery-shell-enter {
    from {
        opacity: 0;
        transform: translate3d(0, 12px, 0) scale(0.988);
    }
    to {
        opacity: 1;
        transform: translate3d(0, 0, 0) scale(1);
    }
}

@keyframes recovery-loading-slide {
    0% {
        transform: translate3d(-65%, 0, 0) scaleX(0.42);
    }
    50% {
        transform: translate3d(20%, 0, 0) scaleX(0.55);
    }
    100% {
        transform: translate3d(110%, 0, 0) scaleX(0.42);
    }
}

@media (prefers-reduced-motion: reduce) {
    .recovery-shell {
        animation: none;
    }

    .recovery-loading-bar-fill {
        animation: none;
        transform: scaleX(1);
        opacity: 0.8;
    }

    .recovery-brand-link,
    .recovery-step-item,
    .recovery-mobile-brand-link,
    .recovery-input-icon,
    .recovery-input-wrap :deep([data-slot='input']),
    .recovery-strength-fill,
    .recovery-rule-item,
    .recovery-rule-dot,
    .recovery-submit-btn,
    .recovery-inline-btn,
    .recovery-restart-btn,
    .recovery-back-link,
    .recovery-back-icon,
    .recovery-step-enter-active,
    .recovery-step-leave-active,
    .recovery-alert-enter-active,
    .recovery-alert-leave-active,
    .recovery-error-enter-active,
    .recovery-error-leave-active {
        transition: none;
    }

    .recovery-brand-link:hover,
    .recovery-brand-link:active,
    .recovery-mobile-brand-link:hover,
    .recovery-mobile-brand-link:active,
    .recovery-input-wrap:focus-within .recovery-input-icon,
    .recovery-submit-btn:hover:not(:disabled):not([aria-disabled='true']),
    .recovery-submit-btn:active:not(:disabled):not([aria-disabled='true']),
    .recovery-inline-btn:active:not(:disabled),
    .recovery-restart-btn:active:not(:disabled),
    .recovery-back-link:active,
    .recovery-back-link:hover .recovery-back-icon {
        transform: none;
    }
}
</style>
