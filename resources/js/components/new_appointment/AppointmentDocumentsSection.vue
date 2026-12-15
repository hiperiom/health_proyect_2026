<script setup lang="ts">
import {
    AlertCircle,
    Calendar,
    FileText,
    FileUp,
    Trash2,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import { toast } from 'vue-sonner';
import type { AppointmentDocumentDraft } from '@/types/new_appointment';

const MAX_DOCUMENTS = 3;
const DEFAULT_MAX_FILE_SIZE_MB = 5;

const props = withDefaults(
    defineProps<{
        modelValue: AppointmentDocumentDraft[];
        today: string;
        validationErrors: Record<string, string>;
        disabled?: boolean;
        maxFileSizeMb?: number;
    }>(),
    {
        disabled: false,
        maxFileSizeMb: DEFAULT_MAX_FILE_SIZE_MB,
    },
);

const effectiveMaxFileSizeMb = computed<number>(() => {
    const candidate = Number(props.maxFileSizeMb);

    if (!Number.isFinite(candidate) || candidate < 1) {
        return DEFAULT_MAX_FILE_SIZE_MB;
    }

    return Math.floor(candidate);
});

const maxFileSizeBytes = computed<number>(
    () => effectiveMaxFileSizeMb.value * 1024 * 1024,
);

const emit = defineEmits<{
    'update:modelValue': [value: AppointmentDocumentDraft[]];
    clearError: [key: string];
}>();

const fileInputRef = ref<HTMLInputElement | null>(null);
const isDragOver = ref(false);
const localWarning = ref('');

const remainingSlots = computed(() =>
    Math.max(0, MAX_DOCUMENTS - props.modelValue.length),
);

const isLimitReached = computed(
    () => props.modelValue.length >= MAX_DOCUMENTS,
);

const generalDocumentsError = computed(
    () => props.validationErrors.documents ?? '',
);

function formatBytes(bytes: number): string {
    if (bytes < 1024) {
        return `${bytes} B`;
    }

    if (bytes < 1024 * 1024) {
        return `${(bytes / 1024).toFixed(1)} KB`;
    }

    return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
}

function isPdfFile(file: File): boolean {
    if (file.type === 'application/pdf') {
        return true;
    }

    return file.name.toLowerCase().endsWith('.pdf');
}

function buildDraftId(): string {
    if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
        return `doc-${crypto.randomUUID()}`;
    }

    return `doc-${Date.now()}-${Math.random().toString(36).slice(2, 8)}`;
}

function processFiles(fileList: FileList | null): void {
    if (!fileList || fileList.length === 0 || props.disabled) {
        return;
    }

    localWarning.value = '';
    const next = [...props.modelValue];
    const rejected: string[] = [];

    for (const file of Array.from(fileList)) {
        if (next.length >= MAX_DOCUMENTS) {
            rejected.push(
                `«${file.name}»: máximo ${MAX_DOCUMENTS} informes PDF por cita.`,
            );
            continue;
        }

        if (!isPdfFile(file)) {
            rejected.push(`«${file.name}»: solo se permiten archivos PDF.`);
            continue;
        }

        if (file.size <= 0 || file.size > maxFileSizeBytes.value) {
            rejected.push(
                `«${file.name}»: excede el límite permitido de ${effectiveMaxFileSizeMb.value} MB por archivo.`,
            );
            continue;
        }

        next.push({
            id: buildDraftId(),
            file,
            fileName: file.name,
            fileSize: file.size,
            description: '',
            documentDate: '',
        });
    }

    if (next.length !== props.modelValue.length) {
        emit('update:modelValue', next);
        emit('clearError', 'documents');
    }

    if (rejected.length > 0) {
        localWarning.value = rejected[0];
        toast.error('Archivo no admitido', {
            description: rejected.join(' '),
        });
    }

    if (fileInputRef.value) {
        fileInputRef.value.value = '';
    }
}

function openFilePicker(): void {
    if (props.disabled || isLimitReached.value) {
        return;
    }

    fileInputRef.value?.click();
}

function handleFileInputChange(event: Event): void {
    const target = event.target as HTMLInputElement | null;
    processFiles(target?.files ?? null);
}

function handleDragOver(event: DragEvent): void {
    if (props.disabled || isLimitReached.value) {
        return;
    }

    event.preventDefault();
    isDragOver.value = true;
}

function handleDragLeave(): void {
    isDragOver.value = false;
}

function handleDrop(event: DragEvent): void {
    isDragOver.value = false;

    if (props.disabled || isLimitReached.value) {
        return;
    }

    event.preventDefault();
    processFiles(event.dataTransfer?.files ?? null);
}

function updateDocumentField(
    index: number,
    field: 'description' | 'documentDate',
    value: string,
): void {
    const next = props.modelValue.map((item, idx) =>
        idx === index ? { ...item, [field]: value } : item,
    );

    emit('update:modelValue', next);

    if (field === 'description') {
        emit('clearError', `documents.${index}.description`);
    } else {
        emit('clearError', `documents.${index}.document_date`);
    }
}

function removeDocument(index: number): void {
    const next = props.modelValue.filter((_, idx) => idx !== index);
    localWarning.value = '';
    emit('update:modelValue', next);
    emit('clearError', 'documents');
    emit('clearError', `documents.${index}.description`);
    emit('clearError', `documents.${index}.document_date`);
    emit('clearError', `documents.${index}.file`);
}

function fieldError(index: number, key: 'description' | 'document_date' | 'file'): string {
    return props.validationErrors[`documents.${index}.${key}`] ?? '';
}
</script>

<template>
    <section
        id="step-documentos"
        class="card clinic-glass-surface new-appt-step-card overflow-hidden"
        :class="{
            'border-danger':
                Boolean(generalDocumentsError) ||
                modelValue.some(
                    (_, idx) =>
                        Boolean(fieldError(idx, 'description')) ||
                        Boolean(fieldError(idx, 'document_date')) ||
                        Boolean(fieldError(idx, 'file')),
                ),
        }"
        aria-labelledby="new-appointment-documents-heading"
    >
        <header
            class="new-appt-step-header d-flex align-items-center gap-2 border-bottom border-secondary-subtle"
        >
            <FileUp
                :size="18"
                class="text-primary flex-shrink-0"
                aria-hidden="true"
            />
            <h2
                id="new-appointment-documents-heading"
                class="clinic-text-title fw-semibold text-body mb-0"
            >
                Informes o Documentos PDF
            </h2>
            <span
                class="badge rounded-pill bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle clinic-text-xs"
            >
                Opcional
            </span>
            <span
                class="ms-auto clinic-text-xs fw-medium text-body-secondary clinic-tabular text-nowrap"
            >
                {{ modelValue.length }} / {{ MAX_DOCUMENTS }} informes
            </span>
        </header>

        <div class="new-appt-step-body d-flex flex-column gap-3">
            <p class="clinic-text-sm text-body-secondary mb-0">
                Adjunta hasta <strong class="text-body">3 informes en PDF</strong>
                (máximo
                <strong class="text-body">{{ effectiveMaxFileSizeMb }} MB</strong>
                por archivo) con su descripción y fecha. Podrás consultarlos luego
                desde <strong class="text-body">Mis documentos</strong> en el
                Dashboard de Pacientes.
            </p>

            <input
                ref="fileInputRef"
                id="new-appointment-documents-input"
                type="file"
                accept="application/pdf,.pdf"
                multiple
                class="visually-hidden"
                :disabled="disabled || isLimitReached"
                @change="handleFileInputChange"
            />

            <button
                type="button"
                class="doc-dropzone w-100 rounded-3 p-3 text-center d-flex flex-column align-items-center justify-content-center gap-2"
                :class="{
                    'is-drag-over': isDragOver,
                    'is-limit-reached': isLimitReached || disabled,
                }"
                :disabled="disabled || isLimitReached"
                :aria-disabled="disabled || isLimitReached"
                @click="openFilePicker"
                @dragover="handleDragOver"
                @dragleave="handleDragLeave"
                @drop="handleDrop"
            >
                <span
                    class="doc-dropzone-icon d-inline-flex align-items-center justify-content-center rounded-circle bg-primary-subtle text-primary-emphasis"
                    aria-hidden="true"
                >
                    <FileUp :size="20" />
                </span>
                <div class="d-flex flex-column gap-1">
                    <span class="clinic-text-sm fw-semibold text-body">
                        {{
                            isLimitReached
                                ? 'Límite máximo de 3 informes PDF alcanzado'
                                : 'Haz clic o arrastra aquí tus informes PDF'
                        }}
                    </span>
                    <span class="clinic-text-xs text-body-secondary clinic-tabular">
                        {{
                            isLimitReached
                                ? 'Elimina un informe para adjuntar otro distinto.'
                                : `Formato .pdf · Máx. ${effectiveMaxFileSizeMb} MB por archivo · Disponibles: ${remainingSlots}`
                        }}
                    </span>
                </div>
            </button>

            <div
                v-if="localWarning || generalDocumentsError"
                role="alert"
                class="alert bg-danger-subtle text-danger-emphasis border-danger-subtle d-flex align-items-center gap-2 mb-0 py-2 px-3 clinic-text-sm"
            >
                <AlertCircle
                    :size="16"
                    class="flex-shrink-0"
                    aria-hidden="true"
                />
                <span>{{ localWarning || generalDocumentsError }}</span>
            </div>

            <div
                v-if="modelValue.length > 0"
                class="d-flex flex-column gap-2"
            >
                <article
                    v-for="(doc, index) in modelValue"
                    :key="doc.id"
                    class="clinic-glass-subtle rounded-3 p-3 border border-secondary-subtle d-flex flex-column gap-3"
                >
                    <div
                        class="d-flex align-items-start justify-content-between gap-2"
                    >
                        <div class="d-flex align-items-center gap-2 min-w-0">
                            <span
                                class="doc-file-badge d-inline-flex align-items-center justify-content-center rounded-2 bg-danger-subtle text-danger-emphasis border border-danger-subtle flex-shrink-0"
                                aria-hidden="true"
                            >
                                <FileText :size="16" />
                            </span>
                            <div class="min-w-0">
                                <div
                                    class="clinic-text-sm fw-semibold text-body text-truncate"
                                >
                                    {{ doc.fileName }}
                                </div>
                                <div
                                    class="clinic-text-xs text-body-secondary clinic-tabular"
                                >
                                    PDF · {{ formatBytes(doc.fileSize) }} · Informe
                                    #{{ index + 1 }}
                                </div>
                            </div>
                        </div>

                        <button
                            type="button"
                            class="btn btn-sm btn-outline-danger d-inline-flex align-items-center gap-1 flex-shrink-0"
                            :aria-label="`Quitar informe ${doc.fileName}`"
                            :disabled="disabled"
                            @click="removeDocument(index)"
                        >
                            <Trash2 :size="14" aria-hidden="true" />
                            <span class="d-none d-sm-inline">Quitar</span>
                        </button>
                    </div>

                    <div class="row g-2">
                        <div class="col-12 col-md-8">
                            <label
                                :for="`appointment-doc-description-${index}`"
                                class="form-label clinic-text-xs fw-semibold text-body mb-1"
                            >
                                Descripción del informe
                                <span class="text-danger">*</span>
                            </label>
                            <input
                                :id="`appointment-doc-description-${index}`"
                                :value="doc.description"
                                type="text"
                                maxlength="255"
                                placeholder="Ej. Hematología completa, Ecocardiograma, Resonancia lumbar..."
                                class="form-control form-control-sm clinic-text-sm"
                                :class="{
                                    'is-invalid': Boolean(
                                        fieldError(index, 'description'),
                                    ),
                                }"
                                :disabled="disabled"
                                @input="
                                    updateDocumentField(
                                        index,
                                        'description',
                                        ($event.target as HTMLInputElement)
                                            .value,
                                    )
                                "
                            />
                            <p
                                v-if="fieldError(index, 'description')"
                                class="clinic-text-xs text-danger mt-1 mb-0"
                            >
                                {{ fieldError(index, 'description') }}
                            </p>
                        </div>

                        <div class="col-12 col-md-4">
                            <label
                                :for="`appointment-doc-date-${index}`"
                                class="form-label clinic-text-xs fw-semibold text-body mb-1 d-inline-flex align-items-center gap-1"
                            >
                                <Calendar :size="13" aria-hidden="true" />
                                <span>Fecha del informe</span>
                                <span class="text-danger">*</span>
                            </label>
                            <input
                                :id="`appointment-doc-date-${index}`"
                                :value="doc.documentDate"
                                type="date"
                                :max="today"
                                class="form-control form-control-sm clinic-text-sm clinic-tabular"
                                :class="{
                                    'is-invalid': Boolean(
                                        fieldError(index, 'document_date'),
                                    ),
                                }"
                                :disabled="disabled"
                                @input="
                                    updateDocumentField(
                                        index,
                                        'documentDate',
                                        ($event.target as HTMLInputElement)
                                            .value,
                                    )
                                "
                            />
                            <p
                                v-if="fieldError(index, 'document_date')"
                                class="clinic-text-xs text-danger mt-1 mb-0"
                            >
                                {{ fieldError(index, 'document_date') }}
                            </p>
                        </div>
                    </div>

                    <p
                        v-if="fieldError(index, 'file')"
                        class="clinic-text-xs text-danger mb-0"
                    >
                        {{ fieldError(index, 'file') }}
                    </p>
                </article>
            </div>
        </div>
    </section>
</template>

<style scoped>
.new-appt-step-card {
    scroll-margin-top: calc(var(--clinic-header-height, 3.5rem) + 1rem);
    scroll-margin-bottom: 6.5rem;
}

.new-appt-step-header {
    padding: 0.625rem 1rem;
    background-color: transparent;
}

.new-appt-step-body {
    padding: 0.85rem 1rem;
}

.doc-dropzone {
    border: 2px dashed var(--bs-border-color);
    background-color: var(--bs-tertiary-bg);
    color: var(--bs-body-color);
    cursor: pointer;
    transition:
        border-color var(--clinic-duration-fast, 150ms)
            var(--clinic-ease-out, cubic-bezier(0.16, 1, 0.3, 1)),
        background-color var(--clinic-duration-fast, 150ms)
            var(--clinic-ease-out, cubic-bezier(0.16, 1, 0.3, 1)),
        box-shadow var(--clinic-duration-fast, 150ms)
            var(--clinic-ease-out, cubic-bezier(0.16, 1, 0.3, 1));
}

.doc-dropzone:hover:not(:disabled),
.doc-dropzone.is-drag-over {
    border-color: var(--bs-primary);
    background-color: var(--bs-primary-bg-subtle);
}

.doc-dropzone:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.doc-dropzone:active:not(:disabled) {
    transform: scale(0.99);
}

.doc-dropzone.is-limit-reached,
.doc-dropzone:disabled {
    opacity: 1;
    background-color: var(--bs-secondary-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-secondary-color);
    cursor: not-allowed;
}

.doc-dropzone-icon {
    width: 2.5rem;
    height: 2.5rem;
}

.doc-file-badge {
    width: 2.15rem;
    height: 2.15rem;
}

@media (prefers-reduced-motion: reduce) {
    .doc-dropzone {
        transition: none;
    }

    .doc-dropzone:active:not(:disabled) {
        transform: none;
    }
}
</style>
