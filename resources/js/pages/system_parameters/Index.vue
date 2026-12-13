<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import {
    AlertTriangle,
    AppWindow,
    CheckCircle2,
    Clock,
    Info,
    RotateCcw,
    Save,
    ShieldAlert,
    SlidersHorizontal,
    Sparkles,
    UserCheck,
} from '@lucide/vue';
import { computed, watch } from 'vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import Heading from '@/components/Heading.vue';
import { index, update } from '@/routes/system-parameters';
import type { SystemParametersPageProps } from '@/types';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: '/dashboard' },
            { title: 'Parámetros del Sistema', href: index().url },
        ],
    }),
});

const props = defineProps<SystemParametersPageProps>();

const MAX_LENGTH = 80;
const MIN_LENGTH = 2;
const ALLOWED_PATTERN = /^[\p{L}\p{N}\s.\-_&/()+]+$/u;

const form = useForm({
    app_name: props.parameters.app_name,
});

watch(
    () => props.parameters.app_name,
    (nextName) => {
        form.defaults({ app_name: nextName });
        form.app_name = nextName;
        form.clearErrors();
    },
);

const normalizedInput = computed<string>(() =>
    form.app_name.replace(/\s+/g, ' ').trim(),
);

const characterCount = computed<number>(() => normalizedInput.value.length);

const clientValidationError = computed<string | null>(() => {
    const value = normalizedInput.value;

    if (value.length === 0) {
        return 'El nombre de la aplicación es obligatorio.';
    }

    if (value.length < MIN_LENGTH) {
        return `El nombre de la aplicación debe tener al menos ${MIN_LENGTH} caracteres.`;
    }

    if (value.length > MAX_LENGTH) {
        return `El nombre de la aplicación no puede superar los ${MAX_LENGTH} caracteres.`;
    }

    if (!ALLOWED_PATTERN.test(value)) {
        return 'Solo se permiten letras, números, espacios y los símbolos . - _ & / ( ) +.';
    }

    return null;
});

const activeError = computed<string | null>(
    () => form.errors.app_name ?? clientValidationError.value,
);

const hasError = computed<boolean>(() => activeError.value !== null);

const isDirty = computed<boolean>(
    () => normalizedInput.value !== props.parameters.app_name.trim(),
);

const canSubmit = computed<boolean>(
    () =>
        props.can.update &&
        !form.processing &&
        !hasError.value &&
        isDirty.value,
);

const previewAppName = computed<string>(() => {
    if (normalizedInput.value.length > 0) {
        return normalizedInput.value;
    }

    return props.parameters.app_name || props.parameters.default_app_name;
});

const isUsingDefaultInDraft = computed<boolean>(
    () => normalizedInput.value === props.parameters.default_app_name,
);

const formattedUpdatedAt = computed<string>(() => {
    const raw = props.parameters.updated_at;

    if (!raw) {
        return 'Sin modificaciones registradas';
    }

    const parsed = new Date(raw);

    if (Number.isNaN(parsed.getTime())) {
        return raw;
    }

    return new Intl.DateTimeFormat('es-ES', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(parsed);
});

function handleInputChange(): void {
    if (form.errors.app_name) {
        form.clearErrors('app_name');
    }
}

function restoreCurrentSaved(): void {
    form.app_name = props.parameters.app_name;
    form.clearErrors('app_name');
}

function applyDefaultName(): void {
    form.app_name = props.parameters.default_app_name;
    form.clearErrors('app_name');
}

function submit(): void {
    if (!canSubmit.value) {
        return;
    }

    form.transform((data) => ({
        app_name: data.app_name.replace(/\s+/g, ' ').trim(),
    })).patch(update().url, {
        preserveScroll: true,
        onSuccess: () => {
            const committed = normalizedInput.value;
            form.defaults({ app_name: committed });
            form.app_name = committed;
        },
    });
}
</script>

<template>
    <div class="crud-page pb-4">
        <Head title="Parámetros del Sistema" />

        <div class="crud-header">
            <Heading
                variant="page"
                title="Parámetros del Sistema"
                description="Administra la configuración global e identidad visual de la plataforma."
            >
                <template #title-aside>
                    <span
                        class="badge rounded-pill text-bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 clinic-text-xs fw-semibold"
                    >
                        Actualización
                    </span>
                </template>
            </Heading>
        </div>

        <div class="row g-4 align-items-start">
            <div class="col-12 col-lg-7 col-xl-8">
                <section class="card sysparam-card">
                    <div
                        class="card-header bg-transparent d-flex flex-wrap align-items-center justify-content-between gap-2 py-3 px-4"
                    >
                        <div class="d-flex align-items-center gap-2">
                            <span
                                class="sysparam-icon-badge d-inline-flex align-items-center justify-content-center rounded-3"
                                aria-hidden="true"
                            >
                                <SlidersHorizontal :size="18" />
                            </span>
                            <div>
                                <h2
                                    class="clinic-text-title fw-semibold mb-0 text-body"
                                >
                                    Identidad de la aplicación
                                </h2>
                                <p
                                    class="clinic-text-xs text-body-secondary mb-0"
                                >
                                    Parámetro global visible en navegación,
                                    pestañas del navegador y notificaciones
                                </p>
                            </div>
                        </div>
                        <span
                            class="badge text-bg-secondary bg-opacity-10 text-body-secondary border clinic-text-xs fw-medium"
                        >
                            Grupo: General
                        </span>
                    </div>

                    <form class="card-body p-4" novalidate @submit.prevent="submit">
                        <div
                            v-if="!can.update"
                            class="alert alert-warning d-flex align-items-start gap-2 mb-4"
                            role="status"
                        >
                            <ShieldAlert
                                :size="18"
                                class="flex-shrink-0 mt-1"
                                aria-hidden="true"
                            />
                            <div class="clinic-text-sm">
                                <strong class="d-block fw-semibold">
                                    Modo de solo lectura
                                </strong>
                                Tu rol activo tiene permiso de consulta, pero no
                                cuenta con autorización para modificar parámetros
                                del sistema.
                            </div>
                        </div>

                        <div class="mb-3">
                            <div
                                class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2"
                            >
                                <label
                                    for="system-app-name"
                                    class="form-label fw-semibold clinic-text-base mb-0"
                                >
                                    Nombre de la aplicación
                                    <span class="text-danger" aria-hidden="true">*</span>
                                </label>
                                <span
                                    class="clinic-text-xs tabular-nums"
                                    :class="
                                        characterCount > MAX_LENGTH ||
                                        characterCount < MIN_LENGTH
                                            ? 'text-danger fw-semibold'
                                            : 'text-body-secondary'
                                    "
                                >
                                    {{ characterCount }} / {{ MAX_LENGTH }}
                                </span>
                            </div>

                            <input
                                id="system-app-name"
                                v-model="form.app_name"
                                type="text"
                                name="app_name"
                                class="form-control form-control-lg sysparam-input"
                                :class="{
                                    'sysparam-input-conflict': hasError,
                                }"
                                :maxlength="MAX_LENGTH"
                                :disabled="!can.update || form.processing"
                                :aria-invalid="hasError ? 'true' : 'false'"
                                aria-describedby="system-app-name-help system-app-name-error"
                                autocomplete="organization"
                                placeholder="Ej. Clínica Santa Ana"
                                required
                                @input="handleInputChange"
                            />

                            <p
                                id="system-app-name-help"
                                class="form-text clinic-text-sm text-body-secondary mt-2 mb-0"
                            >
                                Se mostrará en la barra lateral, títulos de
                                pestañas, pantallas de acceso, salas de espera y
                                correos electrónicos.
                            </p>
                        </div>

                        <div
                            v-if="hasError"
                            id="system-app-name-error"
                            class="sysparam-conflict-alert rounded-3 p-3 mt-3"
                            role="alert"
                        >
                            <div class="d-flex align-items-start gap-2">
                                <AlertTriangle
                                    :size="18"
                                    class="text-danger flex-shrink-0 mt-1"
                                    aria-hidden="true"
                                />
                                <div class="flex-grow-1">
                                    <p
                                        class="clinic-text-sm fw-semibold text-danger-emphasis mb-2"
                                    >
                                        {{ activeError }}
                                    </p>
                                    <div
                                        v-if="can.update"
                                        class="d-flex flex-wrap gap-2"
                                    >
                                        <button
                                            type="button"
                                            class="btn btn-sm btn-outline-danger rounded-pill sysparam-recovery-chip"
                                            @click="restoreCurrentSaved"
                                        >
                                            Restaurar valor actual ({{
                                                parameters.app_name
                                            }})
                                        </button>
                                        <button
                                            v-if="
                                                parameters.default_app_name !==
                                                parameters.app_name
                                            "
                                            type="button"
                                            class="btn btn-sm btn-outline-secondary rounded-pill sysparam-recovery-chip"
                                            @click="applyDefaultName"
                                        >
                                            Usar valor predeterminado ({{
                                                parameters.default_app_name
                                            }})
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div
                            class="sysparam-checklist rounded-3 p-3 mt-4 d-flex flex-column gap-2"
                        >
                            <div class="d-flex align-items-center gap-2">
                                <CheckCircle2
                                    :size="16"
                                    :class="
                                        !hasError
                                            ? 'text-success'
                                            : 'text-body-secondary'
                                    "
                                    aria-hidden="true"
                                />
                                <span class="clinic-text-sm">
                                    Longitud válida ({{ MIN_LENGTH }} a
                                    {{ MAX_LENGTH }} caracteres sin HTML)
                                </span>
                            </div>
                            <div class="d-flex align-items-center gap-2">
                                <CheckCircle2
                                    :size="16"
                                    :class="
                                        isDirty
                                            ? 'text-primary'
                                            : 'text-body-secondary'
                                    "
                                    aria-hidden="true"
                                />
                                <span class="clinic-text-sm">
                                    {{
                                        isDirty
                                            ? 'Listo para aplicar el nuevo nombre en todo el sistema'
                                            : 'El nombre coincide con el valor guardado actualmente'
                                    }}
                                </span>
                            </div>
                        </div>

                        <div
                            class="d-flex flex-wrap align-items-center justify-content-between gap-3 border-top pt-4 mt-4"
                        >
                            <div class="d-flex flex-wrap gap-2">
                                <button
                                    type="button"
                                    class="btn btn-outline-secondary sysparam-btn d-inline-flex align-items-center gap-2"
                                    :disabled="
                                        !can.update ||
                                        form.processing ||
                                        isUsingDefaultInDraft
                                    "
                                    @click="applyDefaultName"
                                >
                                    <RotateCcw :size="15" aria-hidden="true" />
                                    <span>Restaurar predeterminado</span>
                                </button>

                                <button
                                    v-if="isDirty"
                                    type="button"
                                    class="btn btn-outline-secondary sysparam-btn"
                                    :disabled="!can.update || form.processing"
                                    @click="restoreCurrentSaved"
                                >
                                    Descartar cambios
                                </button>
                            </div>

                            <button
                                type="submit"
                                class="btn btn-primary sysparam-btn sysparam-btn-submit d-inline-flex align-items-center gap-2"
                                :disabled="!canSubmit"
                            >
                                <span
                                    v-if="form.processing"
                                    class="spinner-border spinner-border-sm"
                                    role="status"
                                    aria-hidden="true"
                                />
                                <Save v-else :size="16" aria-hidden="true" />
                                <span>
                                    {{
                                        form.processing
                                            ? 'Guardando...'
                                            : 'Guardar cambios'
                                    }}
                                </span>
                            </button>
                        </div>
                    </form>
                </section>
            </div>

            <aside class="col-12 col-lg-5 col-xl-4 sysparam-inspector">
                <section class="card sysparam-card mb-4">
                    <div
                        class="card-header bg-transparent d-flex align-items-center justify-content-between gap-2 py-3 px-4"
                    >
                        <div class="d-flex align-items-center gap-2">
                            <Sparkles
                                :size="16"
                                class="text-primary"
                                aria-hidden="true"
                            />
                            <h2
                                class="clinic-text-title fw-semibold mb-0 text-body"
                            >
                                Vista previa en vivo
                            </h2>
                        </div>
                        <span
                            class="badge rounded-pill clinic-text-xs fw-semibold"
                            :class="
                                isDirty
                                    ? 'text-bg-warning text-dark'
                                    : 'text-bg-success bg-opacity-10 text-success border border-success border-opacity-25'
                            "
                        >
                            {{ isDirty ? 'Sin guardar' : 'Sincronizado' }}
                        </span>
                    </div>

                    <div class="card-body p-4 d-flex flex-column gap-3">
                        <div class="clinic-glass-subtle rounded-3 p-3">
                            <div
                                class="d-flex align-items-center gap-2 clinic-text-xs text-body-secondary mb-2"
                            >
                                <AppWindow :size="14" aria-hidden="true" />
                                <span>Pestaña del navegador</span>
                            </div>
                            <div
                                class="sysparam-preview-tab rounded-2 px-3 py-2 clinic-text-sm fw-medium text-truncate"
                                :title="`Parámetros del Sistema - ${previewAppName}`"
                            >
                                Parámetros del Sistema - {{ previewAppName }}
                            </div>
                        </div>

                        <div class="clinic-glass-subtle rounded-3 p-3">
                            <div
                                class="clinic-text-xs text-body-secondary mb-2"
                            >
                                Encabezado de barra lateral
                            </div>
                            <div class="d-flex align-items-center gap-2">
                                <span
                                    class="sysparam-logo-preview d-inline-flex align-items-center justify-content-center rounded-2 bg-primary text-white flex-shrink-0"
                                >
                                    <AppLogoIcon
                                        className="sysparam-logo-svg"
                                    />
                                </span>
                                <span
                                    class="clinic-text-base fw-semibold text-truncate text-body"
                                >
                                    {{ previewAppName }}
                                </span>
                            </div>
                        </div>
                    </div>
                </section>

                <section class="card sysparam-card">
                    <div
                        class="card-header bg-transparent d-flex align-items-center gap-2 py-3 px-4"
                    >
                        <Info
                            :size="16"
                            class="text-body-secondary"
                            aria-hidden="true"
                        />
                        <h2
                            class="clinic-text-title fw-semibold mb-0 text-body"
                        >
                            Trazabilidad y origen
                        </h2>
                    </div>

                    <div class="card-body p-4">
                        <dl class="d-flex flex-column gap-3 mb-0">
                            <div>
                                <dt
                                    class="clinic-text-xs text-body-secondary fw-medium"
                                >
                                    Valor activo guardado
                                </dt>
                                <dd
                                    class="clinic-text-base fw-semibold text-body mb-0"
                                >
                                    {{ parameters.app_name }}
                                </dd>
                            </div>

                            <div>
                                <dt
                                    class="clinic-text-xs text-body-secondary fw-medium"
                                >
                                    Valor predeterminado (.env)
                                </dt>
                                <dd
                                    class="clinic-text-sm text-body-secondary mb-0"
                                >
                                    {{ parameters.default_app_name }}
                                </dd>
                            </div>

                            <div>
                                <dt
                                    class="clinic-text-xs text-body-secondary fw-medium"
                                >
                                    Origen vigente
                                </dt>
                                <dd class="mb-0 mt-1">
                                    <span
                                        class="badge rounded-pill clinic-text-xs"
                                        :class="
                                            parameters.is_custom_app_name
                                                ? 'text-bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25'
                                                : 'text-bg-secondary bg-opacity-10 text-body-secondary border'
                                        "
                                    >
                                        {{
                                            parameters.is_custom_app_name
                                                ? 'Base de datos (personalizado)'
                                                : 'Entorno (.env / predeterminado)'
                                        }}
                                    </span>
                                </dd>
                            </div>

                            <div class="border-top pt-3">
                                <dt
                                    class="clinic-text-xs text-body-secondary fw-medium d-flex align-items-center gap-1"
                                >
                                    <Clock :size="13" aria-hidden="true" />
                                    <span>Última modificación</span>
                                </dt>
                                <dd
                                    class="clinic-text-sm text-body mb-0 mt-1 tabular-nums"
                                >
                                    {{ formattedUpdatedAt }}
                                </dd>
                            </div>

                            <div v-if="parameters.updated_by">
                                <dt
                                    class="clinic-text-xs text-body-secondary fw-medium d-flex align-items-center gap-1"
                                >
                                    <UserCheck :size="13" aria-hidden="true" />
                                    <span>Actualizado por</span>
                                </dt>
                                <dd class="clinic-text-sm text-body mb-0 mt-1">
                                    {{ parameters.updated_by.name }}
                                    <span class="text-body-secondary">
                                        ({{ parameters.updated_by.email }})
                                    </span>
                                </dd>
                            </div>
                        </dl>
                    </div>
                </section>
            </aside>
        </div>
    </div>
</template>

<style scoped>
.sysparam-card {
    border: 1px solid var(--bs-border-color);
    border-radius: var(--bs-border-radius-lg);
}

.sysparam-icon-badge {
    width: 2.25rem;
    height: 2.25rem;
    background-color: rgba(var(--bs-primary-rgb), 0.12);
    color: var(--bs-primary);
}

.sysparam-input {
    background-color: var(--clinic-input-bg);
    border-color: var(--clinic-input-border);
    color: var(--bs-body-color);
    transition:
        border-color 150ms cubic-bezier(0.16, 1, 0.3, 1),
        box-shadow 150ms cubic-bezier(0.16, 1, 0.3, 1),
        background-color 150ms cubic-bezier(0.16, 1, 0.3, 1);
}

.sysparam-input:focus-visible {
    border-color: var(--bs-primary);
    box-shadow: 0 0 0 var(--bs-focus-ring-width, 3px)
        var(--bs-focus-ring-color);
}

.sysparam-input-conflict,
.sysparam-input-conflict:focus-visible {
    border-width: 2px;
    border-style: dashed;
    border-color: var(--bs-danger);
    background-color: rgba(var(--bs-danger-rgb), 0.08);
    box-shadow: 0 0 0 3px rgba(var(--bs-danger-rgb), 0.18);
}

.sysparam-conflict-alert {
    border: 2px dashed var(--bs-danger);
    background-color: rgba(var(--bs-danger-rgb), 0.09);
}

.sysparam-checklist {
    background-color: var(--bs-tertiary-bg);
    border: 1px solid var(--bs-border-color);
}

.sysparam-preview-tab {
    background-color: var(--bs-body-bg);
    border: 1px solid var(--bs-border-color);
    color: var(--bs-body-color);
}

.sysparam-logo-preview {
    width: 2rem;
    height: 2rem;
}

.sysparam-logo-svg {
    width: 1.1rem;
    height: 1.1rem;
}

.sysparam-btn,
.sysparam-recovery-chip {
    transition:
        background-color 150ms cubic-bezier(0.16, 1, 0.3, 1),
        border-color 150ms cubic-bezier(0.16, 1, 0.3, 1),
        color 150ms cubic-bezier(0.16, 1, 0.3, 1),
        transform 150ms cubic-bezier(0.16, 1, 0.3, 1);
}

.sysparam-btn:focus-visible,
.sysparam-recovery-chip:focus-visible {
    outline: none;
    box-shadow: 0 0 0 var(--bs-focus-ring-width, 3px)
        var(--bs-focus-ring-color);
}

.sysparam-btn:active:not(:disabled),
.sysparam-recovery-chip:active:not(:disabled) {
    transform: scale(0.98);
}

.sysparam-btn-submit:disabled {
    opacity: 1;
    background-color: var(--bs-secondary-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-secondary-color);
    cursor: not-allowed;
}

@media (min-width: 992px) {
    .sysparam-inspector {
        position: sticky;
        top: 5rem;
    }
}

@media (prefers-reduced-motion: reduce) {
    .sysparam-input,
    .sysparam-btn,
    .sysparam-recovery-chip {
        transition: none;
    }

    .sysparam-btn:active:not(:disabled),
    .sysparam-recovery-chip:active:not(:disabled) {
        transform: none;
    }
}
</style>
