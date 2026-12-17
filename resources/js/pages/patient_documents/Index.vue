<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    AlertCircle,
    ArrowLeft,
    Calendar,
    CalendarDays,
    Download,
    ExternalLink,
    Eye,
    FileText,
    FileUp,
    FolderOpen,
    HardDrive,
    Pencil,
    Plus,
    Search,
    Stethoscope,
    Trash2,
    X,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { dashboard } from '@/routes';
import { index as patientDashboardIndexRoute } from '@/routes/patient-dashboard';
import {
    destroy as destroyDocumentRoute,
    index as documentsIndexRoute,
    store as storeDocumentRoute,
    update as updateDocumentRoute,
} from '@/routes/patient-dashboard/documents';
import type { PatientStorageQuota } from '@/types/new_appointment';
import type {
    PaginatedPatientDocuments,
    PatientDocumentFilters,
    PatientDocumentItem,
    PatientDocumentStats,
} from '@/types/patient_documents';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: dashboard().url },
            {
                title: 'Dashboard Pacientes',
                href: patientDashboardIndexRoute().url,
            },
            {
                title: 'Mis Documentos',
                href: documentsIndexRoute().url,
            },
        ],
    }),
});

const props = defineProps<{
    documents: PaginatedPatientDocuments;
    stats: PatientDocumentStats;
    storageQuota?: PatientStorageQuota | null;
    filters: PatientDocumentFilters;
    today: string;
    maxFileSizeMb: number;
}>();

const searchInput = ref(props.filters.search ?? '');
const sourceFilter = ref<PatientDocumentFilters['source']>(
    props.filters.source ?? 'all',
);
const sortOrder = ref<PatientDocumentFilters['sort']>(
    props.filters.sort ?? 'newest',
);
const isLoadingList = ref(false);
let searchTimer: ReturnType<typeof setTimeout> | null = null;

watch(
    () => props.filters,
    (next) => {
        searchInput.value = next.search ?? '';
        sourceFilter.value = next.source ?? 'all';
        sortOrder.value = next.sort ?? 'newest';
    },
);

const hasActiveFilters = computed(
    () =>
        searchInput.value.trim() !== '' ||
        sourceFilter.value !== 'all' ||
        sortOrder.value !== 'newest',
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

const formattedTotalSize = computed(() =>
    formatBytes(props.stats.totalSizeBytes ?? 0),
);

const quotaProgressPercent = computed<number>(() => {
    const quotaBytes =
        props.storageQuota?.quotaBytes ?? props.stats.quotaBytes ?? 0;

    if (quotaBytes <= 0) {
        return 0;
    }

    const used =
        props.storageQuota?.usedBytes ?? props.stats.totalSizeBytes ?? 0;

    return Math.min(100, Math.round((used / quotaBytes) * 100));
});

const quotaBarClass = computed<string>(() => {
    if (quotaProgressPercent.value >= 100) {
        return 'bg-danger';
    }

    if (quotaProgressPercent.value >= 80) {
        return 'bg-warning';
    }

    return 'bg-success';
});

function applyFilters(page?: number): void {
    isLoadingList.value = true;

    router.get(
        documentsIndexRoute.url({
            query: {
                ...(searchInput.value.trim() !== ''
                    ? { search: searchInput.value.trim() }
                    : {}),
                ...(sourceFilter.value !== 'all'
                    ? { source: sourceFilter.value }
                    : {}),
                ...(sortOrder.value !== 'newest'
                    ? { sort: sortOrder.value }
                    : {}),
                ...(page && page > 1 ? { page } : {}),
            },
        }),
        {},
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onFinish: () => {
                isLoadingList.value = false;
            },
        },
    );
}

function handleSearchInput(): void {
    if (searchTimer) {
        clearTimeout(searchTimer);
    }

    searchTimer = setTimeout(() => {
        applyFilters();
    }, 300);
}

function resetFilters(): void {
    if (searchTimer) {
        clearTimeout(searchTimer);
    }

    searchInput.value = '';
    sourceFilter.value = 'all';
    sortOrder.value = 'newest';
    applyFilters();
}

/* ---- Sheet 1: Upload PDF ---- */
const uploadSheetOpen = ref(false);
const uploadInputRef = ref<HTMLInputElement | null>(null);
const uploadClientError = ref('');

const uploadForm = useForm<{
    description: string;
    document_date: string;
    file: File | null;
}>({
    description: '',
    document_date: '',
    file: null,
});

function openUploadSheet(): void {
    uploadForm.reset();
    uploadForm.clearErrors();
    uploadClientError.value = '';
    uploadSheetOpen.value = true;
}

function handleUploadFileSelect(event: Event): void {
    const target = event.target as HTMLInputElement | null;
    const file = target?.files?.[0] ?? null;

    uploadClientError.value = '';
    uploadForm.clearErrors('file');

    if (!file) {
        uploadForm.file = null;

        return;
    }

    const maxBytes = props.maxFileSizeMb * 1024 * 1024;
    const isPdf =
        file.type === 'application/pdf' ||
        file.name.toLowerCase().endsWith('.pdf');

    if (!isPdf) {
        uploadClientError.value = 'Solo se permiten archivos en formato PDF.';
        uploadForm.file = null;

        if (uploadInputRef.value) {
            uploadInputRef.value.value = '';
        }

        return;
    }

    if (file.size <= 0 || file.size > maxBytes) {
        uploadClientError.value = `El archivo PDF no debe superar los ${props.maxFileSizeMb} MB.`;
        uploadForm.file = null;

        if (uploadInputRef.value) {
            uploadInputRef.value.value = '';
        }

        return;
    }

    const quotaBytes =
        props.storageQuota?.quotaBytes ?? props.stats.quotaBytes ?? null;
    const usedBytes =
        props.storageQuota?.usedBytes ?? props.stats.totalSizeBytes ?? 0;
    const quotaMb = props.storageQuota?.quotaMb ?? props.stats.quotaMb ?? 250;

    if (quotaBytes !== null && usedBytes + file.size > quotaBytes) {
        uploadClientError.value = `No es posible subir el archivo porque supera tu cuota máxima de almacenamiento privado de ${quotaMb} MB (en uso: ${formattedTotalSize.value}). Elimina archivos antiguos para liberar espacio.`;
        uploadForm.file = null;

        if (uploadInputRef.value) {
            uploadInputRef.value.value = '';
        }

        return;
    }

    uploadForm.file = file;
}

function submitUpload(): void {
    uploadClientError.value = '';

    if (!uploadForm.file) {
        uploadClientError.value = 'Selecciona un archivo PDF para subir.';

        return;
    }

    uploadForm.post(storeDocumentRoute.url(), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            uploadSheetOpen.value = false;
            uploadForm.reset();
            toast.success('Informe PDF subido correctamente');
        },
        onError: () => {
            toast.error('No se pudo subir el informe PDF', {
                description: 'Revisa los campos marcados e inténtalo nuevamente.',
            });
        },
    });
}

/* ---- Sheet 2: Preview & Inspector (Maestro-Detalle) ---- */
const previewSheetOpen = ref(false);
const selectedDocument = ref<PatientDocumentItem | null>(null);

function openPreviewSheet(doc: PatientDocumentItem): void {
    selectedDocument.value = doc;
    previewSheetOpen.value = true;
}

/* ---- Sheet 3: Edit Metadata ---- */
const editSheetOpen = ref(false);
const documentToEdit = ref<PatientDocumentItem | null>(null);

const editForm = useForm<{
    description: string;
    document_date: string;
}>({
    description: '',
    document_date: '',
});

function openEditSheet(doc: PatientDocumentItem): void {
    documentToEdit.value = doc;
    editForm.description = doc.description;
    editForm.document_date = doc.document_date ?? '';
    editForm.clearErrors();
    editSheetOpen.value = true;
}

function submitEdit(): void {
    if (!documentToEdit.value) {
        return;
    }

    editForm.patch(updateDocumentRoute.url(documentToEdit.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            if (
                selectedDocument.value &&
                selectedDocument.value.id === documentToEdit.value?.id
            ) {
                selectedDocument.value = {
                    ...selectedDocument.value,
                    description: editForm.description.trim(),
                    document_date: editForm.document_date,
                };
            }

            editSheetOpen.value = false;
            toast.success('Información del informe actualizada');
        },
        onError: () => {
            toast.error('No se pudo actualizar el informe');
        },
    });
}

/* ---- Dialog: Destructive Delete ---- */
const deleteDialogOpen = ref(false);
const documentToDelete = ref<PatientDocumentItem | null>(null);
const isDeleting = ref(false);

function openDeleteDialog(doc: PatientDocumentItem): void {
    documentToDelete.value = doc;
    deleteDialogOpen.value = true;
}

function confirmDeleteDocument(): void {
    if (!documentToDelete.value || isDeleting.value) {
        return;
    }

    const deletingId = documentToDelete.value.id;
    isDeleting.value = true;

    router.delete(destroyDocumentRoute.url(deletingId), {
        preserveScroll: true,
        onSuccess: () => {
            deleteDialogOpen.value = false;
            documentToDelete.value = null;

            if (selectedDocument.value?.id === deletingId) {
                previewSheetOpen.value = false;
                selectedDocument.value = null;
            }

            toast.success('Informe PDF eliminado');
        },
        onFinish: () => {
            isDeleting.value = false;
        },
    });
}
</script>

<template>
    <div class="container-xxl px-3 px-sm-4 py-4">
        <Head title="Mis Documentos" />

        <div class="d-flex flex-column gap-4">
            <!-- Cabecera y CTA principal -->
            <div
                class="d-flex flex-column flex-md-row align-items-md-end justify-content-between gap-3"
            >
                <div class="d-flex flex-column gap-2">
                    <Link
                        :href="patientDashboardIndexRoute()"
                        class="btn btn-link btn-sm p-0 text-decoration-none d-inline-flex align-items-center gap-1 clinic-text-sm fw-semibold text-primary align-self-start"
                    >
                        <ArrowLeft :size="15" aria-hidden="true" />
                        <span>Volver al Dashboard Pacientes</span>
                    </Link>
                    <Heading
                        variant="page"
                        title="Mis Documentos"
                        description="Consulta, previsualiza, descarga y gestiona tus informes médicos en PDF adjuntados en tus citas o subidos directamente."
                    />
                </div>

                <Button
                    id="patient-docs-upload-btn"
                    type="button"
                    class="align-self-start align-self-md-end d-inline-flex align-items-center gap-2"
                    @click="openUploadSheet"
                >
                    <Plus :size="16" aria-hidden="true" />
                    <span>Subir informe PDF</span>
                </Button>
            </div>

            <!-- Tarjetas métricas compactas -->
            <div class="row g-3">
                <div class="col-12 col-md-4">
                    <article class="card clinic-glass-surface p-3 h-100">
                        <div class="d-flex align-items-center gap-3">
                            <span
                                class="docs-stat-icon d-inline-flex align-items-center justify-content-center rounded-3 bg-primary-subtle text-primary-emphasis border border-primary-subtle flex-shrink-0"
                                aria-hidden="true"
                            >
                                <FolderOpen :size="20" />
                            </span>
                            <div class="min-w-0">
                                <div
                                    class="clinic-text-xs fw-medium text-body-secondary"
                                >
                                    Total de informes PDF
                                </div>
                                <div
                                    class="clinic-text-section fw-semibold text-body clinic-tabular"
                                >
                                    {{ stats.totalDocuments }}
                                </div>
                            </div>
                        </div>
                    </article>
                </div>

                <div class="col-12 col-md-4">
                    <article class="card clinic-glass-surface p-3 h-100">
                        <div class="d-flex align-items-center gap-3">
                            <span
                                class="docs-stat-icon d-inline-flex align-items-center justify-content-center rounded-3 bg-info-subtle text-info-emphasis border border-info-subtle flex-shrink-0"
                                aria-hidden="true"
                            >
                                <Stethoscope :size="20" />
                            </span>
                            <div class="min-w-0">
                                <div
                                    class="clinic-text-xs fw-medium text-body-secondary"
                                >
                                    Asociados a citas / Carga directa
                                </div>
                                <div
                                    class="clinic-text-section fw-semibold text-body clinic-tabular"
                                >
                                    {{ stats.fromAppointmentsCount }}
                                    <span
                                        class="clinic-text-sm fw-normal text-body-secondary"
                                    >
                                        / {{ stats.standaloneCount }}
                                    </span>
                                </div>
                            </div>
                        </div>
                    </article>
                </div>

                <div class="col-12 col-md-4">
                    <article class="card clinic-glass-surface p-3 h-100">
                        <div class="d-flex align-items-center gap-3">
                            <span
                                class="docs-stat-icon d-inline-flex align-items-center justify-content-center rounded-3 bg-success-subtle text-success-emphasis border border-success-subtle flex-shrink-0"
                                aria-hidden="true"
                            >
                                <HardDrive :size="20" />
                            </span>
                            <div class="min-w-0 flex-grow-1">
                                <div
                                    class="clinic-text-xs fw-medium text-body-secondary"
                                >
                                    Almacenamiento privado usado
                                </div>
                                <div
                                    class="clinic-text-section fw-semibold text-body clinic-tabular"
                                >
                                    {{ formattedTotalSize }}
                                    <span
                                        v-if="
                                            storageQuota?.quotaMb ??
                                            stats.quotaMb
                                        "
                                        class="clinic-text-sm fw-normal text-body-secondary"
                                    >
                                        /
                                        {{
                                            storageQuota?.quotaMb ??
                                            stats.quotaMb
                                        }}
                                        MB
                                    </span>
                                </div>
                                <div
                                    v-if="
                                        storageQuota?.quotaBytes ??
                                        stats.quotaBytes
                                    "
                                    class="progress docs-quota-progress mt-1"
                                    role="progressbar"
                                    :aria-valuenow="quotaProgressPercent"
                                    aria-valuemin="0"
                                    aria-valuemax="100"
                                    aria-label="Porcentaje de cuota de almacenamiento privado usado"
                                >
                                    <div
                                        class="progress-bar"
                                        :class="quotaBarClass"
                                        :style="{
                                            width: `${quotaProgressPercent}%`,
                                        }"
                                    />
                                </div>
                            </div>
                        </div>
                    </article>
                </div>
            </div>

            <!-- Barra de búsqueda y filtros -->
            <section
                aria-label="Filtros de documentos"
                class="card clinic-glass-surface p-3"
            >
                <div class="row g-2 align-items-center">
                    <div class="col-12 col-md-5">
                        <div class="position-relative">
                            <Search
                                :size="15"
                                class="docs-search-icon"
                                aria-hidden="true"
                            />
                            <input
                                id="patient-docs-search"
                                v-model="searchInput"
                                type="search"
                                class="form-control form-control-sm docs-search-input clinic-text-sm"
                                placeholder="Buscar por descripción, archivo, médico o código de cita..."
                                aria-label="Buscar documentos PDF"
                                @input="handleSearchInput"
                            />
                            <button
                                v-if="searchInput"
                                type="button"
                                class="docs-search-clear"
                                aria-label="Limpiar búsqueda"
                                @click="
                                    searchInput = '';
                                    applyFilters();
                                "
                            >
                                <X :size="14" aria-hidden="true" />
                            </button>
                        </div>
                    </div>

                    <div class="col-6 col-md-3">
                        <select
                            id="patient-docs-source-filter"
                            v-model="sourceFilter"
                            class="form-select form-select-sm clinic-text-sm"
                            aria-label="Filtrar por origen del documento"
                            @change="applyFilters()"
                        >
                            <option value="all">Todos los orígenes</option>
                            <option value="appointment">
                                Adjuntos en citas
                            </option>
                            <option value="manual">Carga directa</option>
                        </select>
                    </div>

                    <div class="col-6 col-md-3">
                        <select
                            id="patient-docs-sort-filter"
                            v-model="sortOrder"
                            class="form-select form-select-sm clinic-text-sm"
                            aria-label="Ordenar documentos"
                            @change="applyFilters()"
                        >
                            <option value="newest">Subidos más recientes</option>
                            <option value="oldest">Subidos más antiguos</option>
                            <option value="date_desc">
                                Fecha de informe (reciente)
                            </option>
                            <option value="date_asc">
                                Fecha de informe (antigua)
                            </option>
                        </select>
                    </div>

                    <div class="col-12 col-md-1 d-flex justify-content-md-end">
                        <button
                            v-if="hasActiveFilters"
                            type="button"
                            class="btn btn-sm btn-outline-secondary w-100 clinic-text-xs"
                            @click="resetFilters"
                        >
                            Limpiar
                        </button>
                    </div>
                </div>
            </section>

            <!-- Listado con skeleton de carga -->
            <section
                aria-label="Listado de informes PDF"
                :aria-busy="isLoadingList"
                class="d-flex flex-column gap-3"
            >
                <div v-if="isLoadingList" class="row g-3">
                    <div
                        v-for="item in 3"
                        :key="`skeleton-${item}`"
                        class="col-12 col-md-6 col-xl-4"
                    >
                        <div class="card clinic-glass-surface p-4 placeholder-glow">
                            <span
                                class="placeholder col-5 rounded-pill mb-3"
                            />
                            <span class="placeholder col-9 mb-2" />
                            <span class="placeholder col-7 mb-4" />
                            <span class="placeholder col-12" />
                        </div>
                    </div>
                </div>

                <div v-else-if="documents.data.length > 0" class="row g-3">
                    <div
                        v-for="doc in documents.data"
                        :key="doc.id"
                        class="col-12 col-md-6 col-xl-4"
                    >
                        <article
                            class="card clinic-glass-surface docs-item-card h-100 d-flex flex-column p-4 gap-3"
                        >
                            <div
                                class="d-flex align-items-center justify-content-between gap-2"
                            >
                                <span
                                    v-if="doc.source === 'appointment'"
                                    class="badge rounded-pill bg-info-subtle text-info-emphasis border border-info-subtle clinic-text-xs"
                                >
                                    Cita {{ doc.appointment?.code ?? '' }}
                                </span>
                                <span
                                    v-else
                                    class="badge rounded-pill bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle clinic-text-xs"
                                >
                                    Carga directa
                                </span>

                                <span
                                    class="clinic-text-xs text-body-secondary clinic-tabular"
                                >
                                    {{ doc.size_formatted }}
                                </span>
                            </div>

                            <div class="d-flex align-items-start gap-3">
                                <span
                                    class="docs-pdf-badge d-inline-flex align-items-center justify-content-center rounded-3 bg-danger-subtle text-danger-emphasis border border-danger-subtle flex-shrink-0"
                                    aria-hidden="true"
                                >
                                    <FileText :size="18" />
                                </span>
                                <div class="min-w-0 flex-grow-1">
                                    <h2
                                        class="clinic-text-base fw-semibold text-body mb-1"
                                    >
                                        {{ doc.description }}
                                    </h2>
                                    <div
                                        class="clinic-text-xs text-body-secondary text-truncate"
                                        :title="doc.original_name"
                                    >
                                        {{ doc.original_name }}
                                    </div>
                                </div>
                            </div>

                            <ul
                                class="list-unstyled d-flex flex-column gap-1 mb-0 clinic-text-xs text-body-secondary flex-grow-1"
                            >
                                <li
                                    class="d-flex align-items-center gap-2 clinic-tabular"
                                >
                                    <CalendarDays
                                        :size="14"
                                        class="flex-shrink-0"
                                        aria-hidden="true"
                                    />
                                    <span>
                                        Fecha del informe:
                                        <strong class="text-body">{{
                                            doc.document_date_formatted ??
                                            doc.document_date ??
                                            '--'
                                        }}</strong>
                                    </span>
                                </li>
                                <li
                                    v-if="doc.appointment"
                                    class="d-flex align-items-center gap-2"
                                >
                                    <Stethoscope
                                        :size="14"
                                        class="flex-shrink-0"
                                        aria-hidden="true"
                                    />
                                    <span class="text-truncate">
                                        {{ doc.appointment.specialty_name }} ·
                                        {{ doc.appointment.doctor_name }}
                                    </span>
                                </li>
                            </ul>

                            <div
                                class="d-flex flex-wrap align-items-center justify-content-between gap-2 pt-3 border-top border-secondary-subtle mt-auto"
                            >
                                <div class="d-flex align-items-center gap-1">
                                    <button
                                        type="button"
                                        class="btn btn-sm btn-primary d-inline-flex align-items-center gap-1"
                                        :aria-label="`Vista previa de ${doc.description}`"
                                        @click="openPreviewSheet(doc)"
                                    >
                                        <Eye :size="14" aria-hidden="true" />
                                        <span>Ver</span>
                                    </button>
                                    <a
                                        :href="doc.download_url"
                                        class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1"
                                        :aria-label="`Descargar ${doc.description}`"
                                    >
                                        <Download
                                            :size="14"
                                            aria-hidden="true"
                                        />
                                        <span>Descargar</span>
                                    </a>
                                </div>

                                <div class="d-flex align-items-center gap-1">
                                    <button
                                        type="button"
                                        class="btn btn-sm btn-outline-secondary"
                                        :aria-label="`Editar metadatos de ${doc.description}`"
                                        title="Editar descripción o fecha"
                                        @click="openEditSheet(doc)"
                                    >
                                        <Pencil :size="14" aria-hidden="true" />
                                    </button>
                                    <button
                                        type="button"
                                        class="btn btn-sm btn-outline-danger"
                                        :aria-label="`Eliminar ${doc.description}`"
                                        title="Eliminar informe"
                                        @click="openDeleteDialog(doc)"
                                    >
                                        <Trash2 :size="14" aria-hidden="true" />
                                    </button>
                                </div>
                            </div>
                        </article>
                    </div>
                </div>

                <!-- Estado vacío -->
                <div
                    v-else
                    class="clinic-glass-surface clinic-border-dashed rounded-4 text-center py-5 px-4"
                >
                    <FolderOpen
                        :size="34"
                        class="text-body-secondary mb-2 opacity-75"
                        aria-hidden="true"
                    />
                    <h2 class="clinic-text-base fw-semibold text-body mb-1">
                        {{
                            hasActiveFilters
                                ? 'No hay informes que coincidan con tu búsqueda'
                                : 'Aún no tienes informes PDF registrados'
                        }}
                    </h2>
                    <p class="clinic-text-sm text-body-secondary mb-3">
                        {{
                            hasActiveFilters
                                ? 'Prueba ajustando los filtros o limpia la búsqueda.'
                                : 'Los documentos que adjuntes al agendar una cita o subas aquí aparecerán organizados por fecha.'
                        }}
                    </p>
                    <div class="d-flex justify-content-center gap-2">
                        <Button
                            v-if="hasActiveFilters"
                            type="button"
                            variant="outline"
                            size="sm"
                            @click="resetFilters"
                        >
                            Limpiar filtros
                        </Button>
                        <Button
                            v-else
                            type="button"
                            size="sm"
                            @click="openUploadSheet"
                        >
                            <FileUp :size="15" aria-hidden="true" />
                            Subir primer informe PDF
                        </Button>
                    </div>
                </div>

                <!-- Paginación -->
                <div
                    v-if="documents.meta.last_page > 1"
                    class="d-flex flex-wrap align-items-center justify-content-between gap-2 pt-2"
                >
                    <span
                        class="clinic-text-xs text-body-secondary clinic-tabular"
                    >
                        Mostrando {{ documents.meta.from ?? 0 }}–{{
                            documents.meta.to ?? 0
                        }}
                        de {{ documents.meta.total }} informes
                    </span>
                    <div class="d-flex align-items-center gap-2">
                        <button
                            type="button"
                            class="btn btn-sm btn-outline-secondary"
                            :disabled="documents.meta.current_page <= 1"
                            @click="
                                applyFilters(documents.meta.current_page - 1)
                            "
                        >
                            Anterior
                        </button>
                        <span
                            class="clinic-text-xs text-body-secondary clinic-tabular"
                        >
                            Página {{ documents.meta.current_page }} de
                            {{ documents.meta.last_page }}
                        </span>
                        <button
                            type="button"
                            class="btn btn-sm btn-outline-secondary"
                            :disabled="
                                documents.meta.current_page >=
                                documents.meta.last_page
                            "
                            @click="
                                applyFilters(documents.meta.current_page + 1)
                            "
                        >
                            Siguiente
                        </button>
                    </div>
                </div>
            </section>
        </div>

        <!-- PANEL LATERAL (Sheet): Subir nuevo informe PDF -->
        <Sheet v-model:open="uploadSheetOpen">
            <SheetContent side="right" class="p-0">
                <form
                    class="d-flex flex-column h-100"
                    @submit.prevent="submitUpload"
                >
                    <SheetHeader
                        class="p-4 border-bottom border-secondary-subtle"
                    >
                        <SheetTitle class="clinic-text-title fw-semibold mb-1">
                            Subir informe médico (PDF)
                        </SheetTitle>
                        <SheetDescription
                            class="clinic-text-sm text-body-secondary mb-0"
                        >
                            Archivo PDF de hasta {{ maxFileSizeMb }} MB con su
                            descripción y fecha de emisión.
                        </SheetDescription>
                    </SheetHeader>

                    <div
                        class="p-4 d-flex flex-column gap-3 flex-grow-1 overflow-y-auto"
                    >
                        <div>
                            <label
                                for="upload-doc-file"
                                class="form-label clinic-text-sm fw-semibold"
                            >
                                Archivo PDF
                                <span class="text-danger">*</span>
                            </label>
                            <input
                                id="upload-doc-file"
                                ref="uploadInputRef"
                                type="file"
                                accept="application/pdf,.pdf"
                                class="form-control clinic-text-sm"
                                :class="{
                                    'is-invalid': Boolean(
                                        uploadClientError ||
                                        uploadForm.errors.file,
                                    ),
                                }"
                                @change="handleUploadFileSelect"
                            />
                            <div
                                v-if="uploadForm.file"
                                class="clinic-text-xs text-body-secondary mt-1 clinic-tabular"
                            >
                                Seleccionado: {{ uploadForm.file.name }} ({{
                                    formatBytes(uploadForm.file.size)
                                }})
                            </div>
                            <div
                                v-if="
                                    uploadClientError || uploadForm.errors.file
                                "
                                class="clinic-text-xs text-danger mt-1 d-flex align-items-center gap-1"
                            >
                                <AlertCircle :size="13" aria-hidden="true" />
                                <span>{{
                                    uploadClientError || uploadForm.errors.file
                                }}</span>
                            </div>
                        </div>

                        <div>
                            <label
                                for="upload-doc-description"
                                class="form-label clinic-text-sm fw-semibold"
                            >
                                Descripción
                                <span class="text-danger">*</span>
                            </label>
                            <input
                                id="upload-doc-description"
                                v-model="uploadForm.description"
                                type="text"
                                maxlength="255"
                                placeholder="Ej. Perfil lipídico, Resonancia cerebral, Epicrisis..."
                                class="form-control clinic-text-sm"
                                :class="{
                                    'is-invalid': Boolean(
                                        uploadForm.errors.description,
                                    ),
                                }"
                            />
                            <p
                                v-if="uploadForm.errors.description"
                                class="clinic-text-xs text-danger mt-1 mb-0"
                            >
                                {{ uploadForm.errors.description }}
                            </p>
                        </div>

                        <div>
                            <label
                                for="upload-doc-date"
                                class="form-label clinic-text-sm fw-semibold d-inline-flex align-items-center gap-1"
                            >
                                <Calendar :size="14" aria-hidden="true" />
                                <span>Fecha del informe</span>
                                <span class="text-danger">*</span>
                            </label>
                            <input
                                id="upload-doc-date"
                                v-model="uploadForm.document_date"
                                type="date"
                                :max="today"
                                class="form-control clinic-text-sm clinic-tabular"
                                :class="{
                                    'is-invalid': Boolean(
                                        uploadForm.errors.document_date,
                                    ),
                                }"
                            />
                            <p
                                v-if="uploadForm.errors.document_date"
                                class="clinic-text-xs text-danger mt-1 mb-0"
                            >
                                {{ uploadForm.errors.document_date }}
                            </p>
                        </div>
                    </div>

                    <div class="crud-sheet-footer">
                        <Button
                            type="button"
                            variant="outline"
                            :disabled="uploadForm.processing"
                            @click="uploadSheetOpen = false"
                        >
                            Cancelar
                        </Button>
                        <Button
                            type="submit"
                            :disabled="uploadForm.processing"
                        >
                            {{
                                uploadForm.processing
                                    ? 'Guardando...'
                                    : 'Guardar informe'
                            }}
                        </Button>
                    </div>
                </form>
            </SheetContent>
        </Sheet>

        <!-- PANEL LATERAL (Sheet): Vista previa e inspector Maestro-Detalle -->
        <Sheet v-model:open="previewSheetOpen">
            <SheetContent side="right" class="p-0 docs-preview-sheet">
                <div class="d-flex flex-column h-100">
                    <SheetHeader
                        class="p-4 border-bottom border-secondary-subtle"
                    >
                        <SheetTitle class="clinic-text-title fw-semibold mb-1">
                            {{ selectedDocument?.description ?? 'Informe PDF' }}
                        </SheetTitle>
                        <SheetDescription
                            class="clinic-text-sm text-body-secondary mb-0 clinic-tabular"
                        >
                            {{ selectedDocument?.original_name }} ·
                            {{ selectedDocument?.size_formatted }}
                        </SheetDescription>
                    </SheetHeader>

                    <div
                        v-if="selectedDocument"
                        class="p-4 d-flex flex-column gap-3 flex-grow-1 overflow-y-auto"
                    >
                        <div
                            class="rounded-3 clinic-glass-subtle p-3 d-flex flex-column gap-1 clinic-text-xs"
                        >
                            <div class="text-body-secondary">
                                Fecha del informe:
                                <strong class="text-body clinic-tabular">{{
                                    selectedDocument.document_date_formatted ??
                                    selectedDocument.document_date
                                }}</strong>
                            </div>
                            <div class="text-body-secondary">
                                Subido el:
                                <strong class="text-body clinic-tabular">{{
                                    selectedDocument.created_at_formatted ?? '--'
                                }}</strong>
                            </div>
                            <div
                                v-if="selectedDocument.appointment"
                                class="text-body-secondary"
                            >
                                Cita vinculada:
                                <strong class="text-body">{{
                                    selectedDocument.appointment.code
                                }}</strong>
                                ·
                                {{
                                    selectedDocument.appointment.specialty_name
                                }}
                                ({{ selectedDocument.appointment.doctor_name }})
                            </div>
                        </div>

                        <div
                            class="docs-pdf-viewer-frame rounded-3 border border-secondary-subtle overflow-hidden flex-grow-1"
                        >
                            <iframe
                                :src="selectedDocument.preview_url"
                                :title="`Vista previa de ${selectedDocument.description}`"
                                class="w-100 h-100 border-0"
                            />
                        </div>
                    </div>

                    <div v-if="selectedDocument" class="crud-sheet-footer">
                        <Button
                            type="button"
                            variant="outline"
                            @click="openEditSheet(selectedDocument)"
                        >
                            <Pencil :size="15" aria-hidden="true" />
                            Editar datos
                        </Button>
                        <a
                            :href="selectedDocument.preview_url"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1"
                        >
                            <ExternalLink :size="15" aria-hidden="true" />
                            <span>Abrir en pestaña</span>
                        </a>
                        <a
                            :href="selectedDocument.download_url"
                            class="btn btn-sm btn-primary d-inline-flex align-items-center gap-1"
                        >
                            <Download :size="15" aria-hidden="true" />
                            <span>Descargar PDF</span>
                        </a>
                    </div>
                </div>
            </SheetContent>
        </Sheet>

        <!-- PANEL LATERAL (Sheet): Editar metadatos -->
        <Sheet v-model:open="editSheetOpen">
            <SheetContent side="right" class="p-0">
                <form
                    class="d-flex flex-column h-100"
                    @submit.prevent="submitEdit"
                >
                    <SheetHeader
                        class="p-4 border-bottom border-secondary-subtle"
                    >
                        <SheetTitle class="clinic-text-title fw-semibold mb-1">
                            Editar datos del informe
                        </SheetTitle>
                        <SheetDescription
                            class="clinic-text-sm text-body-secondary mb-0"
                        >
                            {{ documentToEdit?.original_name }}
                        </SheetDescription>
                    </SheetHeader>

                    <div
                        class="p-4 d-flex flex-column gap-3 flex-grow-1 overflow-y-auto"
                    >
                        <div>
                            <label
                                for="edit-doc-description"
                                class="form-label clinic-text-sm fw-semibold"
                            >
                                Descripción
                                <span class="text-danger">*</span>
                            </label>
                            <input
                                id="edit-doc-description"
                                v-model="editForm.description"
                                type="text"
                                maxlength="255"
                                class="form-control clinic-text-sm"
                                :class="{
                                    'is-invalid': Boolean(
                                        editForm.errors.description,
                                    ),
                                }"
                            />
                            <p
                                v-if="editForm.errors.description"
                                class="clinic-text-xs text-danger mt-1 mb-0"
                            >
                                {{ editForm.errors.description }}
                            </p>
                        </div>

                        <div>
                            <label
                                for="edit-doc-date"
                                class="form-label clinic-text-sm fw-semibold"
                            >
                                Fecha del informe
                                <span class="text-danger">*</span>
                            </label>
                            <input
                                id="edit-doc-date"
                                v-model="editForm.document_date"
                                type="date"
                                :max="today"
                                class="form-control clinic-text-sm clinic-tabular"
                                :class="{
                                    'is-invalid': Boolean(
                                        editForm.errors.document_date,
                                    ),
                                }"
                            />
                            <p
                                v-if="editForm.errors.document_date"
                                class="clinic-text-xs text-danger mt-1 mb-0"
                            >
                                {{ editForm.errors.document_date }}
                            </p>
                        </div>
                    </div>

                    <div class="crud-sheet-footer">
                        <Button
                            type="button"
                            variant="outline"
                            :disabled="editForm.processing"
                            @click="editSheetOpen = false"
                        >
                            Cancelar
                        </Button>
                        <Button type="submit" :disabled="editForm.processing">
                            {{
                                editForm.processing
                                    ? 'Guardando...'
                                    : 'Guardar cambios'
                            }}
                        </Button>
                    </div>
                </form>
            </SheetContent>
        </Sheet>

        <!-- MODAL DESTRUCTIVO (Dialog): Eliminar informe PDF -->
        <Dialog v-model:open="deleteDialogOpen">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle class="clinic-text-title fw-semibold">
                        ¿Eliminar este informe PDF?
                    </DialogTitle>
                    <DialogDescription
                        class="clinic-text-sm text-body-secondary"
                    >
                        Vas a eliminar permanentemente el archivo
                        <strong class="text-body">{{
                            documentToDelete?.description
                        }}</strong>
                        ({{ documentToDelete?.original_name }}). Esta acción no
                        se puede deshacer.
                    </DialogDescription>
                </DialogHeader>

                <DialogFooter class="d-flex justify-content-end gap-2 mt-2">
                    <DialogClose as-child>
                        <Button
                            type="button"
                            variant="outline"
                            :disabled="isDeleting"
                        >
                            Cancelar
                        </Button>
                    </DialogClose>
                    <Button
                        type="button"
                        variant="destructive"
                        :disabled="isDeleting"
                        @click="confirmDeleteDocument"
                    >
                        {{ isDeleting ? 'Eliminando...' : 'Sí, eliminar PDF' }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>

<style scoped>
.docs-stat-icon {
    width: 2.75rem;
    height: 2.75rem;
}

.docs-quota-progress {
    height: 0.35rem;
    background-color: var(--bs-secondary-bg);
}

.docs-pdf-badge {
    width: 2.5rem;
    height: 2.5rem;
}

.docs-search-icon {
    position: absolute;
    top: 50%;
    left: 0.7rem;
    transform: translateY(-50%);
    color: var(--bs-secondary-color);
    pointer-events: none;
}

.docs-search-input {
    padding-left: 2.1rem;
    padding-right: 2rem;
}

.docs-search-clear {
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

.docs-search-clear:hover {
    background-color: var(--bs-secondary-bg);
    color: var(--bs-body-color);
}

.docs-item-card {
    transition:
        border-color var(--clinic-duration-fast, 150ms)
            var(--clinic-ease-out, cubic-bezier(0.16, 1, 0.3, 1)),
        box-shadow var(--clinic-duration-fast, 150ms)
            var(--clinic-ease-out, cubic-bezier(0.16, 1, 0.3, 1));
}

.docs-item-card:hover {
    border-color: rgba(var(--bs-primary-rgb), 0.35);
}

.docs-pdf-viewer-frame {
    min-height: 28rem;
    background-color: var(--bs-tertiary-bg);
}

@media (prefers-reduced-motion: reduce) {
    .docs-item-card {
        transition: none;
    }
}
</style>
