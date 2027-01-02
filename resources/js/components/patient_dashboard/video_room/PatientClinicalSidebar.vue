<script setup lang="ts">
import axios from 'axios';
import {
    Bell,
    CheckCircle2,
    Download,
    Eye,
    EyeOff,
    FileBadge,
    FileImage,
    FileText,
    FlaskConical,
    Info,
    MessageSquare,
    Pill,
    Printer,
    Send,
    UploadCloud,
    X,
} from '@lucide/vue';
import { computed, nextTick, ref, watch } from 'vue';
import type {
    PatientVideoRoomSessionDto,
    RoomChatMessage,
    TelemedicineAttachment,
    TelemedicineCertificate,
    TelemedicineLabOrder,
    TelemedicinePrescription,
    TelemedicineStorageQuota,
} from '@/types/telemedicine';

export type PatientSidebarTab = 'chat' | 'files' | 'recipes';

const props = defineProps<{
    session: PatientVideoRoomSessionDto;
    uploadUrl: string;
    attachments: TelemedicineAttachment[];
    storageQuota: TelemedicineStorageQuota | null;
    chatMessages: RoomChatMessage[];
    unreadChatCount: number;
    prescriptions: TelemedicinePrescription[];
    labOrders: TelemedicineLabOrder[];
    certificates: TelemedicineCertificate[];
    presentingDocumentId: number | null;
    doctorReviewingDocumentId: number | null;
    hasNewClinicalUpdate: boolean;
    clinicalUpdateBannerText: string | null;
}>();

const emit = defineEmits<{
    'send-chat': [text: string];
    'chat-opened': [];
    'attachment-uploaded': [
        payload: {
            document: TelemedicineAttachment;
            storageQuota: TelemedicineStorageQuota | null;
        },
    ];
    'toggle-present-attachment': [attachment: TelemedicineAttachment];
    'recipes-opened': [];
    'dismiss-clinical-banner': [];
}>();

const activeTab = ref<PatientSidebarTab>('files');
const chatInput = ref('');
const chatScrollRef = ref<HTMLElement | null>(null);

const fileInputRef = ref<HTMLInputElement | null>(null);
const isDragOver = ref(false);
const isUploading = ref(false);
const uploadProgress = ref(0);
const uploadingFileName = ref('');
const uploadError = ref<string | null>(null);
const justUploadedIds = ref<number[]>([]);

const printableOpen = ref(false);
const printableKind = ref<'prescription' | 'lab' | 'certificate'>('prescription');
const printablePrescription = ref<TelemedicinePrescription | null>(null);
const printableLabOrder = ref<TelemedicineLabOrder | null>(null);
const printableCertificate = ref<TelemedicineCertificate | null>(null);

const doctorDisplayName = computed(() => {
    const raw = props.session.doctor.name.trim();
    if (/^(Dr\.?|Dra\.?)\s+/i.test(raw)) {
        return raw;
    }
    return `Dr. ${raw}`;
});

const doctorWithArticle = computed(() => {
    const isFemale = /^Dra\.?\s+/i.test(doctorDisplayName.value);
    return `${isFemale ? 'la' : 'el'} ${doctorDisplayName.value}`;
});

const doctorShortTitle = computed(() => {
    const prefix = /^Dra\.?\s+/i.test(doctorDisplayName.value) ? 'Dra.' : 'Dr.';
    return `${prefix} ${props.session.doctor.last_name || props.session.doctor.name}`;
});

const doctorShortWithArticle = computed(() => {
    const isFemale = /^Dra\.?\s+/i.test(doctorShortTitle.value);
    return `${isFemale ? 'la' : 'el'} ${doctorShortTitle.value}`;
});

const totalClinicalDocsCount = computed(
    () =>
        props.prescriptions.length +
        props.labOrders.length +
        props.certificates.length,
);

function selectTab(tab: PatientSidebarTab): void {
    activeTab.value = tab;
    if (tab === 'chat') {
        emit('chat-opened');
        void nextTick(() => scrollChatToBottom());
    } else if (tab === 'recipes') {
        emit('recipes-opened');
    }
}

function scrollChatToBottom(): void {
    if (chatScrollRef.value) {
        chatScrollRef.value.scrollTop = chatScrollRef.value.scrollHeight;
    }
}

watch(
    () => props.chatMessages.length,
    () => {
        if (activeTab.value === 'chat') {
            void nextTick(() => scrollChatToBottom());
        }
    },
);

function handleSendChat(): void {
    const text = chatInput.value.trim();
    if (!text) {
        return;
    }
    emit('send-chat', text);
    chatInput.value = '';
    void nextTick(() => scrollChatToBottom());
}

function triggerFilePicker(): void {
    if (isUploading.value) {
        return;
    }
    fileInputRef.value?.click();
}

function onFileInputChange(event: Event): void {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    if (file) {
        void uploadFile(file);
    }
    input.value = '';
}

function onDropFile(event: DragEvent): void {
    event.preventDefault();
    isDragOver.value = false;
    if (isUploading.value) {
        return;
    }
    const file = event.dataTransfer?.files?.[0];
    if (file) {
        void uploadFile(file);
    }
}

function validateClientFile(file: File): string | null {
    const allowedMime = ['application/pdf', 'image/jpeg', 'image/png'];
    const ext = file.name.split('.').pop()?.toLowerCase() ?? '';
    const allowedExt = ['pdf', 'jpg', 'jpeg', 'png'];

    if (!allowedMime.includes(file.type) && !allowedExt.includes(ext)) {
        return 'Solo se permiten archivos PDF, JPG o PNG.';
    }

    if (file.size > 10 * 1024 * 1024) {
        return 'El archivo supera el límite permitido de 10 MB.';
    }

    return null;
}

async function uploadFile(file: File): Promise<void> {
    uploadError.value = null;
    const clientError = validateClientFile(file);
    if (clientError) {
        uploadError.value = clientError;
        return;
    }

    isUploading.value = true;
    uploadProgress.value = 0;
    uploadingFileName.value = file.name;

    const formData = new FormData();
    formData.append('file', file);
    formData.append('document_date', new Date().toISOString().slice(0, 10));

    try {
        const response = await axios.post<{
            document: TelemedicineAttachment;
            storage_quota: TelemedicineStorageQuota | null;
        }>(props.uploadUrl, formData, {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            onUploadProgress: (progressEvent) => {
                if (progressEvent.total && progressEvent.total > 0) {
                    uploadProgress.value = Math.min(
                        99,
                        Math.round((progressEvent.loaded / progressEvent.total) * 100),
                    );
                }
            },
        });

        uploadProgress.value = 100;
        const created = response.data.document;
        justUploadedIds.value = [created.id, ...justUploadedIds.value];
        emit('attachment-uploaded', {
            document: created,
            storageQuota: response.data.storage_quota ?? null,
        });
    } catch (error) {
        if (axios.isAxiosError(error)) {
            const data = error.response?.data as
                | { message?: string; errors?: Record<string, string[]> }
                | undefined;
            const firstValidation = data?.errors
                ? Object.values(data.errors)[0]?.[0]
                : null;
            uploadError.value =
                firstValidation ||
                data?.message ||
                'No se pudo subir el estudio. Intenta nuevamente.';
        } else {
            uploadError.value = 'No se pudo subir el estudio. Intenta nuevamente.';
        }
    } finally {
        isUploading.value = false;
        uploadingFileName.value = '';
    }
}

function openPrintablePrescription(rx: TelemedicinePrescription): void {
    printableKind.value = 'prescription';
    printablePrescription.value = rx;
    printableLabOrder.value = null;
    printableCertificate.value = null;
    printableOpen.value = true;
}

function openPrintableLab(order: TelemedicineLabOrder): void {
    printableKind.value = 'lab';
    printableLabOrder.value = order;
    printablePrescription.value = null;
    printableCertificate.value = null;
    printableOpen.value = true;
}

function openPrintableCertificate(cert: TelemedicineCertificate): void {
    printableKind.value = 'certificate';
    printableCertificate.value = cert;
    printablePrescription.value = null;
    printableLabOrder.value = null;
    printableOpen.value = true;
}

function printDocument(): void {
    window.print();
}

function goToClinicalUpdates(): void {
    selectTab('recipes');
    emit('dismiss-clinical-banner');
}
</script>

<template>
    <aside
        class="tlm-sidebar-card d-flex flex-column h-100 min-w-0"
        aria-label="Panel clínico de la videoconsulta"
    >
        <!-- Control segmentado superior (3 pestañas) -->
        <div
            class="tlm-segmented-tabs d-grid flex-shrink-0"
            role="tablist"
            aria-label="Herramientas de la consulta"
        >
            <button
                type="button"
                role="tab"
                class="tlm-segmented-tab"
                :class="{ 'is-active': activeTab === 'chat' }"
                :aria-selected="activeTab === 'chat'"
                @click="selectTab('chat')"
            >
                <MessageSquare :size="15" aria-hidden="true" class="d-none d-xxl-inline flex-shrink-0" />
                <span class="text-truncate">
                    1. Chat en vivo
                    <template v-if="unreadChatCount > 0">
                        ({{ unreadChatCount }})
                    </template>
                </span>
            </button>

            <button
                type="button"
                role="tab"
                class="tlm-segmented-tab"
                :class="{ 'is-active': activeTab === 'files' }"
                :aria-selected="activeTab === 'files'"
                @click="selectTab('files')"
            >
                <span class="text-truncate">
                    2. Estudios y Archivos ({{ attachments.length }})
                </span>
            </button>

            <button
                type="button"
                role="tab"
                class="tlm-segmented-tab position-relative"
                :class="{ 'is-active': activeTab === 'recipes' }"
                :aria-selected="activeTab === 'recipes'"
                @click="selectTab('recipes')"
            >
                <span class="text-truncate">
                    3. Récipe e Indicaciones
                    <template v-if="hasNewClinicalUpdate"> (¡Nuevo!)</template>
                </span>
                <span
                    v-if="hasNewClinicalUpdate"
                    class="tlm-tab-new-dot"
                    aria-hidden="true"
                />
            </button>
        </div>

        <!-- Contenido scrollable de la pestaña activa -->
        <div class="flex-grow-1 overflow-y-auto px-3 pb-3 min-h-0 d-flex flex-column">
            <!-- PESTAÑA 1: CHAT EN VIVO -->
            <div
                v-show="activeTab === 'chat'"
                class="tlm-tab-panel tlm-tab-panel--chat"
                role="tabpanel"
            >
                <div
                    ref="chatScrollRef"
                    class="tlm-chat-list flex-grow-1 overflow-y-auto d-flex flex-column gap-2 py-2"
                >
                    <div
                        v-if="chatMessages.length === 0"
                        class="d-flex flex-column align-items-center justify-content-center my-auto text-center text-body-secondary clinic-text-sm px-3"
                    >
                        <MessageSquare :size="28" class="mb-2 opacity-50" aria-hidden="true" />
                        <p class="mb-0">
                            Escribe aquí para comunicarte al instante con {{ doctorDisplayName }}.
                        </p>
                    </div>

                    <div
                        v-for="msg in chatMessages"
                        :key="msg.id"
                        class="d-flex flex-column"
                        :class="
                            msg.senderRole === 'guest'
                                ? 'align-items-end'
                                : 'align-items-start'
                        "
                    >
                        <div
                            class="tlm-chat-bubble"
                            :class="
                                msg.senderRole === 'guest'
                                    ? 'is-self'
                                    : 'is-doctor'
                            "
                        >
                            <div class="tlm-chat-bubble__meta mb-1">
                                {{ msg.senderName }} · {{ msg.sentAt }}
                            </div>
                            <div>{{ msg.text }}</div>
                        </div>
                    </div>
                </div>

                <form
                    class="d-flex align-items-center gap-2 pt-2 border-top tlm-divider flex-shrink-0"
                    @submit.prevent="handleSendChat"
                >
                    <label for="tlm-patient-chat-input" class="visually-hidden">
                        Mensaje para el médico
                    </label>
                    <input
                        id="tlm-patient-chat-input"
                        v-model="chatInput"
                        type="text"
                        class="form-control tlm-chat-input"
                        placeholder="Escribir mensaje al médico..."
                        autocomplete="off"
                    />
                    <button
                        type="submit"
                        class="btn tlm-btn-accent tlm-send-btn d-inline-flex align-items-center justify-content-center gap-1 flex-shrink-0"
                        :disabled="!chatInput.trim()"
                        aria-label="Enviar mensaje"
                    >
                        <Send :size="16" aria-hidden="true" />
                        <span>Enviar</span>
                    </button>
                </form>
            </div>

            <!-- PESTAÑA 2: ESTUDIOS Y ARCHIVOS -->
            <div
                v-show="activeTab === 'files'"
                class="tlm-tab-panel tlm-tab-panel--stack"
                role="tabpanel"
            >
                <div class="tlm-info-mint d-flex align-items-start gap-2">
                    <Info :size="17" class="flex-shrink-0 mt-1" aria-hidden="true" />
                    <span class="clinic-text-sm">
                        Sube tus informes PDF o imágenes médicas aquí.
                        <strong>{{ doctorWithArticle.charAt(0).toUpperCase() + doctorWithArticle.slice(1) }}</strong> los verá en tiempo real apenas se complete la carga.
                    </span>
                </div>

                <!-- Zona Drag & Drop integrada -->
                <div
                    class="tlm-dropzone text-center"
                    :class="{ 'is-dragover': isDragOver, 'is-busy': isUploading }"
                    role="button"
                    tabindex="0"
                    aria-label="Subir nuevo estudio o imagen médica PDF, JPG o PNG"
                    @click="triggerFilePicker"
                    @keydown.enter.prevent="triggerFilePicker"
                    @keydown.space.prevent="triggerFilePicker"
                    @dragover.prevent="isDragOver = true"
                    @dragleave.prevent="isDragOver = false"
                    @drop="onDropFile"
                >
                    <input
                        ref="fileInputRef"
                        type="file"
                        class="d-none"
                        accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png"
                        @change="onFileInputChange"
                    />
                    <UploadCloud
                        :size="30"
                        class="tlm-dropzone__icon mb-2"
                        aria-hidden="true"
                    />
                    <div class="fw-semibold clinic-text-sm text-body">
                        <template v-if="isUploading">
                            Subiendo {{ uploadingFileName }}... {{ uploadProgress }}%
                        </template>
                        <template v-else>
                            + Subir nuevo estudio o imagen (PDF, JPG, PNG)
                        </template>
                    </div>
                    <div class="clinic-text-xs text-body-secondary mt-1">
                        Sincronización instantánea con el consultorio del médico · Máx. 10 MB
                    </div>

                    <div
                        v-if="isUploading"
                        class="tlm-upload-progress mt-3"
                        role="progressbar"
                        :aria-valuenow="uploadProgress"
                        aria-valuemin="0"
                        aria-valuemax="100"
                    >
                        <div
                            class="tlm-upload-progress__bar"
                            :style="{ transform: `scaleX(${uploadProgress / 100})` }"
                        />
                    </div>
                </div>

                <Transition name="tlm-fade">
                    <div
                        v-if="uploadError"
                        role="alert"
                        class="alert alert-danger py-2 px-3 mb-0 clinic-text-xs"
                    >
                        {{ uploadError }}
                    </div>
                </Transition>

                <div
                    v-if="storageQuota"
                    class="d-flex align-items-center justify-content-between clinic-text-xs text-body-secondary"
                >
                    <span>Almacenamiento privado</span>
                    <span class="clinic-tabular">
                        {{ storageQuota.usedFormatted }} / {{ storageQuota.quotaFormatted }}
                    </span>
                </div>

                <!-- Lista de documentos adjuntos -->
                <div class="d-flex flex-column gap-2">
                    <h3 class="clinic-text-sm fw-bold mb-1">
                        Documentos adjuntos para la consulta ({{ attachments.length }})
                    </h3>

                    <div
                        v-if="attachments.length === 0"
                        class="tlm-empty-box text-center clinic-text-sm text-body-secondary py-4 px-3"
                    >
                        Aún no has adjuntado estudios para esta teleconsulta.
                    </div>

                    <TransitionGroup name="tlm-list" tag="div" class="d-flex flex-column gap-2">
                        <article
                            v-for="doc in attachments"
                            :key="doc.id"
                            class="tlm-doc-card d-flex align-items-start justify-content-between gap-2"
                        >
                            <div class="d-flex align-items-start gap-2 min-w-0">
                                <span
                                    class="tlm-doc-icon flex-shrink-0"
                                    :class="doc.file_kind === 'image' ? 'is-image' : 'is-pdf'"
                                    aria-hidden="true"
                                >
                                    <FileImage v-if="doc.file_kind === 'image'" :size="18" />
                                    <FileText v-else :size="18" />
                                </span>

                                <div class="min-w-0">
                                    <div
                                        class="clinic-text-sm fw-semibold text-truncate"
                                        :title="doc.original_name"
                                    >
                                        {{ doc.original_name }}
                                    </div>
                                    <div class="clinic-text-xs text-body-secondary">
                                        {{ doc.size_formatted }} ·
                                        <span class="tlm-doc-synced">
                                            <template v-if="justUploadedIds.includes(doc.id)">
                                                ✓ Sincronizado con el médico
                                            </template>
                                            <template v-else>
                                                Visible para {{ doctorShortWithArticle }} ✓
                                            </template>
                                        </span>
                                    </div>

                                    <Transition name="tlm-fade">
                                        <div
                                            v-if="doctorReviewingDocumentId === doc.id"
                                            class="tlm-doc-reviewing mt-2 d-inline-flex align-items-center gap-1"
                                            role="status"
                                        >
                                            <Eye :size="13" aria-hidden="true" />
                                            <span>
                                                {{ doctorShortWithArticle.charAt(0).toUpperCase() + doctorShortWithArticle.slice(1) }} lo está revisando ahora
                                            </span>
                                        </div>
                                    </Transition>
                                </div>
                            </div>

                            <div class="d-flex flex-column align-items-end gap-1 flex-shrink-0">
                                <button
                                    type="button"
                                    class="btn btn-sm tlm-present-btn d-inline-flex align-items-center gap-1"
                                    :class="{ 'is-active': presentingDocumentId === doc.id }"
                                    @click="emit('toggle-present-attachment', doc)"
                                >
                                    <EyeOff v-if="presentingDocumentId === doc.id" :size="14" aria-hidden="true" />
                                    <Eye v-else :size="14" aria-hidden="true" />
                                    <span>
                                        {{
                                            presentingDocumentId === doc.id
                                                ? 'Dejar de mostrar'
                                                : 'Mostrar en consulta'
                                        }}
                                    </span>
                                </button>
                                <a
                                    :href="doc.download_url"
                                    class="clinic-text-xs text-decoration-none tlm-doc-download d-inline-flex align-items-center gap-1"
                                >
                                    <Download :size="12" aria-hidden="true" />
                                    <span>Descargar</span>
                                </a>
                            </div>
                        </article>
                    </TransitionGroup>
                </div>
            </div>

            <!-- PESTAÑA 3: RÉCIPE E INDICACIONES (solo lectura en tiempo real) -->
            <div
                v-show="activeTab === 'recipes'"
                class="tlm-tab-panel tlm-tab-panel--stack"
                role="tabpanel"
            >
                <div
                    v-if="totalClinicalDocsCount === 0"
                    class="tlm-empty-box d-flex flex-column align-items-center text-center py-5 px-3"
                >
                    <Pill :size="30" class="mb-2 opacity-50" aria-hidden="true" />
                    <div class="fw-semibold clinic-text-sm">
                        Aún no hay récipes ni indicaciones emitidas
                    </div>
                    <p class="clinic-text-xs text-body-secondary mb-0 mt-1">
                        Cuando {{ doctorWithArticle }} guarde una prescripción, orden de laboratorio o constancia, aparecerá aquí al instante.
                    </p>
                </div>

                <!-- Récipes médicos -->
                <div v-if="prescriptions.length > 0" class="d-flex flex-column gap-2">
                    <h3 class="clinic-text-sm fw-bold d-flex align-items-center gap-2 mb-0">
                        <Pill :size="16" class="tlm-accent-icon" aria-hidden="true" />
                        <span>Récipes médicos ({{ prescriptions.length }})</span>
                    </h3>
                    <article
                        v-for="rx in prescriptions"
                        :key="rx.id"
                        class="tlm-clinical-card d-flex flex-column gap-2"
                    >
                        <div class="d-flex align-items-start justify-content-between gap-2">
                            <div>
                                <div class="fw-bold clinic-text-sm tlm-accent-text">
                                    {{ rx.code }}
                                </div>
                                <div class="clinic-text-xs text-body-secondary">
                                    {{ rx.issued_at }} · {{ rx.doctor_name }}
                                </div>
                            </div>
                            <button
                                type="button"
                                class="btn btn-sm btn-outline-secondary tlm-pdf-btn d-inline-flex align-items-center gap-1"
                                @click="openPrintablePrescription(rx)"
                            >
                                <Printer :size="14" aria-hidden="true" />
                                <span>Descargar PDF</span>
                            </button>
                        </div>

                        <ul class="list-unstyled mb-0 d-flex flex-column gap-2">
                            <li
                                v-for="(item, idx) in rx.items"
                                :key="`${rx.id}-${idx}`"
                                class="tlm-rx-item"
                            >
                                <div class="fw-semibold clinic-text-sm">
                                    {{ item.drug }} — {{ item.presentation }}
                                </div>
                                <div class="clinic-text-xs text-body-secondary">
                                    {{ item.dosage }} · {{ item.frequency }} · {{ item.duration }}
                                </div>
                                <div v-if="item.instructions" class="clinic-text-xs mt-1">
                                    {{ item.instructions }}
                                </div>
                            </li>
                        </ul>

                        <p v-if="rx.notes" class="clinic-text-xs text-body-secondary mb-0">
                            <strong>Indicaciones:</strong> {{ rx.notes }}
                        </p>
                    </article>
                </div>

                <!-- Órdenes de laboratorio -->
                <div v-if="labOrders.length > 0" class="d-flex flex-column gap-2">
                    <h3 class="clinic-text-sm fw-bold d-flex align-items-center gap-2 mb-0">
                        <FlaskConical :size="16" class="tlm-accent-icon" aria-hidden="true" />
                        <span>Órdenes de laboratorio ({{ labOrders.length }})</span>
                    </h3>
                    <article
                        v-for="order in labOrders"
                        :key="order.id"
                        class="tlm-clinical-card d-flex flex-column gap-2"
                    >
                        <div class="d-flex align-items-start justify-content-between gap-2">
                            <div>
                                <div class="fw-bold clinic-text-sm tlm-accent-text">
                                    {{ order.code }}
                                </div>
                                <div class="clinic-text-xs text-body-secondary">
                                    Prioridad: {{ order.priority }} · {{ order.issued_at }}
                                </div>
                            </div>
                            <button
                                type="button"
                                class="btn btn-sm btn-outline-secondary tlm-pdf-btn d-inline-flex align-items-center gap-1"
                                @click="openPrintableLab(order)"
                            >
                                <Printer :size="14" aria-hidden="true" />
                                <span>Descargar PDF</span>
                            </button>
                        </div>
                        <div class="d-flex flex-wrap gap-1">
                            <span
                                v-for="study in order.studies"
                                :key="study"
                                class="tlm-study-chip"
                            >
                                {{ study }}
                            </span>
                        </div>
                    </article>
                </div>

                <!-- Constancias y reposos -->
                <div v-if="certificates.length > 0" class="d-flex flex-column gap-2">
                    <h3 class="clinic-text-sm fw-bold d-flex align-items-center gap-2 mb-0">
                        <FileBadge :size="16" class="tlm-accent-icon" aria-hidden="true" />
                        <span>Constancias y reposos ({{ certificates.length }})</span>
                    </h3>
                    <article
                        v-for="cert in certificates"
                        :key="cert.id"
                        class="tlm-clinical-card d-flex flex-column gap-1"
                    >
                        <div class="d-flex align-items-start justify-content-between gap-2">
                            <div>
                                <div class="fw-bold clinic-text-sm tlm-accent-text">
                                    {{ cert.type_label }} · {{ cert.code }}
                                </div>
                                <div class="clinic-text-xs text-body-secondary">
                                    <template v-if="cert.type === 'rest'">
                                        {{ cert.rest_days }} día(s) ({{ cert.start_date }} al {{ cert.end_date }})
                                    </template>
                                    <template v-else>
                                        Fecha: {{ cert.start_date }}
                                    </template>
                                </div>
                            </div>
                            <button
                                type="button"
                                class="btn btn-sm btn-outline-secondary tlm-pdf-btn d-inline-flex align-items-center gap-1"
                                @click="openPrintableCertificate(cert)"
                            >
                                <Printer :size="14" aria-hidden="true" />
                                <span>PDF</span>
                            </button>
                        </div>
                    </article>
                </div>
            </div>
        </div>

        <!-- Banner inferior sutil cuando el médico emite una actualización -->
        <Transition name="tlm-fade">
            <button
                v-if="clinicalUpdateBannerText"
                type="button"
                class="tlm-clinical-banner m-3 mt-0 d-flex align-items-center gap-2 text-start"
                @click="goToClinicalUpdates"
            >
                <Bell :size="16" class="flex-shrink-0" aria-hidden="true" />
                <span class="clinic-text-xs fw-medium">
                    {{ clinicalUpdateBannerText }}
                </span>
            </button>
        </Transition>

        <!-- Visor imprimible / PDF de récipes, órdenes y constancias -->
        <Teleport to="body">
            <div
                v-if="printableOpen"
                class="tlm-print-backdrop d-flex align-items-center justify-content-center p-3"
                role="dialog"
                aria-modal="true"
                aria-label="Vista previa para descarga o impresión PDF"
                @click.self="printableOpen = false"
            >
                <div class="tlm-print-dialog d-flex flex-column">
                    <div class="d-flex align-items-center justify-content-between gap-2 px-4 py-3 border-bottom tlm-divider">
                        <h3 class="clinic-text-title fw-bold mb-0">
                            <template v-if="printableKind === 'prescription'">
                                Récipe Médico · {{ printablePrescription?.code }}
                            </template>
                            <template v-else-if="printableKind === 'lab'">
                                Orden de Laboratorio · {{ printableLabOrder?.code }}
                            </template>
                            <template v-else>
                                {{ printableCertificate?.type_label }} · {{ printableCertificate?.code }}
                            </template>
                        </h3>
                        <button
                            type="button"
                            class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center justify-content-center"
                            aria-label="Cerrar vista previa"
                            @click="printableOpen = false"
                        >
                            <X :size="16" aria-hidden="true" />
                        </button>
                    </div>

                    <div class="p-4 overflow-y-auto tlm-print-body">
                        <div class="d-flex flex-wrap justify-content-between gap-2 pb-3 mb-3 border-bottom tlm-divider">
                            <div>
                                <div class="fw-bold">{{ doctorDisplayName }}</div>
                                <div class="clinic-text-xs text-body-secondary">
                                    {{ session.specialty_name }} · Consulta {{ session.booking_code }}
                                </div>
                            </div>
                            <div class="text-md-end clinic-text-xs text-body-secondary">
                                <div><strong>Paciente:</strong> {{ session.patient.name }}</div>
                                <div>
                                    {{
                                        printablePrescription?.issued_at ||
                                        printableLabOrder?.issued_at ||
                                        printableCertificate?.issued_at
                                    }}
                                </div>
                            </div>
                        </div>

                        <template v-if="printableKind === 'prescription' && printablePrescription">
                            <div
                                v-for="(item, idx) in printablePrescription.items"
                                :key="idx"
                                class="py-2 border-bottom tlm-divider"
                            >
                                <div class="fw-semibold">
                                    {{ idx + 1 }}. {{ item.drug }} — {{ item.presentation }}
                                </div>
                                <div class="clinic-text-sm text-body-secondary">
                                    Dosis: {{ item.dosage }} · Frecuencia: {{ item.frequency }} · Duración: {{ item.duration }}
                                </div>
                                <div v-if="item.instructions" class="clinic-text-sm mt-1">
                                    Indicaciones: {{ item.instructions }}
                                </div>
                            </div>
                            <p v-if="printablePrescription.notes" class="mt-3 mb-0 clinic-text-sm">
                                <strong>Observaciones:</strong> {{ printablePrescription.notes }}
                            </p>
                        </template>

                        <template v-else-if="printableKind === 'lab' && printableLabOrder">
                            <p class="clinic-text-sm">
                                <strong>Prioridad:</strong> {{ printableLabOrder.priority }}
                            </p>
                            <ul class="clinic-text-sm">
                                <li v-for="study in printableLabOrder.studies" :key="study">
                                    {{ study }}
                                </li>
                            </ul>
                        </template>

                        <template v-else-if="printableCertificate">
                            <p class="clinic-text-sm">
                                Se hace constar que <strong>{{ session.patient.name }}</strong> fue atendido(a) en teleconsulta de <strong>{{ session.specialty_name }}</strong>.
                            </p>
                            <p v-if="printableCertificate.type === 'rest'" class="clinic-text-sm">
                                Reposo indicado por <strong>{{ printableCertificate.rest_days }} día(s)</strong> del {{ printableCertificate.start_date }} al {{ printableCertificate.end_date }}.
                            </p>
                            <p v-if="printableCertificate.diagnosis" class="clinic-text-sm">
                                <strong>Diagnóstico:</strong>
                                <span v-if="printableCertificate.cie10_code"> [{{ printableCertificate.cie10_code }}]</span>
                                {{ printableCertificate.diagnosis }}
                            </p>
                        </template>
                    </div>

                    <div class="d-flex justify-content-end gap-2 px-4 py-3 border-top tlm-divider">
                        <button
                            type="button"
                            class="btn btn-outline-secondary tlm-pdf-btn"
                            @click="printableOpen = false"
                        >
                            Cerrar
                        </button>
                        <button
                            type="button"
                            class="btn tlm-btn-accent tlm-pdf-btn d-inline-flex align-items-center gap-2"
                            @click="printDocument"
                        >
                            <Printer :size="16" aria-hidden="true" />
                            <span>Imprimir / Guardar PDF</span>
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>
    </aside>
</template>

<style scoped>
.tlm-sidebar-card {
    background-color: var(--tlm-card-bg);
    border: 1px solid var(--tlm-border);
    border-radius: 1rem;
    overflow: hidden;
}

.tlm-segmented-tabs {
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 0.25rem;
    padding: 0.35rem;
    margin: 0.85rem;
    border-radius: 0.625rem;
    background-color: var(--tlm-surface-subtle);
    border: 1px solid var(--tlm-border);
}

.tlm-segmented-tab {
    min-height: 2.625rem;
    padding: 0.4rem 0.45rem;
    border: 0;
    border-radius: 0.5rem;
    background-color: transparent;
    color: var(--tlm-muted);
    font-size: var(--clinic-text-xs);
    font-weight: 600;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.3rem;
    cursor: pointer;
    transition:
        background-color 160ms ease,
        color 160ms ease;
}

.tlm-segmented-tab.is-active {
    background-color: var(--tlm-accent);
    color: #ffffff;
}

.tlm-segmented-tab:focus-visible {
    outline: 3px solid var(--tlm-accent);
    outline-offset: 1px;
}

.tlm-tab-panel {
    display: flex;
    flex-direction: column;
}

.tlm-tab-panel--chat {
    flex: 1 1 auto;
    min-height: 0;
}

.tlm-tab-panel--stack {
    gap: 1rem;
}

.tlm-tab-new-dot {
    position: absolute;
    top: 0.35rem;
    right: 0.35rem;
    width: 0.55rem;
    height: 0.55rem;
    border-radius: 9999px;
    background-color: #10b981;
}

.tlm-info-mint {
    padding: 0.7rem 0.85rem;
    border-radius: 0.75rem;
    background-color: var(--tlm-mint-soft);
    border: 1px solid var(--tlm-border);
    color: var(--tlm-accent-text);
}

.tlm-dropzone {
    border: 2px dashed var(--tlm-accent);
    background-color: var(--tlm-dropzone-bg);
    border-radius: 0.85rem;
    padding: 1.5rem 1rem;
    cursor: pointer;
    transition:
        background-color 160ms ease,
        border-color 160ms ease,
        transform 150ms ease;
}

.tlm-dropzone:hover,
.tlm-dropzone.is-dragover {
    background-color: var(--tlm-mint-soft);
    transform: translate3d(0, -1px, 0);
}

.tlm-dropzone:focus-visible {
    outline: 3px solid var(--tlm-accent);
    outline-offset: 2px;
}

.tlm-dropzone.is-busy {
    opacity: 0.85;
    cursor: progress;
}

.tlm-dropzone__icon {
    color: var(--tlm-accent);
}

.tlm-upload-progress {
    width: 100%;
    height: 0.45rem;
    border-radius: 9999px;
    background-color: rgba(30, 158, 137, 0.2);
    overflow: hidden;
}

.tlm-upload-progress__bar {
    width: 100%;
    height: 100%;
    background-color: var(--tlm-accent);
    transform-origin: left center;
    transition: transform 140ms linear;
}

.tlm-empty-box {
    border: 1px dashed var(--tlm-border);
    border-radius: 0.75rem;
    background-color: var(--tlm-surface-subtle);
}

.tlm-doc-card {
    border: 1px solid var(--tlm-border);
    border-radius: 0.85rem;
    padding: 0.75rem;
    background-color: var(--tlm-card-bg);
}

.tlm-doc-icon {
    width: 2.25rem;
    height: 2.25rem;
    border-radius: 0.5rem;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}

.tlm-doc-icon.is-pdf {
    background-color: rgba(220, 38, 38, 0.1);
    color: #dc2626;
}

.tlm-doc-icon.is-image {
    background-color: rgba(30, 158, 137, 0.14);
    color: var(--tlm-accent-text);
}

.tlm-doc-synced {
    color: var(--tlm-accent-text);
    font-weight: 500;
}

.tlm-doc-reviewing {
    padding: 0.25rem 0.6rem;
    border-radius: 0.45rem;
    background-color: var(--tlm-code-bg);
    color: var(--tlm-code-fg);
    font-size: var(--clinic-text-xs);
    font-weight: 600;
}

.tlm-present-btn {
    min-height: 2.25rem;
    border-radius: 0.5rem;
    font-size: var(--clinic-text-xs);
    font-weight: 600;
    background-color: var(--tlm-code-bg);
    color: var(--tlm-code-fg);
    border: 1px solid transparent;
    white-space: nowrap;
}

.tlm-present-btn.is-active {
    background-color: var(--tlm-accent);
    color: #ffffff;
}

.tlm-present-btn:focus-visible {
    outline: 3px solid var(--tlm-accent);
    outline-offset: 2px;
}

.tlm-doc-download {
    color: var(--tlm-muted);
}

.tlm-chat-list {
    min-height: 12rem;
}

.tlm-chat-bubble {
    max-width: 86%;
    padding: 0.55rem 0.85rem;
    border-radius: 0.85rem;
    font-size: var(--clinic-text-sm);
    line-height: 1.4;
}

.tlm-chat-bubble.is-self {
    background-color: var(--tlm-accent);
    color: #ffffff;
}

.tlm-chat-bubble.is-doctor {
    background-color: var(--tlm-surface-subtle);
    color: var(--tlm-text);
    border: 1px solid var(--tlm-border);
}

.tlm-chat-bubble__meta {
    font-size: 0.7rem;
    opacity: 0.8;
    font-weight: 600;
}

.tlm-chat-input {
    min-height: 2.625rem;
}

.tlm-send-btn,
.tlm-pdf-btn {
    min-height: 2.625rem;
    border-radius: 0.6rem;
    font-weight: 600;
}

.tlm-btn-accent {
    background-color: var(--tlm-accent);
    border-color: var(--tlm-accent);
    color: #ffffff;
}

.tlm-btn-accent:hover:not(:disabled) {
    background-color: var(--tlm-accent-hover);
    border-color: var(--tlm-accent-hover);
    color: #ffffff;
}

.tlm-accent-icon,
.tlm-accent-text {
    color: var(--tlm-accent-text);
}

.tlm-clinical-card {
    border: 1px solid var(--tlm-border);
    border-radius: 0.85rem;
    padding: 0.85rem;
    background-color: var(--tlm-card-bg);
}

.tlm-rx-item {
    padding: 0.5rem 0.65rem;
    border-radius: 0.5rem;
    background-color: var(--tlm-surface-subtle);
}

.tlm-study-chip {
    padding: 0.25rem 0.6rem;
    border-radius: 9999px;
    background-color: var(--tlm-mint-soft);
    color: var(--tlm-accent-text);
    font-size: var(--clinic-text-xs);
    font-weight: 600;
}

.tlm-clinical-banner {
    border: 1px solid var(--tlm-live-border);
    background-color: var(--tlm-mint-soft);
    color: var(--tlm-live-fg);
    border-radius: 0.75rem;
    padding: 0.65rem 0.85rem;
    cursor: pointer;
    transition: background-color 150ms ease;
}

.tlm-clinical-banner:hover {
    background-color: var(--tlm-live-bg);
}

.tlm-divider {
    border-color: var(--tlm-border) !important;
}

.tlm-print-backdrop {
    position: fixed;
    inset: 0;
    z-index: 1095;
    background-color: rgba(15, 23, 42, 0.55);
}

.tlm-print-dialog {
    width: min(100%, 42rem);
    max-height: 90dvh;
    background-color: var(--tlm-card-bg);
    color: var(--tlm-text);
    border: 1px solid var(--tlm-border);
    border-radius: 1rem;
    overflow: hidden;
    box-shadow: 0 24px 60px rgba(0, 0, 0, 0.35);
}

.tlm-fade-enter-active,
.tlm-fade-leave-active,
.tlm-list-enter-active,
.tlm-list-leave-active {
    transition: opacity 200ms ease, transform 200ms ease;
}

.tlm-fade-enter-from,
.tlm-fade-leave-to,
.tlm-list-enter-from,
.tlm-list-leave-to {
    opacity: 0;
    transform: translate3d(0, 4px, 0);
}

@media (prefers-reduced-motion: reduce) {
    .tlm-fade-enter-active,
    .tlm-fade-leave-active,
    .tlm-list-enter-active,
    .tlm-list-leave-active {
        transition: none;
    }
}
</style>
