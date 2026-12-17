<script setup lang="ts">
import {
    AlertCircle,
    Calendar,
    Check,
    Clock,
    Eye,
    FileText,
    FileUp,
    FolderOpen,
    HardDrive,
    History,
    Search,
    Trash2,
    X,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import { toast } from 'vue-sonner';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    Sheet,
    SheetClose,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import type {
    AppointmentDocumentDraft,
    FreeStorageSpaceResponse,
    PatientHistoryDocumentOption,
    PatientOldestDocumentOption,
    PatientStorageQuota,
} from '@/types/new_appointment';

const MAX_DOCUMENTS = 3;
const DEFAULT_MAX_FILE_SIZE_MB = 5;

const props = withDefaults(
    defineProps<{
        modelValue: AppointmentDocumentDraft[];
        existingDocuments?: PatientHistoryDocumentOption[];
        today: string;
        validationErrors: Record<string, string>;
        disabled?: boolean;
        maxFileSizeMb?: number;
        storageQuota?: PatientStorageQuota | null;
        canFreeStorageSpace?: boolean;
        oldestDocuments?: PatientOldestDocumentOption[];
        freeStorageSpaceUrl?: string | null;
        beneficiaryUserId?: number | null;
    }>(),
    {
        existingDocuments: () => [],
        disabled: false,
        maxFileSizeMb: DEFAULT_MAX_FILE_SIZE_MB,
        storageQuota: null,
        canFreeStorageSpace: false,
        oldestDocuments: () => [],
        freeStorageSpaceUrl: null,
        beneficiaryUserId: null,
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
    storageFreed: [payload: FreeStorageSpaceResponse];
}>();

type PdfPreviewTarget = {
    title: string;
    fileName: string;
    documentDate: string | null;
    previewUrl: string;
};

const fileInputRef = ref<HTMLInputElement | null>(null);
const isDragOver = ref(false);
const localWarning = ref('');
const historySheetOpen = ref(false);
const historySearch = ref('');
const pdfPreviewOpen = ref(false);
const pdfPreviewTarget = ref<PdfPreviewTarget | null>(null);
const blockedByQuotaFiles = ref<File[]>([]);
const freeSpaceSheetOpen = ref(false);
const selectedFreeSpaceIds = ref<number[]>([]);
const isFreeingSpace = ref(false);
const freeSpaceError = ref('');

const queuedUploadBytes = computed<number>(() =>
    props.modelValue.reduce(
        (sum, item) =>
            item.source === 'upload' ? sum + Math.max(0, item.fileSize) : sum,
        0,
    ),
);

const blockedUploadBytes = computed<number>(() =>
    blockedByQuotaFiles.value.reduce(
        (sum, file) => sum + Math.max(0, file.size),
        0,
    ),
);

const projectedTotalUsedBytes = computed<number>(() => {
    if (!props.storageQuota) {
        return queuedUploadBytes.value + blockedUploadBytes.value;
    }

    return (
        props.storageQuota.usedBytes +
        queuedUploadBytes.value +
        blockedUploadBytes.value
    );
});

const storageProgressPercent = computed<number>(() => {
    if (!props.storageQuota || props.storageQuota.quotaBytes <= 0) {
        return 0;
    }

    return Math.min(
        100,
        Math.round(
            ((props.storageQuota.usedBytes + queuedUploadBytes.value) /
                props.storageQuota.quotaBytes) *
                100,
        ),
    );
});

const requiredBytesToFree = computed<number>(() => {
    if (!props.storageQuota) {
        return 0;
    }

    return Math.max(
        0,
        projectedTotalUsedBytes.value - props.storageQuota.quotaBytes,
    );
});

const isQuotaExceeded = computed<boolean>(() => {
    if (blockedByQuotaFiles.value.length > 0) {
        return true;
    }

    if (Boolean(props.validationErrors.storage_quota)) {
        return true;
    }

    if (!props.storageQuota) {
        return false;
    }

    return (
        props.storageQuota.usedBytes + queuedUploadBytes.value >
        props.storageQuota.quotaBytes
    );
});

const storageBarVariantClass = computed<string>(() => {
    if (isQuotaExceeded.value || storageProgressPercent.value >= 100) {
        return 'bg-danger';
    }

    if (storageProgressPercent.value >= 80) {
        return 'bg-warning';
    }

    return 'bg-primary';
});

const recommendedOldestDocs = computed<PatientOldestDocumentOption[]>(() => {
    if (requiredBytesToFree.value <= 0 || props.oldestDocuments.length === 0) {
        return [];
    }

    const picked: PatientOldestDocumentOption[] = [];
    let accumulated = 0;

    for (const doc of props.oldestDocuments) {
        picked.push(doc);
        accumulated += Math.max(0, doc.sizeBytes);

        if (accumulated >= requiredBytesToFree.value) {
            break;
        }
    }

    return picked;
});

const recommendedFreedBytes = computed<number>(() =>
    recommendedOldestDocs.value.reduce(
        (sum, doc) => sum + Math.max(0, doc.sizeBytes),
        0,
    ),
);

const selectedFreeSpaceBytes = computed<number>(() => {
    const selectedSet = new Set(selectedFreeSpaceIds.value);

    return props.oldestDocuments.reduce(
        (sum, doc) =>
            selectedSet.has(doc.id) ? sum + Math.max(0, doc.sizeBytes) : sum,
        0,
    );
});

const hasSelectedEnoughSpace = computed<boolean>(
    () =>
        requiredBytesToFree.value <= 0 ||
        selectedFreeSpaceBytes.value >= requiredBytesToFree.value,
);

const remainingSlots = computed(() =>
    Math.max(0, MAX_DOCUMENTS - props.modelValue.length),
);

const isLimitReached = computed(
    () => props.modelValue.length >= MAX_DOCUMENTS,
);

const selectedHistoryIds = computed<Set<number>>(() => {
    const ids = new Set<number>();

    for (const item of props.modelValue) {
        if (item.source === 'history' && typeof item.existingDocumentId === 'number') {
            ids.add(item.existingDocumentId);
        }
    }

    return ids;
});

const filteredHistoryDocuments = computed<PatientHistoryDocumentOption[]>(() => {
    const query = historySearch.value.trim().toLowerCase();

    if (query === '') {
        return props.existingDocuments;
    }

    return props.existingDocuments.filter((doc) => {
        const searchable = [
            doc.description,
            doc.originalName,
            doc.documentDate ?? '',
            doc.documentDateFormatted ?? '',
            doc.appointment?.code ?? '',
            doc.appointment?.specialtyName ?? '',
        ]
            .join(' ')
            .toLowerCase();

        return searchable.includes(query);
    });
});

const generalDocumentsError = computed(() => {
    if (props.validationErrors.documents) {
        return props.validationErrors.documents;
    }

    if (props.validationErrors.existing_document_ids) {
        return props.validationErrors.existing_document_ids;
    }

    const indexedHistoryError = Object.entries(props.validationErrors).find(
        ([key]) => key.startsWith('existing_document_ids.'),
    );

    return indexedHistoryError?.[1] ?? '';
});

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

function buildDraftId(prefix = 'doc'): string {
    if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
        return `${prefix}-${crypto.randomUUID()}`;
    }

    return `${prefix}-${Date.now()}-${Math.random().toString(36).slice(2, 8)}`;
}

function uploadIndexFor(draftIndex: number): number {
    let uploadIndex = -1;

    for (let i = 0; i <= draftIndex; i += 1) {
        if (props.modelValue[i]?.source === 'upload') {
            uploadIndex += 1;
        }
    }

    return uploadIndex;
}

function processFiles(fileList: FileList | null): void {
    if (!fileList || fileList.length === 0 || props.disabled) {
        return;
    }

    localWarning.value = '';
    const next = [...props.modelValue];
    const rejected: string[] = [];
    const quotaRejected: File[] = [];
    let runningUploadBytes = queuedUploadBytes.value;
    const quota = props.storageQuota;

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

        if (
            quota &&
            quota.usedBytes + runningUploadBytes + file.size > quota.quotaBytes
        ) {
            quotaRejected.push(file);
            continue;
        }

        runningUploadBytes += file.size;
        next.push({
            id: buildDraftId('upload'),
            source: 'upload',
            existingDocumentId: null,
            previewUrl: null,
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
        emit('clearError', 'storage_quota');
    }

    if (quotaRejected.length > 0) {
        const merged = [...blockedByQuotaFiles.value];

        for (const file of quotaRejected) {
            const exists = merged.some(
                (entry) =>
                    entry.name === file.name &&
                    entry.size === file.size &&
                    entry.lastModified === file.lastModified,
            );

            if (!exists) {
                merged.push(file);
            }
        }

        blockedByQuotaFiles.value = merged;

        const quotaMb = quota?.quotaMb ?? 250;
        const firstBlocked = quotaRejected[0];
        const quotaMsg = `No es posible crear la cita porque «${firstBlocked.name}» (${formatBytes(firstBlocked.size)}) supera tu cuota máxima de almacenamiento privado de ${quotaMb} MB.`;

        localWarning.value = quotaMsg;
        toast.error('Cuota de almacenamiento excedida', {
            description: quotaMsg,
        });
    } else if (rejected.length > 0) {
        localWarning.value = rejected[0];
        toast.error('Archivo no admitido', {
            description: rejected.join(' '),
        });
    }

    if (fileInputRef.value) {
        fileInputRef.value.value = '';
    }
}

function dismissBlockedQuotaFiles(): void {
    blockedByQuotaFiles.value = [];
    localWarning.value = '';
    emit('clearError', 'storage_quota');
}

function openFreeSpaceSheet(useRecommended = false): void {
    if (!props.canFreeStorageSpace || props.disabled) {
        return;
    }

    freeSpaceError.value = '';

    if (useRecommended && recommendedOldestDocs.value.length > 0) {
        selectedFreeSpaceIds.value = recommendedOldestDocs.value.map(
            (doc) => doc.id,
        );
    } else if (selectedFreeSpaceIds.value.length === 0) {
        selectedFreeSpaceIds.value = recommendedOldestDocs.value.map(
            (doc) => doc.id,
        );
    }

    freeSpaceSheetOpen.value = true;
}

function isSelectedForDeletion(docId: number): boolean {
    return selectedFreeSpaceIds.value.includes(docId);
}

function toggleFreeSpaceSelection(docId: number): void {
    if (isFreeingSpace.value) {
        return;
    }

    freeSpaceError.value = '';

    if (isSelectedForDeletion(docId)) {
        selectedFreeSpaceIds.value = selectedFreeSpaceIds.value.filter(
            (id) => id !== docId,
        );
    } else {
        selectedFreeSpaceIds.value = [...selectedFreeSpaceIds.value, docId];
    }
}

function applyRecommendedOldestSelection(): void {
    selectedFreeSpaceIds.value = recommendedOldestDocs.value.map((d) => d.id);
    freeSpaceError.value = '';
}

function clearFreeSpaceSelection(): void {
    selectedFreeSpaceIds.value = [];
    freeSpaceError.value = '';
}

async function confirmFreeStorageSpace(): Promise<void> {
    if (
        !props.canFreeStorageSpace ||
        !props.freeStorageSpaceUrl ||
        selectedFreeSpaceIds.value.length === 0 ||
        isFreeingSpace.value
    ) {
        return;
    }

    isFreeingSpace.value = true;
    freeSpaceError.value = '';

    try {
        const csrfToken =
            document
                .querySelector('meta[name="csrf-token"]')
                ?.getAttribute('content') ?? '';

        const response = await fetch(props.freeStorageSpaceUrl, {
            method: 'DELETE',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                ...(csrfToken ? { 'X-CSRF-TOKEN': csrfToken } : {}),
            },
            credentials: 'same-origin',
            body: JSON.stringify({
                document_ids: selectedFreeSpaceIds.value,
                ...(props.beneficiaryUserId
                    ? { beneficiary_user_id: props.beneficiaryUserId }
                    : {}),
            }),
        });

        const payload = (await response.json()) as
            | FreeStorageSpaceResponse
            | { message?: string };

        if (!response.ok || !('storageQuota' in payload)) {
            freeSpaceError.value =
                ('message' in payload && payload.message) ||
                'No se pudieron eliminar los archivos seleccionados.';

            return;
        }

        emit('storageFreed', payload);
        emit('clearError', 'documents');
        emit('clearError', 'storage_quota');

        selectedFreeSpaceIds.value = [];
        freeSpaceSheetOpen.value = false;

        // Retry queuing previously blocked files that now fit inside the updated quota
        if (blockedByQuotaFiles.value.length > 0) {
            const deletedSet = new Set(payload.deletedIds);
            const cleanedModelValue = props.modelValue.filter(
                (item) =>
                    !(
                        item.source === 'history' &&
                        typeof item.existingDocumentId === 'number' &&
                        deletedSet.has(item.existingDocumentId)
                    ),
            );
            const nextDrafts = [...cleanedModelValue];
            const stillBlocked: File[] = [];
            let runningUploadBytes = nextDrafts.reduce(
                (sum, item) =>
                    item.source === 'upload'
                        ? sum + Math.max(0, item.fileSize)
                        : sum,
                0,
            );

            for (const pendingFile of blockedByQuotaFiles.value) {
                if (
                    nextDrafts.length < MAX_DOCUMENTS &&
                    payload.storageQuota.usedBytes +
                        runningUploadBytes +
                        pendingFile.size <=
                        payload.storageQuota.quotaBytes
                ) {
                    runningUploadBytes += pendingFile.size;
                    nextDrafts.push({
                        id: buildDraftId('upload'),
                        source: 'upload',
                        existingDocumentId: null,
                        previewUrl: null,
                        file: pendingFile,
                        fileName: pendingFile.name,
                        fileSize: pendingFile.size,
                        description: '',
                        documentDate: '',
                    });
                } else {
                    stillBlocked.push(pendingFile);
                }
            }

            blockedByQuotaFiles.value = stillBlocked;

            if (nextDrafts.length !== props.modelValue.length) {
                emit('update:modelValue', nextDrafts);
            }

            localWarning.value =
                stillBlocked.length > 0
                    ? `Aún necesitas liberar espacio para «${stillBlocked[0].name}».`
                    : '';
        } else {
            localWarning.value = '';
        }

        toast.success('Espacio liberado correctamente', {
            description: `Se eliminaron ${payload.deletedCount} archivo(s) antiguos (${formatBytes(payload.freedBytes)}).`,
        });
    } catch {
        freeSpaceError.value =
            'Ocurrió un error de conexión al intentar liberar espacio.';
    } finally {
        isFreeingSpace.value = false;
    }
}

function openFilePicker(): void {
    if (props.disabled || isLimitReached.value) {
        return;
    }

    fileInputRef.value?.click();
}

function openHistorySheet(): void {
    if (props.disabled) {
        return;
    }

    historySearch.value = '';
    historySheetOpen.value = true;
}

function openPdfPreview(target: PdfPreviewTarget): void {
    pdfPreviewTarget.value = target;
    pdfPreviewOpen.value = true;
}

function closePdfPreview(): void {
    pdfPreviewOpen.value = false;
}

function isHistorySelected(docId: number): boolean {
    return selectedHistoryIds.value.has(docId);
}

function toggleHistoryDocument(historyDoc: PatientHistoryDocumentOption): void {
    if (props.disabled) {
        return;
    }

    localWarning.value = '';

    if (isHistorySelected(historyDoc.id)) {
        const next = props.modelValue.filter(
            (item) =>
                !(
                    item.source === 'history' &&
                    item.existingDocumentId === historyDoc.id
                ),
        );
        emit('update:modelValue', next);
        emit('clearError', 'documents');
        emit('clearError', 'existing_document_ids');

        return;
    }

    if (isLimitReached.value) {
        localWarning.value = `Máximo ${MAX_DOCUMENTS} informes PDF por cita.`;
        toast.error('Límite alcanzado', {
            description: `Solo puedes adjuntar hasta ${MAX_DOCUMENTS} informes PDF por cita.`,
        });

        return;
    }

    const next: AppointmentDocumentDraft[] = [
        ...props.modelValue,
        {
            id: buildDraftId(`hist-${historyDoc.id}`),
            source: 'history',
            existingDocumentId: historyDoc.id,
            previewUrl: historyDoc.previewUrl,
            file: null,
            fileName: historyDoc.originalName,
            fileSize: historyDoc.sizeBytes,
            description: historyDoc.description,
            documentDate: historyDoc.documentDate ?? props.today,
        },
    ];

    emit('update:modelValue', next);
    emit('clearError', 'documents');
    emit('clearError', 'existing_document_ids');
    emit('clearError', 'storage_quota');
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
    const uploadIdx = uploadIndexFor(index);
    const next = props.modelValue.map((item, idx) =>
        idx === index ? { ...item, [field]: value } : item,
    );

    emit('update:modelValue', next);

    if (uploadIdx >= 0) {
        if (field === 'description') {
            emit('clearError', `documents.${uploadIdx}.description`);
        } else {
            emit('clearError', `documents.${uploadIdx}.document_date`);
        }
    }
}

function removeDocument(index: number): void {
    const uploadIdx = uploadIndexFor(index);
    const next = props.modelValue.filter((_, idx) => idx !== index);
    localWarning.value = '';
    emit('update:modelValue', next);
    emit('clearError', 'documents');
    emit('clearError', 'existing_document_ids');
    emit('clearError', 'storage_quota');

    if (uploadIdx >= 0) {
        emit('clearError', `documents.${uploadIdx}.description`);
        emit('clearError', `documents.${uploadIdx}.document_date`);
        emit('clearError', `documents.${uploadIdx}.file`);
    }
}

function fieldError(
    index: number,
    key: 'description' | 'document_date' | 'file',
): string {
    const item = props.modelValue[index];

    if (!item || item.source !== 'upload') {
        return '';
    }

    const uploadIdx = uploadIndexFor(index);

    if (uploadIdx < 0) {
        return '';
    }

    return props.validationErrors[`documents.${uploadIdx}.${key}`] ?? '';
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
            <div
                class="d-flex flex-column flex-md-row align-items-md-center justify-content-md-between gap-2"
            >
                <p class="clinic-text-sm text-body-secondary mb-0">
                    Sube nuevos archivos PDF (máx.
                    <strong class="text-body">{{ effectiveMaxFileSizeMb }} MB</strong>)
                    o reutiliza documentos de tu historial sin volver a
                    cargarlos (máximo
                    <strong class="text-body">3 informes</strong> en total).
                </p>

                <button
                    id="new-appointment-history-documents-btn"
                    type="button"
                    class="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-2 flex-shrink-0 align-self-start align-self-md-center"
                    :disabled="disabled"
                    @click="openHistorySheet"
                >
                    <FolderOpen :size="15" aria-hidden="true" />
                    <span>Buscar en mi historial</span>
                    <span
                        class="badge rounded-pill bg-primary-subtle text-primary-emphasis border border-primary-subtle clinic-tabular"
                    >
                        {{ props.existingDocuments.length }}
                    </span>
                </button>
            </div>

            <!-- Barra compacta de cuota privada de almacenamiento por usuario -->
            <div
                v-if="storageQuota"
                class="clinic-glass-subtle rounded-3 px-3 py-2 border border-secondary-subtle d-flex flex-column gap-1"
            >
                <div
                    class="d-flex flex-wrap align-items-center justify-content-between gap-2 clinic-text-xs"
                >
                    <span
                        class="d-inline-flex align-items-center gap-2 fw-medium text-body"
                    >
                        <HardDrive
                            :size="14"
                            class="text-primary flex-shrink-0"
                            aria-hidden="true"
                        />
                        <span>Almacenamiento privado usado</span>
                    </span>
                    <span class="clinic-tabular fw-semibold text-body">
                        {{ storageQuota.usedFormatted }} /
                        {{ storageQuota.quotaFormatted }}
                        <span class="fw-normal text-body-secondary">
                            (Disponible: {{ storageQuota.remainingFormatted }})
                        </span>
                    </span>
                </div>
                <div
                    class="progress doc-quota-progress"
                    role="progressbar"
                    :aria-valuenow="storageProgressPercent"
                    aria-valuemin="0"
                    aria-valuemax="100"
                    :aria-label="`Uso de almacenamiento privado: ${storageQuota.usedFormatted} de ${storageQuota.quotaFormatted}`"
                >
                    <div
                        class="progress-bar"
                        :class="storageBarVariantClass"
                        :style="{ width: `${storageProgressPercent}%` }"
                    />
                </div>
            </div>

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
                                : 'Haz clic o arrastra aquí tus nuevos informes PDF'
                        }}
                    </span>
                    <span
                        class="clinic-text-xs text-body-secondary clinic-tabular"
                    >
                        {{
                            isLimitReached
                                ? 'Elimina un informe para adjuntar otro distinto.'
                                : `Formato .pdf · Máx. ${effectiveMaxFileSizeMb} MB por archivo · Disponibles: ${remainingSlots}`
                        }}
                    </span>
                </div>
            </button>

            <!-- Alerta prioritaria de cuota máxima excedida (+ opciones exclusivas para pacientes) -->
            <div
                v-if="isQuotaExceeded"
                id="new-appointment-quota-alert"
                role="alert"
                class="alert bg-danger-subtle text-danger-emphasis border border-danger-subtle rounded-3 p-3 mb-0 d-flex flex-column gap-2"
            >
                <div class="d-flex align-items-start gap-2">
                    <AlertCircle
                        :size="18"
                        class="flex-shrink-0 mt-1"
                        aria-hidden="true"
                    />
                    <div class="flex-grow-1">
                        <div class="clinic-text-sm fw-semibold">
                            No es posible crear la cita por sobrepasar tu cuota
                            máxima de almacenamiento privado ({{
                                storageQuota?.quotaMb ?? 250
                            }}
                            MB).
                        </div>
                        <p
                            v-if="storageQuota"
                            class="clinic-text-xs mb-0 mt-1 clinic-tabular"
                        >
                            En uso:
                            <strong>{{ storageQuota.usedFormatted }}</strong>
                            <span v-if="blockedByQuotaFiles.length > 0">
                                · Archivo pendiente:
                                <strong>{{
                                    blockedByQuotaFiles[0].name
                                }}</strong>
                                ({{ formatBytes(blockedUploadBytes) }})
                            </span>
                            <span v-if="requiredBytesToFree > 0">
                                · Necesitas liberar al menos
                                <strong>{{
                                    formatBytes(requiredBytesToFree)
                                }}</strong>
                            </span>
                        </p>
                        <p
                            v-if="!canFreeStorageSpace"
                            class="clinic-text-xs mb-0 mt-1"
                        >
                            Reduce los archivos adjuntos nuevos o solicita al
                            paciente liberar espacio desde su cuenta para poder
                            registrar la cita.
                        </p>
                    </div>
                </div>

                <div
                    v-if="canFreeStorageSpace"
                    class="d-flex flex-wrap align-items-center gap-2 pt-1"
                >
                    <button
                        v-if="oldestDocuments.length > 0"
                        id="new-appointment-free-space-btn"
                        type="button"
                        class="btn btn-sm btn-danger d-inline-flex align-items-center gap-2 fw-semibold"
                        :disabled="disabled"
                        @click="openFreeSpaceSheet(false)"
                    >
                        <Trash2 :size="14" aria-hidden="true" />
                        <span>Liberar espacio con archivos antiguos</span>
                    </button>

                    <button
                        v-if="recommendedOldestDocs.length > 0"
                        id="new-appointment-suggest-oldest-btn"
                        type="button"
                        class="btn btn-sm btn-outline-danger d-inline-flex align-items-center gap-2 clinic-tabular"
                        :disabled="disabled"
                        @click="openFreeSpaceSheet(true)"
                    >
                        <Clock :size="14" aria-hidden="true" />
                        <span>
                            Sugerir {{ recommendedOldestDocs.length }} archivo(s)
                            más antiguos ({{
                                formatBytes(recommendedFreedBytes)
                            }})
                        </span>
                    </button>

                    <button
                        v-if="blockedByQuotaFiles.length > 0"
                        type="button"
                        class="btn btn-sm btn-outline-secondary"
                        :disabled="disabled"
                        @click="dismissBlockedQuotaFiles"
                    >
                        Descartar archivo pendiente
                    </button>
                </div>
            </div>

            <div
                v-else-if="localWarning || generalDocumentsError"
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
                        class="d-flex flex-wrap align-items-start justify-content-between gap-2"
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
                                    class="d-flex flex-wrap align-items-center gap-2"
                                >
                                    <span
                                        class="clinic-text-sm fw-semibold text-body text-truncate"
                                    >
                                        {{
                                            doc.source === 'history'
                                                ? doc.description
                                                : doc.fileName
                                        }}
                                    </span>
                                    <span
                                        class="badge rounded-pill clinic-text-xs border"
                                        :class="
                                            doc.source === 'history'
                                                ? 'bg-primary-subtle text-primary-emphasis border-primary-subtle'
                                                : 'bg-secondary-subtle text-secondary-emphasis border-secondary-subtle'
                                        "
                                    >
                                        {{
                                            doc.source === 'history'
                                                ? 'Desde tu historial'
                                                : 'Nuevo archivo'
                                        }}
                                    </span>
                                </div>
                                <div
                                    class="clinic-text-xs text-body-secondary clinic-tabular"
                                >
                                    {{ doc.fileName }} ·
                                    {{ formatBytes(doc.fileSize) }} · Informe #{{
                                        index + 1
                                    }}
                                </div>
                            </div>
                        </div>

                        <div
                            class="d-flex align-items-center gap-2 flex-shrink-0"
                        >
                            <button
                                v-if="doc.source === 'history' && doc.previewUrl"
                                type="button"
                                class="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-1"
                                :aria-label="`Ver PDF ${doc.description}`"
                                @click="
                                    openPdfPreview({
                                        title: doc.description,
                                        fileName: doc.fileName,
                                        documentDate: doc.documentDate || null,
                                        previewUrl: doc.previewUrl,
                                    })
                                "
                            >
                                <Eye :size="14" aria-hidden="true" />
                                <span>Ver PDF</span>
                            </button>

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
                    </div>

                    <!-- Metadatos editables solo para nuevos archivos subidos -->
                    <div v-if="doc.source === 'upload'" class="row g-2">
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

                    <!-- Resumen de solo lectura para documentos reutilizados del historial -->
                    <div
                        v-else
                        class="d-flex flex-wrap align-items-center gap-3 clinic-text-xs text-body-secondary"
                    >
                        <span
                            class="d-inline-flex align-items-center gap-1 clinic-tabular"
                        >
                            <Calendar :size="13" aria-hidden="true" />
                            <span>Fecha: {{ doc.documentDate }}</span>
                        </span>
                        <span class="d-inline-flex align-items-center gap-1">
                            <History :size="13" aria-hidden="true" />
                            <span>
                                Se vinculará desde tu historial sin volver a
                                subir el archivo.
                            </span>
                        </span>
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

        <!-- PANEL LATERAL (Sheet): Historial de Documentos PDF del Paciente -->
        <Sheet v-model:open="historySheetOpen">
            <SheetContent side="right" class="p-0 doc-history-sheet-content">
                <div class="d-flex flex-column h-100">
                    <SheetHeader
                        class="p-4 border-bottom border-secondary-subtle"
                    >
                        <div class="d-flex align-items-center gap-2 mb-1">
                            <History
                                :size="18"
                                class="text-primary"
                                aria-hidden="true"
                            />
                            <SheetTitle
                                class="clinic-text-title fw-semibold mb-0"
                            >
                                Mi historial de documentos PDF
                            </SheetTitle>
                        </div>
                        <SheetDescription
                            class="clinic-text-sm text-body-secondary mb-0"
                        >
                            Busca, reabre para verificar y adjunta documentos
                            ya cargados sin volver a subirlos.
                        </SheetDescription>
                    </SheetHeader>

                    <div
                        class="p-3 px-4 border-bottom border-secondary-subtle d-flex flex-column gap-2"
                    >
                        <div class="position-relative">
                            <Search
                                :size="15"
                                class="doc-history-search-icon text-body-secondary"
                                aria-hidden="true"
                            />
                            <input
                                id="appointment-history-search-input"
                                v-model="historySearch"
                                type="search"
                                class="form-control form-control-sm doc-history-search-input clinic-text-sm"
                                placeholder="Buscar por descripción, archivo o código de cita..."
                                aria-label="Buscar en historial de documentos PDF"
                            />
                            <button
                                v-if="historySearch"
                                type="button"
                                class="doc-history-search-clear"
                                aria-label="Limpiar búsqueda de historial"
                                @click="historySearch = ''"
                            >
                                <X :size="14" aria-hidden="true" />
                            </button>
                        </div>

                        <div
                            class="d-flex align-items-center justify-content-between clinic-text-xs text-body-secondary clinic-tabular"
                        >
                            <span>
                                Mostrando {{ filteredHistoryDocuments.length }} de
                                {{ props.existingDocuments.length }} archivos
                            </span>
                            <span class="fw-semibold text-primary">
                                Seleccionados: {{ modelValue.length }} /
                                {{ MAX_DOCUMENTS }}
                            </span>
                        </div>
                    </div>

                    <div
                        class="p-4 d-flex flex-column gap-3 flex-grow-1 overflow-y-auto"
                    >
                        <div
                            v-if="props.existingDocuments.length === 0"
                            class="clinic-glass-subtle clinic-border-dashed rounded-4 p-4 text-center my-auto"
                        >
                            <FolderOpen
                                :size="28"
                                class="text-body-secondary opacity-75 mb-2"
                                aria-hidden="true"
                            />
                            <p
                                class="clinic-text-sm fw-semibold text-body mb-1"
                            >
                                Aún no tienes documentos en tu historial
                            </p>
                            <p class="clinic-text-xs text-body-secondary mb-0">
                                Sube un informe PDF en el formulario o desde Mis
                                documentos para poder reutilizarlo en futuras
                                citas.
                            </p>
                        </div>

                        <div
                            v-else-if="filteredHistoryDocuments.length === 0"
                            class="clinic-glass-subtle clinic-border-dashed rounded-4 p-4 text-center my-auto"
                        >
                            <Search
                                :size="26"
                                class="text-body-secondary opacity-75 mb-2"
                                aria-hidden="true"
                            />
                            <p
                                class="clinic-text-sm fw-semibold text-body mb-1"
                            >
                                Sin coincidencias para «{{ historySearch }}»
                            </p>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                class="mt-2"
                                @click="historySearch = ''"
                            >
                                Mostrar todo el historial
                            </Button>
                        </div>

                        <article
                            v-for="doc in filteredHistoryDocuments"
                            v-else
                            :key="doc.id"
                            class="clinic-glass-subtle rounded-3 p-3 border d-flex flex-column gap-2"
                            :class="
                                isHistorySelected(doc.id)
                                    ? 'border-primary bg-primary-subtle'
                                    : 'border-secondary-subtle'
                            "
                        >
                            <div
                                class="d-flex align-items-start justify-content-between gap-2"
                            >
                                <div class="d-flex align-items-start gap-2 min-w-0">
                                    <span
                                        class="doc-file-badge d-inline-flex align-items-center justify-content-center rounded-2 bg-danger-subtle text-danger-emphasis border border-danger-subtle flex-shrink-0"
                                        aria-hidden="true"
                                    >
                                        <FileText :size="16" />
                                    </span>
                                    <div class="min-w-0">
                                        <div
                                            class="clinic-text-sm fw-semibold text-body"
                                        >
                                            {{ doc.description }}
                                        </div>
                                        <div
                                            class="clinic-text-xs text-body-secondary text-truncate clinic-tabular"
                                        >
                                            {{ doc.originalName }} ·
                                            {{ doc.sizeFormatted }}
                                        </div>
                                    </div>
                                </div>

                                <span
                                    v-if="isHistorySelected(doc.id)"
                                    class="badge rounded-pill bg-primary text-white d-inline-flex align-items-center gap-1 clinic-text-xs flex-shrink-0"
                                >
                                    <Check :size="12" aria-hidden="true" />
                                    <span>Adjunto</span>
                                </span>
                            </div>

                            <div
                                class="d-flex flex-wrap align-items-center gap-2 clinic-text-xs text-body-secondary"
                            >
                                <span
                                    v-if="doc.documentDateFormatted"
                                    class="d-inline-flex align-items-center gap-1 clinic-tabular"
                                >
                                    <Calendar :size="12" aria-hidden="true" />
                                    <span>{{ doc.documentDateFormatted }}</span>
                                </span>
                                <span
                                    class="badge rounded-pill bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle"
                                >
                                    {{
                                        doc.appointment
                                            ? `Cita ${doc.appointment.code}`
                                            : 'Subido manualmente'
                                    }}
                                </span>
                            </div>

                            <div
                                class="d-flex flex-wrap align-items-center justify-content-between gap-2 pt-2 border-top border-secondary-subtle"
                            >
                                <button
                                    type="button"
                                    class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1"
                                    :aria-label="`Ver documento ${doc.description}`"
                                    @click="
                                        openPdfPreview({
                                            title: doc.description,
                                            fileName: doc.originalName,
                                            documentDate:
                                                doc.documentDateFormatted ??
                                                doc.documentDate,
                                            previewUrl: doc.previewUrl,
                                        })
                                    "
                                >
                                    <Eye :size="14" aria-hidden="true" />
                                    <span>Ver PDF</span>
                                </button>

                                <button
                                    type="button"
                                    class="btn btn-sm d-inline-flex align-items-center gap-1 fw-semibold"
                                    :class="
                                        isHistorySelected(doc.id)
                                            ? 'btn-outline-danger'
                                            : 'btn-primary'
                                    "
                                    :disabled="
                                        disabled ||
                                        (!isHistorySelected(doc.id) &&
                                            isLimitReached)
                                    "
                                    @click="toggleHistoryDocument(doc)"
                                >
                                    <Trash2
                                        v-if="isHistorySelected(doc.id)"
                                        :size="14"
                                        aria-hidden="true"
                                    />
                                    <Check
                                        v-else
                                        :size="14"
                                        aria-hidden="true"
                                    />
                                    <span>
                                        {{
                                            isHistorySelected(doc.id)
                                                ? 'Quitar de la cita'
                                                : 'Adjuntar a la cita'
                                        }}
                                    </span>
                                </button>
                            </div>
                        </article>
                    </div>

                    <SheetFooter
                        class="p-3 px-4 border-top border-secondary-subtle d-flex flex-row justify-content-between align-items-center gap-2"
                    >
                        <span
                            class="clinic-text-xs text-body-secondary clinic-tabular"
                        >
                            {{ remainingSlots }} espacio(s) disponible(s)
                        </span>
                        <SheetClose as-child>
                            <Button type="button">Listo</Button>
                        </SheetClose>
                    </SheetFooter>
                </div>
            </SheetContent>
        </Sheet>

        <!-- MODAL FULLSCREEN: Vista previa PDF del historial -->
        <Dialog v-model:open="pdfPreviewOpen">
            <DialogContent
                :show-close-button="false"
                class="doc-pdf-fullscreen-modal"
            >
                <DialogHeader
                    class="doc-pdf-fullscreen-header d-flex flex-row align-items-center justify-content-between gap-3 px-3 px-sm-4 py-3 border-bottom border-secondary-subtle text-start"
                >
                    <div class="d-flex align-items-center gap-3 min-w-0">
                        <span
                            class="doc-file-badge d-inline-flex align-items-center justify-content-center rounded-2 bg-danger-subtle text-danger-emphasis border border-danger-subtle flex-shrink-0"
                            aria-hidden="true"
                        >
                            <FileText :size="17" />
                        </span>
                        <div class="min-w-0">
                            <DialogTitle
                                class="clinic-text-title fw-semibold text-body text-truncate mb-0"
                            >
                                {{ pdfPreviewTarget?.title ?? 'Documento PDF' }}
                            </DialogTitle>
                            <DialogDescription
                                class="clinic-text-xs text-body-secondary text-truncate clinic-tabular mb-0"
                            >
                                {{ pdfPreviewTarget?.fileName }}
                                <span v-if="pdfPreviewTarget?.documentDate">
                                    · {{ pdfPreviewTarget.documentDate }}
                                </span>
                            </DialogDescription>
                        </div>
                    </div>

                    <button
                        id="appointment-pdf-preview-close-btn"
                        type="button"
                        class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-2 flex-shrink-0"
                        aria-label="Cerrar vista previa del documento PDF"
                        @click="closePdfPreview"
                    >
                        <X :size="16" aria-hidden="true" />
                        <span>Cerrar</span>
                    </button>
                </DialogHeader>

                <div class="doc-pdf-iframe-wrap flex-grow-1 position-relative">
                    <iframe
                        v-if="pdfPreviewTarget"
                        :src="pdfPreviewTarget.previewUrl"
                        :title="`Vista previa de ${pdfPreviewTarget.title}`"
                        class="doc-pdf-iframe"
                    />
                </div>
            </DialogContent>
        </Dialog>

        <!-- PANEL LATERAL (Sheet): Liberar espacio con archivos antiguos (solo Paciente) -->
        <Sheet v-if="canFreeStorageSpace" v-model:open="freeSpaceSheetOpen">
            <SheetContent side="right" class="p-0 doc-history-sheet-content">
                <div class="d-flex flex-column h-100">
                    <SheetHeader
                        class="p-4 border-bottom border-secondary-subtle"
                    >
                        <div class="d-flex align-items-center gap-2 mb-1">
                            <HardDrive
                                :size="18"
                                class="text-danger"
                                aria-hidden="true"
                            />
                            <SheetTitle
                                class="clinic-text-title fw-semibold mb-0"
                            >
                                Liberar espacio en almacenamiento privado
                            </SheetTitle>
                        </div>
                        <SheetDescription
                            class="clinic-text-sm text-body-secondary mb-0"
                        >
                            Selecciona tus archivos más antiguos para eliminarlos
                            de forma permanente y liberar espacio para esta
                            cita.
                        </SheetDescription>
                    </SheetHeader>

                    <div
                        class="p-3 px-4 border-bottom border-secondary-subtle d-flex flex-column gap-2"
                    >
                        <div
                            class="d-flex flex-wrap align-items-center justify-content-between gap-2 clinic-text-xs clinic-tabular"
                        >
                            <span class="text-body-secondary">
                                Seleccionado para liberar:
                                <strong class="text-body">{{
                                    formatBytes(selectedFreeSpaceBytes)
                                }}</strong>
                            </span>
                            <span
                                v-if="requiredBytesToFree > 0"
                                class="fw-semibold"
                                :class="
                                    hasSelectedEnoughSpace
                                        ? 'text-success'
                                        : 'text-danger'
                                "
                            >
                                {{
                                    hasSelectedEnoughSpace
                                        ? 'Espacio suficiente seleccionado'
                                        : `Falta: ${formatBytes(requiredBytesToFree - selectedFreeSpaceBytes)}`
                                }}
                            </span>
                        </div>

                        <div class="d-flex flex-wrap gap-2">
                            <button
                                v-if="recommendedOldestDocs.length > 0"
                                type="button"
                                class="btn btn-sm btn-outline-primary clinic-text-xs"
                                :disabled="isFreeingSpace"
                                @click="applyRecommendedOldestSelection"
                            >
                                Seleccionar los
                                {{ recommendedOldestDocs.length }} más antiguos
                                necesarios
                            </button>
                            <button
                                v-if="selectedFreeSpaceIds.length > 0"
                                type="button"
                                class="btn btn-sm btn-outline-secondary clinic-text-xs"
                                :disabled="isFreeingSpace"
                                @click="clearFreeSpaceSelection"
                            >
                                Limpiar selección
                            </button>
                        </div>

                        <div
                            v-if="freeSpaceError"
                            role="alert"
                            class="alert bg-danger-subtle text-danger-emphasis border-danger-subtle py-2 px-3 mb-0 clinic-text-xs"
                        >
                            {{ freeSpaceError }}
                        </div>
                    </div>

                    <div
                        class="p-4 d-flex flex-column gap-2 flex-grow-1 overflow-y-auto"
                    >
                        <div
                            v-if="oldestDocuments.length === 0"
                            class="clinic-glass-subtle clinic-border-dashed rounded-4 p-4 text-center my-auto"
                        >
                            <p
                                class="clinic-text-sm fw-semibold text-body mb-1"
                            >
                                No hay documentos almacenados para eliminar
                            </p>
                            <p class="clinic-text-xs text-body-secondary mb-0">
                                El archivo pendiente supera por sí solo la cuota
                                máxima configurada de
                                {{ storageQuota?.quotaMb ?? 250 }} MB.
                            </p>
                        </div>

                        <article
                            v-for="(doc, idx) in oldestDocuments"
                            v-else
                            :key="doc.id"
                            class="clinic-glass-subtle rounded-3 p-3 border d-flex flex-column gap-2"
                            :class="
                                isSelectedForDeletion(doc.id)
                                    ? 'border-danger bg-danger-subtle'
                                    : 'border-secondary-subtle'
                            "
                        >
                            <div
                                class="d-flex align-items-start justify-content-between gap-2"
                            >
                                <label
                                    :for="`free-space-doc-${doc.id}`"
                                    class="d-flex align-items-start gap-2 min-w-0 flex-grow-1 mb-0 cursor-pointer"
                                >
                                    <Checkbox
                                        :id="`free-space-doc-${doc.id}`"
                                        :model-value="
                                            isSelectedForDeletion(doc.id)
                                        "
                                        :disabled="isFreeingSpace"
                                        class="mt-1 flex-shrink-0"
                                        @update:model-value="
                                            toggleFreeSpaceSelection(doc.id)
                                        "
                                    />
                                    <div class="min-w-0">
                                        <div
                                            class="d-flex flex-wrap align-items-center gap-2"
                                        >
                                            <span
                                                class="clinic-text-sm fw-semibold text-body"
                                            >
                                                {{ doc.description }}
                                            </span>
                                            <span
                                                v-if="idx === 0"
                                                class="badge rounded-pill bg-warning-subtle text-warning-emphasis border border-warning-subtle clinic-text-xs"
                                            >
                                                Más antiguo
                                            </span>
                                        </div>
                                        <div
                                            class="clinic-text-xs text-body-secondary text-truncate clinic-tabular"
                                        >
                                            {{ doc.originalName }} ·
                                            <strong>{{
                                                doc.sizeFormatted
                                            }}</strong>
                                        </div>
                                        <div
                                            class="clinic-text-xs text-body-secondary clinic-tabular mt-1"
                                        >
                                            <span v-if="doc.createdAtFormatted">
                                                Subido:
                                                {{ doc.createdAtFormatted }}
                                            </span>
                                            <span
                                                v-if="doc.documentDateFormatted"
                                            >
                                                · Informe:
                                                {{ doc.documentDateFormatted }}
                                            </span>
                                        </div>
                                    </div>
                                </label>

                                <button
                                    type="button"
                                    class="btn btn-sm btn-outline-secondary flex-shrink-0"
                                    :aria-label="`Ver documento ${doc.description}`"
                                    @click="
                                        openPdfPreview({
                                            title: doc.description,
                                            fileName: doc.originalName,
                                            documentDate:
                                                doc.documentDateFormatted ??
                                                doc.documentDate,
                                            previewUrl: doc.previewUrl,
                                        })
                                    "
                                >
                                    <Eye :size="14" aria-hidden="true" />
                                </button>
                            </div>
                        </article>
                    </div>

                    <SheetFooter
                        class="p-3 px-4 border-top border-secondary-subtle d-flex flex-row justify-content-between align-items-center gap-2"
                    >
                        <SheetClose as-child>
                            <Button
                                type="button"
                                variant="outline"
                                :disabled="isFreeingSpace"
                            >
                                Cancelar
                            </Button>
                        </SheetClose>
                        <Button
                            id="new-appointment-confirm-free-space-btn"
                            type="button"
                            variant="destructive"
                            :disabled="
                                isFreeingSpace ||
                                selectedFreeSpaceIds.length === 0
                            "
                            @click="confirmFreeStorageSpace"
                        >
                            <Trash2 :size="14" aria-hidden="true" />
                            <span>
                                {{
                                    isFreeingSpace
                                        ? 'Eliminando...'
                                        : `Eliminar (${formatBytes(selectedFreeSpaceBytes)})`
                                }}
                            </span>
                        </Button>
                    </SheetFooter>
                </div>
            </SheetContent>
        </Sheet>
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

.doc-quota-progress {
    height: 0.4rem;
    background-color: var(--bs-secondary-bg);
}

.doc-file-badge {
    width: 2.15rem;
    height: 2.15rem;
}

.doc-history-search-icon {
    position: absolute;
    top: 50%;
    left: 0.75rem;
    transform: translateY(-50%);
    pointer-events: none;
}

.doc-history-search-input {
    padding-left: 2.15rem;
    padding-right: 2rem;
}

.doc-history-search-clear {
    position: absolute;
    top: 50%;
    right: 0.45rem;
    transform: translateY(-50%);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 1.35rem;
    height: 1.35rem;
    padding: 0;
    border: 0;
    border-radius: 9999px;
    background: transparent;
    color: var(--bs-secondary-color);
    cursor: pointer;
}

:global(.doc-history-sheet-content) {
    max-width: 32rem;
    width: 100%;
}

:global(.clinic-dialog-panel.doc-pdf-fullscreen-modal) {
    position: fixed;
    inset: 0;
    top: 0;
    right: 0;
    bottom: 0;
    left: 0;
    z-index: 1090;
    display: flex;
    flex-direction: column;
    gap: 0;
    width: 100vw;
    max-width: 100vw;
    height: 100dvh;
    max-height: 100dvh;
    margin: 0;
    padding: 0;
    border: 0;
    border-radius: 0;
    transform: none;
    overflow: hidden;
    background-color: var(--bs-body-bg);
}

.doc-pdf-fullscreen-header {
    background-color: var(--clinic-glass-overlay-bg);
    flex-shrink: 0;
}

.doc-pdf-iframe-wrap {
    min-height: 0;
    background-color: var(--bs-secondary-bg);
}

.doc-pdf-iframe {
    display: block;
    width: 100%;
    height: 100%;
    border: 0;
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
