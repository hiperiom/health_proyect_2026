<script setup lang="ts">
import {
    AlertTriangle,
    ArrowUpRight,
    Baby,
    Calendar,
    Camera,
    Check,
    CheckCircle2,
    ChevronDown,
    ChevronLeft,
    ChevronRight,
    Clock,
    Download,
    Eye,
    EyeOff,
    FileImage,
    FilePenLine,
    FlaskConical,
    FolderOpen,
    Image as ImageIcon,
    Loader2,
    MapPin,
    MessageSquare,
    Paperclip,
    Pill,
    Plus,
    RefreshCw,
    Send,
    Stethoscope,
    Trash2,
    Video,
    X,
} from '@lucide/vue';
import type { Component } from 'vue';
import {
    computed,
    nextTick,
    onBeforeUnmount,
    reactive,
    ref,
    watch,
} from 'vue';
import Icd11Combobox from '@/components/icd11/Icd11Combobox.vue';
import ConsultationResourceDialog from '@/components/medical_consultation/ConsultationResourceDialog.vue';
import ConsultationResourcePanel from '@/components/medical_consultation/ConsultationResourcePanel.vue';
import HistoricalComparisonPanel from '@/components/medical_consultation/HistoricalComparisonPanel.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { RichTextEditor } from '@/components/ui/rich-text';
import { Sheet, SheetContent } from '@/components/ui/sheet';
import {
    CONSULTATION_RESOURCES,
    CONSULTATION_RESOURCES_MAP,
} from '@/data/medicalConsultationMock';
import { isRichTextEmpty } from '@/lib/richText';
import type {
    ConsultationAutosaveState,
    ConsultationBookingContext,
    ConsultationCommitPayload,
    ConsultationDiagnosis,
    ConsultationMode,
    ConsultationNavKey,
    ConsultationPatientContext,
    ConsultationResourceKey,
    ConsultationResourceRecord,
    ConsultationSoapDraft,
    ConsultationVitals,
    HistoricalConsultation,
    StructuredCertificate,
    StructuredLabOrder,
    StructuredPrescription,
    StructuredPrescriptionItem,
} from '@/types/medical_consultation';
import type {
    PatientAntecedentType,
    PatientAntecedentsPayload,
} from '@/types/patient_medical_history';
import type {
    RoomChatMessage,
    TelemedicineAttachment,
} from '@/types/telemedicine';

const props = withDefaults(
    defineProps<{
        mode: ConsultationMode;
        sessionKey: string | number;
        patient: ConsultationPatientContext;
        booking?: ConsultationBookingContext | null;
        antecedents?: PatientAntecedentsPayload | null;
        validatingAntecedentKey?: string | null;
        latestVitals?: ConsultationVitals | null;
        draft?: ConsultationSoapDraft | null;
        historicalConsultations?: HistoricalConsultation[];
        prescriptions?: StructuredPrescription[];
        labOrders?: StructuredLabOrder[];
        certificates?: StructuredCertificate[];
        genericResources?: Partial<
            Record<ConsultationResourceKey, ConsultationResourceRecord[]>
        >;
        readonly?: boolean;
        autosaveState?: ConsultationAutosaveState;
        autosaveAt?: string | null;
        isCommitting?: boolean;
        hceCommitted?: boolean;
        savingRx?: boolean;
        savingLab?: boolean;
        savingCert?: boolean;
        // Props exclusivas de modo virtual
        hidePatientIdentity?: boolean;
        attachments?: TelemedicineAttachment[];
        chatMessages?: RoomChatMessage[];
        unreadChatCount?: number;
        patientPresentingDocumentId?: number | null;
        reviewingDocumentId?: number | null;
        hasNewAttachments?: boolean;
        refreshingAttachments?: boolean;
    }>(),
    {
        booking: null,
        antecedents: null,
        validatingAntecedentKey: null,
        latestVitals: null,
        draft: null,
        historicalConsultations: () => [],
        prescriptions: () => [],
        labOrders: () => [],
        certificates: () => [],
        genericResources: () => ({}),
        readonly: false,
        autosaveState: 'idle',
        autosaveAt: null,
        isCommitting: false,
        hceCommitted: false,
        savingRx: false,
        savingLab: false,
        savingCert: false,
        hidePatientIdentity: false,
        attachments: () => [],
        chatMessages: () => [],
        unreadChatCount: 0,
        patientPresentingDocumentId: null,
        reviewingDocumentId: null,
        hasNewAttachments: false,
        refreshingAttachments: false,
    },
);

const emit = defineEmits<{
    'split-change': [open: boolean];
    autosave: [payload: ConsultationCommitPayload];
    commit: [payload: ConsultationCommitPayload];
    'validate-antecedent': [
        payload: { type: PatientAntecedentType; id: number; label: string },
    ];
    'add-prescription': [
        payload: { notes: string; items: StructuredPrescriptionItem[] },
    ];
    'remove-prescription': [id: string];
    'preview-prescription': [prescription: StructuredPrescription];
    'add-lab-order': [
        payload: {
            priority: 'rutina' | 'urgente';
            studies: string[];
            observations: string;
        },
    ];
    'remove-lab-order': [id: string];
    'add-certificate': [
        payload: {
            type: 'attendance' | 'rest';
            rest_days: number;
            start_date: string;
            cie10_code: string;
            diagnosis: string;
            observations: string;
        },
    ];
    'remove-certificate': [id: string];
    'preview-certificate': [certificate: StructuredCertificate];
    'add-generic-record': [
        payload: {
            key: ConsultationResourceKey;
            title: string;
            notes: string;
        },
    ];
    'remove-generic-record': [
        payload: { key: ConsultationResourceKey; id: string },
    ];
    // Virtual-only events
    'toggle-review-attachment': [attachment: TelemedicineAttachment];
    'refresh-attachments': [];
    'send-chat': [text: string];
    'chat-opened': [];
    'files-opened': [];
    notify: [message: string];
}>();

const isVirtual = computed(() => props.mode === 'virtual');

const RESOURCE_ICONS: Record<ConsultationResourceKey, Component> = {
    recipes: Pill,
    estudios: FlaskConical,
    fotos: Camera,
    imagenes: ImageIcon,
    archivos: FolderOpen,
    constancias: CheckCircle2,
};

type InlineResourceKey = 'recipes' | 'estudios' | 'constancias';
type CardTabKey = 'evolucion' | InlineResourceKey;

const INLINE_RESOURCE_KEYS: readonly InlineResourceKey[] = [
    'recipes',
    'estudios',
    'constancias',
];

const inlineResources = computed(() =>
    CONSULTATION_RESOURCES.filter((item) =>
        INLINE_RESOURCE_KEYS.includes(item.key as InlineResourceKey),
    ),
);

const activeCardTab = ref<CardTabKey>('evolucion');

const activeInlineResourceMeta = computed(() =>
    activeCardTab.value === 'evolucion'
        ? null
        : (CONSULTATION_RESOURCES_MAP[activeCardTab.value] ?? null),
);

type VirtualTab = 'soap' | 'files' | 'chat';
const activeVirtualTab = ref<VirtualTab>('soap');
const chatInput = ref('');
const chatScrollRef = ref<HTMLElement | null>(null);

const splitMode = ref(false);
const historySheetOpen = ref(false);
const activeMenuKey = ref<ConsultationNavKey>('historial');
const selectedEpisodeId = ref<number | null>(
    props.historicalConsultations[0]?.id ?? null,
);
const topNavRef = ref<HTMLElement | null>(null);

const resourceSheetOpen = ref(false);
const activeResourceKey = ref<ConsultationResourceKey | null>(null);

const antecedentsExpanded = ref<boolean>(
    !props.hidePatientIdentity &&
        !isVirtual.value &&
        (!props.antecedents ||
            props.antecedents.summary.pendingValidation > 0 ||
            props.antecedents.summary.total <= 6),
);

const vitalsExpanded = ref<boolean>(false);

const vitals = reactive<ConsultationVitals>({
    peso: '',
    talla: '',
    temp: '',
    spo2: '',
    fc: '',
    fr: '',
    glic: '',
    taSis: '',
    taDia: '',
});

const form = reactive({
    motivo: '',
    enfermedad: '',
    examen: '',
    plan: '',
});

const diagnoses = ref<ConsultationDiagnosis[]>([]);

const diagnosisBuilderOpen = ref(false);
const diagnosisDraft = reactive({
    code: '',
    name: '',
    desc: '',
});

const confirmingClear = ref(false);
let clearConfirmTimer: ReturnType<typeof setTimeout> | null = null;
let autosaveTimer: ReturnType<typeof setTimeout> | null = null;
let isHydrating = true;

function hydrateFromProps(): void {
    isHydrating = true;

    const draftVitals = props.draft?.vitals ?? {};
    const baseVitals = props.latestVitals ?? ({} as Partial<ConsultationVitals>);

    vitals.peso = String(draftVitals.peso ?? baseVitals.peso ?? '');
    vitals.talla = String(draftVitals.talla ?? baseVitals.talla ?? '');
    vitals.temp = String(draftVitals.temp ?? baseVitals.temp ?? '');
    vitals.spo2 = String(draftVitals.spo2 ?? baseVitals.spo2 ?? '');
    vitals.fc = String(draftVitals.fc ?? baseVitals.fc ?? '');
    vitals.fr = String(draftVitals.fr ?? baseVitals.fr ?? '');
    vitals.glic = String(draftVitals.glic ?? baseVitals.glic ?? '');
    vitals.taSis = String(draftVitals.taSis ?? baseVitals.taSis ?? '');
    vitals.taDia = String(draftVitals.taDia ?? baseVitals.taDia ?? '');

    form.motivo =
        props.draft?.motivo || props.booking?.consultationReason || '';
    form.enfermedad = props.draft?.enfermedad || '';
    form.examen = props.draft?.examen || '';
    form.plan = props.draft?.plan || '';

    diagnoses.value = props.draft?.diagnoses
        ? props.draft.diagnoses.map((d) => ({ ...d }))
        : [];

    selectedEpisodeId.value = props.historicalConsultations[0]?.id ?? null;

    void nextTick(() => {
        isHydrating = false;
    });
}

watch(
    () => props.sessionKey,
    () => {
        if (autosaveTimer) {
            clearTimeout(autosaveTimer);
            autosaveTimer = null;
        }

        diagnosisBuilderOpen.value = false;
        confirmingClear.value = false;
        vitalsExpanded.value = false;

        if (props.hidePatientIdentity) {
            antecedentsExpanded.value = false;
        }

        activeCardTab.value = 'evolucion';
        hydrateFromProps();
    },
    { immediate: true },
);

watch(
    () => props.historicalConsultations,
    (list) => {
        if (
            list.length > 0 &&
            (!selectedEpisodeId.value ||
                !list.some((ep) => ep.id === selectedEpisodeId.value))
        ) {
            selectedEpisodeId.value = list[0].id;
        }
    },
);

watch(
    () => props.chatMessages.length,
    () => {
        if (activeVirtualTab.value === 'chat') {
            void nextTick(() => scrollChatToBottom());
        }
    },
);

function buildPayload(): ConsultationCommitPayload {
    return {
        vitals: { ...vitals },
        motivo: form.motivo,
        enfermedad: form.enfermedad,
        examen: form.examen,
        plan: form.plan,
        diagnoses: diagnoses.value.map((d) => ({ ...d })),
        prescriptions: props.prescriptions,
        labOrders: props.labOrders,
        certificates: props.certificates,
    };
}

function scheduleAutosave(): void {
    if (isHydrating || props.readonly) {
        return;
    }

    if (autosaveTimer) {
        clearTimeout(autosaveTimer);
    }

    autosaveTimer = setTimeout(() => {
        emit('autosave', buildPayload());
    }, 1200);
}

watch(
    [
        () => ({ ...vitals }),
        () => form.motivo,
        () => form.enfermedad,
        () => form.examen,
        () => form.plan,
        () => diagnoses.value.map((d) => `${d.code}:${d.name}:${d.desc}`).join('|'),
    ],
    () => {
        scheduleAutosave();
    },
);

onBeforeUnmount(() => {
    if (autosaveTimer) {
        clearTimeout(autosaveTimer);
    }

    if (clearConfirmTimer) {
        clearTimeout(clearConfirmTimer);
    }
});

const patientInitials = computed(() => {
    const parts = props.patient.name.trim().split(/\s+/).filter(Boolean);

    if (parts.length === 0) {
        return '?';
    }

    if (parts.length === 1) {
        return parts[0].slice(0, 2).toUpperCase();
    }

    return `${parts[0][0] ?? ''}${parts[1][0] ?? ''}`.toUpperCase();
});

const selectedEpisode = computed<HistoricalConsultation | null>(
    () =>
        props.historicalConsultations.find(
            (ep) => ep.id === selectedEpisodeId.value,
        ) ??
        props.historicalConsultations[0] ??
        null,
);

const activeResourceMeta = computed(() =>
    activeResourceKey.value
        ? CONSULTATION_RESOURCES_MAP[activeResourceKey.value]
        : null,
);

const activeGenericRecords = computed(() =>
    activeResourceKey.value
        ? (props.genericResources[activeResourceKey.value] ?? [])
        : [],
);

function getResourceCount(key: ConsultationResourceKey): number {
    switch (key) {
        case 'recipes':
            return props.prescriptions.length;
        case 'estudios':
            return props.labOrders.length;
        case 'constancias':
            return props.certificates.length;
        default:
            return props.genericResources[key]?.length ?? 0;
    }
}

const primaryDiagnosis = computed<ConsultationDiagnosis | null>(
    () => diagnoses.value[0] ?? null,
);

const computedBmi = computed<string | null>(() => {
    const peso = Number.parseFloat(vitals.peso);
    const talla = Number.parseFloat(vitals.talla);

    if (
        !Number.isFinite(peso) ||
        !Number.isFinite(talla) ||
        peso <= 0 ||
        talla <= 0
    ) {
        return null;
    }

    return (peso / (talla * talla)).toFixed(1);
});

const bmiInterpretation = computed<{
    label: string;
    tone: 'is-info' | 'is-success' | 'is-warning' | 'is-danger';
} | null>(() => {
    if (!computedBmi.value) {
        return null;
    }

    const bmi = Number.parseFloat(computedBmi.value);

    if (!Number.isFinite(bmi)) {
        return null;
    }

    if (bmi < 18.5) {
        return { label: 'Bajo peso', tone: 'is-info' };
    }

    if (bmi < 25) {
        return { label: 'Normal', tone: 'is-success' };
    }

    if (bmi < 30) {
        return { label: 'Sobrepeso', tone: 'is-warning' };
    }

    return { label: 'Obesidad', tone: 'is-danger' };
});

const vitalsFilled = computed<boolean>(() =>
    Object.values(vitals).some((val) => String(val ?? '').trim() !== ''),
);

const vitalsCompactSummary = computed<string>(() => {
    const parts: string[] = [];

    if (String(vitals.temp ?? '').trim()) {
        parts.push(`${vitals.temp} °C`);
    }

    if (String(vitals.spo2 ?? '').trim()) {
        parts.push(`SpO2 ${vitals.spo2}%`);
    }

    if (String(vitals.fc ?? '').trim()) {
        parts.push(`${vitals.fc} lpm`);
    }

    if (String(vitals.taSis ?? '').trim() && String(vitals.taDia ?? '').trim()) {
        parts.push(`${vitals.taSis}/${vitals.taDia} mmHg`);
    }

    if (String(vitals.peso ?? '').trim()) {
        parts.push(`${vitals.peso} kg`);
    }

    return parts.join(' · ');
});

const soapCompletion = computed(() => {
    const checks = [
        vitalsFilled.value,
        !isRichTextEmpty(form.motivo),
        !isRichTextEmpty(form.enfermedad),
        !isRichTextEmpty(form.examen),
        diagnoses.value.length > 0 || !isRichTextEmpty(form.plan),
    ];
    const completed = checks.filter(Boolean).length;
    const total = checks.length;
    const percent = Math.round((completed / total) * 100);

    return { completed, total, percent };
});

const hasFormContent = computed<boolean>(
    () =>
        vitalsFilled.value ||
        !isRichTextEmpty(form.motivo) ||
        !isRichTextEmpty(form.enfermedad) ||
        !isRichTextEmpty(form.examen) ||
        !isRichTextEmpty(form.plan) ||
        diagnoses.value.length > 0 ||
        props.prescriptions.length > 0 ||
        props.labOrders.length > 0 ||
        props.certificates.length > 0,
);

const pendingItemsSummary = computed<string>(() => {
    const parts: string[] = [];

    if (diagnoses.value.length > 0) {
        parts.push(
            `${diagnoses.value.length} ${diagnoses.value.length === 1 ? 'diagnóstico' : 'diagnósticos'}`,
        );
    }

    if (props.prescriptions.length > 0) {
        parts.push(
            `${props.prescriptions.length} ${props.prescriptions.length === 1 ? 'récipe' : 'récipes'}`,
        );
    }

    if (props.labOrders.length > 0) {
        parts.push(
            `${props.labOrders.length} ${props.labOrders.length === 1 ? 'orden' : 'órdenes'}`,
        );
    }

    if (props.certificates.length > 0) {
        parts.push(
            `${props.certificates.length} ${props.certificates.length === 1 ? 'constancia' : 'constancias'}`,
        );
    }

    return parts.join(' · ');
});

function scrollMenu(direction: number): void {
    topNavRef.value?.scrollBy({
        left: direction * 170,
        behavior: 'smooth',
    });
}

function selectHistoryMenu(): void {
    activeMenuKey.value = 'historial';

    if (!selectedEpisodeId.value && props.historicalConsultations.length > 0) {
        selectedEpisodeId.value = props.historicalConsultations[0].id;
    }

    if (isVirtual.value) {
        historySheetOpen.value = true;
    } else {
        splitMode.value = true;
        emit('split-change', true);
    }
}

function closeHistory(): void {
    if (isVirtual.value) {
        historySheetOpen.value = false;
    } else {
        splitMode.value = false;
        emit('split-change', false);
    }
}

function toggleSplitMode(): void {
    if (isVirtual.value) {
        historySheetOpen.value = !historySheetOpen.value;

        return;
    }

    if (splitMode.value) {
        splitMode.value = false;
        emit('split-change', false);
    } else {
        selectHistoryMenu();
    }
}

function openResource(key: ConsultationResourceKey): void {
    activeMenuKey.value = key;

    if (INLINE_RESOURCE_KEYS.includes(key as InlineResourceKey)) {
        if (isVirtual.value) {
            activeVirtualTab.value = 'soap';
        }

        activeCardTab.value = key as InlineResourceKey;
        resourceSheetOpen.value = false;

        return;
    }

    activeResourceKey.value = key;
    resourceSheetOpen.value = true;
}

function selectVirtualTab(tab: VirtualTab): void {
    activeVirtualTab.value = tab;

    if (tab === 'chat') {
        emit('chat-opened');
        void nextTick(() => scrollChatToBottom());
    } else if (tab === 'files') {
        emit('files-opened');
    }
}

function scrollChatToBottom(): void {
    if (chatScrollRef.value) {
        chatScrollRef.value.scrollTop = chatScrollRef.value.scrollHeight;
    }
}

function handleSendChat(): void {
    const text = chatInput.value.trim();

    if (!text) {
        return;
    }

    emit('send-chat', text);
    chatInput.value = '';
    void nextTick(() => scrollChatToBottom());
}

function openDiagnosisBuilder(): void {
    diagnosisDraft.code = '';
    diagnosisDraft.name = '';
    diagnosisDraft.desc = '';
    diagnosisBuilderOpen.value = true;
}

function confirmDiagnosisDraft(): void {
    if (!diagnosisDraft.name.trim()) {
        emit('notify', 'Selecciona o escribe el nombre del diagnóstico médico');

        return;
    }

    diagnoses.value.push({
        id: `diag-${Date.now()}-${Math.random().toString(36).slice(2, 6)}`,
        name: diagnosisDraft.name.trim(),
        code: diagnosisDraft.code.trim().toUpperCase(),
        desc: diagnosisDraft.desc.trim(),
    });

    diagnosisBuilderOpen.value = false;
    diagnosisDraft.code = '';
    diagnosisDraft.name = '';
    diagnosisDraft.desc = '';
}

function removeDiagnosis(id: string): void {
    diagnoses.value = diagnoses.value.filter((item) => item.id !== id);
}

function requestClearForm(): void {
    if (!hasFormContent.value) {
        emit('notify', 'El formulario ya está vacío');

        return;
    }

    confirmingClear.value = true;

    if (clearConfirmTimer) {
        clearTimeout(clearConfirmTimer);
    }

    clearConfirmTimer = setTimeout(() => {
        confirmingClear.value = false;
        clearConfirmTimer = null;
    }, 6000);
}

function cancelClearForm(): void {
    confirmingClear.value = false;

    if (clearConfirmTimer) {
        clearTimeout(clearConfirmTimer);
        clearConfirmTimer = null;
    }
}

function clearForm(): void {
    vitals.peso = '';
    vitals.talla = '';
    vitals.temp = '';
    vitals.spo2 = '';
    vitals.fc = '';
    vitals.fr = '';
    vitals.glic = '';
    vitals.taSis = '';
    vitals.taDia = '';

    form.motivo = '';
    form.enfermedad = '';
    form.examen = '';
    form.plan = '';
    diagnoses.value = [];
    diagnosisBuilderOpen.value = false;
    cancelClearForm();
    emit('notify', 'Formulario limpiado');
}

function handleCommit(): void {
    if (props.isCommitting || props.readonly || !hasFormContent.value) {
        return;
    }

    if (autosaveTimer) {
        clearTimeout(autosaveTimer);
        autosaveTimer = null;
    }

    emit('commit', buildPayload());
}

defineExpose({
    toggleSplitMode,
    openHistory: selectHistoryMenu,
    openResource,
    openSoapTab: () => {
        activeCardTab.value = 'evolucion';
        selectVirtualTab('soap');
    },
});
</script>

<template>
    <div class="mc-workstation" :class="{ 'is-virtual': isVirtual }">
        <!-- Banda Clínica del Paciente -->
        <section
            v-if="
                !hidePatientIdentity ||
                isVirtual ||
                (antecedents && antecedents.summary.total > 0) ||
                Boolean(patient.hceUrl)
            "
            class="app-surface-card mc-patient-strip"
            :class="{
                'is-compact': isVirtual || hidePatientIdentity,
                'is-relocated': hidePatientIdentity,
            }"
            aria-label="Contexto clínico del paciente"
        >
            <div v-if="hidePatientIdentity" class="mc-relocated-bar">
                <div
                    v-if="isVirtual"
                    class="mc-inline-tabs"
                    role="tablist"
                    aria-label="Secciones de la videoconsulta"
                >
                    <button
                        type="button"
                        role="tab"
                        :aria-selected="activeVirtualTab === 'soap'"
                        class="mc-inline-tab clinic-text-xs"
                        :class="{ 'is-active': activeVirtualTab === 'soap' }"
                        title="Consulta"
                        aria-label="Consulta"
                        @click="selectVirtualTab('soap')"
                    >
                        <FilePenLine :size="15" aria-hidden="true" />
                        <span>Consulta</span>
                    </button>

                    <button
                        type="button"
                        role="tab"
                        :aria-selected="activeVirtualTab === 'files'"
                        class="mc-inline-tab clinic-text-xs"
                        :class="{ 'is-active': activeVirtualTab === 'files' }"
                        @click="selectVirtualTab('files')"
                    >
                        <Paperclip :size="15" aria-hidden="true" />
                        <span>Archivos</span>
                        <span
                            v-if="hasNewAttachments"
                            class="mc-vtab-dot"
                            aria-label="Nuevos archivos"
                        />
                        <span
                            v-else-if="attachments.length > 0"
                            class="mc-vtab-count clinic-tabular"
                        >
                            {{ attachments.length }}
                        </span>
                    </button>

                    <button
                        type="button"
                        role="tab"
                        :aria-selected="activeVirtualTab === 'chat'"
                        class="mc-inline-tab clinic-text-xs"
                        :class="{ 'is-active': activeVirtualTab === 'chat' }"
                        @click="selectVirtualTab('chat')"
                    >
                        <MessageSquare :size="15" aria-hidden="true" />
                        <span>Chat</span>
                        <span
                            v-if="unreadChatCount > 0"
                            class="mc-vtab-unread clinic-tabular"
                        >
                            {{ unreadChatCount }}
                        </span>
                    </button>
                </div>

                <div
                    v-if="
                        (antecedents && antecedents.summary.total > 0) ||
                        patient.hceUrl
                    "
                    class="mc-patient-actions flex-shrink-0 ms-auto"
                >
                    <button
                        v-if="antecedents && antecedents.summary.total > 0"
                        type="button"
                        class="mc-collapse-btn clinic-text-xs"
                        :aria-expanded="antecedentsExpanded"
                        @click="antecedentsExpanded = !antecedentsExpanded"
                    >
                        <span>
                            Antecedentes ({{ antecedents.summary.total }})
                        </span>
                        <span
                            v-if="antecedents.summary.pendingValidation > 0"
                            class="mc-pending-dot"
                            :aria-label="`${antecedents.summary.pendingValidation} pendientes de validar`"
                        />
                        <ChevronDown
                            :size="14"
                            class="mc-chevron"
                            :class="{ 'is-rotated': antecedentsExpanded }"
                            aria-hidden="true"
                        />
                    </button>

                    <a
                        v-if="patient.hceUrl"
                        :href="patient.hceUrl"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="mc-hce-link clinic-text-xs"
                        aria-label="Abrir historia clínica completa en nueva pestaña"
                        title="Abrir historia clínica completa en nueva pestaña"
                    >
                        <span>Ver HCE</span>
                        <ArrowUpRight :size="13" aria-hidden="true" />
                    </a>
                </div>
            </div>

            <template v-else>
                <div class="mc-patient-identity">
                <img
                    v-if="patient.photoUrl"
                    :src="patient.photoUrl"
                    :alt="`Foto de ${patient.name}`"
                    class="mc-patient-avatar-img"
                />
                <div v-else class="mc-patient-avatar" aria-hidden="true">
                    {{ patientInitials }}
                </div>

                <div class="mc-patient-info flex-grow-1">
                    <div class="mc-patient-name-row">
                        <span
                            class="fw-semibold text-body mc-patient-name"
                            :class="
                                isVirtual
                                    ? 'clinic-text-base'
                                    : 'clinic-text-title'
                            "
                        >
                            {{ patient.name }}
                        </span>
                        <span
                            class="mc-record-pill clinic-text-xs clinic-tabular"
                        >
                            {{ patient.recordPrefix }}:
                            {{ patient.recordLabel }}
                        </span>
                        <span
                            v-if="patient.isPediatric"
                            class="mc-pediatric-pill clinic-text-xs"
                        >
                            <Baby :size="13" aria-hidden="true" />
                            <span>Pediátrico</span>
                        </span>
                    </div>

                    <div
                        class="mc-patient-meta clinic-text-xs text-body-secondary"
                    >
                        <span class="clinic-tabular">{{
                            patient.ageLabel
                        }}</span>
                        <template v-if="patient.genderLabel">
                            <span aria-hidden="true">·</span>
                            <span>{{ patient.genderLabel }}</span>
                        </template>
                        <template v-if="patient.representativeName">
                            <span aria-hidden="true">·</span>
                            <span>Rep: {{ patient.representativeName }}</span>
                        </template>
                        <template v-if="patient.metaExtra">
                            <span aria-hidden="true">·</span>
                            <span>{{ patient.metaExtra }}</span>
                        </template>
                        <template v-if="patient.bloodType">
                            <span aria-hidden="true">·</span>
                            <span>Grupo {{ patient.bloodType }}</span>
                        </template>
                    </div>
                </div>

                <div
                    v-if="isVirtual"
                    class="mc-patient-actions flex-shrink-0"
                >
                    <button
                        v-if="antecedents && antecedents.summary.total > 0"
                        type="button"
                        class="mc-collapse-btn clinic-text-xs"
                        :aria-expanded="antecedentsExpanded"
                        @click="antecedentsExpanded = !antecedentsExpanded"
                    >
                        <span>
                            Antecedentes ({{ antecedents.summary.total }})
                        </span>
                        <span
                            v-if="antecedents.summary.pendingValidation > 0"
                            class="mc-pending-dot"
                            :aria-label="`${antecedents.summary.pendingValidation} pendientes de validar`"
                        />
                        <ChevronDown
                            :size="14"
                            class="mc-chevron"
                            :class="{ 'is-rotated': antecedentsExpanded }"
                            aria-hidden="true"
                        />
                    </button>

                    <a
                        v-if="patient.hceUrl"
                        :href="patient.hceUrl"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="mc-hce-link clinic-text-xs"
                        aria-label="Abrir historia clínica completa en nueva pestaña"
                        title="Abrir historia clínica completa en nueva pestaña"
                    >
                        <span>Ver HCE</span>
                        <ArrowUpRight :size="13" aria-hidden="true" />
                    </a>
                </div>
            </div>

            <div
                v-if="!isVirtual && booking"
                class="mc-booking-context clinic-text-xs"
            >
                <span
                    v-if="booking.formattedDate"
                    class="mc-meta-chip clinic-tabular"
                >
                    <Calendar :size="14" aria-hidden="true" />
                    <span>{{ booking.formattedDate }}</span>
                </span>
                <span
                    v-if="booking.formattedTime"
                    class="mc-meta-chip clinic-tabular"
                >
                    <Clock :size="14" aria-hidden="true" />
                    <span>{{ booking.formattedTime }}</span>
                </span>
                <span v-if="booking.modalityLabel" class="mc-meta-chip">
                    <Video
                        v-if="booking.modality === 'video'"
                        :size="14"
                        aria-hidden="true"
                    />
                    <MapPin v-else :size="14" aria-hidden="true" />
                    <span>
                        {{ booking.modalityLabel }}
                        <template v-if="booking.roomLabel">
                            · {{ booking.roomLabel }}
                        </template>
                    </span>
                </span>
                <span v-if="booking.statusLabel" class="mc-status-chip">
                    <Stethoscope :size="14" aria-hidden="true" />
                    <span>{{ booking.statusLabel }}</span>
                </span>
            </div>

                <div
                    v-if="patient.allergies.length > 0"
                    class="mc-allergy-alert clinic-text-xs"
                    role="alert"
                >
                    <AlertTriangle
                        :size="15"
                        class="flex-shrink-0"
                        aria-hidden="true"
                    />
                    <span>
                        <strong>Alergias registradas:</strong>
                        {{ patient.allergies.join(', ') }}
                    </span>
                </div>
            </template>
        </section>

        <!-- Control segmentado exclusivo de modo virtual (Consulta / Archivos / Chat) -->
        <div
            v-if="isVirtual && !hidePatientIdentity"
            class="mc-virtual-tabs"
            role="tablist"
            aria-label="Secciones de la videoconsulta"
        >
            <button
                type="button"
                role="tab"
                :aria-selected="activeVirtualTab === 'soap'"
                class="mc-vtab clinic-text-xs"
                :class="{ 'is-active': activeVirtualTab === 'soap' }"
                @click="selectVirtualTab('soap')"
            >
                <FilePenLine :size="15" aria-hidden="true" />
                <span>Consulta</span>
            </button>

            <button
                type="button"
                role="tab"
                :aria-selected="activeVirtualTab === 'files'"
                class="mc-vtab clinic-text-xs"
                :class="{ 'is-active': activeVirtualTab === 'files' }"
                @click="selectVirtualTab('files')"
            >
                <Paperclip :size="15" aria-hidden="true" />
                <span>Archivos</span>
                <span
                    v-if="hasNewAttachments"
                    class="mc-vtab-dot"
                    aria-label="Nuevos archivos"
                />
                <span
                    v-else-if="attachments.length > 0"
                    class="mc-vtab-count clinic-tabular"
                >
                    {{ attachments.length }}
                </span>
            </button>

            <button
                type="button"
                role="tab"
                :aria-selected="activeVirtualTab === 'chat'"
                class="mc-vtab clinic-text-xs"
                :class="{ 'is-active': activeVirtualTab === 'chat' }"
                @click="selectVirtualTab('chat')"
            >
                <MessageSquare :size="15" aria-hidden="true" />
                <span>Chat</span>
                <span
                    v-if="unreadChatCount > 0"
                    class="mc-vtab-unread clinic-tabular"
                >
                    {{ unreadChatCount }}
                </span>
            </button>
        </div>

        <!-- TAB VIRTUAL 2: Archivos del paciente -->
        <section
            v-if="isVirtual && activeVirtualTab === 'files'"
            class="app-surface-card mc-virtual-pane"
            aria-label="Archivos compartidos por el paciente"
        >
            <header class="mc-pane-header">
                <div class="d-flex align-items-center gap-2 min-w-0">
                    <Paperclip :size="16" class="mc-icon-primary" aria-hidden="true" />
                    <h2 class="clinic-text-sm fw-semibold text-body mb-0">
                        Estudios y archivos del paciente
                    </h2>
                </div>
                <button
                    type="button"
                    class="mc-collapse-btn clinic-text-xs"
                    :disabled="refreshingAttachments"
                    @click="emit('refresh-attachments')"
                >
                    <RefreshCw
                        :size="14"
                        :class="{ 'mc-spinner': refreshingAttachments }"
                        aria-hidden="true"
                    />
                    <span>Actualizar</span>
                </button>
            </header>

            <div class="mc-pane-scroll">
                <div
                    v-if="attachments.length === 0"
                    class="mc-empty-pane text-body-secondary"
                >
                    <FileImage :size="30" class="mb-2 opacity-50" aria-hidden="true" />
                    <p class="clinic-text-sm fw-semibold text-body mb-1">
                        Sin archivos compartidos
                    </p>
                    <p class="clinic-text-xs mb-0">
                        Los estudios PDF o imágenes que suba el paciente durante
                        la videollamada aparecerán aquí en tiempo real.
                    </p>
                </div>

                <div v-else class="mc-attachment-list">
                    <article
                        v-for="doc in attachments"
                        :key="doc.id"
                        class="clinic-glass-subtle mc-attachment-card"
                        :class="{
                            'is-presenting':
                                patientPresentingDocumentId === doc.id,
                            'is-reviewing': reviewingDocumentId === doc.id,
                        }"
                    >
                        <div class="min-w-0 flex-grow-1">
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <span
                                    class="clinic-text-sm fw-semibold text-body mc-ellipsis"
                                >
                                    {{ doc.original_name }}
                                </span>
                                <span
                                    v-if="
                                        patientPresentingDocumentId === doc.id
                                    "
                                    class="mc-pending-pill clinic-text-xs"
                                >
                                    Paciente mostrando
                                </span>
                            </div>
                            <p
                                v-if="doc.description"
                                class="clinic-text-xs text-body-secondary mb-0 mt-1"
                            >
                                {{ doc.description }}
                            </p>
                            <div
                                class="clinic-text-xs text-body-secondary clinic-tabular mt-1"
                            >
                                {{ doc.size_formatted }}
                                <template v-if="doc.uploaded_at">
                                    · {{ doc.uploaded_at }}
                                </template>
                            </div>
                        </div>

                        <div class="mc-attachment-actions">
                            <button
                                type="button"
                                class="mc-validate-btn clinic-text-xs"
                                @click="emit('toggle-review-attachment', doc)"
                            >
                                <EyeOff
                                    v-if="reviewingDocumentId === doc.id"
                                    :size="14"
                                    aria-hidden="true"
                                />
                                <Eye v-else :size="14" aria-hidden="true" />
                                <span>
                                    {{
                                        reviewingDocumentId === doc.id
                                            ? 'Dejar de ver'
                                            : 'Ver en pantalla'
                                    }}
                                </span>
                            </button>
                            <a
                                :href="doc.download_url"
                                class="mc-icon-btn"
                                :aria-label="`Descargar ${doc.original_name}`"
                                title="Descargar archivo"
                            >
                                <Download :size="15" aria-hidden="true" />
                            </a>
                        </div>
                    </article>
                </div>
            </div>
        </section>

        <!-- TAB VIRTUAL 3: Chat en vivo -->
        <section
            v-else-if="isVirtual && activeVirtualTab === 'chat'"
            class="app-surface-card mc-virtual-pane"
            aria-label="Chat en tiempo real de la videoconsulta"
        >
            <header class="mc-pane-header">
                <div class="d-flex align-items-center gap-2">
                    <MessageSquare
                        :size="16"
                        class="mc-icon-primary"
                        aria-hidden="true"
                    />
                    <h2 class="clinic-text-sm fw-semibold text-body mb-0">
                        Chat en vivo con el paciente
                    </h2>
                </div>
            </header>

            <div ref="chatScrollRef" class="mc-pane-scroll mc-chat-list">
                <div
                    v-if="chatMessages.length === 0"
                    class="mc-empty-pane text-body-secondary"
                >
                    <MessageSquare
                        :size="28"
                        class="mb-2 opacity-50"
                        aria-hidden="true"
                    />
                    <p class="clinic-text-sm fw-semibold text-body mb-1">
                        Sin mensajes aún
                    </p>
                    <p class="clinic-text-xs mb-0">
                        Envía indicaciones breves o enlaces de apoyo sin
                        interrumpir el audio.
                    </p>
                </div>

                <div
                    v-for="msg in chatMessages"
                    :key="msg.id"
                    class="mc-chat-bubble"
                    :class="msg.senderRole === 'doctor' ? 'is-doctor' : 'is-guest'"
                >
                    <div class="mc-chat-meta clinic-text-xs">
                        <strong>{{ msg.senderName }}</strong>
                        <span class="clinic-tabular">{{ msg.sentAt }}</span>
                    </div>
                    <p class="clinic-text-sm mb-0 mt-1">{{ msg.text }}</p>
                </div>
            </div>

            <form class="mc-chat-form" @submit.prevent="handleSendChat">
                <input
                    id="mc-chat-input"
                    v-model="chatInput"
                    name="chat_message"
                    type="text"
                    autocomplete="off"
                    placeholder="Escribe un mensaje para el paciente..."
                    aria-label="Mensaje para el paciente"
                    class="mc-diag-input flex-grow-1 clinic-text-sm"
                />
                <Button
                    type="submit"
                    class="mc-chat-send-btn"
                    :disabled="!chatInput.trim()"
                    aria-label="Enviar mensaje"
                >
                    <Send :size="16" aria-hidden="true" />
                </Button>
            </form>
        </section>

        <!-- ESTACIÓN SOAP (siempre visible en Presencial y en tab 1 de Virtual) -->
        <template v-else>
            <!-- Antecedentes del Paciente (si hidePatientIdentity está activo, se abre desde la barra compacta) -->
            <section
                v-if="
                    antecedents &&
                    antecedents.summary.total > 0 &&
                    (!hidePatientIdentity || antecedentsExpanded)
                "
                class="app-surface-card mc-antecedents-card"
                :class="{ 'is-compact': isVirtual || hidePatientIdentity }"
                aria-label="Antecedentes del paciente"
            >
                <div v-if="!hidePatientIdentity" class="mc-antecedents-header">
                    <div class="mc-antecedents-title-group">
                        <h2
                            class="fw-semibold text-body mb-0"
                            :class="
                                isVirtual
                                    ? 'clinic-text-sm'
                                    : 'clinic-text-title'
                            "
                        >
                            Antecedentes del Paciente
                        </h2>
                        <span
                            class="mc-neutral-count clinic-text-xs clinic-tabular"
                        >
                            {{ antecedents.summary.total }}
                        </span>
                        <span
                            v-if="antecedents.summary.pendingValidation > 0"
                            class="mc-pending-pill clinic-text-xs clinic-tabular"
                        >
                            {{ antecedents.summary.pendingValidation }}
                            {{
                                antecedents.summary.pendingValidation === 1
                                    ? 'pendiente de validar'
                                    : 'pendientes de validar'
                            }}
                        </span>
                    </div>

                    <button
                        type="button"
                        class="mc-collapse-btn clinic-text-xs"
                        :aria-expanded="antecedentsExpanded"
                        @click="antecedentsExpanded = !antecedentsExpanded"
                    >
                        <span>
                            {{
                                antecedentsExpanded ? 'Contraer' : 'Ver detalle'
                            }}
                        </span>
                        <ChevronDown
                            :size="15"
                            class="mc-chevron"
                            :class="{ 'is-rotated': antecedentsExpanded }"
                            aria-hidden="true"
                        />
                    </button>
                </div>

                <Transition name="mc-panel-reveal">
                    <div
                        v-if="antecedentsExpanded"
                        class="mc-antecedents-grid"
                        :class="{ 'is-compact': isVirtual }"
                    >
                        <div
                            v-if="antecedents.allergies.length > 0"
                            class="mc-ant-group is-allergy"
                        >
                            <h3 class="mc-ant-group-title clinic-text-xs mb-0">
                                Alergias ({{ antecedents.allergies.length }})
                            </h3>
                            <ul class="mc-ant-list">
                                <li
                                    v-for="item in antecedents.allergies"
                                    :key="`mc-alg-${item.id}`"
                                    class="mc-ant-item clinic-text-sm"
                                >
                                    <span class="mc-ant-name">
                                        {{ item.substance }}
                                    </span>
                                    <span
                                        v-if="item.is_verified_by_doctor"
                                        class="mc-verified-pill clinic-text-xs"
                                    >
                                        <CheckCircle2
                                            :size="13"
                                            aria-hidden="true"
                                        />
                                        <span>Verificado</span>
                                    </span>
                                    <button
                                        v-else-if="!readonly"
                                        type="button"
                                        class="mc-validate-btn clinic-text-xs"
                                        :disabled="
                                            validatingAntecedentKey ===
                                            `allergy-${item.id}`
                                        "
                                        @click="
                                            emit('validate-antecedent', {
                                                type: 'allergy',
                                                id: item.id,
                                                label: item.substance,
                                            })
                                        "
                                    >
                                        {{
                                            validatingAntecedentKey ===
                                            `allergy-${item.id}`
                                                ? 'Validando...'
                                                : 'Validar'
                                        }}
                                    </button>
                                </li>
                            </ul>
                        </div>

                        <div
                            v-if="antecedents.conditions.length > 0"
                            class="mc-ant-group"
                        >
                            <h3 class="mc-ant-group-title clinic-text-xs mb-0">
                                Condiciones ({{
                                    antecedents.conditions.length
                                }})
                            </h3>
                            <ul class="mc-ant-list">
                                <li
                                    v-for="item in antecedents.conditions"
                                    :key="`mc-cond-${item.id}`"
                                    class="mc-ant-item clinic-text-sm"
                                >
                                    <span class="mc-ant-name">
                                        {{ item.display_name }}
                                    </span>
                                    <span
                                        v-if="item.is_verified_by_doctor"
                                        class="mc-verified-pill clinic-text-xs"
                                    >
                                        <CheckCircle2
                                            :size="13"
                                            aria-hidden="true"
                                        />
                                        <span>Verificado</span>
                                    </span>
                                    <button
                                        v-else-if="!readonly"
                                        type="button"
                                        class="mc-validate-btn clinic-text-xs"
                                        :disabled="
                                            validatingAntecedentKey ===
                                            `condition-${item.id}`
                                        "
                                        @click="
                                            emit('validate-antecedent', {
                                                type: 'condition',
                                                id: item.id,
                                                label: item.display_name,
                                            })
                                        "
                                    >
                                        {{
                                            validatingAntecedentKey ===
                                            `condition-${item.id}`
                                                ? 'Validando...'
                                                : 'Validar'
                                        }}
                                    </button>
                                </li>
                            </ul>
                        </div>

                        <div
                            v-if="antecedents.surgeries.length > 0"
                            class="mc-ant-group"
                        >
                            <h3 class="mc-ant-group-title clinic-text-xs mb-0">
                                Cirugías ({{ antecedents.surgeries.length }})
                            </h3>
                            <ul class="mc-ant-list">
                                <li
                                    v-for="item in antecedents.surgeries"
                                    :key="`mc-surg-${item.id}`"
                                    class="mc-ant-item clinic-text-sm"
                                >
                                    <span class="mc-ant-name">
                                        {{ item.title }}
                                    </span>
                                    <span
                                        v-if="item.is_verified_by_doctor"
                                        class="mc-verified-pill clinic-text-xs"
                                    >
                                        <CheckCircle2
                                            :size="13"
                                            aria-hidden="true"
                                        />
                                        <span>Verificado</span>
                                    </span>
                                    <button
                                        v-else-if="!readonly"
                                        type="button"
                                        class="mc-validate-btn clinic-text-xs"
                                        :disabled="
                                            validatingAntecedentKey ===
                                            `surgery-${item.id}`
                                        "
                                        @click="
                                            emit('validate-antecedent', {
                                                type: 'surgery',
                                                id: item.id,
                                                label: item.title,
                                            })
                                        "
                                    >
                                        {{
                                            validatingAntecedentKey ===
                                            `surgery-${item.id}`
                                                ? 'Validando...'
                                                : 'Validar'
                                        }}
                                    </button>
                                </li>
                            </ul>
                        </div>

                        <div
                            v-if="antecedents.hospitalizations.length > 0"
                            class="mc-ant-group"
                        >
                            <h3 class="mc-ant-group-title clinic-text-xs mb-0">
                                Hospitalizaciones ({{
                                    antecedents.hospitalizations.length
                                }})
                            </h3>
                            <ul class="mc-ant-list">
                                <li
                                    v-for="item in antecedents.hospitalizations"
                                    :key="`mc-hosp-${item.id}`"
                                    class="mc-ant-item clinic-text-sm"
                                >
                                    <span class="mc-ant-name">
                                        {{ item.title }}
                                    </span>
                                    <span
                                        v-if="item.is_verified_by_doctor"
                                        class="mc-verified-pill clinic-text-xs"
                                    >
                                        <CheckCircle2
                                            :size="13"
                                            aria-hidden="true"
                                        />
                                        <span>Verificado</span>
                                    </span>
                                    <button
                                        v-else-if="!readonly"
                                        type="button"
                                        class="mc-validate-btn clinic-text-xs"
                                        :disabled="
                                            validatingAntecedentKey ===
                                            `hospitalization-${item.id}`
                                        "
                                        @click="
                                            emit('validate-antecedent', {
                                                type: 'hospitalization',
                                                id: item.id,
                                                label: item.title,
                                            })
                                        "
                                    >
                                        {{
                                            validatingAntecedentKey ===
                                            `hospitalization-${item.id}`
                                                ? 'Validando...'
                                                : 'Validar'
                                        }}
                                    </button>
                                </li>
                            </ul>
                        </div>

                        <div
                            v-if="antecedents.medications.length > 0"
                            class="mc-ant-group"
                        >
                            <h3 class="mc-ant-group-title clinic-text-xs mb-0">
                                Medicamentos ({{
                                    antecedents.medications.length
                                }})
                            </h3>
                            <ul class="mc-ant-list">
                                <li
                                    v-for="item in antecedents.medications"
                                    :key="`mc-med-${item.id}`"
                                    class="mc-ant-item clinic-text-sm"
                                >
                                    <span class="mc-ant-name">
                                        {{ item.title }}
                                    </span>
                                    <span
                                        v-if="item.is_verified_by_doctor"
                                        class="mc-verified-pill clinic-text-xs"
                                    >
                                        <CheckCircle2
                                            :size="13"
                                            aria-hidden="true"
                                        />
                                        <span>Verificado</span>
                                    </span>
                                    <button
                                        v-else-if="!readonly"
                                        type="button"
                                        class="mc-validate-btn clinic-text-xs"
                                        :disabled="
                                            validatingAntecedentKey ===
                                            `medication-${item.id}`
                                        "
                                        @click="
                                            emit('validate-antecedent', {
                                                type: 'medication',
                                                id: item.id,
                                                label: item.title,
                                            })
                                        "
                                    >
                                        {{
                                            validatingAntecedentKey ===
                                            `medication-${item.id}`
                                                ? 'Validando...'
                                                : 'Validar'
                                        }}
                                    </button>
                                </li>
                            </ul>
                        </div>
                    </div>
                </Transition>
            </section>

            <!-- Layout Principal: Vista Única vs Vista Dividida (Presencial) -->
            <div
                class="mc-workspace-grid"
                :class="{
                    'is-split': !isVirtual && splitMode,
                    'is-virtual': isVirtual,
                }"
            >
                <!-- Panel Izquierdo: Historial Comparativo (solo en Presencial) -->
                <HistoricalComparisonPanel
                    v-if="!isVirtual && splitMode"
                    :episodes="historicalConsultations"
                    :selected-episode="selectedEpisode"
                    @select="selectedEpisodeId = $event.id"
                    @close="closeHistory"
                />

                <!-- Panel Derecho / Focal: Cita Actual + Carrusel de Recursos -->
                <section
                    class="app-surface-card mc-current-card"
                    :class="{ 'is-virtual': isVirtual }"
                    aria-label="Registro de cita actual"
                >
                    <header class="mc-card-header">
                        <div class="mc-card-title-group">
                            <FilePenLine
                                :size="17"
                                class="mc-icon-primary flex-shrink-0"
                                aria-hidden="true"
                            />
                            <h2
                                class="fw-semibold text-body mb-0"
                                :class="
                                    isVirtual
                                        ? 'clinic-text-sm'
                                        : 'clinic-text-title'
                                "
                            >
                                Cita Actual
                            </h2>
                            <Badge
                                v-if="!isVirtual && splitMode"
                                variant="secondary"
                                class="mc-edit-badge clinic-text-xs"
                            >
                                Edición
                            </Badge>
                            <span
                                v-if="hceCommitted"
                                class="mc-verified-pill clinic-text-xs"
                            >
                                <CheckCircle2 :size="12" aria-hidden="true" />
                                <span>Firmada</span>
                            </span>
                        </div>

                        <div class="mc-header-metrics">
                            <span
                                v-if="autosaveState === 'saving'"
                                class="mc-autosave-pill is-saving clinic-text-xs"
                            >
                                <Loader2
                                    :size="12"
                                    class="mc-spinner"
                                    aria-hidden="true"
                                />
                                <span>Guardando...</span>
                            </span>
                            <span
                                v-else-if="
                                    autosaveState === 'saved' && autosaveAt
                                "
                                class="mc-autosave-pill is-saved clinic-text-xs clinic-tabular"
                            >
                                <Check :size="12" aria-hidden="true" />
                                <span>Borrador {{ autosaveAt }}</span>
                            </span>
                            <span
                                v-else-if="autosaveState === 'error'"
                                class="mc-autosave-pill is-error clinic-text-xs"
                            >
                                <AlertTriangle :size="12" aria-hidden="true" />
                                <span>Error al autoguardar</span>
                            </span>

                            <div
                                class="mc-soap-progress"
                                :aria-label="`Completitud de la consulta: ${soapCompletion.completed} de ${soapCompletion.total} secciones`"
                            >
                                <span
                                    class="clinic-text-xs text-body-secondary clinic-tabular"
                                >
                                    {{ soapCompletion.completed }}/{{
                                        soapCompletion.total
                                    }}
                                </span>
                                <div
                                    class="mc-progress-track"
                                    aria-hidden="true"
                                >
                                    <div
                                        class="mc-progress-fill"
                                        :class="{
                                            'is-complete':
                                                soapCompletion.completed ===
                                                soapCompletion.total,
                                        }"
                                        :style="{
                                            transform: `scaleX(${soapCompletion.percent / 100})`,
                                        }"
                                    />
                                </div>
                            </div>

                            <div
                                v-if="computedBmi && bmiInterpretation"
                                class="mc-bmi-pill clinic-text-xs clinic-tabular"
                                :class="bmiInterpretation.tone"
                            >
                                <span>IMC {{ computedBmi }}</span>
                                <span aria-hidden="true">·</span>
                                <span>{{ bmiInterpretation.label }}</span>
                            </div>
                        </div>
                    </header>

                    <!-- Carrusel Superior de Herramientas Clínicas -->
                    <div
                        class="mc-tools-bar"
                        role="toolbar"
                        aria-label="Herramientas clínicas de la consulta"
                    >
                        <button
                            type="button"
                            class="mc-scroll-arrow d-xl-none"
                            aria-label="Desplazar herramientas a la izquierda"
                            @click="scrollMenu(-1)"
                        >
                            <ChevronLeft :size="18" aria-hidden="true" />
                        </button>

                        <div ref="topNavRef" class="mc-tools-carousel">
                            <div
                                class="mc-tools-tablist"
                                role="tablist"
                                aria-label="Secciones de la cita actual"
                            >
                                <button
                                    type="button"
                                    role="tab"
                                    :aria-selected="
                                        activeCardTab === 'evolucion'
                                    "
                                    class="mc-tool-btn clinic-text-xs"
                                    :class="{
                                        'is-active':
                                            activeCardTab === 'evolucion',
                                    }"
                                    @click="activeCardTab = 'evolucion'"
                                >
                                    <FilePenLine
                                        :size="14"
                                        aria-hidden="true"
                                    />
                                    <span>Evolución</span>
                                </button>

                                <button
                                    v-for="item in inlineResources"
                                    :key="item.key"
                                    type="button"
                                    role="tab"
                                    :aria-selected="activeCardTab === item.key"
                                    class="mc-tool-btn clinic-text-xs"
                                    :class="{
                                        'is-active': activeCardTab === item.key,
                                    }"
                                    @click="openResource(item.key)"
                                >
                                    <component
                                        :is="RESOURCE_ICONS[item.key]"
                                        :size="14"
                                        aria-hidden="true"
                                    />
                                    <span>{{ item.label }}</span>
                                    <span
                                        v-if="
                                            item.showCount ||
                                            getResourceCount(item.key) > 0
                                        "
                                        class="mc-tool-count clinic-tabular"
                                        :class="{
                                            'has-items':
                                                getResourceCount(item.key) >
                                                    0 &&
                                                activeCardTab !== item.key,
                                        }"
                                    >
                                        {{ getResourceCount(item.key) }}
                                    </span>
                                </button>
                            </div>
                        </div>

                        <button
                            type="button"
                            class="mc-scroll-arrow d-xl-none"
                            aria-label="Desplazar herramientas a la derecha"
                            @click="scrollMenu(1)"
                        >
                            <ChevronRight :size="18" aria-hidden="true" />
                        </button>
                    </div>

                    <!-- Cuerpo del Formulario -->
                    <div class="mc-form-body">
                        <div
                            v-show="activeCardTab === 'evolucion'"
                            class="mc-soap-body-stack"
                        >
                        <!-- Signos Vitales (colapsables con resumen de 1 línea en ambas modalidades) -->
                        <section class="mc-section" aria-label="Signos vitales">
                            <div class="mc-vitals-header">
                                <div class="d-flex flex-wrap align-items-center gap-2 mc-min-w-0">
                                    <h3 class="mc-section-title clinic-text-sm mb-0">
                                        Signos Vitales
                                    </h3>
                                    <span
                                        v-if="!vitalsExpanded"
                                        class="mc-vitals-summary clinic-text-xs text-body-secondary clinic-tabular text-truncate"
                                    >
                                        {{
                                            vitalsCompactSummary ||
                                            (isVirtual
                                                ? 'Opcional en teleconsulta'
                                                : 'Sin vitales registrados')
                                        }}
                                    </span>
                                </div>
                                <button
                                    type="button"
                                    class="mc-collapse-btn clinic-text-xs"
                                    :aria-expanded="vitalsExpanded"
                                    @click="vitalsExpanded = !vitalsExpanded"
                                >
                                    <span>
                                        {{
                                            vitalsExpanded
                                                ? 'Ocultar'
                                                : vitalsFilled
                                                  ? 'Editar vitales'
                                                  : 'Registrar vitales'
                                        }}
                                    </span>
                                    <ChevronDown
                                        :size="14"
                                        class="mc-chevron"
                                        :class="{
                                            'is-rotated': vitalsExpanded,
                                        }"
                                        aria-hidden="true"
                                    />
                                </button>
                            </div>
                            <Transition name="mc-panel-reveal">
                            <div
                                v-if="vitalsExpanded"
                                class="clinic-glass-subtle mc-vitals-grid"
                                :class="{ 'is-compact': isVirtual }"
                            >
                                <div class="mc-vital-group">
                                    <label
                                        for="consult-peso"
                                        class="mc-vital-label clinic-text-xs"
                                    >
                                        Peso
                                    </label>
                                    <div class="mc-vital-field">
                                        <input
                                            id="consult-peso"
                                            v-model="vitals.peso"
                                            name="peso"
                                            type="number"
                                            step="0.1"
                                            inputmode="decimal"
                                            :disabled="readonly"
                                            placeholder="—"
                                            class="mc-vital-input clinic-text-base clinic-tabular"
                                        />
                                        <span
                                            class="mc-vital-unit clinic-text-xs"
                                        >
                                            kg
                                        </span>
                                    </div>
                                </div>

                                <div class="mc-vital-group">
                                    <label
                                        for="consult-talla"
                                        class="mc-vital-label clinic-text-xs"
                                    >
                                        Talla
                                    </label>
                                    <div class="mc-vital-field">
                                        <input
                                            id="consult-talla"
                                            v-model="vitals.talla"
                                            name="talla"
                                            type="number"
                                            step="0.01"
                                            inputmode="decimal"
                                            :disabled="readonly"
                                            placeholder="—"
                                            class="mc-vital-input clinic-text-base clinic-tabular"
                                        />
                                        <span
                                            class="mc-vital-unit clinic-text-xs"
                                        >
                                            m
                                        </span>
                                    </div>
                                </div>

                                <div class="mc-vital-group">
                                    <label
                                        for="consult-temp"
                                        class="mc-vital-label clinic-text-xs"
                                    >
                                        Temp
                                    </label>
                                    <div class="mc-vital-field">
                                        <input
                                            id="consult-temp"
                                            v-model="vitals.temp"
                                            name="temp"
                                            type="number"
                                            step="0.1"
                                            inputmode="decimal"
                                            :disabled="readonly"
                                            placeholder="—"
                                            class="mc-vital-input clinic-text-base clinic-tabular"
                                        />
                                        <span
                                            class="mc-vital-unit clinic-text-xs"
                                        >
                                            °C
                                        </span>
                                    </div>
                                </div>

                                <div class="mc-vital-group">
                                    <label
                                        for="consult-spo2"
                                        class="mc-vital-label clinic-text-xs"
                                    >
                                        SpO2
                                    </label>
                                    <div class="mc-vital-field">
                                        <input
                                            id="consult-spo2"
                                            v-model="vitals.spo2"
                                            name="spo2"
                                            type="number"
                                            inputmode="numeric"
                                            :disabled="readonly"
                                            placeholder="—"
                                            class="mc-vital-input clinic-text-base clinic-tabular"
                                        />
                                        <span
                                            class="mc-vital-unit clinic-text-xs"
                                        >
                                            %
                                        </span>
                                    </div>
                                </div>

                                <div class="mc-vital-group">
                                    <label
                                        for="consult-fc"
                                        class="mc-vital-label clinic-text-xs"
                                    >
                                        FC
                                    </label>
                                    <div class="mc-vital-field">
                                        <input
                                            id="consult-fc"
                                            v-model="vitals.fc"
                                            name="fc"
                                            type="number"
                                            inputmode="numeric"
                                            :disabled="readonly"
                                            placeholder="—"
                                            class="mc-vital-input clinic-text-base clinic-tabular"
                                        />
                                        <span
                                            class="mc-vital-unit clinic-text-xs"
                                        >
                                            lpm
                                        </span>
                                    </div>
                                </div>

                                <div class="mc-vital-group">
                                    <label
                                        for="consult-fr"
                                        class="mc-vital-label clinic-text-xs"
                                    >
                                        FR
                                    </label>
                                    <div class="mc-vital-field">
                                        <input
                                            id="consult-fr"
                                            v-model="vitals.fr"
                                            name="fr"
                                            type="number"
                                            inputmode="numeric"
                                            :disabled="readonly"
                                            placeholder="—"
                                            class="mc-vital-input clinic-text-base clinic-tabular"
                                        />
                                        <span
                                            class="mc-vital-unit clinic-text-xs"
                                        >
                                            rpm
                                        </span>
                                    </div>
                                </div>

                                <div class="mc-vital-group">
                                    <label
                                        for="consult-glic"
                                        class="mc-vital-label clinic-text-xs"
                                    >
                                        Glicemia
                                    </label>
                                    <div class="mc-vital-field">
                                        <input
                                            id="consult-glic"
                                            v-model="vitals.glic"
                                            name="glic"
                                            type="number"
                                            inputmode="decimal"
                                            :disabled="readonly"
                                            placeholder="—"
                                            class="mc-vital-input clinic-text-base clinic-tabular"
                                        />
                                        <span
                                            class="mc-vital-unit clinic-text-xs"
                                        >
                                            mg/dL
                                        </span>
                                    </div>
                                </div>

                                <div class="mc-vital-group is-bp">
                                    <label
                                        for="consult-ta-sis"
                                        class="mc-vital-label clinic-text-xs"
                                    >
                                        Tensión arterial
                                    </label>
                                    <div class="mc-vital-field is-bp-pair">
                                        <input
                                            id="consult-ta-sis"
                                            v-model="vitals.taSis"
                                            name="ta_sis"
                                            type="number"
                                            inputmode="numeric"
                                            :disabled="readonly"
                                            placeholder="—"
                                            aria-label="Tensión arterial sistólica"
                                            class="mc-vital-input clinic-text-base clinic-tabular text-center"
                                        />
                                        <span
                                            class="mc-bp-slash"
                                            aria-hidden="true"
                                        >
                                            /
                                        </span>
                                        <input
                                            id="consult-ta-dia"
                                            v-model="vitals.taDia"
                                            name="ta_dia"
                                            type="number"
                                            inputmode="numeric"
                                            :disabled="readonly"
                                            placeholder="—"
                                            aria-label="Tensión arterial diastólica"
                                            class="mc-vital-input clinic-text-base clinic-tabular text-center"
                                        />
                                        <span
                                            class="mc-vital-unit clinic-text-xs"
                                        >
                                            mmHg
                                        </span>
                                    </div>
                                </div>
                            </div>
                            </Transition>
                        </section>

                        <!-- Evolución Clínica (Anamnesis y Examen Físico) -->
                        <section
                            class="mc-soap-stack"
                            aria-label="Anamnesis y examen físico"
                        >
                            <div class="mc-editor-block">
                                <label
                                    for="current-motivo"
                                    class="mc-section-title clinic-text-sm"
                                >
                                    Motivo de Consulta
                                </label>
                                <RichTextEditor
                                    id="current-motivo"
                                    v-model="form.motivo"
                                    name="motivo"
                                    compact
                                    :readonly="readonly"
                                    min-height="82px"
                                    placeholder="Describa brevemente el motivo de la consulta actual..."
                                />
                            </div>

                            <div class="mc-editor-block">
                                <label
                                    for="current-enfermedad"
                                    class="mc-section-title clinic-text-sm"
                                >
                                    Enfermedad Actual
                                </label>
                                <RichTextEditor
                                    id="current-enfermedad"
                                    v-model="form.enfermedad"
                                    name="enfermedad"
                                    compact
                                    :readonly="readonly"
                                    min-height="82px"
                                    placeholder="Describa aquí el problema de salud actual..."
                                />
                            </div>

                            <div class="mc-editor-block">
                                <label
                                    for="current-examen"
                                    class="mc-section-title clinic-text-sm"
                                >
                                    Examen Físico
                                </label>
                                <RichTextEditor
                                    id="current-examen"
                                    v-model="form.examen"
                                    name="examen"
                                    compact
                                    :readonly="readonly"
                                    min-height="82px"
                                    placeholder="Describa brevemente los hallazgos del examen físico..."
                                />
                            </div>
                        </section>

                        <!-- Impresión Diagnóstica CIE-11 con Icd11Combobox real -->
                        <section
                            class="mc-section"
                            aria-label="Impresión diagnóstica"
                        >
                            <div class="mc-diag-header">
                                <div class="d-flex align-items-center gap-2">
                                    <h3
                                        class="mc-section-title clinic-text-sm mb-0"
                                    >
                                        Impresión diagnóstica
                                    </h3>
                                    <span
                                        v-if="diagnoses.length > 0"
                                        class="mc-neutral-count clinic-text-xs clinic-tabular"
                                    >
                                        {{ diagnoses.length }}
                                    </span>
                                </div>

                                <Button
                                    v-if="!readonly"
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    class="mc-add-diag-btn"
                                    @click="openDiagnosisBuilder"
                                >
                                    <Plus :size="15" aria-hidden="true" />
                                    <span>Agregar CIE-11</span>
                                </Button>
                            </div>

                            <!-- Constructor inline CIE-11 -->
                            <Transition name="mc-panel-reveal">
                                <div
                                    v-if="diagnosisBuilderOpen && !readonly"
                                    class="clinic-glass-subtle mc-diag-builder"
                                >
                                    <Icd11Combobox
                                        :code="diagnosisDraft.code"
                                        :name="diagnosisDraft.name"
                                        code-input-id="mc-dx-code"
                                        name-input-id="mc-dx-name"
                                        :compact="isVirtual"
                                        @update:code="
                                            diagnosisDraft.code = $event
                                        "
                                        @update:name="
                                            diagnosisDraft.name = $event
                                        "
                                    />

                                    <div class="mc-field-group">
                                        <label
                                            for="mc-dx-desc"
                                            class="clinic-text-xs fw-medium text-body-secondary"
                                        >
                                            Descripción clínica breve (opcional)
                                        </label>
                                        <input
                                            id="mc-dx-desc"
                                            v-model="diagnosisDraft.desc"
                                            name="diag_desc"
                                            type="text"
                                            placeholder="Ej. Sin signos de descompensación aguda"
                                            class="mc-diag-input clinic-text-sm"
                                        />
                                    </div>

                                    <div class="d-flex justify-content-end gap-2">
                                        <button
                                            type="button"
                                            class="mc-confirm-no clinic-text-xs"
                                            @click="
                                                diagnosisBuilderOpen = false
                                            "
                                        >
                                            Cancelar
                                        </button>
                                        <button
                                            type="button"
                                            class="mc-validate-btn is-solid clinic-text-xs"
                                            @click="confirmDiagnosisDraft"
                                        >
                                            <Check
                                                :size="14"
                                                aria-hidden="true"
                                            />
                                            <span>Confirmar diagnóstico</span>
                                        </button>
                                    </div>
                                </div>
                            </Transition>

                            <!-- Tarjetas (siempre en virtual y < 768px en presencial) -->
                            <div
                                class="clinic-mobile-card-list"
                                :class="{ 'd-md-none': !isVirtual }"
                            >
                                <div
                                    v-if="diagnoses.length === 0"
                                    class="mc-diag-empty clinic-text-xs text-body-secondary"
                                >
                                    No se han agregado diagnósticos. Usa
                                    «Agregar CIE-11» para buscar y registrar la
                                    impresión diagnóstica.
                                </div>
                                <article
                                    v-for="diag in diagnoses"
                                    :key="`diag-card-${diag.id}`"
                                    class="clinic-mobile-record-card"
                                >
                                    <div class="clinic-mobile-record-header">
                                        <div class="min-w-0">
                                            <span
                                                v-if="diag.code"
                                                class="mc-cie-pill clinic-text-xs clinic-tabular mb-1"
                                            >
                                                {{ diag.code }}
                                            </span>
                                            <div
                                                class="fw-semibold text-body clinic-text-sm"
                                            >
                                                {{ diag.name }}
                                            </div>
                                            <div
                                                v-if="diag.desc"
                                                class="clinic-text-xs text-body-secondary mt-1"
                                            >
                                                {{ diag.desc }}
                                            </div>
                                        </div>
                                        <button
                                            v-if="!readonly"
                                            type="button"
                                            class="mc-icon-btn is-danger flex-shrink-0"
                                            title="Eliminar diagnóstico"
                                            :aria-label="`Eliminar diagnóstico ${diag.name}`"
                                            @click="removeDiagnosis(diag.id)"
                                        >
                                            <X :size="16" aria-hidden="true" />
                                        </button>
                                    </div>
                                </article>
                            </div>

                            <!-- Tabla de diagnósticos confirmados (md+ en presencial) -->
                            <div
                                v-if="!isVirtual"
                                class="d-none d-md-block mc-table-shell"
                            >
                                <div class="table-responsive">
                                    <table class="table mc-diag-table mb-0">
                                        <thead>
                                            <tr>
                                                <th
                                                    class="clinic-text-xs mc-col-name"
                                                >
                                                    Diagnóstico médico
                                                </th>
                                                <th
                                                    class="clinic-text-xs mc-col-code"
                                                >
                                                    Código CIE-11
                                                </th>
                                                <th
                                                    class="clinic-text-xs mc-col-desc"
                                                >
                                                    Descripción
                                                </th>
                                                <th class="mc-col-actions">
                                                    <span
                                                        class="visually-hidden"
                                                    >
                                                        Acciones
                                                    </span>
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <tr v-if="diagnoses.length === 0">
                                                <td
                                                    colspan="4"
                                                    class="mc-diag-table-empty clinic-text-xs text-body-secondary"
                                                >
                                                    No se han agregado
                                                    diagnósticos. Usa «Agregar
                                                    CIE-11» para documentar la
                                                    impresión clínica.
                                                </td>
                                            </tr>
                                            <tr
                                                v-for="diag in diagnoses"
                                                :key="diag.id"
                                            >
                                                <td
                                                    class="clinic-text-sm fw-medium text-body"
                                                >
                                                    {{ diag.name }}
                                                </td>
                                                <td>
                                                    <span
                                                        v-if="diag.code"
                                                        class="mc-cie-pill clinic-text-xs clinic-tabular"
                                                    >
                                                        {{ diag.code }}
                                                    </span>
                                                    <span
                                                        v-else
                                                        class="clinic-text-xs text-body-secondary"
                                                    >
                                                        —
                                                    </span>
                                                </td>
                                                <td
                                                    class="clinic-text-xs text-body-secondary"
                                                >
                                                    {{ diag.desc || '—' }}
                                                </td>
                                                <td class="text-end">
                                                    <button
                                                        v-if="!readonly"
                                                        type="button"
                                                        class="mc-icon-btn is-danger"
                                                        title="Eliminar diagnóstico"
                                                        :aria-label="`Eliminar diagnóstico ${diag.name}`"
                                                        @click="
                                                            removeDiagnosis(
                                                                diag.id,
                                                            )
                                                        "
                                                    >
                                                        <X
                                                            :size="16"
                                                            aria-hidden="true"
                                                        />
                                                    </button>
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </section>

                        <!-- Plan de Tratamiento -->
                        <section class="mc-editor-block">
                            <label
                                for="current-plan"
                                class="mc-section-title clinic-text-sm"
                            >
                                Plan de Tratamiento
                            </label>
                            <RichTextEditor
                                id="current-plan"
                                v-model="form.plan"
                                name="plan"
                                compact
                                :readonly="readonly"
                                min-height="82px"
                                placeholder="Describa el plan de tratamiento, medicamentos y seguimiento..."
                            />
                        </section>
                        </div>

                        <!-- Paneles inline de Récipes / Estudios / Constancias -->
                        <ConsultationResourcePanel
                            v-if="
                                activeCardTab !== 'evolucion' &&
                                activeInlineResourceMeta
                            "
                            inline
                            :resource="activeInlineResourceMeta"
                            :records="[]"
                            :allergies="patient.allergies"
                            :prescriptions="prescriptions"
                            :lab-orders="labOrders"
                            :certificates="certificates"
                            :default-diagnosis-code="
                                primaryDiagnosis?.code ?? ''
                            "
                            :default-diagnosis-name="
                                primaryDiagnosis?.name ?? ''
                            "
                            :readonly="readonly"
                            :saving-rx="savingRx"
                            :saving-lab="savingLab"
                            :saving-cert="savingCert"
                            @add-prescription="emit('add-prescription', $event)"
                            @remove-prescription="
                                emit('remove-prescription', $event)
                            "
                            @preview-prescription="
                                emit('preview-prescription', $event)
                            "
                            @add-lab-order="emit('add-lab-order', $event)"
                            @remove-lab-order="emit('remove-lab-order', $event)"
                            @add-certificate="emit('add-certificate', $event)"
                            @remove-certificate="
                                emit('remove-certificate', $event)
                            "
                            @preview-certificate="
                                emit('preview-certificate', $event)
                            "
                        />
                    </div>

                    <!-- Barra de Acciones -->
                    <footer class="mc-card-footer">
                        <div
                            class="mc-footer-summary clinic-text-xs text-body-secondary clinic-tabular"
                        >
                            <span v-if="pendingItemsSummary">
                                {{ pendingItemsSummary }}
                            </span>
                            <span
                                v-else-if="
                                    hasFormContent &&
                                    ['MRN', 'NHC'].includes(
                                        patient.recordPrefix,
                                    )
                                "
                            >
                                Se firmará en {{ patient.recordLabel }}
                            </span>
                            <span v-else-if="!hasFormContent">
                                Registra evolución o diagnóstico para firmar en
                                {{ patient.recordLabel }}
                            </span>
                        </div>

                        <div v-if="!readonly" class="mc-footer-actions">
                            <Transition name="mc-inline-swap" mode="out-in">
                                <div
                                    v-if="confirmingClear"
                                    key="confirm-clear"
                                    class="mc-clear-confirm"
                                    role="alert"
                                >
                                    <span
                                        class="clinic-text-xs fw-medium text-body"
                                    >
                                        ¿Descartar?
                                    </span>
                                    <button
                                        type="button"
                                        class="mc-confirm-yes clinic-text-xs"
                                        @click="clearForm"
                                    >
                                        Sí, limpiar
                                    </button>
                                    <button
                                        type="button"
                                        class="mc-confirm-no clinic-text-xs"
                                        @click="cancelClearForm"
                                    >
                                        Cancelar
                                    </button>
                                </div>
                                <Button
                                    v-else
                                    key="trigger-clear"
                                    type="button"
                                    variant="outline"
                                    class="mc-footer-btn"
                                    :disabled="isCommitting"
                                    @click="requestClearForm"
                                >
                                    <Trash2 :size="15" aria-hidden="true" />
                                    <span>Limpiar</span>
                                </Button>
                            </Transition>

                            <Button
                                type="button"
                                class="mc-footer-btn mc-save-btn"
                                :disabled="isCommitting || !hasFormContent"
                                :aria-busy="isCommitting"
                                @click="handleCommit"
                            >
                                <Loader2
                                    v-if="isCommitting"
                                    :size="15"
                                    class="mc-spinner"
                                    aria-hidden="true"
                                />
                                <Check v-else :size="15" aria-hidden="true" />
                                <span>
                                    {{
                                        isCommitting
                                            ? 'Firmando...'
                                            : hceCommitted
                                              ? 'Firmada en HCE'
                                              : 'Firmar en HCE'
                                    }}
                                </span>
                            </Button>
                        </div>
                    </footer>
                </section>
            </div>
        </template>

        <!-- Sheet lateral de Historial Comparativo (solo en modo virtual para no cortar el video) -->
        <Sheet v-if="isVirtual" v-model:open="historySheetOpen">
            <SheetContent side="right" class="mc-history-sheet">
                <HistoricalComparisonPanel
                    :episodes="historicalConsultations"
                    :selected-episode="selectedEpisode"
                    @select="selectedEpisodeId = $event.id"
                    @close="historySheetOpen = false"
                />
            </SheetContent>
        </Sheet>

        <!-- Sheet lateral unificado de Recursos Clínicos -->
        <ConsultationResourceDialog
            v-model:open="resourceSheetOpen"
            :resource="activeResourceMeta"
            :records="activeGenericRecords"
            :allergies="patient.allergies"
            :prescriptions="prescriptions"
            :lab-orders="labOrders"
            :certificates="certificates"
            :default-diagnosis-code="primaryDiagnosis?.code ?? ''"
            :default-diagnosis-name="primaryDiagnosis?.name ?? ''"
            :readonly="readonly"
            :saving-rx="savingRx"
            :saving-lab="savingLab"
            :saving-cert="savingCert"
            @add="emit('add-generic-record', $event)"
            @remove="emit('remove-generic-record', $event)"
            @add-prescription="emit('add-prescription', $event)"
            @remove-prescription="emit('remove-prescription', $event)"
            @preview-prescription="emit('preview-prescription', $event)"
            @add-lab-order="emit('add-lab-order', $event)"
            @remove-lab-order="emit('remove-lab-order', $event)"
            @add-certificate="emit('add-certificate', $event)"
            @remove-certificate="emit('remove-certificate', $event)"
            @preview-certificate="emit('preview-certificate', $event)"
        />
    </div>
</template>

<style scoped>
.mc-workstation {
    display: flex;
    flex-direction: column;
    gap: 1.25rem;
    min-width: 0;
}

.mc-min-w-0,
.mc-patient-info {
    min-width: 0;
}

.mc-patient-actions {
    display: inline-flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.4rem;
}

.mc-pending-dot {
    width: 0.45rem;
    height: 0.45rem;
    border-radius: 9999px;
    background-color: var(--bs-warning);
    flex-shrink: 0;
}

.mc-workstation.is-virtual {
    height: 100%;
    min-height: 0;
    gap: 0.75rem;
}

.mc-icon-primary {
    color: var(--bs-primary);
}

/* Banda Clínica del Paciente */
.mc-patient-strip {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
    padding: 1rem 1.25rem;
    flex-shrink: 0;
}

.mc-patient-strip.is-compact {
    padding: 0.75rem 0.9rem;
    gap: 0.55rem;
}

.mc-patient-strip.is-relocated {
    padding: 0.55rem 0.75rem;
}

.mc-relocated-bar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.45rem 0.65rem;
}

.mc-inline-tabs {
    display: inline-flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.25rem;
    min-width: 0;
}

.mc-inline-tab {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    min-height: 2.15rem;
    padding: 0.2rem 0.6rem;
    border: 1px solid transparent;
    border-radius: var(--bs-border-radius);
    background: transparent;
    color: var(--bs-secondary-color);
    font-weight: 600;
    white-space: nowrap;
    cursor: pointer;
    transition:
        background-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        border-color var(--clinic-duration-fast) var(--clinic-ease-smooth);
}

.mc-inline-tab:hover {
    background-color: var(--clinic-surface-hover);
    color: var(--bs-body-color);
}

.mc-inline-tab.is-active {
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    border-color: var(--bs-primary-border-subtle);
}

.mc-inline-tab:focus-visible {
    outline: none;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

@media (min-width: 992px) {
    .mc-patient-strip:not(.is-compact) {
        flex-direction: row;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.875rem 1.25rem;
    }
}

.mc-patient-identity {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    min-width: 0;
}

.mc-patient-avatar,
.mc-patient-avatar-img {
    width: 2.625rem;
    height: 2.625rem;
    border-radius: 0.75rem;
    flex-shrink: 0;
}

.mc-patient-avatar {
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: var(--clinic-text-sm);
    font-weight: 600;
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    border: 1px solid var(--bs-primary-border-subtle);
}

.mc-patient-avatar-img {
    object-fit: cover;
    border: 1px solid var(--bs-border-color);
}

.mc-patient-name-row {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.45rem;
}

.mc-patient-name {
    line-height: 1.25;
}

.mc-record-pill {
    display: inline-flex;
    align-items: center;
    padding: 0.1rem 0.5rem;
    border-radius: 9999px;
    font-family: var(--bs-font-monospace);
    font-weight: 600;
    background-color: var(--bs-secondary-bg);
    color: var(--bs-body-color);
    border: 1px solid var(--bs-border-color);
}

.mc-pediatric-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    padding: 0.1rem 0.5rem;
    border-radius: 9999px;
    font-weight: 600;
    background-color: var(--bs-warning-bg-subtle);
    color: var(--bs-warning-text-emphasis);
    border: 1px solid var(--bs-warning-border-subtle);
}

.mc-hce-link {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    min-height: 2.125rem;
    padding: 0.2rem 0.65rem;
    border-radius: 0.5rem;
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-surface);
    color: var(--bs-primary-text-emphasis);
    font-weight: 600;
    text-decoration: none;
    flex-shrink: 0;
    transition:
        background-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        border-color var(--clinic-duration-fast) var(--clinic-ease-smooth);
}

.mc-hce-link:hover {
    background-color: var(--bs-primary-bg-subtle);
    border-color: var(--bs-primary-border-subtle);
}

.mc-hce-link:focus-visible,
.mc-vtab:focus-visible,
.mc-collapse-btn:focus-visible,
.mc-validate-btn:focus-visible,
.mc-scroll-arrow:focus-visible,
.mc-tool-btn:focus-visible,
.mc-icon-btn:focus-visible,
.mc-confirm-yes:focus-visible,
.mc-confirm-no:focus-visible {
    outline: none;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.mc-patient-meta {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.2rem 0.4rem;
    margin-top: 0.15rem;
}

.mc-booking-context {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.45rem;
}

.mc-meta-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    padding: 0.22rem 0.625rem;
    border-radius: 9999px;
    background-color: var(--clinic-glass-subtle-bg);
    border: 1px solid var(--bs-border-color);
    color: var(--bs-secondary-color);
    font-weight: 500;
}

.mc-status-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    padding: 0.22rem 0.625rem;
    border-radius: 9999px;
    background-color: var(--bs-primary-bg-subtle);
    border: 1px solid var(--bs-primary-border-subtle);
    color: var(--bs-primary-text-emphasis);
    font-weight: 600;
}

.mc-allergy-alert {
    width: 100%;
    display: flex;
    align-items: center;
    gap: 0.45rem;
    padding: 0.5rem 0.75rem;
    border-radius: 0.625rem;
    background-color: var(--bs-danger-bg-subtle);
    border: 1px solid var(--bs-danger-border-subtle);
    color: var(--bs-danger-text-emphasis);
}

/* Control segmentado modo virtual */
.mc-virtual-tabs {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 0.3rem;
    padding: 0.25rem;
    border-radius: 0.75rem;
    background-color: var(--bs-secondary-bg);
    border: 1px solid var(--bs-border-color);
    flex-shrink: 0;
}

.mc-vtab {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.35rem;
    min-height: 2.375rem;
    padding: 0.25rem 0.5rem;
    border: 0;
    border-radius: 0.5rem;
    background: transparent;
    color: var(--bs-secondary-color);
    font-weight: 600;
    white-space: nowrap;
    cursor: pointer;
    transition:
        background-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        color var(--clinic-duration-fast) var(--clinic-ease-smooth);
}

.mc-vtab.is-active {
    background-color: var(--clinic-surface);
    color: var(--bs-primary-text-emphasis);
    box-shadow: var(--clinic-shadow-2xs);
}

.mc-vtab-dot {
    width: 0.5rem;
    height: 0.5rem;
    border-radius: 9999px;
    background-color: var(--bs-warning);
}

.mc-vtab-count {
    padding: 0.05rem 0.4rem;
    border-radius: 9999px;
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
}

.mc-vtab-unread {
    padding: 0.05rem 0.4rem;
    border-radius: 9999px;
    background-color: var(--bs-danger);
    color: var(--bs-white);
}

/* Panes virtuales de Archivos y Chat */
.mc-virtual-pane {
    display: flex;
    flex-direction: column;
    flex: 1;
    min-height: 0;
    overflow: hidden;
}

.mc-pane-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    padding: 0.75rem 1rem;
    border-bottom: 1px solid var(--bs-border-color);
    background-color: var(--clinic-glass-subtle-bg);
    flex-shrink: 0;
}

.mc-pane-scroll {
    flex: 1;
    min-height: 0;
    overflow-y: auto;
    padding: 1rem;
    overscroll-behavior: contain;
}

.mc-empty-pane {
    height: 100%;
    min-height: 12rem;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    text-align: center;
    padding: 1.5rem;
}

.mc-attachment-list {
    display: flex;
    flex-direction: column;
    gap: 0.625rem;
}

.mc-attachment-card {
    display: flex;
    flex-direction: column;
    gap: 0.625rem;
    padding: 0.875rem;
    border-radius: 0.75rem;
}

.mc-attachment-card.is-presenting {
    border-color: var(--bs-warning);
}

.mc-attachment-card.is-reviewing {
    border-color: var(--bs-primary);
}

.mc-attachment-actions {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 0.45rem;
}

.mc-ellipsis {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.mc-chat-list {
    display: flex;
    flex-direction: column;
    gap: 0.625rem;
}

.mc-chat-bubble {
    max-width: 85%;
    padding: 0.625rem 0.85rem;
    border-radius: 0.75rem;
    border: 1px solid var(--bs-border-color);
}

.mc-chat-bubble.is-doctor {
    align-self: flex-end;
    background-color: var(--bs-primary-bg-subtle);
    border-color: var(--bs-primary-border-subtle);
}

.mc-chat-bubble.is-guest {
    align-self: flex-start;
    background-color: var(--clinic-glass-subtle-bg);
}

.mc-chat-meta {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    color: var(--bs-secondary-color);
}

.mc-chat-form {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    padding: 0.75rem 1rem;
    border-top: 1px solid var(--bs-border-color);
    background-color: var(--clinic-glass-subtle-bg);
    flex-shrink: 0;
}

.mc-chat-send-btn {
    min-width: 2.625rem;
    min-height: 2.625rem;
    border-radius: 0.5rem;
    padding: 0;
}

/* Antecedentes */
.mc-antecedents-card {
    padding: 0.875rem 1.25rem;
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
    flex-shrink: 0;
}

.mc-antecedents-card.is-compact {
    padding: 0.625rem 0.9rem;
}

.mc-antecedents-header {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
}

.mc-antecedents-title-group {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.45rem;
}

.mc-neutral-count {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 1.5rem;
    padding: 0.1rem 0.45rem;
    border-radius: 9999px;
    font-weight: 600;
    background-color: var(--bs-secondary-bg);
    color: var(--bs-secondary-color);
    border: 1px solid var(--bs-border-color);
}

.mc-pending-pill {
    display: inline-flex;
    align-items: center;
    padding: 0.15rem 0.55rem;
    border-radius: 9999px;
    font-weight: 600;
    background-color: var(--bs-warning-bg-subtle);
    color: var(--bs-warning-text-emphasis);
    border: 1px solid var(--bs-warning-border-subtle);
}

.mc-collapse-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    min-height: 2.15rem;
    padding: 0.2rem 0.65rem;
    border-radius: 0.5rem;
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-surface);
    color: var(--bs-secondary-color);
    font-weight: 500;
    cursor: pointer;
    transition:
        color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        background-color var(--clinic-duration-fast) var(--clinic-ease-smooth);
}

.mc-collapse-btn:hover {
    color: var(--bs-body-color);
    background-color: var(--clinic-surface-hover);
}

.mc-chevron {
    transition: transform 180ms var(--clinic-ease-out);
}

.mc-chevron.is-rotated {
    transform: rotate(180deg);
}

.mc-antecedents-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(14rem, 1fr));
    gap: 0.625rem;
}

.mc-antecedents-grid.is-compact {
    grid-template-columns: minmax(0, 1fr);
    max-height: 12rem;
    overflow-y: auto;
}

.mc-ant-group {
    padding: 0.75rem;
    border-radius: 0.75rem;
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-glass-subtle-bg);
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
    min-width: 0;
}

.mc-ant-group.is-allergy {
    background-color: var(--bs-danger-bg-subtle);
    border-color: var(--bs-danger-border-subtle);
}

.mc-ant-group-title {
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.03em;
    color: var(--bs-secondary-color);
}

.mc-ant-group.is-allergy .mc-ant-group-title {
    color: var(--bs-danger-text-emphasis);
}

.mc-ant-list {
    list-style: none;
    margin: 0;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: 0.45rem;
}

.mc-ant-item {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.35rem 0.5rem;
}

.mc-ant-name {
    font-weight: 500;
    color: var(--bs-body-color);
    min-width: 0;
    overflow-wrap: anywhere;
}

.mc-verified-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    padding: 0.12rem 0.5rem;
    border-radius: 9999px;
    font-weight: 600;
    background-color: var(--bs-success-bg-subtle);
    color: var(--bs-success-text-emphasis);
    border: 1px solid var(--bs-success-border-subtle);
    flex-shrink: 0;
}

.mc-validate-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.3rem;
    min-height: 2.15rem;
    padding: 0.2rem 0.7rem;
    border-radius: 9999px;
    border: 1px solid var(--bs-primary-border-subtle);
    background-color: var(--clinic-surface);
    color: var(--bs-primary-text-emphasis);
    font-weight: 600;
    cursor: pointer;
    flex-shrink: 0;
    transition:
        background-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        border-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        transform 120ms var(--clinic-ease-out);
}

.mc-validate-btn.is-solid {
    background-color: var(--bs-primary);
    border-color: var(--bs-primary);
    color: var(--clinic-primary-fg);
}

.mc-validate-btn:hover:not(:disabled) {
    background-color: var(--bs-primary);
    border-color: var(--bs-primary);
    color: var(--clinic-primary-fg);
}

.mc-validate-btn:active:not(:disabled) {
    transform: scale(0.97);
}

.mc-validate-btn:disabled {
    cursor: wait;
    background-color: var(--bs-secondary-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-secondary-color);
}

/* Workspace Grid */
.mc-workspace-grid {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 1.25rem;
    align-items: start;
}

.mc-workspace-grid.is-virtual {
    flex: 1;
    min-height: 0;
    display: flex;
    flex-direction: column;
    align-items: stretch;
}

@media (min-width: 1200px) {
    .mc-workspace-grid.is-split {
        grid-template-columns: minmax(0, 0.92fr) minmax(0, 1.08fr);
    }
}

/* Tarjeta principal */
.mc-current-card {
    display: flex;
    flex-direction: column;
    min-width: 0;
    overflow: hidden;
}

.mc-current-card.is-virtual {
    flex: 1;
    min-height: 0;
    height: 100%;
}

.mc-card-header {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem 0.75rem;
    padding: 0.8rem 1.1rem;
    border-bottom: 1px solid var(--bs-border-color);
    background-color: var(--clinic-glass-subtle-bg);
    flex-shrink: 0;
}

.mc-card-title-group {
    display: flex;
    align-items: center;
    gap: 0.45rem;
    min-width: 0;
}

.mc-edit-badge {
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    border-color: var(--bs-primary-border-subtle);
}

.mc-header-metrics {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.5rem;
}

.mc-autosave-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    padding: 0.15rem 0.55rem;
    border-radius: 9999px;
    font-weight: 500;
}

.mc-autosave-pill.is-saving {
    background-color: var(--bs-secondary-bg);
    color: var(--bs-secondary-color);
}

.mc-autosave-pill.is-saved {
    background-color: var(--bs-success-bg-subtle);
    color: var(--bs-success-text-emphasis);
    border: 1px solid var(--bs-success-border-subtle);
}

.mc-autosave-pill.is-error {
    background-color: var(--bs-danger-bg-subtle);
    color: var(--bs-danger-text-emphasis);
    border: 1px solid var(--bs-danger-border-subtle);
}

.mc-soap-progress {
    display: flex;
    align-items: center;
    gap: 0.4rem;
}

.mc-progress-track {
    width: 3.75rem;
    height: var(--clinic-form-progress-height, 0.25rem);
    border-radius: 9999px;
    background-color: var(--clinic-form-progress-track);
    overflow: hidden;
}

.mc-progress-fill {
    width: 100%;
    height: 100%;
    border-radius: 9999px;
    background-color: var(--clinic-form-progress-progress);
    transform-origin: left center;
    transition:
        transform 220ms var(--clinic-ease-out),
        background-color 220ms var(--clinic-ease-smooth);
}

.mc-progress-fill.is-complete {
    background-color: var(--clinic-form-progress-complete);
}

.mc-bmi-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    padding: 0.15rem 0.55rem;
    border-radius: 9999px;
    font-weight: 600;
    border: 1px solid var(--bs-border-color);
}

.mc-bmi-pill.is-info {
    background-color: var(--bs-primary-bg-subtle);
    border-color: var(--bs-primary-border-subtle);
    color: var(--bs-primary-text-emphasis);
}

.mc-bmi-pill.is-success {
    background-color: var(--bs-success-bg-subtle);
    border-color: var(--bs-success-border-subtle);
    color: var(--bs-success-text-emphasis);
}

.mc-bmi-pill.is-warning {
    background-color: var(--bs-warning-bg-subtle);
    border-color: var(--bs-warning-border-subtle);
    color: var(--bs-warning-text-emphasis);
}

.mc-bmi-pill.is-danger {
    background-color: var(--bs-danger-bg-subtle);
    border-color: var(--bs-danger-border-subtle);
    color: var(--bs-danger-text-emphasis);
}

/* Riel de herramientas */
.mc-tools-bar {
    display: flex;
    align-items: center;
    gap: 0.45rem;
    padding: 0.55rem 0.75rem;
    border-bottom: 1px solid var(--bs-border-color);
    background-color: rgba(var(--bs-body-color-rgb), 0.025);
    flex-shrink: 0;
}

.mc-scroll-arrow {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2.375rem;
    height: 2.375rem;
    border-radius: 0.5rem;
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-surface);
    color: var(--bs-secondary-color);
    cursor: pointer;
    flex-shrink: 0;
}

.mc-tools-carousel {
    display: flex;
    align-items: center;
    flex: 1;
    min-width: 0;
    gap: 0.45rem;
    overflow-x: auto;
    padding: 0.1rem;
    scrollbar-width: none;
    -ms-overflow-style: none;
}

.mc-tools-carousel::-webkit-scrollbar {
    display: none;
}

.mc-tools-divider {
    width: 1px;
    height: 1.4rem;
    background-color: var(--bs-border-color);
    flex-shrink: 0;
}

.mc-tool-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    min-height: 2.5rem;
    padding: 0.3rem 0.75rem;
    border-radius: 0.5rem;
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-surface);
    color: var(--bs-secondary-color);
    font-weight: 500;
    white-space: nowrap;
    flex-shrink: 0;
    cursor: pointer;
    transition:
        color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        background-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        border-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        transform 120ms var(--clinic-ease-out);
}

.mc-tool-btn:hover {
    color: var(--bs-primary-text-emphasis);
    border-color: rgba(var(--bs-primary-rgb), 0.5);
    background-color: var(--bs-primary-bg-subtle);
}

.mc-tool-btn.is-active {
    background-color: var(--bs-primary);
    border-color: var(--bs-primary);
    color: var(--clinic-primary-fg);
}

.mc-tool-count {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 1.3rem;
    padding: 0.05rem 0.38rem;
    border-radius: 0.375rem;
    font-weight: 600;
    background-color: var(--bs-secondary-bg);
    color: var(--bs-secondary-color);
}

.mc-tool-count.has-items {
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
}

.mc-tool-btn.is-active .mc-tool-count {
    background-color: color-mix(
        in srgb,
        var(--clinic-primary-fg) 20%,
        transparent
    );
    color: var(--clinic-primary-fg);
}

.mc-tools-tablist {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
}

.mc-soap-body-stack {
    display: flex;
    flex-direction: column;
    gap: inherit;
}

/* Cuerpo del formulario */
.mc-form-body {
    display: flex;
    flex-direction: column;
    gap: 1.25rem;
    padding: 1.15rem;
}

.mc-current-card.is-virtual .mc-form-body {
    flex: 1;
    min-height: 0;
    overflow-y: auto;
    overscroll-behavior: contain;
    scrollbar-width: thin;
    scrollbar-color: rgba(var(--bs-body-color-rgb), 0.22) transparent;
    scrollbar-gutter: stable;
    gap: 1rem;
    padding: 1rem;
}

.mc-current-card.is-virtual .mc-form-body::-webkit-scrollbar {
    width: 6px;
}

.mc-current-card.is-virtual .mc-form-body::-webkit-scrollbar-track {
    background: transparent;
}

.mc-current-card.is-virtual .mc-form-body::-webkit-scrollbar-thumb {
    background-color: rgba(var(--bs-body-color-rgb), 0.22);
    border-radius: 9999px;
}

.mc-vitals-header {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.45rem 0.75rem;
}

.mc-vitals-summary {
    max-width: 18rem;
}

.mc-section {
    display: flex;
    flex-direction: column;
    gap: 0.65rem;
}

.mc-soap-stack {
    display: flex;
    flex-direction: column;
    gap: 1rem;
}

.mc-editor-block {
    display: flex;
    flex-direction: column;
    gap: 0.4rem;
}

.mc-section-title {
    font-weight: 600;
    color: var(--bs-body-color);
    letter-spacing: -0.01em;
}

/* Signos Vitales */
.mc-vitals-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.75rem;
    padding: 0.875rem;
    border-radius: 0.75rem;
}

@media (min-width: 640px) {
    .mc-vitals-grid:not(.is-compact) {
        grid-template-columns: repeat(4, minmax(0, 1fr));
    }
}

.mc-vital-group {
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
    min-width: 0;
}

.mc-vital-group.is-bp {
    grid-column: span 2;
}

@media (min-width: 480px) {
    .mc-vitals-grid.is-compact .mc-vital-group.is-bp {
        grid-column: span 1;
    }
}

@media (min-width: 640px) {
    .mc-vitals-grid:not(.is-compact) .mc-vital-group.is-bp {
        grid-column: span 1;
    }
}

.mc-vital-label {
    font-weight: 500;
    color: var(--bs-secondary-color);
}

.mc-vital-field {
    display: flex;
    align-items: center;
    gap: 0.3rem;
    min-height: 2.5rem;
    padding: 0 0.6rem;
    border-radius: 0.5rem;
    border: 1px solid var(--clinic-input-border);
    background-color: var(--clinic-input-bg);
    transition:
        border-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        box-shadow var(--clinic-duration-fast) var(--clinic-ease-smooth);
}

.mc-vital-field:focus-within {
    border-color: var(--bs-primary);
    box-shadow: 0 0 0 3px var(--bs-focus-ring-color);
}

.mc-vital-input {
    width: 100%;
    min-width: 0;
    flex: 1;
    border: 0;
    background: transparent;
    color: var(--bs-body-color);
    font-weight: 600;
    padding: 0.3rem 0;
    outline: none;
}

.mc-vital-input::placeholder {
    color: var(--bs-secondary-color);
    opacity: 0.45;
    font-weight: 400;
}

.mc-vital-field.is-bp-pair {
    gap: 0.2rem;
    padding-inline: 0.5rem;
}

.mc-bp-slash {
    color: var(--bs-secondary-color);
    font-weight: 600;
    flex-shrink: 0;
}

.mc-vital-unit {
    color: var(--bs-secondary-color);
    font-weight: 500;
    flex-shrink: 0;
    white-space: nowrap;
}

/* Diagnósticos CIE-11 */
.mc-diag-header {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
}

.mc-add-diag-btn {
    min-height: 2.375rem;
    border-radius: 0.5rem;
    border-color: var(--bs-primary-border-subtle);
    color: var(--bs-primary-text-emphasis);
}

.mc-add-diag-btn:hover {
    background-color: var(--bs-primary-bg-subtle);
    border-color: var(--bs-primary);
    color: var(--bs-primary-text-emphasis);
}

.mc-diag-builder {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
    padding: 0.875rem;
    border-radius: 0.75rem;
}

.mc-field-group {
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
    min-width: 0;
}

.mc-diag-input {
    width: 100%;
    min-width: 0;
    min-height: 2.5rem;
    padding: 0.4rem 0.7rem;
    border-radius: 0.5rem;
    border: 1px solid var(--clinic-input-border);
    background-color: var(--clinic-input-bg);
    color: var(--bs-body-color);
    outline: none;
    transition:
        border-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        box-shadow var(--clinic-duration-fast) var(--clinic-ease-smooth);
}

.mc-diag-input:focus {
    border-color: var(--bs-primary);
    box-shadow: 0 0 0 3px var(--bs-focus-ring-color);
}

.mc-icon-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 2.375rem;
    min-height: 2.375rem;
    border-radius: 0.5rem;
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-surface);
    color: var(--bs-secondary-color);
    cursor: pointer;
    transition:
        color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        background-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        border-color var(--clinic-duration-fast) var(--clinic-ease-smooth);
}

.mc-icon-btn.is-danger:hover {
    color: var(--bs-danger-text-emphasis);
    background-color: var(--bs-danger-bg-subtle);
    border-color: var(--bs-danger-border-subtle);
}

.mc-diag-empty {
    text-align: center;
    padding: 1rem;
    border-radius: 0.75rem;
    border: 1px dashed rgba(var(--bs-body-color-rgb), 0.18);
    background-color: var(--clinic-glass-subtle-bg);
}

.mc-table-shell {
    border-radius: 0.75rem;
    border: 1px solid var(--bs-border-color);
    overflow: hidden;
    background-color: var(--clinic-surface);
}

.mc-diag-table {
    --bs-table-bg: transparent;
    --bs-table-color: var(--bs-body-color);
    --bs-table-border-color: var(--bs-border-color);
}

.mc-diag-table thead th {
    background-color: var(--clinic-glass-subtle-bg);
    color: var(--bs-secondary-color);
    font-weight: 600;
    padding: 0.65rem 0.85rem;
    border-bottom: 1px solid var(--bs-border-color);
}

.mc-diag-table tbody td {
    padding: 0.65rem 0.85rem;
    vertical-align: middle;
}

.mc-diag-table tbody tr:last-child td {
    border-bottom: 0;
}

.mc-col-name {
    width: 34%;
}

.mc-col-code {
    width: 18%;
}

.mc-col-desc {
    width: 40%;
}

.mc-col-actions {
    width: 8%;
}

.mc-diag-table-empty {
    text-align: center;
    padding: 1.35rem 1rem;
}

.mc-cie-pill {
    display: inline-flex;
    align-items: center;
    padding: 0.12rem 0.5rem;
    border-radius: 9999px;
    font-family: var(--bs-font-monospace);
    font-weight: 600;
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    border: 1px solid var(--bs-primary-border-subtle);
}

/* Footer */
.mc-card-footer {
    display: flex;
    flex-direction: column;
    gap: 0.65rem;
    padding: 0.85rem 1.15rem;
    border-top: 1px solid var(--bs-border-color);
    background-color: var(--clinic-glass-subtle-bg);
    flex-shrink: 0;
}

@media (min-width: 768px) {
    .mc-card-footer {
        flex-direction: row;
        align-items: center;
        justify-content: space-between;
    }
}

.mc-footer-actions {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: flex-end;
    gap: 0.5rem;
}

.mc-footer-btn {
    min-height: 2.625rem;
    padding-inline: 1rem;
    border-radius: 0.5rem;
}

.mc-save-btn:disabled {
    opacity: 1;
    background-color: var(--bs-secondary-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-secondary-color);
    cursor: not-allowed;
}

.mc-save-btn[aria-busy='true']:disabled {
    cursor: wait;
}

.mc-clear-confirm {
    display: inline-flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.4rem;
    padding: 0.3rem 0.55rem;
    border-radius: 0.625rem;
    border: 1px dashed var(--bs-danger-border-subtle);
    background-color: var(--bs-danger-bg-subtle);
}

.mc-confirm-yes,
.mc-confirm-no {
    min-height: 2.15rem;
    padding: 0.2rem 0.7rem;
    border-radius: 0.45rem;
    font-weight: 600;
    cursor: pointer;
    border: 1px solid transparent;
}

.mc-confirm-yes {
    background-color: color-mix(in srgb, var(--bs-danger) 82%, var(--bs-black));
    color: var(--bs-white);
}

.mc-confirm-no {
    background-color: var(--clinic-surface);
    border-color: var(--bs-border-color);
    color: var(--bs-body-color);
}

/* Sheet de historial en modo virtual */
.mc-history-sheet {
    padding: 0;
    overflow-y: auto;
}

@media (min-width: 768px) {
    .mc-history-sheet {
        width: min(100vw, 42rem);
    }
}

.mc-spinner {
    animation: mc-spin 0.8s linear infinite;
}

@keyframes mc-spin {
    to {
        transform: rotate(360deg);
    }
}

/* Transiciones */
.mc-inline-swap-enter-active,
.mc-inline-swap-leave-active,
.mc-panel-reveal-enter-active,
.mc-panel-reveal-leave-active {
    transition:
        opacity 160ms var(--clinic-ease-out),
        transform 160ms var(--clinic-ease-out);
}

.mc-inline-swap-enter-from,
.mc-inline-swap-leave-to,
.mc-panel-reveal-enter-from,
.mc-panel-reveal-leave-to {
    opacity: 0;
    transform: translate3d(0, -5px, 0);
}

@media (prefers-reduced-motion: reduce) {
    .mc-hce-link,
    .mc-vtab,
    .mc-inline-tab,
    .mc-collapse-btn,
    .mc-chevron,
    .mc-validate-btn,
    .mc-progress-fill,
    .mc-tool-btn,
    .mc-vital-field,
    .mc-diag-input,
    .mc-icon-btn,
    .mc-spinner,
    .mc-inline-swap-enter-active,
    .mc-inline-swap-leave-active,
    .mc-panel-reveal-enter-active,
    .mc-panel-reveal-leave-active {
        transition: none;
        animation: none;
    }
}
</style>
