<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import {
    AlertTriangle,
    AppWindow,
    CalendarCheck2,
    CheckCircle2,
    Clock,
    FileUp,
    HardDrive,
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
const FILE_SIZE_PRESETS_MB = [2, 5, 10, 15, 20];
const STORAGE_QUOTA_PRESETS_MB = [50, 100, 250, 500, 1024];

const minFileSizeMb = computed<number>(
    () => props.parameters.min_appointment_max_file_size_mb ?? 1,
);
const maxFileSizeMb = computed<number>(
    () => props.parameters.max_appointment_max_file_size_mb ?? 20,
);
const minStorageQuotaMb = computed<number>(
    () => props.parameters.min_user_private_storage_quota_mb ?? 1,
);
const maxStorageQuotaMb = computed<number>(
    () => props.parameters.max_user_private_storage_quota_mb ?? 10240,
);

const form = useForm<{
    app_name: string;
    appointment_max_file_size_mb: string;
    user_private_storage_quota_mb: string;
    auto_confirm_appointments: boolean;
    no_show_penalty_enabled: boolean;
}>({
    app_name: props.parameters.app_name,
    appointment_max_file_size_mb: String(
        props.parameters.appointment_max_file_size_mb,
    ),
    user_private_storage_quota_mb: String(
        props.parameters.user_private_storage_quota_mb,
    ),
    auto_confirm_appointments: props.parameters.auto_confirm_appointments,
    no_show_penalty_enabled: props.parameters.no_show_penalty_enabled,
});

watch(
    () => [
        props.parameters.app_name,
        props.parameters.appointment_max_file_size_mb,
        props.parameters.user_private_storage_quota_mb,
        props.parameters.auto_confirm_appointments,
        props.parameters.no_show_penalty_enabled,
    ],
    ([
        nextName,
        nextMaxFileSize,
        nextStorageQuota,
        nextAutoConfirm,
        nextNoShowPenalty,
    ]) => {
        const nextSizeString = String(nextMaxFileSize);
        const nextQuotaString = String(nextStorageQuota);
        const nextAutoConfirmBool = Boolean(nextAutoConfirm);
        const nextNoShowPenaltyBool = Boolean(nextNoShowPenalty);
        form.defaults({
            app_name: String(nextName),
            appointment_max_file_size_mb: nextSizeString,
            user_private_storage_quota_mb: nextQuotaString,
            auto_confirm_appointments: nextAutoConfirmBool,
            no_show_penalty_enabled: nextNoShowPenaltyBool,
        });
        form.app_name = String(nextName);
        form.appointment_max_file_size_mb = nextSizeString;
        form.user_private_storage_quota_mb = nextQuotaString;
        form.auto_confirm_appointments = nextAutoConfirmBool;
        form.no_show_penalty_enabled = nextNoShowPenaltyBool;
        form.clearErrors();
    },
);

const normalizedInput = computed<string>(() =>
    form.app_name.replace(/\s+/g, ' ').trim(),
);

const characterCount = computed<number>(() => normalizedInput.value.length);

const normalizedFileSizeInput = computed<string>(() =>
    String(form.appointment_max_file_size_mb ?? '').trim(),
);

const parsedFileSizeMb = computed<number | null>(() => {
    const raw = normalizedFileSizeInput.value;

    if (!/^\d+$/.test(raw)) {
        return null;
    }

    return Number(raw);
});

const normalizedStorageQuotaInput = computed<string>(() =>
    String(form.user_private_storage_quota_mb ?? '').trim(),
);

const parsedStorageQuotaMb = computed<number | null>(() => {
    const raw = normalizedStorageQuotaInput.value;

    if (!/^\d+$/.test(raw)) {
        return null;
    }

    return Number(raw);
});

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

const fileSizeClientError = computed<string | null>(() => {
    const raw = normalizedFileSizeInput.value;

    if (raw === '') {
        return 'El peso máximo por archivo en Nueva Cita es obligatorio.';
    }

    if (!/^\d+$/.test(raw)) {
        return 'Ingresa un número entero válido en megabytes (MB).';
    }

    const numericValue = Number(raw);

    if (numericValue < minFileSizeMb.value) {
        return `El peso máximo por archivo debe ser de al menos ${minFileSizeMb.value} MB.`;
    }

    if (numericValue > maxFileSizeMb.value) {
        return `El peso máximo por archivo no puede superar los ${maxFileSizeMb.value} MB.`;
    }

    return null;
});

const storageQuotaClientError = computed<string | null>(() => {
    const raw = normalizedStorageQuotaInput.value;

    if (raw === '') {
        return 'La cuota máxima de almacenamiento privado por usuario es obligatoria.';
    }

    if (!/^\d+$/.test(raw)) {
        return 'Ingresa un número entero válido en megabytes (MB).';
    }

    const numericValue = Number(raw);

    if (numericValue < minStorageQuotaMb.value) {
        return `La cuota máxima debe ser de al menos ${minStorageQuotaMb.value} MB.`;
    }

    if (numericValue > maxStorageQuotaMb.value) {
        return `La cuota máxima no puede superar los ${maxStorageQuotaMb.value} MB.`;
    }

    return null;
});

const activeError = computed<string | null>(
    () => form.errors.app_name ?? clientValidationError.value,
);

const activeFileSizeError = computed<string | null>(
    () =>
        form.errors.appointment_max_file_size_mb ?? fileSizeClientError.value,
);

const activeStorageQuotaError = computed<string | null>(
    () =>
        form.errors.user_private_storage_quota_mb ??
        storageQuotaClientError.value,
);

const hasError = computed<boolean>(() => activeError.value !== null);
const hasFileSizeError = computed<boolean>(
    () => activeFileSizeError.value !== null,
);
const hasStorageQuotaError = computed<boolean>(
    () => activeStorageQuotaError.value !== null,
);

const isDirty = computed<boolean>(
    () =>
        normalizedInput.value !== props.parameters.app_name.trim() ||
        parsedFileSizeMb.value !== props.parameters.appointment_max_file_size_mb ||
        parsedStorageQuotaMb.value !==
            props.parameters.user_private_storage_quota_mb ||
        form.auto_confirm_appointments !==
            props.parameters.auto_confirm_appointments ||
        form.no_show_penalty_enabled !==
            props.parameters.no_show_penalty_enabled,
);

const canSubmit = computed<boolean>(
    () =>
        props.can.update &&
        !form.processing &&
        !hasError.value &&
        !hasFileSizeError.value &&
        !hasStorageQuotaError.value &&
        isDirty.value,
);

const previewAppName = computed<string>(() => {
    if (normalizedInput.value.length > 0) {
        return normalizedInput.value;
    }

    return props.parameters.app_name || props.parameters.default_app_name;
});

const previewMaxFileSizeMb = computed<number>(() => {
    if (parsedFileSizeMb.value !== null && !hasFileSizeError.value) {
        return parsedFileSizeMb.value;
    }

    return props.parameters.appointment_max_file_size_mb;
});

const previewMaxFileSizeKb = computed<number>(
    () => previewMaxFileSizeMb.value * 1024,
);

const previewStorageQuotaMb = computed<number>(() => {
    if (parsedStorageQuotaMb.value !== null && !hasStorageQuotaError.value) {
        return parsedStorageQuotaMb.value;
    }

    return props.parameters.user_private_storage_quota_mb;
});

const isUsingDefaultsInDraft = computed<boolean>(
    () =>
        normalizedInput.value === props.parameters.default_app_name &&
        parsedFileSizeMb.value ===
            props.parameters.default_appointment_max_file_size_mb &&
        parsedStorageQuotaMb.value ===
            props.parameters.default_user_private_storage_quota_mb &&
        form.auto_confirm_appointments ===
            props.parameters.default_auto_confirm_appointments &&
        form.no_show_penalty_enabled ===
            props.parameters.default_no_show_penalty_enabled,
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

function handleFileSizeInputChange(): void {
    if (form.errors.appointment_max_file_size_mb) {
        form.clearErrors('appointment_max_file_size_mb');
    }
}

function applyFileSizePreset(mb: number): void {
    form.appointment_max_file_size_mb = String(mb);
    form.clearErrors('appointment_max_file_size_mb');
}

function handleStorageQuotaInputChange(): void {
    if (form.errors.user_private_storage_quota_mb) {
        form.clearErrors('user_private_storage_quota_mb');
    }
}

function applyStorageQuotaPreset(mb: number): void {
    form.user_private_storage_quota_mb = String(mb);
    form.clearErrors('user_private_storage_quota_mb');
}

function restoreCurrentSavedAppName(): void {
    form.app_name = props.parameters.app_name;
    form.clearErrors('app_name');
}

function restoreCurrentSavedFileSize(): void {
    form.appointment_max_file_size_mb = String(
        props.parameters.appointment_max_file_size_mb,
    );
    form.clearErrors('appointment_max_file_size_mb');
}

function restoreCurrentSavedStorageQuota(): void {
    form.user_private_storage_quota_mb = String(
        props.parameters.user_private_storage_quota_mb,
    );
    form.clearErrors('user_private_storage_quota_mb');
}

function restoreCurrentSaved(): void {
    form.app_name = props.parameters.app_name;
    form.appointment_max_file_size_mb = String(
        props.parameters.appointment_max_file_size_mb,
    );
    form.user_private_storage_quota_mb = String(
        props.parameters.user_private_storage_quota_mb,
    );
    form.auto_confirm_appointments = props.parameters.auto_confirm_appointments;
    form.no_show_penalty_enabled = props.parameters.no_show_penalty_enabled;
    form.clearErrors();
}

function applyDefaultName(): void {
    form.app_name = props.parameters.default_app_name;
    form.clearErrors('app_name');
}

function applyDefaultFileSize(): void {
    form.appointment_max_file_size_mb = String(
        props.parameters.default_appointment_max_file_size_mb,
    );
    form.clearErrors('appointment_max_file_size_mb');
}

function applyDefaultStorageQuota(): void {
    form.user_private_storage_quota_mb = String(
        props.parameters.default_user_private_storage_quota_mb,
    );
    form.clearErrors('user_private_storage_quota_mb');
}

function applyDefaults(): void {
    form.app_name = props.parameters.default_app_name;
    form.appointment_max_file_size_mb = String(
        props.parameters.default_appointment_max_file_size_mb,
    );
    form.user_private_storage_quota_mb = String(
        props.parameters.default_user_private_storage_quota_mb,
    );
    form.auto_confirm_appointments =
        props.parameters.default_auto_confirm_appointments;
    form.no_show_penalty_enabled =
        props.parameters.default_no_show_penalty_enabled;
    form.clearErrors();
}

function submit(): void {
    if (
        !canSubmit.value ||
        parsedFileSizeMb.value === null ||
        parsedStorageQuotaMb.value === null
    ) {
        return;
    }

    const committedName = normalizedInput.value;
    const committedFileSize = parsedFileSizeMb.value;
    const committedStorageQuota = parsedStorageQuotaMb.value;
    const committedAutoConfirm = form.auto_confirm_appointments;
    const committedNoShowPenalty = form.no_show_penalty_enabled;

    form.transform(() => ({
        app_name: committedName,
        appointment_max_file_size_mb: committedFileSize,
        user_private_storage_quota_mb: committedStorageQuota,
        auto_confirm_appointments: committedAutoConfirm,
        no_show_penalty_enabled: committedNoShowPenalty,
    })).patch(update().url, {
        preserveScroll: true,
        onSuccess: () => {
            const committedSizeStr = String(committedFileSize);
            const committedQuotaStr = String(committedStorageQuota);
            form.defaults({
                app_name: committedName,
                appointment_max_file_size_mb: committedSizeStr,
                user_private_storage_quota_mb: committedQuotaStr,
                auto_confirm_appointments: committedAutoConfirm,
                no_show_penalty_enabled: committedNoShowPenalty,
            });
            form.app_name = committedName;
            form.appointment_max_file_size_mb = committedSizeStr;
            form.user_private_storage_quota_mb = committedQuotaStr;
            form.auto_confirm_appointments = committedAutoConfirm;
            form.no_show_penalty_enabled = committedNoShowPenalty;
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
                description="Administra la configuración global, identidad visual y límites operativos de la plataforma."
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
                                    Configuración general y citas
                                </h2>
                                <p
                                    class="clinic-text-xs text-body-secondary mb-0"
                                >
                                    Parámetros globales de identidad y adjuntos en
                                    creación de citas médicas
                                </p>
                            </div>
                        </div>
                        <span
                            class="badge text-bg-secondary bg-opacity-10 text-body-secondary border clinic-text-xs fw-medium"
                        >
                            Grupos: General · Citas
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

                        <!-- Parámetro 1: Identidad -->
                        <div class="mb-4">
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
                                                @click="restoreCurrentSavedAppName"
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
                        </div>

                        <!-- Parámetro 2: Carga de archivos en Nueva Cita -->
                        <div class="border-top pt-4 mb-3">
                            <div
                                class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3"
                            >
                                <div class="d-flex align-items-center gap-2">
                                    <span
                                        class="sysparam-icon-badge d-inline-flex align-items-center justify-content-center rounded-3"
                                        aria-hidden="true"
                                    >
                                        <FileUp :size="17" />
                                    </span>
                                    <div>
                                        <h3
                                            class="clinic-text-title fw-semibold mb-0 text-body"
                                        >
                                            Carga de archivos en Nueva Cita
                                        </h3>
                                        <p
                                            class="clinic-text-xs text-body-secondary mb-0"
                                        >
                                            Límite máximo por cada archivo PDF
                                            adjunto al solicitar una cita
                                        </p>
                                    </div>
                                </div>
                                <span
                                    class="badge text-bg-secondary bg-opacity-10 text-body-secondary border clinic-text-xs fw-medium"
                                >
                                    Grupo: Citas
                                </span>
                            </div>

                            <div
                                class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2"
                            >
                                <label
                                    for="system-appointment-max-file-size-mb"
                                    class="form-label fw-semibold clinic-text-base mb-0"
                                >
                                    Peso máximo por archivo
                                    <span class="text-danger" aria-hidden="true">*</span>
                                </label>
                                <span
                                    class="clinic-text-xs text-body-secondary tabular-nums"
                                >
                                    Rango permitido: {{ minFileSizeMb }} –
                                    {{ maxFileSizeMb }} MB ({{
                                        previewMaxFileSizeKb
                                    }}
                                    KB)
                                </span>
                            </div>

                            <div class="input-group input-group-lg">
                                <input
                                    id="system-appointment-max-file-size-mb"
                                    v-model="form.appointment_max_file_size_mb"
                                    type="number"
                                    name="appointment_max_file_size_mb"
                                    class="form-control sysparam-input tabular-nums"
                                    :class="{
                                        'sysparam-input-conflict':
                                            hasFileSizeError,
                                    }"
                                    :min="minFileSizeMb"
                                    :max="maxFileSizeMb"
                                    step="1"
                                    inputmode="numeric"
                                    :disabled="!can.update || form.processing"
                                    :aria-invalid="
                                        hasFileSizeError ? 'true' : 'false'
                                    "
                                    aria-describedby="system-appointment-max-file-size-help system-appointment-max-file-size-error"
                                    placeholder="Ej. 5"
                                    required
                                    @input="handleFileSizeInputChange"
                                />
                                <span
                                    class="input-group-text sysparam-input-unit fw-semibold"
                                >
                                    MB
                                </span>
                            </div>

                            <div
                                v-if="can.update"
                                class="d-flex flex-wrap align-items-center gap-2 mt-2"
                            >
                                <span class="clinic-text-xs text-body-secondary">
                                    Valores rápidos:
                                </span>
                                <button
                                    v-for="preset in FILE_SIZE_PRESETS_MB"
                                    :key="preset"
                                    type="button"
                                    class="btn btn-sm rounded-pill sysparam-recovery-chip tabular-nums"
                                    :class="
                                        parsedFileSizeMb === preset
                                            ? 'btn-primary'
                                            : 'btn-outline-secondary'
                                    "
                                    :disabled="form.processing"
                                    @click="applyFileSizePreset(preset)"
                                >
                                    {{ preset }} MB
                                </button>
                            </div>

                            <p
                                id="system-appointment-max-file-size-help"
                                class="form-text clinic-text-sm text-body-secondary mt-2 mb-0"
                            >
                                Aplica tanto en la validación del navegador como
                                en el servidor al adjuntar informes o exámenes
                                PDF en el módulo <strong>Nueva Cita</strong>.
                            </p>

                            <div
                                v-if="hasFileSizeError"
                                id="system-appointment-max-file-size-error"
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
                                            {{ activeFileSizeError }}
                                        </p>
                                        <div
                                            v-if="can.update"
                                            class="d-flex flex-wrap gap-2"
                                        >
                                            <button
                                                type="button"
                                                class="btn btn-sm btn-outline-danger rounded-pill sysparam-recovery-chip tabular-nums"
                                                @click="
                                                    restoreCurrentSavedFileSize
                                                "
                                            >
                                                Restaurar valor actual ({{
                                                    parameters.appointment_max_file_size_mb
                                                }}
                                                MB)
                                            </button>
                                            <button
                                                v-if="
                                                    parameters.default_appointment_max_file_size_mb !==
                                                    parameters.appointment_max_file_size_mb
                                                "
                                                type="button"
                                                class="btn btn-sm btn-outline-secondary rounded-pill sysparam-recovery-chip tabular-nums"
                                                @click="applyDefaultFileSize"
                                            >
                                                Usar predeterminado ({{
                                                    parameters.default_appointment_max_file_size_mb
                                                }}
                                                MB)
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="border-top pt-4 mt-4">
                            <div
                                class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3"
                            >
                                <div class="d-flex align-items-center gap-2">
                                    <span
                                        class="sysparam-icon-badge d-inline-flex align-items-center justify-content-center rounded-3"
                                        aria-hidden="true"
                                    >
                                        <HardDrive :size="17" />
                                    </span>
                                    <div>
                                        <h3
                                            class="clinic-text-title fw-semibold mb-0 text-body"
                                        >
                                            Almacenamiento privado por usuario
                                        </h3>
                                        <p
                                            class="clinic-text-xs text-body-secondary mb-0"
                                        >
                                            Cuota máxima acumulada de informes PDF
                                            privados por cada usuario
                                        </p>
                                    </div>
                                </div>
                                <span
                                    class="badge text-bg-secondary bg-opacity-10 text-body-secondary border clinic-text-xs fw-medium"
                                >
                                    Grupo: Almacenamiento
                                </span>
                            </div>

                            <div
                                class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2"
                            >
                                <label
                                    for="system-user-private-storage-quota-mb"
                                    class="form-label fw-semibold clinic-text-base mb-0"
                                >
                                    Cuota máxima por usuario
                                    <span class="text-danger" aria-hidden="true">*</span>
                                </label>
                                <span
                                    class="clinic-text-xs text-body-secondary tabular-nums"
                                >
                                    Rango permitido: {{ minStorageQuotaMb }} –
                                    {{ maxStorageQuotaMb }} MB
                                </span>
                            </div>

                            <div class="input-group input-group-lg">
                                <input
                                    id="system-user-private-storage-quota-mb"
                                    v-model="form.user_private_storage_quota_mb"
                                    type="number"
                                    name="user_private_storage_quota_mb"
                                    class="form-control sysparam-input tabular-nums"
                                    :class="{
                                        'sysparam-input-conflict':
                                            hasStorageQuotaError,
                                    }"
                                    :min="minStorageQuotaMb"
                                    :max="maxStorageQuotaMb"
                                    step="1"
                                    inputmode="numeric"
                                    :disabled="!can.update || form.processing"
                                    :aria-invalid="
                                        hasStorageQuotaError ? 'true' : 'false'
                                    "
                                    aria-describedby="system-user-private-storage-quota-help system-user-private-storage-quota-error"
                                    placeholder="Ej. 250"
                                    required
                                    @input="handleStorageQuotaInputChange"
                                />
                                <span
                                    class="input-group-text sysparam-input-unit fw-semibold"
                                >
                                    MB
                                </span>
                            </div>

                            <div
                                v-if="can.update"
                                class="d-flex flex-wrap align-items-center gap-2 mt-2"
                            >
                                <span class="clinic-text-xs text-body-secondary">
                                    Valores rápidos:
                                </span>
                                <button
                                    v-for="preset in STORAGE_QUOTA_PRESETS_MB"
                                    :key="preset"
                                    type="button"
                                    class="btn btn-sm rounded-pill sysparam-recovery-chip tabular-nums"
                                    :class="
                                        parsedStorageQuotaMb === preset
                                            ? 'btn-primary'
                                            : 'btn-outline-secondary'
                                    "
                                    :disabled="form.processing"
                                    @click="applyStorageQuotaPreset(preset)"
                                >
                                    {{ preset }} MB
                                </button>
                            </div>

                            <p
                                id="system-user-private-storage-quota-help"
                                class="form-text clinic-text-sm text-body-secondary mt-2 mb-0"
                            >
                                Si un usuario intenta subir un nuevo PDF en
                                <strong>Nueva Cita</strong> o
                                <strong>Mis Documentos</strong> que supere esta
                                cuota, la carga será bloqueada.
                            </p>

                            <div
                                v-if="hasStorageQuotaError"
                                id="system-user-private-storage-quota-error"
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
                                            {{ activeStorageQuotaError }}
                                        </p>
                                        <div
                                            v-if="can.update"
                                            class="d-flex flex-wrap gap-2"
                                        >
                                            <button
                                                type="button"
                                                class="btn btn-sm btn-outline-danger rounded-pill sysparam-recovery-chip tabular-nums"
                                                @click="
                                                    restoreCurrentSavedStorageQuota
                                                "
                                            >
                                                Restaurar valor actual ({{
                                                    parameters.user_private_storage_quota_mb
                                                }}
                                                MB)
                                            </button>
                                            <button
                                                v-if="
                                                    parameters.default_user_private_storage_quota_mb !==
                                                    parameters.user_private_storage_quota_mb
                                                "
                                                type="button"
                                                class="btn btn-sm btn-outline-secondary rounded-pill sysparam-recovery-chip tabular-nums"
                                                @click="
                                                    applyDefaultStorageQuota
                                                "
                                            >
                                                Usar predeterminado ({{
                                                    parameters.default_user_private_storage_quota_mb
                                                }}
                                                MB)
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="border-top pt-4 mt-4">
                            <div
                                class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3"
                            >
                                <div class="d-flex align-items-center gap-2">
                                    <span
                                        class="sysparam-icon-badge d-inline-flex align-items-center justify-content-center rounded-3"
                                        aria-hidden="true"
                                    >
                                        <CalendarCheck2 :size="17" />
                                    </span>
                                    <div>
                                        <h3
                                            class="clinic-text-title fw-semibold mb-0 text-body"
                                        >
                                            Reglas de citas y ausentismo
                                        </h3>
                                        <p
                                            class="clinic-text-xs text-body-secondary mb-0"
                                        >
                                            Controla la confirmación automática al
                                            agendar y la penalización por
                                            inasistencias consecutivas
                                        </p>
                                    </div>
                                </div>
                                <span
                                    class="badge text-bg-secondary bg-opacity-10 text-body-secondary border clinic-text-xs fw-medium"
                                >
                                    Grupo: Citas
                                </span>
                            </div>

                            <div class="d-flex flex-column gap-3">
                                <div
                                    class="clinic-glass-subtle rounded-3 p-3 border border-secondary-subtle d-flex align-items-start justify-content-between gap-3"
                                >
                                    <div>
                                        <label
                                            for="system-auto-confirm-appointments"
                                            class="form-label fw-semibold clinic-text-sm mb-1"
                                        >
                                            Confirmación automática de citas
                                        </label>
                                        <p
                                            class="clinic-text-xs text-body-secondary mb-0"
                                        >
                                            Si está activa, toda cita solicitada
                                            nace en estado
                                            <strong>Confirmada</strong>. Si se
                                            desactiva, inicia en
                                            <strong>Por confirmar</strong> hasta
                                            que personal asistencial,
                                            administración o el médico la
                                            valide.
                                        </p>
                                    </div>
                                    <div class="form-check form-switch m-0 pt-1">
                                        <input
                                            id="system-auto-confirm-appointments"
                                            v-model="
                                                form.auto_confirm_appointments
                                            "
                                            type="checkbox"
                                            role="switch"
                                            class="form-check-input"
                                            :disabled="
                                                !can.update || form.processing
                                            "
                                        />
                                    </div>
                                </div>

                                <div
                                    class="clinic-glass-subtle rounded-3 p-3 border border-secondary-subtle d-flex align-items-start justify-content-between gap-3"
                                >
                                    <div>
                                        <label
                                            for="system-no-show-penalty-enabled"
                                            class="form-label fw-semibold clinic-text-sm mb-1"
                                        >
                                            Penalización por 3 ausencias seguidas
                                        </label>
                                        <p
                                            class="clinic-text-xs text-body-secondary mb-0"
                                        >
                                            Si un paciente acumula 3 citas
                                            consecutivas en estado
                                            <strong>No asistió</strong>, se
                                            bloquea el agendamiento de nuevas
                                            citas durante 1 mes calendario.
                                        </p>
                                    </div>
                                    <div class="form-check form-switch m-0 pt-1">
                                        <input
                                            id="system-no-show-penalty-enabled"
                                            v-model="
                                                form.no_show_penalty_enabled
                                            "
                                            type="checkbox"
                                            role="switch"
                                            class="form-check-input"
                                            :disabled="
                                                !can.update || form.processing
                                            "
                                        />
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
                                    Nombre válido ({{ MIN_LENGTH }} a
                                    {{ MAX_LENGTH }} caracteres sin HTML)
                                </span>
                            </div>
                            <div class="d-flex align-items-center gap-2">
                                <CheckCircle2
                                    :size="16"
                                    :class="
                                        !hasFileSizeError
                                            ? 'text-success'
                                            : 'text-body-secondary'
                                    "
                                    aria-hidden="true"
                                />
                                <span class="clinic-text-sm tabular-nums">
                                    Peso máximo de archivo entero entre
                                    {{ minFileSizeMb }} y
                                    {{ maxFileSizeMb }} MB
                                </span>
                            </div>
                            <div class="d-flex align-items-center gap-2">
                                <CheckCircle2
                                    :size="16"
                                    :class="
                                        !hasStorageQuotaError
                                            ? 'text-success'
                                            : 'text-body-secondary'
                                    "
                                    aria-hidden="true"
                                />
                                <span class="clinic-text-sm tabular-nums">
                                    Cuota de almacenamiento privado entre
                                    {{ minStorageQuotaMb }} y
                                    {{ maxStorageQuotaMb }} MB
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
                                            ? 'Cambios listos para aplicarse en toda la plataforma'
                                            : 'Los parámetros coinciden con los valores guardados'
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
                                        isUsingDefaultsInDraft
                                    "
                                    @click="applyDefaults"
                                >
                                    <RotateCcw :size="15" aria-hidden="true" />
                                    <span>Restaurar predeterminados</span>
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

                        <div class="clinic-glass-subtle rounded-3 p-3">
                            <div
                                class="d-flex align-items-center gap-2 clinic-text-xs text-body-secondary mb-2"
                            >
                                <FileUp :size="14" aria-hidden="true" />
                                <span>Indicador en Nueva Cita</span>
                            </div>
                            <div
                                class="sysparam-preview-tab rounded-2 px-3 py-2 clinic-text-xs fw-medium tabular-nums"
                            >
                                Formato .pdf · Máx.
                                {{ previewMaxFileSizeMb }} MB por archivo
                            </div>
                        </div>

                        <div class="clinic-glass-subtle rounded-3 p-3">
                            <div
                                class="d-flex align-items-center gap-2 clinic-text-xs text-body-secondary mb-2"
                            >
                                <HardDrive :size="14" aria-hidden="true" />
                                <span>Cuota privada por usuario</span>
                            </div>
                            <div
                                class="sysparam-preview-tab rounded-2 px-3 py-2 clinic-text-xs fw-medium tabular-nums"
                            >
                                Almacenamiento privado máx.:
                                {{ previewStorageQuotaMb }} MB
                            </div>
                        </div>

                        <div class="clinic-glass-subtle rounded-3 p-3">
                            <div
                                class="d-flex align-items-center gap-2 clinic-text-xs text-body-secondary mb-2"
                            >
                                <CalendarCheck2 :size="14" aria-hidden="true" />
                                <span>Ciclo inicial de citas</span>
                            </div>
                            <div
                                class="sysparam-preview-tab rounded-2 px-3 py-2 clinic-text-xs fw-medium"
                            >
                                {{
                                    form.auto_confirm_appointments
                                        ? 'Confirmación automática: Confirmada'
                                        : 'Validación manual: Por confirmar'
                                }}
                                ·
                                {{
                                    form.no_show_penalty_enabled
                                        ? 'Penalización 3 ausencias: Activa'
                                        : 'Penalización: Desactivada'
                                }}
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
                                    Nombre activo guardado
                                </dt>
                                <dd
                                    class="clinic-text-base fw-semibold text-body mb-0"
                                >
                                    {{ parameters.app_name }}
                                </dd>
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
                                                : `Entorno (${parameters.default_app_name})`
                                        }}
                                    </span>
                                </dd>
                            </div>

                            <div class="border-top pt-3">
                                <dt
                                    class="clinic-text-xs text-body-secondary fw-medium"
                                >
                                    Peso máximo por archivo (Nueva Cita)
                                </dt>
                                <dd
                                    class="clinic-text-base fw-semibold text-body mb-0 tabular-nums"
                                >
                                    {{
                                        parameters.appointment_max_file_size_mb
                                    }}
                                    MB
                                </dd>
                                <dd class="mb-0 mt-1">
                                    <span
                                        class="badge rounded-pill clinic-text-xs tabular-nums"
                                        :class="
                                            parameters.is_custom_appointment_max_file_size_mb
                                                ? 'text-bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25'
                                                : 'text-bg-secondary bg-opacity-10 text-body-secondary border'
                                        "
                                    >
                                        {{
                                            parameters.is_custom_appointment_max_file_size_mb
                                                ? 'Base de datos (personalizado)'
                                                : `Predeterminado (${parameters.default_appointment_max_file_size_mb} MB)`
                                        }}
                                    </span>
                                </dd>
                            </div>

                            <div class="border-top pt-3">
                                <dt
                                    class="clinic-text-xs text-body-secondary fw-medium"
                                >
                                    Cuota máxima de almacenamiento privado
                                </dt>
                                <dd
                                    class="clinic-text-base fw-semibold text-body mb-0 tabular-nums"
                                >
                                    {{
                                        parameters.user_private_storage_quota_mb
                                    }}
                                    MB
                                </dd>
                                <dd class="mb-0 mt-1">
                                    <span
                                        class="badge rounded-pill clinic-text-xs tabular-nums"
                                        :class="
                                            parameters.is_custom_user_private_storage_quota_mb
                                                ? 'text-bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25'
                                                : 'text-bg-secondary bg-opacity-10 text-body-secondary border'
                                        "
                                    >
                                        {{
                                            parameters.is_custom_user_private_storage_quota_mb
                                                ? 'Base de datos (personalizado)'
                                                : `Predeterminado (${parameters.default_user_private_storage_quota_mb} MB)`
                                        }}
                                    </span>
                                </dd>
                            </div>

                            <div class="border-top pt-3">
                                <dt
                                    class="clinic-text-xs text-body-secondary fw-medium"
                                >
                                    Confirmación y ausentismo en citas
                                </dt>
                                <dd
                                    class="clinic-text-sm fw-semibold text-body mb-0"
                                >
                                    {{
                                        parameters.auto_confirm_appointments
                                            ? 'Confirmación automática activa'
                                            : 'Confirmación manual (Por confirmar)'
                                    }}
                                </dd>
                                <dd
                                    class="clinic-text-xs text-body-secondary mb-0 mt-1"
                                >
                                    Penalización 3 ausencias:
                                    <strong>
                                        {{
                                            parameters.no_show_penalty_enabled
                                                ? 'Habilitada (1 mes)'
                                                : 'Desactivada'
                                        }}
                                    </strong>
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

.sysparam-input-unit {
    background-color: var(--bs-tertiary-bg);
    border-color: var(--clinic-input-border);
    color: var(--bs-body-color);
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
