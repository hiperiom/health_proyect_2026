<script setup lang="ts">
import {
    Camera,
    Check,
    CheckCircle2,
    ClipboardList,
    Copy,
    CreditCard,
    FileText,
    FileUp,
    ScanText,
    SlidersHorizontal,
    Trash2,
    Upload,
} from '@lucide/vue';
import axios from 'axios';
import type { Component } from 'vue';
import { computed, onBeforeUnmount, reactive, ref } from 'vue';

export type OcrPresetKey = 'general' | 'cedula_ve' | 'orden_medica';

export interface OcrPresetOption {
    value: OcrPresetKey;
    label: string;
    description: string;
    badge: string;
    rulesSummary: string[];
}

export interface VenezuelanIdStructuredData {
    nacionalidad: string | null;
    cedula: string | null;
    cedula_formateada: string | null;
    apellidos: string | null;
    nombres: string | null;
    fecha_nacimiento: string | null;
    estado_civil: string | null;
}

export interface MedicalOrderStructuredData {
    cedulas: string[];
    fechas: string[];
    telefonos: string[];
}

interface OcrScanResponse {
    success: boolean;
    preset?: OcrPresetKey;
    texto: string;
    datos_estructurados?:
        | VenezuelanIdStructuredData
        | MedicalOrderStructuredData
        | null;
    message?: string;
}

const DEFAULT_PRESETS: OcrPresetOption[] = [
    {
        value: 'general',
        label: 'Documento general',
        description:
            'Extracción de texto libre en español para cualquier imagen o PDF.',
        badge: 'Texto libre',
        rulesSummary: [
            'Idioma Tesseract: Español (spa)',
            'Sin recorte de imagen',
            'Limpieza de saltos de línea',
        ],
    },
    {
        value: 'cedula_ve',
        label: 'Cédula de Identidad (V/E)',
        description:
            'Extrae únicamente Cédula (V/E máx. 8 dígitos), Apellidos, Nombres, Fecha de Nacimiento y Estado Civil.',
        badge: 'Estructurado · 6 campos',
        rulesSummary: [
            'Prefijo V o E (máx. 8 dígitos)',
            'Apellidos y Nombres en mayúsculas',
            'Fecha sobre F. NACIMIENTO (DD/MM/AA o DD/MM/AAAA)',
            'Estado civil junto a la fecha',
            'Filtro Imagick anti-escudo dorado',
        ],
    },
    {
        value: 'orden_medica',
        label: 'Orden / Informe Médico',
        description:
            'Mejora contraste de papel escaneado o PDF y detecta cédulas, fechas y teléfonos.',
        badge: 'Clínico · Realce',
        rulesSummary: [
            'Realce de contraste Imagick + PSM 6',
            'Detección de cédulas V/E',
            'Detección de fechas DD/MM/AAAA',
            'Detección de teléfonos',
        ],
    },
];

const PRESET_ICON_MAP: Record<OcrPresetKey, Component> = {
    general: FileText,
    cedula_ve: CreditCard,
    orden_medica: ClipboardList,
};

const props = withDefaults(
    defineProps<{
        presets?: OcrPresetOption[];
    }>(),
    {
        presets: () => [],
    },
);

const MAX_FILE_SIZE_BYTES = 10 * 1024 * 1024;
const ALLOWED_MIME_TYPES = new Set([
    'image/jpeg',
    'image/jpg',
    'image/png',
    'application/pdf',
]);
const ALLOWED_EXTENSIONS = new Set(['jpg', 'jpeg', 'png', 'pdf']);

const availablePresets = computed<OcrPresetOption[]>(() =>
    props.presets.length > 0 ? props.presets : DEFAULT_PRESETS,
);

const selectedPreset = ref<OcrPresetKey>('general');

const activePresetOption = computed<OcrPresetOption>(
    () =>
        availablePresets.value.find(
            (preset) => preset.value === selectedPreset.value,
        ) ?? availablePresets.value[0],
);

const fileInputRef = ref<HTMLInputElement | null>(null);
const cameraInputRef = ref<HTMLInputElement | null>(null);

const selectedFile = ref<File | null>(null);
const previewUrl = ref<string | null>(null);
const isDragging = ref(false);
const isProcessing = ref(false);
const errorMessage = ref<string | null>(null);
const extractedText = ref('');
const hasScanned = ref(false);
const lastScannedPreset = ref<OcrPresetKey>('general');
const copiedMode = ref<'text' | 'structured' | 'json' | null>(null);

const idCardForm = reactive({
    nacionalidad: '',
    cedula: '',
    apellidos: '',
    nombres: '',
    fecha_nacimiento: '',
    estado_civil: '',
});

const medicalOrderData = ref<MedicalOrderStructuredData | null>(null);

let copyFeedbackTimer: ReturnType<typeof setTimeout> | null = null;

const isImageFile = computed(() => {
    if (!selectedFile.value) {
        return false;
    }

    if (selectedFile.value.type.startsWith('image/')) {
        return true;
    }

    return ['jpg', 'jpeg', 'png'].includes(
        getFileExtension(selectedFile.value.name),
    );
});

const isPdfFile = computed(() => {
    if (!selectedFile.value) {
        return false;
    }

    return (
        selectedFile.value.type === 'application/pdf' ||
        getFileExtension(selectedFile.value.name) === 'pdf'
    );
});

const formattedFileSize = computed(() => {
    if (!selectedFile.value) {
        return '';
    }

    const bytes = selectedFile.value.size;

    if (bytes < 1024) {
        return `${bytes} B`;
    }

    if (bytes < 1024 * 1024) {
        return `${(bytes / 1024).toFixed(1)} KB`;
    }

    return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
});

const characterCount = computed(() => extractedText.value.length);

const wordCount = computed(() => {
    const trimmed = extractedText.value.trim();

    return trimmed ? trimmed.split(/\s+/).length : 0;
});

const showIdCardResult = computed(
    () =>
        hasScanned.value &&
        lastScannedPreset.value === 'cedula_ve' &&
        (idCardForm.cedula !== '' ||
            idCardForm.apellidos !== '' ||
            idCardForm.nombres !== '' ||
            idCardForm.fecha_nacimiento !== '' ||
            idCardForm.estado_civil !== ''),
);

const showMedicalOrderHighlights = computed(
    () =>
        hasScanned.value &&
        lastScannedPreset.value === 'orden_medica' &&
        medicalOrderData.value !== null &&
        (medicalOrderData.value.cedulas.length > 0 ||
            medicalOrderData.value.fechas.length > 0 ||
            medicalOrderData.value.telefonos.length > 0),
);

function getFileExtension(filename: string): string {
    const parts = filename.toLowerCase().split('.');

    return parts.length > 1 ? (parts.pop() ?? '') : '';
}

function revokePreviewUrl(): void {
    if (previewUrl.value) {
        URL.revokeObjectURL(previewUrl.value);
        previewUrl.value = null;
    }
}

function selectPreset(presetValue: OcrPresetKey): void {
    if (isProcessing.value) {
        return;
    }

    selectedPreset.value = presetValue;
    errorMessage.value = null;
}

function selectFile(file: File | null): void {
    errorMessage.value = null;
    copiedMode.value = null;

    if (!file) {
        return;
    }

    const extension = getFileExtension(file.name);
    const hasValidType =
        (file.type !== '' && ALLOWED_MIME_TYPES.has(file.type)) ||
        ALLOWED_EXTENSIONS.has(extension);

    if (!hasValidType) {
        errorMessage.value =
            'Formato no soportado. Selecciona una imagen JPG, JPEG, PNG o un archivo PDF.';

        return;
    }

    if (file.size > MAX_FILE_SIZE_BYTES) {
        errorMessage.value =
            'El archivo supera el límite máximo de 10 MB permitido para OCR.';

        return;
    }

    revokePreviewUrl();
    selectedFile.value = file;

    if (
        file.type.startsWith('image/') ||
        ['jpg', 'jpeg', 'png'].includes(extension)
    ) {
        previewUrl.value = URL.createObjectURL(file);
    }
}

function handleFileInputChange(event: Event): void {
    const target = event.target as HTMLInputElement | null;
    const file = target?.files?.[0] ?? null;
    selectFile(file);

    if (target) {
        target.value = '';
    }
}

function handleDragOver(): void {
    if (!isProcessing.value) {
        isDragging.value = true;
    }
}

function handleDragLeave(): void {
    isDragging.value = false;
}

function handleDrop(event: DragEvent): void {
    isDragging.value = false;

    if (isProcessing.value) {
        return;
    }

    selectFile(event.dataTransfer?.files?.[0] ?? null);
}

function resetStructuredResults(): void {
    idCardForm.nacionalidad = '';
    idCardForm.cedula = '';
    idCardForm.apellidos = '';
    idCardForm.nombres = '';
    idCardForm.fecha_nacimiento = '';
    idCardForm.estado_civil = '';
    medicalOrderData.value = null;
}

function clearSelectedFile(): void {
    revokePreviewUrl();
    selectedFile.value = null;
    errorMessage.value = null;
}

function clearExtractedText(): void {
    extractedText.value = '';
    hasScanned.value = false;
    copiedMode.value = null;
    resetStructuredResults();
}

function resolveCsrfToken(): string {
    if (typeof document === 'undefined') {
        return '';
    }

    return (
        document
            .querySelector('meta[name="csrf-token"]')
            ?.getAttribute('content') ?? ''
    );
}

async function scanDocument(): Promise<void> {
    if (!selectedFile.value || isProcessing.value) {
        return;
    }

    isProcessing.value = true;
    errorMessage.value = null;
    copiedMode.value = null;
    resetStructuredResults();

    const formData = new FormData();
    formData.append('documento', selectedFile.value);
    formData.append('preset', selectedPreset.value);

    const csrfToken = resolveCsrfToken();

    try {
        const response = await axios.post<OcrScanResponse>(
            '/api/ocr/escanear',
            formData,
            {
                headers: {
                    'Content-Type': 'multipart/form-data',
                    Accept: 'application/json',
                    ...(csrfToken ? { 'X-CSRF-TOKEN': csrfToken } : {}),
                },
                withCredentials: true,
            },
        );

        if (response.data.success) {
            const activeKey = response.data.preset ?? selectedPreset.value;
            lastScannedPreset.value = activeKey;
            extractedText.value = response.data.texto ?? '';
            hasScanned.value = true;

            if (
                activeKey === 'cedula_ve' &&
                response.data.datos_estructurados
            ) {
                const parsed = response.data
                    .datos_estructurados as VenezuelanIdStructuredData;
                idCardForm.nacionalidad = parsed.nacionalidad ?? '';
                idCardForm.cedula = parsed.cedula ?? '';
                idCardForm.apellidos = parsed.apellidos ?? '';
                idCardForm.nombres = parsed.nombres ?? '';
                idCardForm.fecha_nacimiento = parsed.fecha_nacimiento ?? '';
                idCardForm.estado_civil = parsed.estado_civil ?? '';
            } else if (
                activeKey === 'orden_medica' &&
                response.data.datos_estructurados
            ) {
                medicalOrderData.value = response.data
                    .datos_estructurados as MedicalOrderStructuredData;
            }
        } else {
            errorMessage.value =
                response.data.message ??
                'No fue posible extraer texto del documento enviado.';
        }
    } catch (error: unknown) {
        if (axios.isAxiosError(error)) {
            const validationErrors = error.response?.data?.errors as
                | Record<string, string[]>
                | undefined;

            errorMessage.value =
                validationErrors?.documento?.[0] ??
                validationErrors?.preset?.[0] ??
                error.response?.data?.message ??
                'Ocurrió un error al procesar el documento con OCR.';
        } else {
            errorMessage.value =
                'Ocurrió un error inesperado al comunicarse con el servidor.';
        }
    } finally {
        isProcessing.value = false;
    }
}

async function copyString(
    content: string,
    mode: 'text' | 'structured' | 'json',
): Promise<void> {
    if (!content) {
        return;
    }

    try {
        if (typeof navigator !== 'undefined' && navigator.clipboard) {
            await navigator.clipboard.writeText(content);
        } else if (typeof document !== 'undefined') {
            const textarea = document.createElement('textarea');
            textarea.value = content;
            textarea.style.position = 'fixed';
            textarea.style.opacity = '0';
            document.body.appendChild(textarea);
            textarea.select();
            document.execCommand('copy');
            document.body.removeChild(textarea);
        }

        copiedMode.value = mode;

        if (copyFeedbackTimer) {
            clearTimeout(copyFeedbackTimer);
        }

        copyFeedbackTimer = setTimeout(() => {
            copiedMode.value = null;
        }, 2500);
    } catch {
        errorMessage.value =
            'No se pudo copiar automáticamente al portapapeles. Puedes copiar el texto manualmente.';
    }
}

async function copyExtractedText(): Promise<void> {
    await copyString(extractedText.value, 'text');
}

async function copyIdCardSummary(): Promise<void> {
    const idCombined =
        idCardForm.nacionalidad && idCardForm.cedula
            ? `${idCardForm.nacionalidad}-${idCardForm.cedula}`
            : idCardForm.cedula;
    const summary = [
        idCombined ? `Cédula: ${idCombined}` : '',
        idCardForm.apellidos ? `Apellidos: ${idCardForm.apellidos}` : '',
        idCardForm.nombres ? `Nombres: ${idCardForm.nombres}` : '',
        idCardForm.fecha_nacimiento
            ? `Fecha de nacimiento: ${idCardForm.fecha_nacimiento}`
            : '',
        idCardForm.estado_civil
            ? `Estado civil: ${idCardForm.estado_civil}`
            : '',
    ]
        .filter(Boolean)
        .join('\n');

    await copyString(summary, 'structured');
}

async function copyIdCardJson(): Promise<void> {
    const payload = {
        nacionalidad: idCardForm.nacionalidad || null,
        cedula: idCardForm.cedula || null,
        apellidos: idCardForm.apellidos || null,
        nombres: idCardForm.nombres || null,
        fecha_nacimiento: idCardForm.fecha_nacimiento || null,
        estado_civil: idCardForm.estado_civil || null,
    };

    await copyString(JSON.stringify(payload, null, 2), 'json');
}

onBeforeUnmount(() => {
    revokePreviewUrl();

    if (copyFeedbackTimer) {
        clearTimeout(copyFeedbackTimer);
    }
});
</script>

<template>
    <div class="d-flex flex-column gap-4">
        <!-- Sección: Configuraciones preestablecidas -->
        <section
            aria-labelledby="ocr-presets-heading"
            class="card clinic-glass-surface"
        >
            <div
                class="card-header bg-transparent border-bottom border-secondary-subtle px-4 py-3 d-flex flex-wrap align-items-center justify-content-between gap-2"
            >
                <div class="d-flex align-items-center gap-2">
                    <SlidersHorizontal
                        :size="18"
                        class="text-primary flex-shrink-0"
                        aria-hidden="true"
                    />
                    <div>
                        <h2
                            id="ocr-presets-heading"
                            class="clinic-text-title fw-semibold text-body mb-0"
                        >
                            Configuraciones preestablecidas
                        </h2>
                        <p class="clinic-text-xs text-body-secondary mb-0">
                            Selecciona un perfil de extracción optimizado antes
                            de escanear tu documento.
                        </p>
                    </div>
                </div>

                <span
                    class="badge rounded-pill bg-primary-subtle text-primary-emphasis border border-primary-subtle"
                >
                    Perfil activo: {{ activePresetOption.label }}
                </span>
            </div>

            <div class="card-body p-4 d-flex flex-column gap-3">
                <div
                    class="row g-3"
                    role="radiogroup"
                    aria-label="Configuraciones preestablecidas de OCR"
                >
                    <div
                        v-for="preset in availablePresets"
                        :key="preset.value"
                        class="col-12 col-md-4"
                    >
                        <button
                            :id="`ocr-preset-${preset.value}`"
                            type="button"
                            role="radio"
                            :aria-checked="selectedPreset === preset.value"
                            :disabled="isProcessing"
                            class="ocr-preset-card w-100 h-100 text-start rounded-3 p-3 d-flex flex-column gap-2"
                            :class="{
                                'is-selected': selectedPreset === preset.value,
                            }"
                            @click="selectPreset(preset.value)"
                        >
                            <div
                                class="d-flex align-items-center justify-content-between gap-2"
                            >
                                <span
                                    class="ocr-preset-icon d-inline-flex align-items-center justify-content-center rounded-3"
                                    :class="
                                        selectedPreset === preset.value
                                            ? 'bg-primary text-white'
                                            : 'bg-primary-subtle text-primary-emphasis'
                                    "
                                    aria-hidden="true"
                                >
                                    <component
                                        :is="PRESET_ICON_MAP[preset.value]"
                                        :size="18"
                                    />
                                </span>

                                <span
                                    class="badge rounded-pill clinic-text-xs"
                                    :class="
                                        selectedPreset === preset.value
                                            ? 'bg-primary-subtle text-primary-emphasis border border-primary-subtle'
                                            : 'bg-secondary-subtle text-body-secondary'
                                    "
                                >
                                    {{ preset.badge }}
                                </span>
                            </div>

                            <div class="min-w-0">
                                <div
                                    class="clinic-text-sm fw-semibold text-body d-flex align-items-center justify-content-between gap-2"
                                >
                                    <span>{{ preset.label }}</span>
                                    <CheckCircle2
                                        v-if="selectedPreset === preset.value"
                                        :size="16"
                                        class="text-primary flex-shrink-0"
                                        aria-hidden="true"
                                    />
                                </div>
                                <p
                                    class="clinic-text-xs text-body-secondary mb-0 mt-1"
                                >
                                    {{ preset.description }}
                                </p>
                            </div>
                        </button>
                    </div>
                </div>

                <!-- Reglas activas de la configuración seleccionada -->
                <div
                    class="rounded-3 clinic-glass-subtle px-3 py-2 d-flex flex-wrap align-items-center gap-2"
                >
                    <span
                        class="clinic-text-xs fw-semibold text-body-secondary me-1"
                    >
                        Reglas activas:
                    </span>
                    <span
                        v-for="rule in activePresetOption.rulesSummary"
                        :key="rule"
                        class="badge rounded-pill bg-body border border-secondary-subtle text-body-secondary fw-normal"
                    >
                        {{ rule }}
                    </span>
                </div>
            </div>
        </section>

        <!-- Cuerpo principal: Carga/Vista previa y Resultados -->
        <div class="row g-4 align-items-stretch">
            <div class="col-12 col-lg-5">
                <article
                    class="card clinic-glass-surface h-100 d-flex flex-column"
                >
                    <div
                        class="card-header bg-transparent border-bottom border-secondary-subtle px-4 py-3 d-flex align-items-center justify-content-between gap-2"
                    >
                        <div class="d-flex align-items-center gap-2">
                            <Upload
                                :size="18"
                                class="text-primary flex-shrink-0"
                                aria-hidden="true"
                            />
                            <h2
                                class="clinic-text-title fw-semibold text-body mb-0"
                            >
                                Documento a escanear
                            </h2>
                        </div>
                        <span
                            class="badge rounded-pill bg-secondary-subtle text-body-secondary clinic-tabular"
                        >
                            Máx. 10 MB
                        </span>
                    </div>

                    <div class="card-body p-4 d-flex flex-column gap-3">
                        <input
                            id="ocr-file-input"
                            ref="fileInputRef"
                            type="file"
                            name="documento"
                            accept="image/jpeg,image/png,application/pdf"
                            class="d-none"
                            @change="handleFileInputChange"
                        />
                        <input
                            id="ocr-camera-input"
                            ref="cameraInputRef"
                            type="file"
                            name="documento_camara"
                            accept="image/*"
                            capture="environment"
                            class="d-none"
                            @change="handleFileInputChange"
                        />

                        <div
                            class="ocr-dropzone rounded-3 p-4 text-center d-flex flex-column align-items-center justify-content-center gap-2"
                            :class="{ 'is-dragging': isDragging }"
                            @dragover.prevent="handleDragOver"
                            @dragleave.prevent="handleDragLeave"
                            @drop.prevent="handleDrop"
                        >
                            <span
                                class="ocr-dropzone-icon d-inline-flex align-items-center justify-content-center rounded-circle bg-primary-subtle text-primary-emphasis"
                                aria-hidden="true"
                            >
                                <FileUp :size="22" />
                            </span>
                            <div class="clinic-text-sm fw-semibold text-body">
                                Arrastra una imagen o PDF aquí
                            </div>
                            <p class="clinic-text-xs text-body-secondary mb-2">
                                Formatos aceptados: JPG, JPEG, PNG o PDF (hasta
                                10 MB).
                            </p>

                            <div
                                class="d-flex flex-wrap justify-content-center gap-2"
                            >
                                <button
                                    id="ocr-select-file-btn"
                                    type="button"
                                    class="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-2"
                                    :disabled="isProcessing"
                                    @click="fileInputRef?.click()"
                                >
                                    <Upload :size="15" aria-hidden="true" />
                                    <span>Seleccionar archivo</span>
                                </button>

                                <button
                                    id="ocr-camera-btn"
                                    type="button"
                                    class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-2"
                                    :disabled="isProcessing"
                                    @click="cameraInputRef?.click()"
                                >
                                    <Camera :size="15" aria-hidden="true" />
                                    <span>Usar cámara trasera</span>
                                </button>
                            </div>
                        </div>

                        <div
                            v-if="selectedFile"
                            class="rounded-3 border border-secondary-subtle bg-body-tertiary p-3 d-flex flex-column gap-3"
                        >
                            <div
                                class="d-flex align-items-start justify-content-between gap-2"
                            >
                                <div class="min-w-0">
                                    <div
                                        class="clinic-text-sm fw-semibold text-body text-truncate"
                                    >
                                        {{ selectedFile.name }}
                                    </div>
                                    <div
                                        class="clinic-text-xs text-body-secondary clinic-tabular"
                                    >
                                        {{
                                            isPdfFile
                                                ? 'Documento PDF'
                                                : 'Imagen clínica'
                                        }}
                                        · {{ formattedFileSize }}
                                    </div>
                                </div>
                                <button
                                    type="button"
                                    class="btn btn-sm btn-outline-danger d-inline-flex align-items-center gap-1 flex-shrink-0"
                                    :disabled="isProcessing"
                                    aria-label="Quitar archivo seleccionado"
                                    @click="clearSelectedFile"
                                >
                                    <Trash2 :size="14" aria-hidden="true" />
                                    <span>Quitar</span>
                                </button>
                            </div>

                            <div
                                v-if="isImageFile && previewUrl"
                                class="ocr-preview-frame rounded-3 overflow-hidden border border-secondary-subtle bg-body text-center"
                            >
                                <img
                                    :src="previewUrl"
                                    :alt="`Vista previa de ${selectedFile.name}`"
                                    class="img-fluid ocr-preview-image"
                                />
                            </div>

                            <div
                                v-else-if="isPdfFile"
                                class="rounded-3 border border-secondary-subtle bg-body p-3 d-flex align-items-center gap-3"
                            >
                                <span
                                    class="ocr-pdf-badge d-inline-flex align-items-center justify-content-center rounded-3 bg-warning-subtle text-warning-emphasis flex-shrink-0"
                                    aria-hidden="true"
                                >
                                    <FileText :size="20" />
                                </span>
                                <div class="min-w-0">
                                    <div
                                        class="clinic-text-sm fw-semibold text-body"
                                    >
                                        PDF listo para conversión y OCR
                                    </div>
                                    <div
                                        class="clinic-text-xs text-body-secondary"
                                    >
                                        Cada página se convertirá temporalmente
                                        a imagen en el servidor y se eliminará
                                        al finalizar.
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div
                            v-if="errorMessage"
                            class="alert alert-danger clinic-text-sm mb-0"
                            role="alert"
                        >
                            {{ errorMessage }}
                        </div>

                        <div class="mt-auto pt-2">
                            <button
                                id="ocr-scan-submit-btn"
                                type="button"
                                class="btn btn-primary w-100 d-inline-flex align-items-center justify-content-center gap-2 fw-semibold py-2"
                                :disabled="!selectedFile || isProcessing"
                                @click="scanDocument"
                            >
                                <span
                                    v-if="isProcessing"
                                    class="spinner-border spinner-border-sm"
                                    role="status"
                                    aria-hidden="true"
                                />
                                <ScanText
                                    v-else
                                    :size="17"
                                    aria-hidden="true"
                                />
                                <span>{{
                                    isProcessing
                                        ? 'Procesando con OCR...'
                                        : `Escanear (${activePresetOption.label})`
                                }}</span>
                            </button>
                        </div>
                    </div>
                </article>
            </div>

            <div class="col-12 col-lg-7">
                <article
                    class="card clinic-glass-surface h-100 d-flex flex-column"
                >
                    <div
                        class="card-header bg-transparent border-bottom border-secondary-subtle px-4 py-3 d-flex flex-wrap align-items-center justify-content-between gap-2"
                    >
                        <div class="d-flex align-items-center gap-2">
                            <ScanText
                                :size="18"
                                class="text-primary flex-shrink-0"
                                aria-hidden="true"
                            />
                            <h2
                                class="clinic-text-title fw-semibold text-body mb-0"
                            >
                                Texto y datos extraídos
                            </h2>
                        </div>

                        <div class="d-flex align-items-center gap-2">
                            <button
                                v-if="extractedText"
                                id="ocr-clear-text-btn"
                                type="button"
                                class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1"
                                :disabled="isProcessing"
                                @click="clearExtractedText"
                            >
                                <Trash2 :size="14" aria-hidden="true" />
                                <span>Limpiar</span>
                            </button>

                            <button
                                id="ocr-copy-text-btn"
                                type="button"
                                class="btn btn-sm d-inline-flex align-items-center gap-1"
                                :class="
                                    copiedMode === 'text'
                                        ? 'btn-success'
                                        : 'btn-outline-primary'
                                "
                                :disabled="!extractedText || isProcessing"
                                @click="copyExtractedText"
                            >
                                <Check
                                    v-if="copiedMode === 'text'"
                                    :size="14"
                                    aria-hidden="true"
                                />
                                <Copy v-else :size="14" aria-hidden="true" />
                                <span>{{
                                    copiedMode === 'text'
                                        ? '¡Copiado!'
                                        : 'Copiar texto'
                                }}</span>
                            </button>
                        </div>
                    </div>

                    <div class="card-body p-4 d-flex flex-column gap-3">
                        <div
                            v-if="hasScanned && !extractedText && !isProcessing"
                            class="alert alert-warning clinic-text-sm mb-0"
                            role="status"
                        >
                            El escaneo finalizó, pero Tesseract no detectó texto
                            legible en el documento enviado. Puedes intentar con
                            una foto más nítida e iluminada.
                        </div>

                        <!-- Panel estructurado: Cédula de Identidad (V/E) -->
                        <div
                            v-if="showIdCardResult"
                            class="rounded-3 border border-primary-subtle bg-primary-subtle p-3 d-flex flex-column gap-3"
                        >
                            <div
                                class="d-flex flex-wrap align-items-center justify-content-between gap-2"
                            >
                                <div class="d-flex align-items-center gap-2">
                                    <CreditCard
                                        :size="16"
                                        class="text-primary-emphasis"
                                        aria-hidden="true"
                                    />
                                    <span
                                        class="clinic-text-sm fw-semibold text-primary-emphasis"
                                    >
                                        Datos capturados — Cédula V/E
                                    </span>
                                </div>

                                <div class="d-flex align-items-center gap-2">
                                    <button
                                        id="ocr-copy-id-summary-btn"
                                        type="button"
                                        class="btn btn-sm"
                                        :class="
                                            copiedMode === 'structured'
                                                ? 'btn-success'
                                                : 'btn-primary'
                                        "
                                        @click="copyIdCardSummary"
                                    >
                                        {{
                                            copiedMode === 'structured'
                                                ? '¡Ficha copiada!'
                                                : 'Copiar ficha'
                                        }}
                                    </button>
                                    <button
                                        id="ocr-copy-id-json-btn"
                                        type="button"
                                        class="btn btn-sm"
                                        :class="
                                            copiedMode === 'json'
                                                ? 'btn-success'
                                                : 'btn-outline-secondary bg-body'
                                        "
                                        @click="copyIdCardJson"
                                    >
                                        {{
                                            copiedMode === 'json'
                                                ? '¡JSON copiado!'
                                                : 'Copiar JSON'
                                        }}
                                    </button>
                                </div>
                            </div>

                            <div class="row g-2">
                                <div class="col-4 col-sm-3">
                                    <label
                                        for="ocr-id-nationality"
                                        class="form-label clinic-text-xs fw-semibold text-body-secondary mb-1"
                                    >
                                        Nac.
                                    </label>
                                    <input
                                        id="ocr-id-nationality"
                                        v-model="idCardForm.nacionalidad"
                                        type="text"
                                        maxlength="1"
                                        class="form-control form-control-sm text-uppercase clinic-tabular"
                                    />
                                </div>
                                <div class="col-8 col-sm-9">
                                    <label
                                        for="ocr-id-number"
                                        class="form-label clinic-text-xs fw-semibold text-body-secondary mb-1"
                                    >
                                        Cédula (máx. 8 dígitos)
                                    </label>
                                    <input
                                        id="ocr-id-number"
                                        v-model="idCardForm.cedula"
                                        type="text"
                                        maxlength="8"
                                        class="form-control form-control-sm clinic-tabular"
                                    />
                                </div>
                                <div class="col-12 col-sm-6">
                                    <label
                                        for="ocr-id-surnames"
                                        class="form-label clinic-text-xs fw-semibold text-body-secondary mb-1"
                                    >
                                        Apellidos
                                    </label>
                                    <input
                                        id="ocr-id-surnames"
                                        v-model="idCardForm.apellidos"
                                        type="text"
                                        class="form-control form-control-sm"
                                    />
                                </div>
                                <div class="col-12 col-sm-6">
                                    <label
                                        for="ocr-id-names"
                                        class="form-label clinic-text-xs fw-semibold text-body-secondary mb-1"
                                    >
                                        Nombres
                                    </label>
                                    <input
                                        id="ocr-id-names"
                                        v-model="idCardForm.nombres"
                                        type="text"
                                        class="form-control form-control-sm"
                                    />
                                </div>
                                <div class="col-12 col-sm-6">
                                    <label
                                        for="ocr-id-birthdate"
                                        class="form-label clinic-text-xs fw-semibold text-body-secondary mb-1"
                                    >
                                        Fecha de nacimiento (F. NACIMIENTO)
                                    </label>
                                    <input
                                        id="ocr-id-birthdate"
                                        v-model="idCardForm.fecha_nacimiento"
                                        type="text"
                                        class="form-control form-control-sm clinic-tabular"
                                    />
                                </div>
                                <div class="col-12 col-sm-6">
                                    <label
                                        for="ocr-id-civil-status"
                                        class="form-label clinic-text-xs fw-semibold text-body-secondary mb-1"
                                    >
                                        Estado civil
                                    </label>
                                    <input
                                        id="ocr-id-civil-status"
                                        v-model="idCardForm.estado_civil"
                                        type="text"
                                        class="form-control form-control-sm text-uppercase"
                                    />
                                </div>
                            </div>
                        </div>

                        <!-- Panel estructurado: Orden / Informe Médico -->
                        <div
                            v-else-if="showMedicalOrderHighlights && medicalOrderData"
                            class="rounded-3 border border-info-subtle bg-info-subtle p-3 d-flex flex-column gap-2"
                        >
                            <div
                                class="clinic-text-xs fw-semibold text-info-emphasis"
                            >
                                Identificadores detectados automáticamente
                            </div>
                            <div class="d-flex flex-wrap gap-2">
                                <span
                                    v-for="docId in medicalOrderData.cedulas"
                                    :key="`id-${docId}`"
                                    class="badge rounded-pill bg-body text-body border border-secondary-subtle clinic-tabular"
                                >
                                    CI: {{ docId }}
                                </span>
                                <span
                                    v-for="dateItem in medicalOrderData.fechas"
                                    :key="`date-${dateItem}`"
                                    class="badge rounded-pill bg-body text-body border border-secondary-subtle clinic-tabular"
                                >
                                    Fecha: {{ dateItem }}
                                </span>
                                <span
                                    v-for="phone in medicalOrderData.telefonos"
                                    :key="`tel-${phone}`"
                                    class="badge rounded-pill bg-body text-body border border-secondary-subtle clinic-tabular"
                                >
                                    Tel: {{ phone }}
                                </span>
                            </div>
                        </div>

                        <div class="d-flex flex-column flex-grow-1 gap-2">
                            <label
                                for="ocr-extracted-text"
                                class="form-label clinic-text-sm fw-medium text-body-secondary mb-0"
                            >
                                Resultado editable (Idioma: Español · spa)
                            </label>
                            <textarea
                                id="ocr-extracted-text"
                                v-model="extractedText"
                                name="extracted_text"
                                rows="10"
                                class="form-control ocr-result-textarea flex-grow-1"
                                placeholder="Aquí aparecerá el texto extraído del documento o PDF para que puedas revisarlo, corregirlo y copiarlo..."
                            />
                        </div>

                        <div
                            class="d-flex flex-wrap align-items-center justify-content-between gap-2 pt-2 border-top border-secondary-subtle clinic-text-xs text-body-secondary clinic-tabular"
                        >
                            <span>
                                {{ wordCount }}
                                {{ wordCount === 1 ? 'palabra' : 'palabras' }} ·
                                {{ characterCount }}
                                {{
                                    characterCount === 1
                                        ? 'carácter'
                                        : 'caracteres'
                                }}
                            </span>
                            <span>
                                Procesamiento temporal limpio en
                                <code>storage/app/temp_ocr</code>
                            </span>
                        </div>
                    </div>
                </article>
            </div>
        </div>
    </div>
</template>

<style scoped>
.ocr-preset-card {
    border: 1.5px solid var(--clinic-glass-surface-border);
    background-color: var(--clinic-glass-subtle-bg);
    cursor: pointer;
    transition:
        border-color var(--clinic-duration-fast) var(--clinic-ease-out),
        background-color var(--clinic-duration-fast) var(--clinic-ease-out),
        box-shadow var(--clinic-duration-fast) var(--clinic-ease-out);
}

.ocr-preset-card:hover:not(:disabled) {
    border-color: rgba(var(--bs-primary-rgb), 0.45);
    background-color: var(--bs-body-bg);
}

.ocr-preset-card.is-selected {
    border-color: var(--bs-primary);
    background-color: var(--bs-primary-bg-subtle);
    box-shadow: var(--clinic-shadow-xs);
}

.ocr-preset-card:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.ocr-preset-card:disabled {
    opacity: 0.65;
    cursor: not-allowed;
}

.ocr-preset-icon {
    width: 2.25rem;
    height: 2.25rem;
    flex-shrink: 0;
}

.ocr-dropzone {
    border: 2px dashed var(--bs-border-color);
    background-color: var(--clinic-glass-subtle-bg);
    transition:
        border-color var(--clinic-duration-fast) var(--clinic-ease-out),
        background-color var(--clinic-duration-fast) var(--clinic-ease-out);
}

.ocr-dropzone.is-dragging {
    border-color: var(--bs-primary);
    background-color: var(--bs-primary-bg-subtle);
}

.ocr-dropzone-icon {
    width: 3rem;
    height: 3rem;
}

.ocr-preview-frame {
    max-height: 20rem;
}

.ocr-preview-image {
    max-height: 20rem;
    width: auto;
    object-fit: contain;
}

.ocr-pdf-badge {
    width: 2.75rem;
    height: 2.75rem;
}

.ocr-result-textarea {
    min-height: 15rem;
    resize: vertical;
    line-height: 1.55;
}

@media (prefers-reduced-motion: reduce) {
    .ocr-preset-card,
    .ocr-dropzone {
        transition: none;
    }
}
</style>
