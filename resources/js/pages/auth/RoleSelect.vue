<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import {
    Activity,
    ArrowLeft,
    Check,
    Crosshair,
    Crown,
    FileText,
    Settings,
    User,
} from '@lucide/vue';
import type { Component } from 'vue';
import { ref } from 'vue';
import { Spinner } from '@/components/ui/spinner';
import { useAppName } from '@/composables/useAppName';
import { logout } from '@/routes';
import { store as roleSelectionStore } from '@/routes/role/selection';

const { appName } = useAppName();

defineOptions({
    layout: {
        title: 'Selecciona tu rol',
        description:
            'Elige cómo accederás al sistema para personalizar tu experiencia',
    },
});

type Role = {
    id: number;
    name: string;
    slug: string;
    color_class: string | null;
    text_class: string | null;
    icon_svg: string | null;
};

type RoleMeta = {
    title: string;
    description: string;
    icon: Component;
    iconTileClass: string;
};

const ROLE_META: Record<string, RoleMeta> = {
    paciente: {
        title: 'Paciente',
        description:
            'Accede a tu historial médico, agenda citas y consulta resultados de exámenes',
        icon: User,
        iconTileClass: 'bg-[#e6f7f5] text-[#14b8a6]',
    },
    doctor: {
        title: 'Doctor',
        description:
            'Gestiona pacientes, consulta historiales clínicos y prescribe tratamientos',
        icon: Activity,
        iconTileClass: 'bg-[#e8f4fd] text-[#0284c7]',
    },
    enfermeria: {
        title: 'Personal de Enfermería',
        description:
            'Registra signos vitales, administra medicamentos y documenta cuidados',
        icon: Crosshair,
        iconTileClass: 'bg-[#fce7ef] text-[#e11d48]',
    },
    asistencial: {
        title: 'Personal Asistencial',
        description:
            'Coordina servicios, gestiona admisiones y apoya la logística hospitalaria',
        icon: FileText,
        iconTileClass: 'bg-[#f3e8ff] text-[#9333ea]',
    },
    administrador: {
        title: 'Administrador',
        description:
            'Configura el sistema, gestiona usuarios y supervisa la operación general',
        icon: Settings,
        iconTileClass: 'bg-[#ffedd5] text-[#ea580c]',
    },
    superusuario: {
        title: 'Superusuario',
        description:
            'Control total del sistema, gestión de roles, permisos y configuración avanzada',
        icon: Crown,
        iconTileClass: 'bg-[#fef3c7] text-[#d97706]',
    },
};

const props = defineProps<{
    roles: Role[];
    active_role_id?: number | null;
}>();

const initialRole =
    props.roles.find((role) => role.id === props.active_role_id) ??
    props.roles[0] ??
    null;

const selectedRoleId = ref<number | null>(initialRole?.id ?? null);
const submitting = ref(false);

function roleMeta(role: Role): RoleMeta {
    return (
        ROLE_META[role.slug] ?? {
            title: role.name,
            description: `Accede al sistema con el perfil de ${role.name}`,
            icon: User,
            iconTileClass: 'bg-[#e6f7f5] text-[#14b8a6]',
        }
    );
}

function selectRole(roleId: number): void {
    if (submitting.value) {
        return;
    }

    selectedRoleId.value = roleId;

    router.post(
        roleSelectionStore().url,
        { role_id: roleId },
        {
            preserveScroll: true,
            preserveState: false,
            onStart: () => {
                submitting.value = true;
            },
            onFinish: () => {
                submitting.value = false;
            },
        },
    );
}

function handleBackToLogin(): void {
    router.post(
        logout().url,
        {},
        {
            preserveScroll: true,
            preserveState: false,
        },
    );
}
</script>

<template>
    <div class="role-stage">
        <Head title="Selecciona tu rol" />

        <!-- Decorative botanical accents preserving existing #f6fbfb canvas -->
        <div class="role-bg-layer" aria-hidden="true">
            <svg
                class="role-accent role-accent-leaf-tl"
                viewBox="0 0 200 200"
                fill="currentColor"
            >
                <path
                    d="M35 15C95 15 155 60 165 145C100 155 30 110 35 15Z"
                />
            </svg>
            <div class="role-accent role-accent-orb-l" />
            <div class="role-accent role-accent-orb-tr" />
            <svg
                class="role-accent role-accent-leaf-mr"
                viewBox="0 0 120 120"
                fill="currentColor"
            >
                <path d="M110 10C60 20 20 55 15 110C70 105 105 65 110 10Z" />
            </svg>
            <div class="role-accent role-accent-orb-bl" />
            <svg
                class="role-accent role-accent-leaf-br"
                viewBox="0 0 200 200"
                fill="currentColor"
            >
                <path
                    d="M165 185C105 185 45 140 35 55C100 45 170 90 165 185Z"
                />
            </svg>
        </div>

        <main class="role-content">
            <!-- Brand Header -->
            <header class="role-topbar">
                <button
                    type="button"
                    :disabled="submitting"
                    class="role-back-btn"
                    @click="handleBackToLogin"
                >
                    <ArrowLeft class="role-back-icon" />
                    <span class="role-back-label-desktop"
                        >Volver al inicio de sesión</span
                    >
                    <span class="role-back-label-mobile">Volver</span>
                </button>

                <div class="role-brand">
                    <span class="role-brand-mark" aria-hidden="true">
                        <svg
                            class="role-brand-svg"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="2"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                        >
                            <polygon
                                points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"
                            />
                        </svg>
                    </span>
                    <span class="role-brand-name">{{ appName }}</span>
                </div>

                <div class="role-topbar-spacer" aria-hidden="true" />
            </header>

            <!-- Title & Subtitle -->
            <div class="role-heading">
                <h1 class="role-title">
                    Selecciona tu <span class="role-title-accent">rol</span>
                </h1>
                <p class="role-subtitle">
                    Elige cómo accederás al sistema para personalizar tu
                    experiencia
                </p>
            </div>

            <!-- Horizontal 5-Step Glassmorphic Stepper -->
            <nav
                aria-label="Progreso de inicio de sesión"
                class="role-stepper-wrap"
            >
                <div class="role-stepper">
                    <div class="role-step">
                        <span class="role-step-dot role-step-dot-done">
                            <Check class="role-step-check" />
                        </span>
                        <span class="role-step-label role-step-label-done">
                            Login
                        </span>
                    </div>

                    <span
                        class="role-step-line role-step-line-active"
                        aria-hidden="true"
                    />

                    <div class="role-step" aria-current="step">
                        <span class="role-step-dot role-step-dot-active">
                            2
                        </span>
                        <span class="role-step-label role-step-label-active">
                            Rol
                        </span>
                    </div>

                    <span class="role-step-line" aria-hidden="true" />

                    <div class="role-step">
                        <span class="role-step-dot">3</span>
                        <span class="role-step-label">Centro</span>
                    </div>

                    <span class="role-step-line" aria-hidden="true" />

                    <div class="role-step">
                        <span class="role-step-dot">4</span>
                        <span class="role-step-label">Sucursal</span>
                    </div>

                    <span class="role-step-line" aria-hidden="true" />

                    <div class="role-step">
                        <span class="role-step-dot">5</span>
                        <span class="role-step-label">Dashboard</span>
                    </div>
                </div>
            </nav>

            <!-- Role Cards Grid -->
            <div
                role="radiogroup"
                aria-label="Roles disponibles"
                class="role-grid"
            >
                <button
                    v-for="(role, index) in roles"
                    :key="role.id"
                    type="button"
                    role="radio"
                    :aria-checked="selectedRoleId === role.id"
                    :disabled="submitting"
                    :style="{ '--card-index': index }"
                    class="role-card"
                    :class="{
                        'is-selected': selectedRoleId === role.id,
                    }"
                    @click="selectRole(role.id)"
                >
                    <span class="role-card-bar" aria-hidden="true" />

                    <span
                        class="role-icon-tile"
                        :class="roleMeta(role).iconTileClass"
                    >
                        <Transition name="role-icon" mode="out-in">
                            <Spinner
                                v-if="submitting && selectedRoleId === role.id"
                                key="loading"
                                class="role-spinner"
                            />
                            <component
                                :is="roleMeta(role).icon"
                                v-else
                                :key="role.id"
                                class="role-tile-svg"
                            />
                        </Transition>
                    </span>

                    <div class="role-card-body">
                        <span class="role-card-title">
                            {{ roleMeta(role).title }}
                        </span>
                        <span
                            class="role-card-desc"
                            :title="roleMeta(role).description"
                        >
                            {{ roleMeta(role).description }}
                        </span>
                    </div>
                </button>
            </div>
        </main>
    </div>
</template>

<style scoped>
.role-stage {
    --role-ease-spring: cubic-bezier(0.22, 1, 0.36, 1);
    --role-ease-smooth: cubic-bezier(0.4, 0, 0.2, 1);
    --role-teal: #14b8a6;
    --role-teal-strong: #0d9488;
    --role-ink: #1e293b;
    --role-muted: #475569;
    --role-glass-bg: rgba(255, 255, 255, 0.74);
    --role-glass-border: rgba(255, 255, 255, 0.85);
    --role-glass-edge: rgba(15, 23, 42, 0.08);
    --role-glass-shadow:
        0 10px 30px rgba(15, 23, 42, 0.055), 0 1px 3px rgba(15, 23, 42, 0.04);
    --role-stepper-bg: rgba(255, 255, 255, 0.68);
    --role-step-idle-bg: rgba(226, 232, 240, 0.9);
    --role-step-idle-fg: #64748b;
    position: relative;
    display: flex;
    min-height: 100dvh;
    width: 100%;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    overflow-x: hidden;
    background-color: #f6fbfb;
    padding: clamp(1.25rem, 4vw, 3rem) clamp(0.875rem, 3vw, 1.5rem);
    color: var(--role-ink);
}

:global([data-bs-theme='dark']) .role-stage,
:global(.dark) .role-stage {
    --role-ink: #f8fafc;
    --role-muted: #94a3b8;
    --role-glass-bg: rgba(20, 31, 50, 0.74);
    --role-glass-border: rgba(248, 250, 252, 0.14);
    --role-glass-edge: rgba(248, 250, 252, 0.09);
    --role-glass-shadow:
        0 14px 34px rgba(2, 6, 23, 0.36), 0 1px 2px rgba(2, 6, 23, 0.2);
    --role-stepper-bg: rgba(18, 28, 46, 0.72);
    --role-step-idle-bg: rgba(51, 65, 85, 0.78);
    --role-step-idle-fg: #94a3b8;
    background-color: #0b1322;
}

/* Decorative botanical background preserved cleanly */
.role-bg-layer {
    position: fixed;
    inset: 0;
    z-index: 0;
    pointer-events: none;
    overflow: hidden;
}

.role-accent {
    position: absolute;
}

.role-accent-leaf-tl {
    top: -3rem;
    left: -4rem;
    width: 18rem;
    height: 18rem;
    color: rgba(215, 241, 238, 0.72);
}

.role-accent-orb-l {
    top: 14rem;
    left: 14%;
    width: 6rem;
    height: 6rem;
    border-radius: 9999px;
    background-color: rgba(228, 245, 243, 0.74);
    animation: role-float-slow 12s var(--role-ease-smooth) infinite alternate;
}

.role-accent-orb-tr {
    top: -6rem;
    right: -6rem;
    width: 20rem;
    height: 20rem;
    border-radius: 9999px;
    background-color: rgba(223, 243, 241, 0.64);
    animation: role-float-slow 14s var(--role-ease-smooth) infinite alternate-reverse;
}

.role-accent-leaf-mr {
    top: 12rem;
    right: 0;
    width: 7rem;
    height: 7rem;
    color: rgba(245, 236, 226, 0.75);
}

.role-accent-orb-bl {
    bottom: -6rem;
    left: -4rem;
    width: 18rem;
    height: 18rem;
    border-radius: 9999px;
    background-color: rgba(245, 237, 227, 0.74);
}

.role-accent-leaf-br {
    right: -3rem;
    bottom: -4rem;
    width: 18rem;
    height: 18rem;
    color: rgba(215, 241, 238, 0.62);
}

:global([data-bs-theme='dark']) .role-accent-leaf-tl,
:global([data-bs-theme='dark']) .role-accent-leaf-br,
:global(.dark) .role-accent-leaf-tl,
:global(.dark) .role-accent-leaf-br {
    color: rgba(20, 184, 166, 0.14);
}

:global([data-bs-theme='dark']) .role-accent-orb-l,
:global([data-bs-theme='dark']) .role-accent-orb-tr,
:global(.dark) .role-accent-orb-l,
:global(.dark) .role-accent-orb-tr {
    background-color: rgba(20, 184, 166, 0.12);
}

:global([data-bs-theme='dark']) .role-accent-leaf-mr,
:global(.dark) .role-accent-leaf-mr {
    color: rgba(56, 189, 248, 0.1);
}

:global([data-bs-theme='dark']) .role-accent-orb-bl,
:global(.dark) .role-accent-orb-bl {
    background-color: rgba(56, 189, 248, 0.11);
}

.role-content {
    position: relative;
    z-index: 1;
    display: flex;
    width: 100%;
    max-width: 53.75rem;
    flex-direction: column;
    align-items: center;
}

/* Header */
.role-topbar {
    width: 100%;
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    margin-bottom: clamp(1.25rem, 3vw, 1.75rem);
    animation: role-rise 280ms var(--role-ease-spring) both;
}

.role-topbar-spacer {
    display: none;
}

.role-back-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    min-height: 2.5rem;
    padding: 0.5rem 0.875rem;
    border-radius: 0.75rem;
    border: 1px solid var(--role-glass-edge);
    background: var(--role-stepper-bg);
    color: var(--role-muted);
    font-size: 0.8125rem;
    font-weight: 500;
    cursor: pointer;
    box-shadow: 0 2px 8px rgba(15, 23, 42, 0.04);
    -webkit-backdrop-filter: blur(10px);
    backdrop-filter: blur(10px);
    transition:
        transform 180ms var(--role-ease-spring),
        color 160ms var(--role-ease-smooth),
        background-color 160ms var(--role-ease-smooth),
        border-color 160ms var(--role-ease-smooth),
        box-shadow 180ms var(--role-ease-smooth);
}

.role-back-btn:hover:not(:disabled) {
    color: var(--role-ink);
    border-color: rgba(20, 184, 166, 0.35);
    box-shadow: 0 6px 16px rgba(15, 23, 42, 0.07);
    transform: translate3d(0, -1px, 0);
}

.role-back-btn:active:not(:disabled) {
    transform: scale(0.975);
}

.role-back-btn:focus-visible {
    outline: 2px solid var(--role-teal);
    outline-offset: 2px;
}

.role-back-btn:disabled {
    cursor: not-allowed;
    opacity: 0.6;
}

.role-back-icon {
    width: 1rem;
    height: 1rem;
    flex-shrink: 0;
    transition: transform 180ms var(--role-ease-spring);
}

.role-back-btn:hover:not(:disabled) .role-back-icon {
    transform: translate3d(-3px, 0, 0);
}

.role-back-label-desktop {
    display: none;
}

.role-brand {
    display: inline-flex;
    align-items: center;
    gap: 0.625rem;
}

.role-brand-mark {
    display: inline-flex;
    width: 2.5rem;
    height: 2.5rem;
    flex-shrink: 0;
    align-items: center;
    justify-content: center;
    border-radius: 0.75rem;
    background-color: #20b2aa;
    color: #ffffff;
    box-shadow: 0 6px 16px rgba(32, 178, 170, 0.28);
}

.role-brand-svg {
    width: 1.25rem;
    height: 1.25rem;
}

.role-brand-name {
    font-size: 1.125rem;
    font-weight: 700;
    letter-spacing: -0.02em;
    color: var(--role-ink);
}

/* Heading */
.role-heading {
    margin-bottom: clamp(1.25rem, 3vw, 1.75rem);
    text-align: center;
    padding-inline: 0.5rem;
    animation: role-rise 300ms var(--role-ease-spring) 40ms both;
}

.role-title {
    margin: 0;
    font-size: clamp(1.625rem, 1.35rem + 0.95vw, 2.1875rem);
    font-weight: 800;
    line-height: 1.18;
    letter-spacing: -0.025em;
    color: var(--role-ink);
}

.role-title-accent {
    color: var(--role-teal);
}

.role-subtitle {
    margin: 0.5rem auto 0;
    max-width: 34rem;
    font-size: clamp(0.875rem, 0.84rem + 0.14vw, 0.95rem);
    line-height: 1.5;
    color: var(--role-muted);
}

/* Stepper inside a single horizontal glass capsule */
.role-stepper-wrap {
    width: 100%;
    max-width: 100%;
    display: flex;
    justify-content: flex-start;
    overflow-x: auto;
    scrollbar-width: none;
    -webkit-overflow-scrolling: touch;
    margin-bottom: clamp(1.5rem, 3.5vw, 2.35rem);
    padding: 0.25rem 0.125rem;
    animation: role-rise 320ms var(--role-ease-spring) 80ms both;
}

.role-stepper-wrap::-webkit-scrollbar {
    display: none;
}

.role-stepper {
    display: inline-flex;
    flex-shrink: 0;
    align-items: center;
    gap: 0.45rem;
    padding: 0.5rem 0.875rem;
    border-radius: 9999px;
    background: var(--role-stepper-bg);
    border: 1px solid var(--role-glass-border);
    box-shadow:
        0 4px 18px rgba(15, 23, 42, 0.045),
        inset 0 1px 0 rgba(255, 255, 255, 0.65);
    -webkit-backdrop-filter: blur(12px) saturate(130%);
    backdrop-filter: blur(12px) saturate(130%);
}

.role-step {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    white-space: nowrap;
}

.role-step-dot {
    display: inline-flex;
    width: 1.625rem;
    height: 1.625rem;
    align-items: center;
    justify-content: center;
    border-radius: 9999px;
    background-color: var(--role-step-idle-bg);
    color: var(--role-step-idle-fg);
    font-size: 0.75rem;
    font-weight: 600;
}

.role-step-dot-done {
    background-color: #e6f7f5;
    color: var(--role-teal);
}

.role-step-dot-active {
    background-color: var(--role-teal);
    color: #ffffff;
    box-shadow: 0 4px 12px rgba(20, 184, 166, 0.34);
}

.role-step-check {
    width: 0.875rem;
    height: 0.875rem;
    stroke-width: 2.5;
}

.role-step-label {
    font-size: 0.75rem;
    font-weight: 500;
    color: var(--role-step-idle-fg);
}

.role-step-label-done {
    color: var(--role-muted);
}

.role-step-label-active {
    font-weight: 700;
    color: var(--role-ink);
}

.role-step-line {
    width: 1.25rem;
    height: 1.5px;
    border-radius: 9999px;
    background-color: rgba(148, 163, 184, 0.35);
    flex-shrink: 0;
}

.role-step-line-active {
    background-color: var(--role-teal);
}

/* Role Cards Grid (Mobile < sm: 2 cols -> Tablet sm: 2 cols -> Desktop lg: 3 cols) */
.role-grid {
    width: 100%;
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    grid-auto-rows: 1fr;
    gap: 0.75rem;
}

.role-card {
    position: relative;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: flex-start;
    height: 100%;
    width: 100%;
    overflow: hidden;
    border-radius: 1.125rem;
    border: 1px solid var(--role-glass-edge);
    background: var(--role-glass-bg);
    padding: 1.125rem 0.75rem 1.25rem;
    text-align: center;
    color: inherit;
    cursor: pointer;
    box-shadow:
        var(--role-glass-shadow),
        inset 0 1px 0 var(--role-glass-border);
    -webkit-backdrop-filter: blur(14px) saturate(135%);
    backdrop-filter: blur(14px) saturate(135%);
    animation: role-card-enter 340ms var(--role-ease-spring)
        calc(90ms + var(--card-index, 0) * 45ms) both;
    transition:
        transform 210ms var(--role-ease-spring),
        border-color 200ms var(--role-ease-smooth),
        box-shadow 220ms var(--role-ease-smooth),
        background-color 200ms var(--role-ease-smooth),
        opacity 180ms var(--role-ease-smooth);
}

@supports not (backdrop-filter: blur(1px)) {
    .role-card,
    .role-stepper,
    .role-back-btn {
        background: rgba(255, 255, 255, 0.94);
    }

    :global([data-bs-theme='dark']) .role-card,
    :global([data-bs-theme='dark']) .role-stepper,
    :global([data-bs-theme='dark']) .role-back-btn,
    :global(.dark) .role-card,
    :global(.dark) .role-stepper,
    :global(.dark) .role-back-btn {
        background: rgba(20, 31, 50, 0.95);
    }
}

.role-card:hover:not(:disabled) {
    transform: translate3d(0, -3px, 0);
    border-color: rgba(20, 184, 166, 0.4);
    box-shadow:
        0 14px 32px rgba(15, 23, 42, 0.08),
        inset 0 1px 0 var(--role-glass-border);
}

.role-card:active:not(:disabled) {
    transform: scale(0.985);
    transition-duration: 120ms;
}

.role-card:focus-visible {
    outline: 2px solid var(--role-teal);
    outline-offset: 2px;
}

.role-card:disabled {
    cursor: wait;
    opacity: 0.72;
}

.role-card.is-selected {
    border-color: rgba(20, 184, 166, 0.55);
    box-shadow:
        0 14px 34px rgba(20, 184, 166, 0.16),
        inset 0 1px 0 var(--role-glass-border);
}

.role-card-bar {
    position: absolute;
    inset-inline: 0;
    top: 0;
    height: 3px;
    background: linear-gradient(90deg, var(--role-teal), #20b2aa);
    transform: scaleX(0);
    transform-origin: center;
    opacity: 0;
    transition:
        transform 240ms var(--role-ease-spring),
        opacity 180ms var(--role-ease-smooth);
}

.role-card:hover:not(:disabled) .role-card-bar,
.role-card.is-selected .role-card-bar {
    transform: scaleX(1);
    opacity: 1;
}

.role-icon-tile {
    display: inline-flex;
    width: 2.875rem;
    height: 2.875rem;
    flex-shrink: 0;
    align-items: center;
    justify-content: center;
    margin-bottom: 0.75rem;
    border-radius: 0.875rem;
    box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.55);
    transition: transform 220ms var(--role-ease-spring);
}

.role-card:hover:not(:disabled) .role-icon-tile,
.role-card.is-selected .role-icon-tile {
    transform: scale(1.06);
}

.role-spinner {
    width: 1.2rem;
    height: 1.2rem;
}

.role-tile-svg {
    width: 1.25rem;
    height: 1.25rem;
    stroke-width: 1.9;
}

.role-card-body {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 0.3rem;
    width: 100%;
    min-width: 0;
}

.role-card-title {
    width: 100%;
    font-size: 0.84375rem;
    font-weight: 700;
    line-height: 1.25;
    color: var(--role-ink);
    display: -webkit-box;
    -webkit-box-orient: vertical;
    -webkit-line-clamp: 2;
    line-clamp: 2;
    overflow: hidden;
    min-height: calc(1.25em * 2);
}

.role-card-desc {
    width: 100%;
    max-width: 100%;
    font-size: 0.71875rem;
    line-height: 1.38;
    color: var(--role-muted);
    display: -webkit-box;
    -webkit-box-orient: vertical;
    -webkit-line-clamp: 2;
    line-clamp: 2;
    overflow: hidden;
    height: calc(1.38em * 2);
}

/* Tablet breakpoint (>= sm / 640px): 2-column spacious glass cards & centered stepper */
@media (min-width: 640px) {
    .role-topbar {
        display: grid;
        grid-template-columns: 1fr auto 1fr;
    }

    .role-topbar-spacer {
        display: block;
    }

    .role-back-btn {
        justify-self: start;
    }

    .role-back-label-desktop {
        display: inline;
    }

    .role-back-label-mobile {
        display: none;
    }

    .role-stepper-wrap {
        justify-content: center;
    }

    .role-stepper {
        gap: 0.55rem;
        padding: 0.55rem 1.125rem;
    }

    .role-step-line {
        width: 1.5rem;
    }

    .role-grid {
        gap: 1.125rem;
    }

    .role-card {
        padding: 1.85rem 1.35rem;
    }

    .role-icon-tile {
        width: 3.5rem;
        height: 3.5rem;
        margin-bottom: 1.15rem;
        border-radius: 1rem;
    }

    .role-spinner {
        width: 1.25rem;
        height: 1.25rem;
    }

    .role-tile-svg {
        width: 1.45rem;
        height: 1.45rem;
    }

    .role-card-body {
        gap: 0.4rem;
    }

    .role-card-title {
        font-size: 0.96875rem;
        line-height: 1.3;
        min-height: auto;
        -webkit-line-clamp: 1;
        line-clamp: 1;
    }

    .role-card-desc {
        max-width: 16rem;
        font-size: 0.8125rem;
        line-height: 1.48;
        -webkit-line-clamp: 3;
        line-clamp: 3;
        height: calc(1.48em * 3);
    }
}

/* Desktop breakpoint (>= 992px): 3-column grid */
@media (min-width: 992px) {
    .role-grid {
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 1.25rem;
    }

    .role-card {
        padding: 2rem 1.5rem;
    }
}

/* Spinner <-> Icon microtransition */
.role-icon-enter-active,
.role-icon-leave-active {
    transition:
        opacity 150ms var(--role-ease-smooth),
        transform 150ms var(--role-ease-spring);
}

.role-icon-enter-from,
.role-icon-leave-to {
    opacity: 0;
    transform: scale(0.8);
}

@keyframes role-rise {
    from {
        opacity: 0;
        transform: translate3d(0, 10px, 0);
    }
    to {
        opacity: 1;
        transform: translate3d(0, 0, 0);
    }
}

@keyframes role-card-enter {
    from {
        opacity: 0;
        transform: translate3d(0, 14px, 0) scale(0.975);
    }
    to {
        opacity: 1;
        transform: translate3d(0, 0, 0) scale(1);
    }
}

@keyframes role-float-slow {
    from {
        transform: translate3d(0, 0, 0);
    }
    to {
        transform: translate3d(10px, -12px, 0);
    }
}

@media (prefers-reduced-motion: reduce) {
    .role-accent-orb-l,
    .role-accent-orb-tr,
    .role-topbar,
    .role-heading,
    .role-stepper-wrap,
    .role-card {
        animation: none;
    }

    .role-back-btn,
    .role-back-icon,
    .role-card,
    .role-card-bar,
    .role-icon-tile,
    .role-icon-enter-active,
    .role-icon-leave-active {
        transition: none;
    }
}
</style>
