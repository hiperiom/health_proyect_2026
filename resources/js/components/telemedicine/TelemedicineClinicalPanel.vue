<script setup lang="ts">
import {
    Check,
    Download,
    Eye,
    EyeOff,
    FileBadge,
    FileImage,
    FileText,
    FlaskConical,
    Info,
    Loader2,
    MessageSquare,
    Paperclip,
    Pill,
    Plus,
    Printer,
    RefreshCw,
    Save,
    Search,
    Send,
    ShieldAlert,
    Trash2,
    X,
} from '@lucide/vue';
import { computed, nextTick, onBeforeUnmount, reactive, ref, watch } from 'vue';
import { RichTextContent, RichTextEditor } from '@/components/ui/rich-text';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { telemedicineJsonRequest } from '@/lib/openviduClient';
import { validate as validateAntecedentRoute } from '@/routes/telemedicine/antecedents';
import {
    destroy as destroyCertificateRoute,
    store as storeCertificateRoute,
} from '@/routes/telemedicine/certificates';
import {
    destroy as destroyLabOrderRoute,
    store as storeLabOrderRoute,
} from '@/routes/telemedicine/lab-orders';
import { update as updateNotesRoute } from '@/routes/telemedicine/notes';
import {
    destroy as destroyPrescriptionRoute,
    store as storePrescriptionRoute,
} from '@/routes/telemedicine/prescriptions';
import type {
    PatientAllergyItem,
    PatientAntecedentType,
    PatientConditionItem,
    PatientHistoryItem,
} from '@/types/patient_medical_history';
import type {
    RoomChatMessage,
    TelemedicineAttachment,
    TelemedicineCertificate,
    TelemedicineHistorySnapshot,
    TelemedicineLabOrder,
    TelemedicinePrescription,
    TelemedicinePrescriptionItem,
    TelemedicineSessionDto,
} from '@/types/telemedicine';

const props = withDefaults(
    defineProps<{
        session: TelemedicineSessionDto;
        chatMessages: RoomChatMessage[];
        unreadChatCount: number;
        patientPresentingDocumentId?: number | null;
        reviewingDocumentId?: number | null;
        hasNewAttachments?: boolean;
        refreshingAttachments?: boolean;
    }>(),
    {
        patientPresentingDocumentId: null,
        reviewingDocumentId: null,
        hasNewAttachments: false,
        refreshingAttachments: false,
    },
);

const emit = defineEmits<{
    'notes-saved': [notes: string];
    'history-updated': [snapshot: TelemedicineHistorySnapshot];
    'prescriptions-updated': [items: TelemedicinePrescription[]];
    'lab-orders-updated': [items: TelemedicineLabOrder[]];
    'certificates-updated': [items: TelemedicineCertificate[]];
    'preview-prescription': [prescription: TelemedicinePrescription];
    'preview-certificate': [certificate: TelemedicineCertificate];
    'toggle-review-attachment': [attachment: TelemedicineAttachment];
    'refresh-attachments': [];
    'send-chat': [text: string];
    'chat-opened': [];
    'files-opened': [];
    notify: [payload: { title: string; message: string }];
}>();

type MainTab = 'clinical' | 'files' | 'chat';
type ClinicalSubTab = 'history' | 'prescriptions' | 'labs' | 'certificates';

const activeMainTab = ref<MainTab>('clinical');
const activeSubTab = ref<ClinicalSubTab>('history');

const chatInput = ref('');
const chatScrollRef = ref<HTMLElement | null>(null);

const attachmentsList = computed(() => props.session.attachments ?? []);

function selectMainTab(tab: MainTab): void {
    activeMainTab.value = tab;
    if (tab === 'chat') {
        emit('chat-opened');
        void nextTick(() => scrollChatToBottom());
    } else if (tab === 'files') {
        emit('files-opened');
    }
}

function openHistoryTab(): void {
    activeMainTab.value = 'clinical';
    activeSubTab.value = 'history';
}

defineExpose({
    openHistoryTab,
});

function scrollChatToBottom(): void {
    if (chatScrollRef.value) {
        chatScrollRef.value.scrollTop = chatScrollRef.value.scrollHeight;
    }
}

watch(
    () => props.chatMessages.length,
    () => {
        if (activeMainTab.value === 'chat') {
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

// =========================================================================
// SUB-TAB 1: Historia Médica + Evolución con autoguardado real vía AJAX
// =========================================================================
const clinicalNotes = ref(props.session.clinical_notes ?? '');
const isSavingNotes = ref(false);
const notesSavedAt = ref<string | null>(null);
const notesError = ref<string | null>(null);
let autosaveTimer: ReturnType<typeof setTimeout> | null = null;

watch(
    () => props.session.id,
    () => {
        clinicalNotes.value = props.session.clinical_notes ?? '';
        notesSavedAt.value = null;
        notesError.value = null;
    },
);

onBeforeUnmount(() => {
    if (autosaveTimer) {
        clearTimeout(autosaveTimer);
    }
});

async function persistNotes(silent = false): Promise<void> {
    if (!props.session.can_manage_clinical_data) {
        return;
    }

    isSavingNotes.value = true;
    notesError.value = null;

    try {
        const res = await telemedicineJsonRequest<{
            clinical_notes: string;
            saved_at: string;
        }>(
            updateNotesRoute.url({ telemedicineSession: props.session.id }),
            'PATCH',
            {
                clinical_notes: clinicalNotes.value,
            },
        );

        notesSavedAt.value = res.saved_at;
        emit('notes-saved', res.clinical_notes);

        if (!silent) {
            emit('notify', {
                title: 'Evolución guardada',
                message: `Nota médica guardada a las ${res.saved_at} sin interrumpir el video.`,
            });
        }
    } catch (error) {
        notesError.value =
            error instanceof Error
                ? error.message
                : 'No se pudo guardar la nota.';
    } finally {
        isSavingNotes.value = false;
    }
}

function handleNotesInput(): void {
    if (!props.session.can_manage_clinical_data) {
        return;
    }
    if (autosaveTimer) {
        clearTimeout(autosaveTimer);
    }
    autosaveTimer = setTimeout(() => {
        void persistNotes(true);
    }, 1200);
}

// =========================================================================
// SUB-TAB 2: Récipes (Recetas Médicas) con alerta de alergia cruzada
// =========================================================================
const rxItemsDraft = ref<TelemedicinePrescriptionItem[]>([]);
const rxNotes = ref('');
const isSavingRx = ref(false);

const rxForm = reactive<TelemedicinePrescriptionItem>({
    drug: '',
    presentation: 'Tabletas 500 mg',
    dosage: '1 tableta',
    frequency: 'Cada 8 horas',
    duration: '5 días',
    instructions: '',
});

const validatingAntecedentKey = ref<string | null>(null);

const structuredAllergies = computed<PatientAllergyItem[]>(() =>
    (props.session.medical_history_snapshot.allergies ?? []).filter(
        (item): item is PatientAllergyItem =>
            typeof item === 'object' && item !== null && 'id' in item,
    ),
);

const normalizedAllergyNames = computed<string[]>(() => {
    const snap = props.session.medical_history_snapshot;
    if (snap.allergy_names && snap.allergy_names.length > 0) {
        return snap.allergy_names;
    }

    return (snap.allergies ?? []).map((item) =>
        typeof item === 'string' ? item : item.substance,
    );
});

const structuredConditions = computed<PatientConditionItem[]>(
    () => props.session.medical_history_snapshot.conditions ?? [],
);
const structuredSurgeries = computed<PatientHistoryItem[]>(
    () => props.session.medical_history_snapshot.surgeries ?? [],
);
const structuredHospitalizations = computed<PatientHistoryItem[]>(
    () => props.session.medical_history_snapshot.hospitalizations ?? [],
);
const structuredMedications = computed<PatientHistoryItem[]>(
    () => props.session.medical_history_snapshot.medications ?? [],
);

async function validateAntecedent(
    type: PatientAntecedentType,
    id: number,
    label: string,
): Promise<void> {
    if (!props.session.can_manage_clinical_data) {
        return;
    }

    const key = `${type}-${id}`;
    validatingAntecedentKey.value = key;
    try {
        const response = await telemedicineJsonRequest<{
            medical_history_snapshot: TelemedicineHistorySnapshot;
        }>(
            validateAntecedentRoute({
                telemedicineSession: props.session.id,
                type,
                id,
            }).url,
            'POST',
        );
        emit('history-updated', response.medical_history_snapshot);
        emit('notify', {
            title: 'Antecedente verificado',
            message: `${label} quedó validado y firmado en la historia clínica.`,
        });
    } catch {
        emit('notify', {
            title: 'No se pudo validar',
            message: 'Intenta validar el antecedente nuevamente en unos segundos.',
        });
    } finally {
        validatingAntecedentKey.value = null;
    }
}

const allergyWarning = computed<string | null>(() => {
    const allergies = normalizedAllergyNames.value;
    if (allergies.length === 0) {
        return null;
    }

    const haystack = [rxForm.drug, ...rxItemsDraft.value.map((i) => i.drug)]
        .join(' ')
        .toLowerCase();

    if (!haystack.trim()) {
        return null;
    }

    for (const allergy of allergies) {
        const norm = allergy.toLowerCase();
        const terms = [norm];
        if (norm.includes('penicilina')) {
            terms.push('amoxicilina', 'ampicilina', 'sultamicilina', 'augmentin');
        }
        if (norm.includes('ibuprofeno') || norm.includes('aine')) {
            terms.push('ibuprofeno', 'diclofenac', 'naproxeno', 'ketoprofeno');
        }
        if (terms.some((t) => haystack.includes(t))) {
            return allergy;
        }
    }

    return null;
});

function addMedicationDraft(): void {
    if (!rxForm.drug.trim()) {
        return;
    }

    rxItemsDraft.value.push({
        drug: rxForm.drug.trim(),
        presentation: rxForm.presentation.trim() || 'Tabletas',
        dosage: rxForm.dosage.trim() || '1 unidad',
        frequency: rxForm.frequency.trim() || 'Cada 8 horas',
        duration: rxForm.duration.trim() || '5 días',
        instructions: rxForm.instructions?.trim() || '',
    });

    rxForm.drug = '';
    rxForm.instructions = '';
}

function removeMedicationDraft(index: number): void {
    rxItemsDraft.value.splice(index, 1);
}

async function submitPrescription(): Promise<void> {
    if (!props.session.can_manage_clinical_data) {
        return;
    }

    if (rxForm.drug.trim()) {
        addMedicationDraft();
    }

    if (rxItemsDraft.value.length === 0) {
        return;
    }

    isSavingRx.value = true;
    try {
        const res = await telemedicineJsonRequest<{
            prescription: TelemedicinePrescription;
            prescriptions: TelemedicinePrescription[];
        }>(
            storePrescriptionRoute.url({
                telemedicineSession: props.session.id,
            }),
            'POST',
            {
                notes: rxNotes.value.trim(),
                items: rxItemsDraft.value,
            },
        );

        emit('prescriptions-updated', res.prescriptions);
        rxItemsDraft.value = [];
        rxNotes.value = '';

        emit('notify', {
            title: `Récipe ${res.prescription.code} guardado`,
            message: 'Sincronizado al instante con la sala del paciente.',
        });
    } catch (error) {
        emit('notify', {
            title: 'Error al emitir récipe',
            message:
                error instanceof Error ? error.message : 'Verifica los datos.',
        });
    } finally {
        isSavingRx.value = false;
    }
}

async function deletePrescription(prescriptionId: string): Promise<void> {
    try {
        const res = await telemedicineJsonRequest<{
            prescriptions: TelemedicinePrescription[];
        }>(
            destroyPrescriptionRoute.url({
                telemedicineSession: props.session.id,
                prescriptionId,
            }),
            'DELETE',
        );
        emit('prescriptions-updated', res.prescriptions);
    } catch (error) {
        emit('notify', {
            title: 'No se pudo eliminar',
            message:
                error instanceof Error ? error.message : 'Error inesperado.',
        });
    }
}

// =========================================================================
// SUB-TAB 3: Estudios de Laboratorio e Imagenología
// =========================================================================
const STUDY_CATALOG = [
    { name: 'Hematología completa', category: 'Laboratorio' },
    { name: 'Perfil lipídico completo', category: 'Laboratorio' },
    { name: 'Glicemia basal y HbA1c', category: 'Laboratorio' },
    { name: 'Perfil renal (Urea y Creatinina)', category: 'Laboratorio' },
    { name: 'Perfil hepático (TGO, TGP, Bilirrubina)', category: 'Laboratorio' },
    { name: 'Uroanálisis completo', category: 'Laboratorio' },
    { name: 'Electrolitos séricos (Na, K, Cl)', category: 'Laboratorio' },
    { name: 'Perfil tiroideo (TSH y T4 libre)', category: 'Laboratorio' },
    { name: 'Proteína C Reactiva (PCR) y VSG', category: 'Laboratorio' },
    { name: 'Rayos X de tórax PA', category: 'Imagenología' },
    { name: 'Ecografía abdominal total', category: 'Imagenología' },
    { name: 'Electrocardiograma (12 derivaciones)', category: 'Cardiología' },
    { name: 'Ecocardiograma transtorácico', category: 'Cardiología' },
    { name: 'Tomografía computarizada', category: 'Imagenología' },
];

const labSearch = ref('');
const selectedStudies = ref<string[]>([]);
const labPriority = ref<'rutina' | 'urgente'>('rutina');
const labObservations = ref('');
const isSavingLab = ref(false);

const filteredStudies = computed(() => {
    const q = labSearch.value.trim().toLowerCase();
    if (!q) {
        return STUDY_CATALOG;
    }
    return STUDY_CATALOG.filter(
        (item) =>
            item.name.toLowerCase().includes(q) ||
            item.category.toLowerCase().includes(q),
    );
});

function toggleStudy(name: string): void {
    if (selectedStudies.value.includes(name)) {
        selectedStudies.value = selectedStudies.value.filter((s) => s !== name);
    } else {
        selectedStudies.value = [...selectedStudies.value, name];
    }
}

async function submitLabOrder(): Promise<void> {
    if (
        !props.session.can_manage_clinical_data ||
        selectedStudies.value.length === 0
    ) {
        return;
    }

    isSavingLab.value = true;
    try {
        const res = await telemedicineJsonRequest<{
            lab_order: TelemedicineLabOrder;
            lab_orders: TelemedicineLabOrder[];
        }>(
            storeLabOrderRoute.url({ telemedicineSession: props.session.id }),
            'POST',
            {
                priority: labPriority.value,
                studies: selectedStudies.value,
                observations: labObservations.value.trim(),
            },
        );

        emit('lab-orders-updated', res.lab_orders);
        selectedStudies.value = [];
        labObservations.value = '';
        labPriority.value = 'rutina';

        emit('notify', {
            title: `Orden ${res.lab_order.code} registrada`,
            message: `${res.lab_order.studies.length} estudio(s) enviados al paciente.`,
        });
    } catch (error) {
        emit('notify', {
            title: 'Error al registrar orden',
            message:
                error instanceof Error ? error.message : 'Verifica los datos.',
        });
    } finally {
        isSavingLab.value = false;
    }
}

async function deleteLabOrder(orderId: string): Promise<void> {
    try {
        const res = await telemedicineJsonRequest<{
            lab_orders: TelemedicineLabOrder[];
        }>(
            destroyLabOrderRoute.url({
                telemedicineSession: props.session.id,
                orderId,
            }),
            'DELETE',
        );
        emit('lab-orders-updated', res.lab_orders);
    } catch (error) {
        emit('notify', {
            title: 'No se pudo eliminar',
            message:
                error instanceof Error ? error.message : 'Error inesperado.',
        });
    }
}

// =========================================================================
// SUB-TAB 4: Constancias Médicas y Reposos
// =========================================================================
const certType = ref<'attendance' | 'rest'>('attendance');
const certRestDays = ref(3);
const certStartDate = ref(new Date().toISOString().slice(0, 10));
const certCie10 = ref('');
const certDiagnosis = ref('');
const certObservations = ref('');
const isSavingCert = ref(false);

const certPreviewEndDate = computed(() => {
    if (certType.value !== 'rest' || !certStartDate.value) {
        return null;
    }
    const [year, month, day] = certStartDate.value.split('-').map(Number);
    if (!year || !month || !day) {
        return null;
    }
    const days = Math.max(1, Math.min(90, Number(certRestDays.value) || 1));
    const date = new Date(Date.UTC(year, month - 1, day + (days - 1)));
    return date.toISOString().slice(0, 10);
});

async function submitCertificate(): Promise<void> {
    if (!props.session.can_manage_clinical_data) {
        return;
    }

    isSavingCert.value = true;
    try {
        const res = await telemedicineJsonRequest<{
            certificate: TelemedicineCertificate;
            certificates: TelemedicineCertificate[];
        }>(
            storeCertificateRoute.url({
                telemedicineSession: props.session.id,
            }),
            'POST',
            {
                type: certType.value,
                rest_days:
                    certType.value === 'rest' ? Number(certRestDays.value) : 0,
                start_date: certStartDate.value,
                cie10_code: certCie10.value.trim().toUpperCase(),
                diagnosis: certDiagnosis.value.trim(),
                observations: certObservations.value.trim(),
            },
        );

        emit('certificates-updated', res.certificates);
        certCie10.value = '';
        certDiagnosis.value = '';
        certObservations.value = '';

        emit('notify', {
            title:
                res.certificate.type === 'rest'
                    ? 'Reposo Médico emitido'
                    : 'Constancia de Asistencia emitida',
            message: `Código ${res.certificate.code} sincronizado con el paciente.`,
        });
    } catch (error) {
        emit('notify', {
            title: 'Error al emitir constancia',
            message:
                error instanceof Error ? error.message : 'Verifica los datos.',
        });
    } finally {
        isSavingCert.value = false;
    }
}

async function deleteCertificate(certificateId: string): Promise<void> {
    try {
        const res = await telemedicineJsonRequest<{
            certificates: TelemedicineCertificate[];
        }>(
            destroyCertificateRoute.url({
                telemedicineSession: props.session.id,
                certificateId,
            }),
            'DELETE',
        );
        emit('certificates-updated', res.certificates);
    } catch (error) {
        emit('notify', {
            title: 'No se pudo eliminar',
            message:
                error instanceof Error ? error.message : 'Error inesperado.',
        });
    }
}
</script>

<template>
    <aside
        class="tlm-doc-sidebar-card d-flex flex-column h-100 min-w-0"
        aria-label="Estación clínica de la videoconsulta"
    >
        <!-- Control segmentado superior (3 pestañas iguales a la sala del paciente) -->
        <div
            class="tlm-doc-segmented-tabs d-grid flex-shrink-0"
            role="tablist"
            aria-label="Secciones de la estación clínica"
        >
            <button
                type="button"
                role="tab"
                class="tlm-doc-segmented-tab"
                :class="{ 'is-active': activeMainTab === 'clinical' }"
                :aria-selected="activeMainTab === 'clinical'"
                @click="selectMainTab('clinical')"
            >
                <span class="text-truncate">1. Atención Clínica</span>
            </button>

            <button
                type="button"
                role="tab"
                class="tlm-doc-segmented-tab position-relative"
                :class="{ 'is-active': activeMainTab === 'files' }"
                :aria-selected="activeMainTab === 'files'"
                @click="selectMainTab('files')"
            >
                <span class="text-truncate">
                    2. Archivos ({{ attachmentsList.length }})
                </span>
                <span
                    v-if="hasNewAttachments || patientPresentingDocumentId !== null"
                    class="tlm-tab-live-dot"
                    aria-hidden="true"
                />
            </button>

            <button
                type="button"
                role="tab"
                class="tlm-doc-segmented-tab"
                :class="{ 'is-active': activeMainTab === 'chat' }"
                :aria-selected="activeMainTab === 'chat'"
                @click="selectMainTab('chat')"
            >
                <MessageSquare
                    :size="15"
                    class="d-none d-xxl-inline flex-shrink-0"
                    aria-hidden="true"
                />
                <span class="text-truncate">
                    3. Chat en vivo
                    <template v-if="unreadChatCount > 0">
                        ({{ unreadChatCount }})
                    </template>
                </span>
            </button>
        </div>

        <!-- Contenedor principal scrollable -->
        <div class="flex-grow-1 overflow-y-auto px-3 pb-3 min-h-0 d-flex flex-column">
            <!-- =========================================================== -->
            <!-- PESTAÑA 1: ATENCIÓN CLÍNICA (4 sub-tabs)                    -->
            <!-- =========================================================== -->
            <div
                v-show="activeMainTab === 'clinical'"
                class="tlm-tab-panel tlm-tab-panel--stack"
                role="tabpanel"
            >
                <!-- Sub-navegación limpia de 4 módulos clínicos -->
                <div
                    class="tlm-subtabs d-grid"
                    role="tablist"
                    aria-label="Módulos de registro clínico"
                >
                    <button
                        type="button"
                        role="tab"
                        class="tlm-subtab"
                        :class="{ 'is-active': activeSubTab === 'history' }"
                        :aria-selected="activeSubTab === 'history'"
                        @click="activeSubTab = 'history'"
                    >
                        <FileText :size="14" aria-hidden="true" />
                        <span>Historia</span>
                    </button>

                    <button
                        type="button"
                        role="tab"
                        class="tlm-subtab"
                        :class="{ 'is-active': activeSubTab === 'prescriptions' }"
                        :aria-selected="activeSubTab === 'prescriptions'"
                        @click="activeSubTab = 'prescriptions'"
                    >
                        <Pill :size="14" aria-hidden="true" />
                        <span>
                            Récipes
                            <template v-if="session.prescriptions.length > 0">
                                ({{ session.prescriptions.length }})
                            </template>
                        </span>
                    </button>

                    <button
                        type="button"
                        role="tab"
                        class="tlm-subtab"
                        :class="{ 'is-active': activeSubTab === 'labs' }"
                        :aria-selected="activeSubTab === 'labs'"
                        @click="activeSubTab = 'labs'"
                    >
                        <FlaskConical :size="14" aria-hidden="true" />
                        <span>
                            Labs
                            <template v-if="session.lab_orders.length > 0">
                                ({{ session.lab_orders.length }})
                            </template>
                        </span>
                    </button>

                    <button
                        type="button"
                        role="tab"
                        class="tlm-subtab"
                        :class="{ 'is-active': activeSubTab === 'certificates' }"
                        :aria-selected="activeSubTab === 'certificates'"
                        @click="activeSubTab = 'certificates'"
                    >
                        <FileBadge :size="14" aria-hidden="true" />
                        <span>
                            Const.
                            <template v-if="session.certificates.length > 0">
                                ({{ session.certificates.length }})
                            </template>
                        </span>
                    </button>
                </div>

                <!-- SUB-TAB: HISTORIA -->
                <div
                    v-show="activeSubTab === 'history'"
                    class="tlm-tab-panel tlm-tab-panel--stack"
                    role="tabpanel"
                >
                    <div
                        v-if="normalizedAllergyNames.length > 0"
                        class="tlm-alert-danger d-flex align-items-start gap-2"
                        role="alert"
                    >
                        <ShieldAlert :size="17" class="flex-shrink-0 mt-1" aria-hidden="true" />
                        <div class="min-w-0 flex-grow-1">
                            <div class="fw-bold clinic-text-xs mb-1">Alergias documentadas</div>
                            <div
                                v-if="structuredAllergies.length > 0"
                                class="d-flex flex-column gap-1"
                            >
                                <div
                                    v-for="allergy in structuredAllergies"
                                    :key="`alg-${allergy.id}`"
                                    class="tlm-ant-row"
                                >
                                    <span class="clinic-text-sm">
                                        {{ allergy.substance }}
                                        <span
                                            v-if="allergy.reaction"
                                            class="clinic-text-xs opacity-75"
                                        >
                                            · {{ allergy.reaction }}
                                        </span>
                                    </span>
                                    <span
                                        v-if="allergy.is_verified_by_doctor"
                                        class="tlm-ant-badge is-verified"
                                    >
                                        Verificado
                                    </span>
                                    <span v-else class="d-inline-flex align-items-center gap-1">
                                        <span class="tlm-ant-badge is-patient">Paciente</span>
                                        <button
                                            v-if="session.can_manage_clinical_data"
                                            type="button"
                                            class="tlm-ant-validate-btn"
                                            :disabled="validatingAntecedentKey === `allergy-${allergy.id}`"
                                            @click="validateAntecedent('allergy', allergy.id, allergy.substance)"
                                        >
                                            {{
                                                validatingAntecedentKey === `allergy-${allergy.id}`
                                                    ? '...'
                                                    : 'Validar'
                                            }}
                                        </button>
                                    </span>
                                </div>
                            </div>
                            <div v-else class="clinic-text-sm">
                                {{ normalizedAllergyNames.join(', ') }}
                            </div>
                        </div>
                    </div>

                    <div class="tlm-section-box">
                        <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                            <span class="clinic-text-sm fw-bold">Signos vitales previos</span>
                            <span class="clinic-text-xs text-body-secondary clinic-tabular">
                                {{ session.vitals_snapshot.recorded_at || 'Previos' }}
                            </span>
                        </div>
                        <div class="row g-2 text-center clinic-tabular">
                            <div class="col-4">
                                <div class="tlm-vital-tile">
                                    <span class="tlm-vital-label d-block">TA</span>
                                    <span class="tlm-vital-value">
                                        {{ session.vitals_snapshot.bp || '—' }}
                                    </span>
                                </div>
                            </div>
                            <div class="col-4">
                                <div class="tlm-vital-tile">
                                    <span class="tlm-vital-label d-block">SpO2</span>
                                    <span class="tlm-vital-value">
                                        {{ session.vitals_snapshot.spo2 || '—' }}
                                    </span>
                                </div>
                            </div>
                            <div class="col-4">
                                <div class="tlm-vital-tile">
                                    <span class="tlm-vital-label d-block">FC</span>
                                    <span class="tlm-vital-value">
                                        {{ session.vitals_snapshot.hr || '—' }}
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="tlm-section-box d-flex flex-column gap-2">
                        <div>
                            <div class="clinic-text-xs fw-bold text-body-secondary mb-1">
                                Condiciones preexistentes
                            </div>
                            <div
                                v-if="structuredConditions.length > 0"
                                class="d-flex flex-column gap-1"
                            >
                                <div
                                    v-for="cond in structuredConditions"
                                    :key="`cond-${cond.id}`"
                                    class="tlm-ant-row"
                                >
                                    <span class="clinic-text-sm">{{ cond.display_name }}</span>
                                    <span
                                        v-if="cond.is_verified_by_doctor"
                                        class="tlm-ant-badge is-verified"
                                    >
                                        Verificado
                                    </span>
                                    <span v-else class="d-inline-flex align-items-center gap-1">
                                        <span class="tlm-ant-badge is-patient">Paciente</span>
                                        <button
                                            v-if="session.can_manage_clinical_data"
                                            type="button"
                                            class="tlm-ant-validate-btn"
                                            :disabled="validatingAntecedentKey === `condition-${cond.id}`"
                                            @click="validateAntecedent('condition', cond.id, cond.display_name)"
                                        >
                                            {{
                                                validatingAntecedentKey === `condition-${cond.id}`
                                                    ? '...'
                                                    : 'Validar'
                                            }}
                                        </button>
                                    </span>
                                </div>
                            </div>
                            <div v-else class="clinic-text-sm">
                                {{
                                    session.medical_history_snapshot.chronic_conditions?.join(' · ') ||
                                    'Sin antecedentes crónicos'
                                }}
                            </div>
                        </div>

                        <div
                            v-if="structuredSurgeries.length > 0"
                            class="pt-2 border-top tlm-divider"
                        >
                            <div class="clinic-text-xs fw-bold text-body-secondary mb-1">
                                Cirugías previas
                            </div>
                            <div class="d-flex flex-column gap-1">
                                <div
                                    v-for="surg in structuredSurgeries"
                                    :key="`surg-${surg.id}`"
                                    class="tlm-ant-row"
                                >
                                    <span class="clinic-text-sm">
                                        {{ surg.title }}
                                        <span
                                            v-if="surg.event_date_formatted"
                                            class="clinic-text-xs text-body-secondary"
                                        >
                                            ({{ surg.event_date_formatted }})
                                        </span>
                                    </span>
                                    <span
                                        v-if="surg.is_verified_by_doctor"
                                        class="tlm-ant-badge is-verified"
                                    >
                                        Verificado
                                    </span>
                                    <span v-else class="d-inline-flex align-items-center gap-1">
                                        <span class="tlm-ant-badge is-patient">Paciente</span>
                                        <button
                                            v-if="session.can_manage_clinical_data"
                                            type="button"
                                            class="tlm-ant-validate-btn"
                                            :disabled="validatingAntecedentKey === `surgery-${surg.id}`"
                                            @click="validateAntecedent('surgery', surg.id, surg.title)"
                                        >
                                            {{
                                                validatingAntecedentKey === `surgery-${surg.id}`
                                                    ? '...'
                                                    : 'Validar'
                                            }}
                                        </button>
                                    </span>
                                </div>
                            </div>
                        </div>

                        <div
                            v-if="structuredHospitalizations.length > 0"
                            class="pt-2 border-top tlm-divider"
                        >
                            <div class="clinic-text-xs fw-bold text-body-secondary mb-1">
                                Hospitalizaciones previas
                            </div>
                            <div class="d-flex flex-column gap-1">
                                <div
                                    v-for="hosp in structuredHospitalizations"
                                    :key="`hosp-${hosp.id}`"
                                    class="tlm-ant-row"
                                >
                                    <span class="clinic-text-sm">
                                        {{ hosp.title }}
                                        <span
                                            v-if="hosp.event_date_formatted"
                                            class="clinic-text-xs text-body-secondary"
                                        >
                                            ({{ hosp.event_date_formatted }})
                                        </span>
                                    </span>
                                    <span
                                        v-if="hosp.is_verified_by_doctor"
                                        class="tlm-ant-badge is-verified"
                                    >
                                        Verificado
                                    </span>
                                    <span v-else class="d-inline-flex align-items-center gap-1">
                                        <span class="tlm-ant-badge is-patient">Paciente</span>
                                        <button
                                            v-if="session.can_manage_clinical_data"
                                            type="button"
                                            class="tlm-ant-validate-btn"
                                            :disabled="validatingAntecedentKey === `hospitalization-${hosp.id}`"
                                            @click="validateAntecedent('hospitalization', hosp.id, hosp.title)"
                                        >
                                            {{
                                                validatingAntecedentKey === `hospitalization-${hosp.id}`
                                                    ? '...'
                                                    : 'Validar'
                                            }}
                                        </button>
                                    </span>
                                </div>
                            </div>
                        </div>

                        <div class="pt-2 border-top tlm-divider">
                            <div class="clinic-text-xs fw-bold text-body-secondary mb-1">
                                Medicación habitual
                            </div>
                            <div
                                v-if="structuredMedications.length > 0"
                                class="d-flex flex-column gap-1"
                            >
                                <div
                                    v-for="med in structuredMedications"
                                    :key="`med-${med.id}`"
                                    class="tlm-ant-row"
                                >
                                    <span class="clinic-text-sm">
                                        {{ med.title }}
                                        <span
                                            v-if="med.description"
                                            class="clinic-text-xs text-body-secondary"
                                        >
                                            · {{ med.description }}
                                        </span>
                                    </span>
                                    <span
                                        v-if="med.is_verified_by_doctor"
                                        class="tlm-ant-badge is-verified"
                                    >
                                        Verificado
                                    </span>
                                    <span v-else class="d-inline-flex align-items-center gap-1">
                                        <span class="tlm-ant-badge is-patient">Paciente</span>
                                        <button
                                            v-if="session.can_manage_clinical_data"
                                            type="button"
                                            class="tlm-ant-validate-btn"
                                            :disabled="validatingAntecedentKey === `medication-${med.id}`"
                                            @click="validateAntecedent('medication', med.id, med.title)"
                                        >
                                            {{
                                                validatingAntecedentKey === `medication-${med.id}`
                                                    ? '...'
                                                    : 'Validar'
                                            }}
                                        </button>
                                    </span>
                                </div>
                            </div>
                            <div v-else class="clinic-text-sm">
                                {{
                                    session.medical_history_snapshot.daily_medications?.join(' · ') ||
                                    'Ninguna'
                                }}
                            </div>
                        </div>
                    </div>

                    <div class="d-flex flex-column gap-2">
                        <div class="d-flex align-items-center justify-content-between gap-2">
                            <label
                                for="tlm-clinical-notes"
                                class="clinic-text-sm fw-bold mb-0"
                            >
                                Evolución / Nota médica actual
                            </label>
                            <span class="clinic-text-xs text-body-secondary d-inline-flex align-items-center gap-1 clinic-tabular">
                                <Loader2
                                    v-if="isSavingNotes"
                                    :size="13"
                                    class="tlm-spin tlm-accent-text"
                                    aria-hidden="true"
                                />
                                <Check
                                    v-else-if="notesSavedAt"
                                    :size="13"
                                    class="tlm-accent-text"
                                    aria-hidden="true"
                                />
                                <span>
                                    {{
                                        isSavingNotes
                                            ? 'Guardando...'
                                            : notesSavedAt
                                              ? `Guardado ${notesSavedAt}`
                                              : 'Autoguardado activo'
                                    }}
                                </span>
                            </span>
                        </div>

                        <RichTextEditor
                            id="tlm-clinical-notes"
                            name="clinical_notes"
                            v-model="clinicalNotes"
                            min-height="135px"
                            :readonly="!session.can_manage_clinical_data"
                            placeholder="Redacta la anamnesis, hallazgos y evolución de la teleconsulta..."
                            @input="handleNotesInput"
                        />

                        <p v-if="notesError" role="alert" class="clinic-text-xs text-danger mb-0">
                            {{ notesError }}
                        </p>

                        <div
                            v-if="session.can_manage_clinical_data"
                            class="d-flex justify-content-end"
                        >
                            <button
                                type="button"
                                class="btn tlm-btn-accent tlm-action-btn d-inline-flex align-items-center gap-2"
                                :disabled="isSavingNotes"
                                @click="persistNotes(false)"
                            >
                                <Save :size="15" aria-hidden="true" />
                                <span>Guardar evolución</span>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- SUB-TAB: RÉCIPES -->
                <div
                    v-show="activeSubTab === 'prescriptions'"
                    class="tlm-tab-panel tlm-tab-panel--stack"
                    role="tabpanel"
                >
                    <div
                        v-if="allergyWarning"
                        role="alert"
                        class="tlm-alert-danger d-flex align-items-start gap-2"
                    >
                        <ShieldAlert :size="17" class="flex-shrink-0 mt-1" aria-hidden="true" />
                        <div>
                            <div class="fw-bold clinic-text-xs">
                                Alerta de alergia ({{ allergyWarning }})
                            </div>
                            <div class="clinic-text-xs">
                                El fármaco coincide con una alergia registrada del paciente.
                            </div>
                        </div>
                    </div>

                    <div
                        v-if="session.can_manage_clinical_data"
                        class="tlm-section-box d-flex flex-column gap-3"
                    >
                        <div class="clinic-text-sm fw-bold">
                            Agregar medicamento al récipe
                        </div>

                        <div class="row g-2">
                            <div class="col-12">
                                <label for="tlm-rx-drug" class="form-label clinic-text-xs fw-semibold mb-1">
                                    Nombre del fármaco *
                                </label>
                                <input
                                    id="tlm-rx-drug"
                                    v-model="rxForm.drug"
                                    name="rx_drug"
                                    type="text"
                                    class="form-control tlm-input"
                                    placeholder="Ej. Acetaminofén"
                                />
                            </div>

                            <div class="col-sm-6">
                                <label for="tlm-rx-pres" class="form-label clinic-text-xs fw-semibold mb-1">
                                    Presentación
                                </label>
                                <input
                                    id="tlm-rx-pres"
                                    v-model="rxForm.presentation"
                                    name="rx_presentation"
                                    type="text"
                                    class="form-control tlm-input"
                                    placeholder="Tabletas 500 mg"
                                />
                            </div>

                            <div class="col-sm-6">
                                <label for="tlm-rx-dosage" class="form-label clinic-text-xs fw-semibold mb-1">
                                    Dosis
                                </label>
                                <input
                                    id="tlm-rx-dosage"
                                    v-model="rxForm.dosage"
                                    name="rx_dosage"
                                    type="text"
                                    class="form-control tlm-input"
                                    placeholder="1 tableta"
                                />
                            </div>

                            <div class="col-sm-6">
                                <label for="tlm-rx-freq" class="form-label clinic-text-xs fw-semibold mb-1">
                                    Frecuencia
                                </label>
                                <input
                                    id="tlm-rx-freq"
                                    v-model="rxForm.frequency"
                                    name="rx_frequency"
                                    type="text"
                                    class="form-control tlm-input"
                                    placeholder="Cada 8 horas"
                                />
                            </div>

                            <div class="col-sm-6">
                                <label for="tlm-rx-dur" class="form-label clinic-text-xs fw-semibold mb-1">
                                    Duración
                                </label>
                                <input
                                    id="tlm-rx-dur"
                                    v-model="rxForm.duration"
                                    name="rx_duration"
                                    type="text"
                                    class="form-control tlm-input"
                                    placeholder="5 días"
                                />
                            </div>

                            <div class="col-12">
                                <label for="tlm-rx-inst" class="form-label clinic-text-xs fw-semibold mb-1">
                                    Indicaciones específicas
                                </label>
                                <input
                                    id="tlm-rx-inst"
                                    v-model="rxForm.instructions"
                                    name="rx_instructions"
                                    type="text"
                                    class="form-control tlm-input"
                                    placeholder="Tomar con alimentos..."
                                />
                            </div>
                        </div>

                        <div class="d-flex justify-content-end">
                            <button
                                type="button"
                                class="btn btn-outline-secondary tlm-action-btn d-inline-flex align-items-center gap-1"
                                :disabled="!rxForm.drug.trim()"
                                @click="addMedicationDraft"
                            >
                                <Plus :size="15" aria-hidden="true" />
                                <span>Añadir a la lista</span>
                            </button>
                        </div>

                        <div
                            v-if="rxItemsDraft.length > 0"
                            class="d-flex flex-column gap-2 pt-2 border-top tlm-divider"
                        >
                            <div
                                v-for="(item, idx) in rxItemsDraft"
                                :key="`${item.drug}-${idx}`"
                                class="tlm-draft-item d-flex align-items-center justify-content-between gap-2"
                            >
                                <div class="min-w-0">
                                    <div class="clinic-text-sm fw-semibold text-truncate">
                                        {{ item.drug }} · {{ item.presentation }}
                                    </div>
                                    <div class="clinic-text-xs text-body-secondary text-truncate">
                                        {{ item.dosage }} · {{ item.frequency }} · {{ item.duration }}
                                    </div>
                                </div>
                                <button
                                    type="button"
                                    class="btn btn-sm btn-outline-danger tlm-icon-btn"
                                    aria-label="Quitar medicamento"
                                    @click="removeMedicationDraft(idx)"
                                >
                                    <X :size="14" aria-hidden="true" />
                                </button>
                            </div>
                        </div>

                        <div class="pt-2 border-top tlm-divider">
                            <label for="tlm-rx-notes" class="form-label clinic-text-xs fw-semibold mb-1">
                                Recomendaciones generales
                            </label>
                            <input
                                id="tlm-rx-notes"
                                v-model="rxNotes"
                                name="rx_notes"
                                type="text"
                                class="form-control tlm-input"
                                placeholder="Dieta, hidratación, fecha de control..."
                            />
                        </div>

                        <div class="d-flex justify-content-end">
                            <button
                                type="button"
                                class="btn tlm-btn-accent tlm-action-btn d-inline-flex align-items-center gap-2"
                                :disabled="
                                    isSavingRx ||
                                    (rxItemsDraft.length === 0 && !rxForm.drug.trim())
                                "
                                @click="submitPrescription"
                            >
                                <Pill :size="15" aria-hidden="true" />
                                <span>{{ isSavingRx ? 'Guardando...' : 'Guardar récipe' }}</span>
                            </button>
                        </div>
                    </div>

                    <div class="d-flex flex-column gap-2">
                        <div class="clinic-text-sm fw-bold">
                            Récipes emitidos ({{ session.prescriptions.length }})
                        </div>

                        <div
                            v-if="session.prescriptions.length === 0"
                            class="tlm-empty-box text-center py-4 px-3 clinic-text-sm text-body-secondary"
                        >
                            Sin récipes emitidos en esta consulta.
                        </div>

                        <article
                            v-for="rx in session.prescriptions"
                            :key="rx.id"
                            class="tlm-record-card d-flex flex-column gap-2"
                        >
                            <div class="d-flex align-items-center justify-content-between gap-2">
                                <span class="clinic-text-sm fw-bold tlm-accent-text clinic-tabular">
                                    {{ rx.code }}
                                </span>
                                <div class="d-flex align-items-center gap-1">
                                    <button
                                        type="button"
                                        class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1"
                                        @click="emit('preview-prescription', rx)"
                                    >
                                        <Printer :size="13" aria-hidden="true" />
                                        <span>PDF</span>
                                    </button>
                                    <button
                                        v-if="session.can_manage_clinical_data"
                                        type="button"
                                        class="btn btn-sm btn-outline-danger tlm-icon-btn"
                                        aria-label="Eliminar récipe"
                                        @click="deletePrescription(rx.id)"
                                    >
                                        <Trash2 :size="14" aria-hidden="true" />
                                    </button>
                                </div>
                            </div>
                            <ul class="list-unstyled mb-0 d-flex flex-column gap-1 clinic-text-xs">
                                <li v-for="(item, idx) in rx.items" :key="`${rx.id}-${idx}`">
                                    <strong>{{ item.drug }}</strong>
                                    ({{ item.presentation }}) — {{ item.dosage }},
                                    {{ item.frequency }} × {{ item.duration }}
                                </li>
                            </ul>
                        </article>
                    </div>
                </div>

                <!-- SUB-TAB: LABORATORIOS E IMAGENOLOGÍA -->
                <div
                    v-show="activeSubTab === 'labs'"
                    class="tlm-tab-panel tlm-tab-panel--stack"
                    role="tabpanel"
                >
                    <div
                        v-if="session.can_manage_clinical_data"
                        class="tlm-section-box d-flex flex-column gap-3"
                    >
                        <div class="clinic-text-sm fw-bold">
                            Solicitar exámenes e imagenología
                        </div>

                        <div class="position-relative">
                            <Search
                                :size="15"
                                class="tlm-search-icon"
                                aria-hidden="true"
                            />
                            <input
                                id="tlm-lab-search"
                                v-model="labSearch"
                                name="lab_search"
                                type="text"
                                class="form-control tlm-input tlm-input--search"
                                placeholder="Buscar hematología, perfil lipídico, rayos X..."
                                aria-label="Buscar estudio de laboratorio o imagenología"
                            />
                        </div>

                        <div
                            v-if="selectedStudies.length > 0"
                            class="d-flex flex-wrap gap-1"
                        >
                            <button
                                v-for="study in selectedStudies"
                                :key="study"
                                type="button"
                                class="tlm-study-chip-selected d-inline-flex align-items-center gap-1"
                                @click="toggleStudy(study)"
                            >
                                <span>{{ study }}</span>
                                <X :size="12" aria-hidden="true" />
                            </button>
                        </div>

                        <div class="tlm-catalog-list d-flex flex-column gap-1">
                            <button
                                v-for="item in filteredStudies"
                                :key="item.name"
                                type="button"
                                class="tlm-catalog-item d-flex align-items-center justify-content-between gap-2 text-start"
                                :class="{
                                    'is-selected': selectedStudies.includes(item.name),
                                }"
                                @click="toggleStudy(item.name)"
                            >
                                <span class="text-truncate clinic-text-xs fw-medium">
                                    {{ item.name }}
                                </span>
                                <span class="tlm-catalog-cat flex-shrink-0">
                                    {{ item.category }}
                                </span>
                            </button>
                        </div>

                        <div>
                            <label for="tlm-lab-priority" class="form-label clinic-text-xs fw-semibold mb-1">
                                Prioridad
                            </label>
                            <Select v-model="labPriority">
                                <SelectTrigger id="tlm-lab-priority" class="w-full">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="rutina">Rutina</SelectItem>
                                    <SelectItem value="urgente">Urgente</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>

                        <div>
                            <label for="tlm-lab-obs" class="form-label clinic-text-xs fw-semibold mb-1">
                                Observaciones clínicas
                            </label>
                            <RichTextEditor
                                id="tlm-lab-obs"
                                name="lab_observations"
                                v-model="labObservations"
                                compact
                                min-height="76px"
                                placeholder="Ayuno de 12 horas, sospecha clínica..."
                            />
                        </div>

                        <div class="d-flex justify-content-end">
                            <button
                                type="button"
                                class="btn tlm-btn-accent tlm-action-btn d-inline-flex align-items-center gap-2"
                                :disabled="isSavingLab || selectedStudies.length === 0"
                                @click="submitLabOrder"
                            >
                                <FlaskConical :size="15" aria-hidden="true" />
                                <span>{{ isSavingLab ? 'Guardando...' : 'Guardar orden' }}</span>
                            </button>
                        </div>
                    </div>

                    <div class="d-flex flex-column gap-2">
                        <div class="clinic-text-sm fw-bold">
                            Órdenes generadas ({{ session.lab_orders.length }})
                        </div>

                        <div
                            v-if="session.lab_orders.length === 0"
                            class="tlm-empty-box text-center py-4 px-3 clinic-text-sm text-body-secondary"
                        >
                            Sin órdenes de laboratorio registradas.
                        </div>

                        <article
                            v-for="order in session.lab_orders"
                            :key="order.id"
                            class="tlm-record-card d-flex flex-column gap-2"
                        >
                            <div class="d-flex align-items-center justify-content-between gap-2">
                                <div class="d-flex align-items-center gap-2">
                                    <span class="clinic-text-sm fw-bold tlm-accent-text clinic-tabular">
                                        {{ order.code }}
                                    </span>
                                    <span
                                        class="tlm-priority-pill text-capitalize"
                                        :class="order.priority === 'urgente' ? 'is-urgent' : 'is-routine'"
                                    >
                                        {{ order.priority }}
                                    </span>
                                </div>
                                <button
                                    v-if="session.can_manage_clinical_data"
                                    type="button"
                                    class="btn btn-sm btn-outline-danger tlm-icon-btn"
                                    aria-label="Eliminar orden de laboratorio"
                                    @click="deleteLabOrder(order.id)"
                                >
                                    <Trash2 :size="14" aria-hidden="true" />
                                </button>
                            </div>
                            <div class="clinic-text-xs">
                                {{ order.studies.join(' · ') }}
                            </div>
                            <div v-if="order.observations" class="clinic-text-xs text-body-secondary">
                                <RichTextContent :content="order.observations" />
                            </div>
                        </article>
                    </div>
                </div>

                <!-- SUB-TAB: CONSTANCIAS Y REPOSOS -->
                <div
                    v-show="activeSubTab === 'certificates'"
                    class="tlm-tab-panel tlm-tab-panel--stack"
                    role="tabpanel"
                >
                    <form
                        v-if="session.can_manage_clinical_data"
                        class="tlm-section-box d-flex flex-column gap-3"
                        @submit.prevent="submitCertificate"
                    >
                        <div class="clinic-text-sm fw-bold">
                            Emitir constancia o reposo médico
                        </div>

                        <div class="row g-2">
                            <div class="col-12">
                                <label for="tlm-cert-type" class="form-label clinic-text-xs fw-semibold mb-1">
                                    Tipo de documento
                                </label>
                                <Select v-model="certType">
                                    <SelectTrigger id="tlm-cert-type" class="w-full">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="attendance">
                                            Constancia de Asistencia
                                        </SelectItem>
                                        <SelectItem value="rest">
                                            Reposo Médico
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>

                            <div class="col-sm-6">
                                <label for="tlm-cert-start" class="form-label clinic-text-xs fw-semibold mb-1">
                                    Fecha de inicio
                                </label>
                                <input
                                    id="tlm-cert-start"
                                    v-model="certStartDate"
                                    name="cert_start_date"
                                    type="date"
                                    class="form-control tlm-input"
                                />
                            </div>

                            <div v-if="certType === 'rest'" class="col-sm-6">
                                <div class="d-flex align-items-center justify-content-between mb-1">
                                    <label for="tlm-cert-days" class="form-label clinic-text-xs fw-semibold mb-0">
                                        Días
                                    </label>
                                    <span
                                        v-if="certPreviewEndDate"
                                        class="tlm-accent-text clinic-text-xs clinic-tabular"
                                    >
                                        Hasta {{ certPreviewEndDate }}
                                    </span>
                                </div>
                                <input
                                    id="tlm-cert-days"
                                    v-model.number="certRestDays"
                                    name="cert_rest_days"
                                    type="number"
                                    min="1"
                                    max="90"
                                    class="form-control tlm-input clinic-tabular"
                                />
                            </div>

                            <div class="col-sm-6">
                                <label for="tlm-cert-cie10" class="form-label clinic-text-xs fw-semibold mb-1">
                                    CIE-10 (opcional)
                                </label>
                                <input
                                    id="tlm-cert-cie10"
                                    v-model="certCie10"
                                    name="cert_cie10"
                                    type="text"
                                    class="form-control tlm-input text-uppercase"
                                    placeholder="Ej. J06.9"
                                />
                            </div>

                            <div class="col-12">
                                <label for="tlm-cert-diag" class="form-label clinic-text-xs fw-semibold mb-1">
                                    Diagnóstico (opcional)
                                </label>
                                <input
                                    id="tlm-cert-diag"
                                    v-model="certDiagnosis"
                                    name="cert_diagnosis"
                                    type="text"
                                    class="form-control tlm-input"
                                    placeholder="Descripción clínica del diagnóstico"
                                />
                            </div>
                        </div>

                        <div>
                            <label for="tlm-cert-obs" class="form-label clinic-text-xs fw-semibold mb-1">
                                Observaciones
                            </label>
                            <RichTextEditor
                                id="tlm-cert-obs"
                                name="cert_observations"
                                v-model="certObservations"
                                compact
                                min-height="76px"
                                placeholder="Indicaciones laborales, escolares o de control..."
                            />
                        </div>

                        <div class="d-flex justify-content-end">
                            <button
                                type="submit"
                                class="btn tlm-btn-accent tlm-action-btn d-inline-flex align-items-center gap-2"
                                :disabled="isSavingCert"
                            >
                                <FileBadge :size="15" aria-hidden="true" />
                                <span>
                                    {{ isSavingCert ? 'Emitiendo...' : 'Emitir constancia' }}
                                </span>
                            </button>
                        </div>
                    </form>

                    <div class="d-flex flex-column gap-2">
                        <div class="clinic-text-sm fw-bold">
                            Constancias emitidas ({{ session.certificates.length }})
                        </div>

                        <div
                            v-if="session.certificates.length === 0"
                            class="tlm-empty-box text-center py-4 px-3 clinic-text-sm text-body-secondary"
                        >
                            Sin constancias ni reposos emitidos.
                        </div>

                        <article
                            v-for="cert in session.certificates"
                            :key="cert.id"
                            class="tlm-record-card d-flex flex-column gap-1"
                        >
                            <div class="d-flex align-items-center justify-content-between gap-2">
                                <div class="min-w-0">
                                    <span class="clinic-text-sm fw-bold tlm-accent-text clinic-tabular">
                                        {{ cert.code }}
                                    </span>
                                    <span class="ms-2 clinic-text-xs fw-semibold">
                                        {{ cert.type_label }}
                                    </span>
                                </div>
                                <div class="d-flex align-items-center gap-1 flex-shrink-0">
                                    <button
                                        type="button"
                                        class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1"
                                        @click="emit('preview-certificate', cert)"
                                    >
                                        <Printer :size="13" aria-hidden="true" />
                                        <span>PDF</span>
                                    </button>
                                    <button
                                        v-if="session.can_manage_clinical_data"
                                        type="button"
                                        class="btn btn-sm btn-outline-danger tlm-icon-btn"
                                        aria-label="Eliminar constancia"
                                        @click="deleteCertificate(cert.id)"
                                    >
                                        <Trash2 :size="14" aria-hidden="true" />
                                    </button>
                                </div>
                            </div>
                            <div class="clinic-text-xs text-body-secondary clinic-tabular">
                                <template v-if="cert.type === 'rest'">
                                    Reposo: {{ cert.rest_days }} día(s) ({{ cert.start_date }} al {{ cert.end_date }})
                                </template>
                                <template v-else>
                                    Fecha de consulta: {{ cert.start_date }}
                                </template>
                                <span v-if="cert.cie10_code" class="ms-1 tlm-accent-text">
                                    · {{ cert.cie10_code }}
                                </span>
                            </div>
                        </article>
                    </div>
                </div>
            </div>

            <!-- =========================================================== -->
            <!-- PESTAÑA 2: ARCHIVOS DEL PACIENTE (cita + tiempo real)       -->
            <!-- =========================================================== -->
            <div
                v-show="activeMainTab === 'files'"
                class="tlm-tab-panel tlm-tab-panel--stack"
                role="tabpanel"
            >
                <div class="tlm-info-mint d-flex align-items-start justify-content-between gap-2">
                    <div class="d-flex align-items-start gap-2 min-w-0">
                        <Info :size="17" class="flex-shrink-0 mt-1" aria-hidden="true" />
                        <span class="clinic-text-xs">
                            Incluye los archivos adjuntos a la cita y los que el paciente suba en tiempo real durante la videoconsulta.
                        </span>
                    </div>
                    <button
                        type="button"
                        class="btn btn-sm btn-outline-secondary flex-shrink-0 d-inline-flex align-items-center gap-1"
                        :disabled="refreshingAttachments"
                        aria-label="Actualizar lista de archivos"
                        @click="emit('refresh-attachments')"
                    >
                        <RefreshCw
                            :size="13"
                            :class="{ 'tlm-spin': refreshingAttachments }"
                            aria-hidden="true"
                        />
                        <span>Actualizar</span>
                    </button>
                </div>

                <div
                    v-if="attachmentsList.length === 0"
                    class="tlm-empty-box d-flex flex-column align-items-center text-center py-5 px-3"
                >
                    <Paperclip :size="28" class="mb-2 opacity-50" aria-hidden="true" />
                    <div class="fw-semibold clinic-text-sm">
                        Sin archivos adjuntos aún
                    </div>
                    <p class="clinic-text-xs text-body-secondary mb-0 mt-1">
                        Cuando el paciente adjunte o envíe estudios PDF, JPG o PNG, aparecerán aquí automáticamente.
                    </p>
                </div>

                <TransitionGroup
                    v-else
                    name="tlm-list"
                    tag="div"
                    class="d-flex flex-column gap-2"
                >
                    <article
                        v-for="doc in attachmentsList"
                        :key="doc.id"
                        class="tlm-doc-card d-flex flex-column gap-2"
                        :class="{
                            'is-presenting': patientPresentingDocumentId === doc.id,
                            'is-reviewing': reviewingDocumentId === doc.id,
                        }"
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

                            <div class="min-w-0 flex-grow-1">
                                <div
                                    class="clinic-text-sm fw-semibold text-truncate"
                                    :title="doc.original_name"
                                >
                                    {{ doc.original_name }}
                                </div>
                                <div class="clinic-text-xs text-body-secondary clinic-tabular">
                                    {{ doc.size_formatted }}
                                    <span v-if="doc.uploaded_at"> · {{ doc.uploaded_at }}</span>
                                    <span v-if="doc.description && doc.description !== doc.original_name">
                                        · {{ doc.description }}
                                    </span>
                                </div>
                                <div class="d-flex flex-wrap gap-1 mt-2">
                                    <span
                                        v-if="patientPresentingDocumentId === doc.id"
                                        class="tlm-status-chip is-presenting d-inline-flex align-items-center gap-1"
                                    >
                                        <Eye :size="12" aria-hidden="true" />
                                        <span>Paciente mostrando ahora</span>
                                    </span>
                                    <span
                                        v-if="reviewingDocumentId === doc.id"
                                        class="tlm-status-chip is-reviewing d-inline-flex align-items-center gap-1"
                                    >
                                        <Check :size="12" aria-hidden="true" />
                                        <span>Revisando en pantalla</span>
                                    </span>
                                </div>
                            </div>
                        </div>

                        <div class="d-flex flex-wrap align-items-center gap-2 pt-1">
                            <button
                                type="button"
                                class="btn btn-sm tlm-review-btn d-inline-flex align-items-center gap-1"
                                :class="{ 'is-active': reviewingDocumentId === doc.id }"
                                @click="emit('toggle-review-attachment', doc)"
                            >
                                <EyeOff v-if="reviewingDocumentId === doc.id" :size="14" aria-hidden="true" />
                                <Eye v-else :size="14" aria-hidden="true" />
                                <span>
                                    {{
                                        reviewingDocumentId === doc.id
                                            ? 'Cerrar visor'
                                            : 'Revisar en pantalla'
                                    }}
                                </span>
                            </button>
                            <a
                                :href="doc.download_url"
                                class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1"
                            >
                                <Download :size="14" aria-hidden="true" />
                                <span>Descargar</span>
                            </a>
                        </div>
                    </article>
                </TransitionGroup>
            </div>

            <!-- =========================================================== -->
            <!-- PESTAÑA 3: CHAT EN VIVO                                     -->
            <!-- =========================================================== -->
            <div
                v-show="activeMainTab === 'chat'"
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
                            Escribe aquí para comunicarte al instante con {{ session.patient.name }}.
                        </p>
                    </div>

                    <div
                        v-for="msg in chatMessages"
                        :key="msg.id"
                        class="d-flex flex-column"
                        :class="
                            msg.senderRole === 'doctor'
                                ? 'align-items-end'
                                : 'align-items-start'
                        "
                    >
                        <div
                            class="tlm-chat-bubble"
                            :class="msg.senderRole === 'doctor' ? 'is-self' : 'is-patient'"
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
                    <label for="tlm-doctor-chat-input" class="visually-hidden">
                        Mensaje para el paciente
                    </label>
                    <input
                        id="tlm-doctor-chat-input"
                        v-model="chatInput"
                        name="doctor_chat_message"
                        type="text"
                        class="form-control tlm-chat-input"
                        placeholder="Escribir mensaje al paciente..."
                        autocomplete="off"
                    />
                    <button
                        type="submit"
                        class="btn tlm-btn-accent tlm-action-btn d-inline-flex align-items-center justify-content-center gap-1 flex-shrink-0"
                        :disabled="!chatInput.trim()"
                        aria-label="Enviar mensaje"
                    >
                        <Send :size="16" aria-hidden="true" />
                        <span>Enviar</span>
                    </button>
                </form>
            </div>
        </div>
    </aside>
</template>

<style scoped>
.tlm-doc-sidebar-card {
    background-color: var(--tlm-card-bg);
    border: 1px solid var(--tlm-border);
    border-radius: 1rem;
    overflow: hidden;
}

.tlm-doc-segmented-tabs {
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 0.25rem;
    padding: 0.35rem;
    margin: 0.85rem;
    border-radius: 0.625rem;
    background-color: var(--tlm-surface-subtle);
    border: 1px solid var(--tlm-border);
}

.tlm-doc-segmented-tab {
    min-height: 2.625rem;
    padding: 0.4rem 0.5rem;
    border: 0;
    border-radius: 0.5rem;
    background-color: transparent;
    color: var(--tlm-muted);
    font-size: var(--clinic-text-xs);
    font-weight: 600;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.35rem;
    cursor: pointer;
    transition:
        background-color 160ms ease,
        color 160ms ease;
}

.tlm-doc-segmented-tab.is-active {
    background-color: var(--tlm-accent);
    color: #ffffff;
}

.tlm-doc-segmented-tab:focus-visible {
    outline: 3px solid var(--tlm-accent);
    outline-offset: 1px;
}

.tlm-tab-live-dot {
    position: absolute;
    top: 0.35rem;
    right: 0.35rem;
    width: 0.55rem;
    height: 0.55rem;
    border-radius: 9999px;
    background-color: #10b981;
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
    gap: 0.9rem;
}

.tlm-subtabs {
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 0.25rem;
    padding: 0.25rem;
    border-radius: 0.625rem;
    background-color: var(--tlm-surface-subtle);
    border: 1px solid var(--tlm-border);
}

.tlm-subtab {
    min-height: 2.35rem;
    padding: 0.25rem 0.3rem;
    border: 0;
    border-radius: 0.45rem;
    background-color: transparent;
    color: var(--tlm-muted);
    font-size: 0.78rem;
    font-weight: 600;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.28rem;
    cursor: pointer;
    transition:
        background-color 150ms ease,
        color 150ms ease;
}

.tlm-subtab.is-active {
    background-color: var(--tlm-card-bg);
    color: var(--tlm-accent-text);
    box-shadow: 0 1px 3px rgba(15, 23, 42, 0.08);
}

.tlm-subtab:focus-visible {
    outline: 2px solid var(--tlm-accent);
    outline-offset: 1px;
}

.tlm-section-box {
    border: 1px solid var(--tlm-border);
    border-radius: 0.85rem;
    padding: 0.85rem;
    background-color: var(--tlm-surface-subtle);
}

.tlm-record-card {
    border: 1px solid var(--tlm-border);
    border-radius: 0.85rem;
    padding: 0.8rem;
    background-color: var(--tlm-card-bg);
}

.tlm-vital-tile {
    padding: 0.5rem 0.4rem;
    border-radius: 0.55rem;
    background-color: var(--tlm-card-bg);
    border: 1px solid var(--tlm-border);
}

.tlm-vital-label {
    font-size: 0.7rem;
    font-weight: 600;
    color: var(--tlm-muted);
    text-transform: uppercase;
}

.tlm-vital-value {
    font-size: var(--clinic-text-sm);
    font-weight: 700;
    color: var(--tlm-text);
}

.tlm-alert-danger {
    padding: 0.7rem 0.85rem;
    border-radius: 0.75rem;
    background-color: rgba(220, 38, 38, 0.08);
    border: 1px solid rgba(220, 38, 38, 0.3);
    color: #991b1b;
}

:global([data-bs-theme='dark']) .tlm-alert-danger {
    background-color: rgba(220, 38, 38, 0.18);
    color: #fecaca;
}

.tlm-info-mint {
    padding: 0.7rem 0.85rem;
    border-radius: 0.75rem;
    background-color: var(--tlm-mint-soft);
    border: 1px solid var(--tlm-border);
    color: var(--tlm-accent-text);
}

.tlm-input {
    min-height: 2.5rem;
    border-radius: 0.55rem;
    border-color: var(--tlm-border);
    background-color: var(--tlm-card-bg);
    color: var(--tlm-text);
}

.tlm-input:focus {
    border-color: var(--tlm-accent);
    box-shadow: 0 0 0 3px rgba(30, 158, 137, 0.22);
    background-color: var(--tlm-card-bg);
    color: var(--tlm-text);
}

.tlm-input--search {
    padding-left: 2.15rem;
}

.tlm-search-icon {
    position: absolute;
    left: 0.7rem;
    top: 50%;
    transform: translateY(-50%);
    color: var(--tlm-muted);
    pointer-events: none;
}

.tlm-draft-item {
    padding: 0.55rem 0.7rem;
    border-radius: 0.6rem;
    background-color: var(--tlm-card-bg);
    border: 1px solid var(--tlm-border);
}

.tlm-study-chip-selected {
    border: 0;
    border-radius: 9999px;
    padding: 0.25rem 0.65rem;
    background-color: var(--tlm-accent);
    color: #ffffff;
    font-size: 0.74rem;
    font-weight: 600;
    cursor: pointer;
}

.tlm-catalog-list {
    max-height: 11rem;
    overflow-y: auto;
    padding: 0.35rem;
    border-radius: 0.6rem;
    background-color: var(--tlm-card-bg);
    border: 1px solid var(--tlm-border);
}

.tlm-catalog-item {
    width: 100%;
    border: 0;
    border-radius: 0.45rem;
    padding: 0.45rem 0.6rem;
    background-color: transparent;
    color: var(--tlm-text);
    cursor: pointer;
    transition: background-color 140ms ease;
}

.tlm-catalog-item:hover {
    background-color: var(--tlm-surface-subtle);
}

.tlm-catalog-item.is-selected {
    background-color: var(--tlm-mint-soft);
    color: var(--tlm-accent-text);
}

.tlm-catalog-cat {
    font-size: 0.7rem;
    color: var(--tlm-muted);
}

.tlm-priority-pill {
    padding: 0.15rem 0.55rem;
    border-radius: 9999px;
    font-size: 0.72rem;
    font-weight: 600;
}

.tlm-priority-pill.is-urgent {
    background-color: rgba(220, 38, 38, 0.12);
    color: #b91c1c;
}

.tlm-priority-pill.is-routine {
    background-color: var(--tlm-surface-subtle);
    color: var(--tlm-muted);
}

.tlm-doc-card {
    border: 1px solid var(--tlm-border);
    border-radius: 0.85rem;
    padding: 0.8rem;
    background-color: var(--tlm-card-bg);
    transition: border-color 160ms ease;
}

.tlm-doc-card.is-presenting,
.tlm-doc-card.is-reviewing {
    border-color: var(--tlm-accent);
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

.tlm-status-chip {
    padding: 0.2rem 0.55rem;
    border-radius: 9999px;
    font-size: 0.72rem;
    font-weight: 600;
}

.tlm-status-chip.is-presenting {
    background-color: var(--tlm-code-bg);
    color: var(--tlm-code-fg);
}

.tlm-status-chip.is-reviewing {
    background-color: var(--tlm-live-bg);
    color: var(--tlm-live-fg);
}

.tlm-review-btn {
    min-height: 2.25rem;
    border-radius: 0.5rem;
    font-size: var(--clinic-text-xs);
    font-weight: 600;
    background-color: var(--tlm-code-bg);
    color: var(--tlm-code-fg);
    border: 1px solid transparent;
}

.tlm-review-btn.is-active {
    background-color: var(--tlm-accent);
    color: #ffffff;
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

.tlm-chat-bubble.is-patient {
    background-color: var(--tlm-surface-subtle);
    color: var(--tlm-text);
    border: 1px solid var(--tlm-border);
}

.tlm-chat-bubble__meta {
    font-size: 0.7rem;
    opacity: 0.8;
    font-weight: 600;
}

.tlm-chat-input,
.tlm-action-btn {
    min-height: 2.55rem;
    border-radius: 0.6rem;
    font-weight: 600;
}

.tlm-icon-btn {
    min-width: 2rem;
    min-height: 2rem;
    padding: 0.25rem;
    display: inline-flex;
    align-items: center;
    justify-content: center;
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

.tlm-accent-text {
    color: var(--tlm-accent-text);
}

.tlm-empty-box {
    border: 1px dashed var(--tlm-border);
    border-radius: 0.75rem;
    background-color: var(--tlm-surface-subtle);
}

.tlm-ant-row {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.4rem;
}

.tlm-ant-badge {
    display: inline-flex;
    align-items: center;
    padding: 0.12rem 0.45rem;
    border-radius: 999px;
    font-size: 0.68rem;
    font-weight: 700;
    line-height: 1.25;
}

.tlm-ant-badge.is-patient {
    background-color: #fef3c7;
    color: #92400e;
}

.tlm-ant-badge.is-verified {
    background-color: #d1fae5;
    color: #065f46;
}

.tlm-ant-validate-btn {
    border: 1px solid #1e9e89;
    background-color: #ffffff;
    color: #178573;
    border-radius: 999px;
    padding: 0.1rem 0.5rem;
    font-size: 0.68rem;
    font-weight: 700;
    cursor: pointer;
    transition: background-color 140ms ease, color 140ms ease;
}

.tlm-ant-validate-btn:hover,
.tlm-ant-validate-btn:focus-visible {
    background-color: #1e9e89;
    color: #ffffff;
}

.tlm-ant-validate-btn:disabled {
    opacity: 0.6;
    cursor: wait;
}

:global([data-bs-theme='dark']) .tlm-ant-badge.is-patient {
    background-color: rgba(245, 158, 11, 0.22);
    color: #fcd34d;
}

:global([data-bs-theme='dark']) .tlm-ant-badge.is-verified {
    background-color: rgba(16, 185, 129, 0.22);
    color: #6ee7b7;
}

:global([data-bs-theme='dark']) .tlm-ant-validate-btn {
    background-color: transparent;
    border-color: #2ec4ac;
    color: #2ec4ac;
}

.tlm-divider {
    border-color: var(--tlm-border) !important;
}

.tlm-spin {
    animation: tlm-spin 0.9s linear infinite;
}

@keyframes tlm-spin {
    to {
        transform: rotate(360deg);
    }
}

.tlm-list-enter-active,
.tlm-list-leave-active {
    transition:
        opacity 180ms cubic-bezier(0.23, 1, 0.32, 1),
        transform 180ms cubic-bezier(0.23, 1, 0.32, 1);
}

.tlm-list-enter-from,
.tlm-list-leave-to {
    opacity: 0;
    transform: translate3d(0, 4px, 0);
}

@media (prefers-reduced-motion: reduce) {
    .tlm-spin {
        animation: none;
    }

    .tlm-list-enter-active,
    .tlm-list-leave-active {
        transition: none;
    }
}
</style>
