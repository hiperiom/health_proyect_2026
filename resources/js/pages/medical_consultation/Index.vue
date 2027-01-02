<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    ArrowLeft,
    Baby,
    CheckCircle2,
    Columns2,
    MapPin,
    X,
} from '@lucide/vue';
import { computed, onBeforeUnmount, reactive, ref } from 'vue';
import ClinicalDocumentPreviewDialog from '@/components/medical_consultation/ClinicalDocumentPreviewDialog.vue';
import ConsultationWorkstation from '@/components/medical_consultation/ConsultationWorkstation.vue';
import { Button } from '@/components/ui/button';
import { useRoleRouting } from '@/composables/useRoleRouting';
import {
    CONSULTATION_PATIENT,
    CONSULTATION_RESOURCES_MAP,
    INITIAL_HISTORICAL_CONSULTATIONS,
} from '@/data/medicalConsultationMock';
import { telemedicineJsonRequest } from '@/lib/openviduClient';
import { isRichTextEmpty } from '@/lib/richText';
import { dashboard } from '@/routes';
import { index as medicalConsultationIndexRoute } from '@/routes/medical-consultation';
import { validate as validateConsultationAntecedentRoute } from '@/routes/medical-consultation/antecedents';
import type {
    ConsultationAutosaveState,
    ConsultationBookingContext,
    ConsultationCommitPayload,
    ConsultationMedicalRecordContext,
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

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: dashboard().url },
            {
                title: 'Consulta Médica',
                href: medicalConsultationIndexRoute().url,
            },
        ],
    }),
});

type AuthPageProps = {
    auth?: {
        user?: {
            name?: string;
        } | null;
    };
};

type ActiveBookingProp = {
    id: number;
    code: string;
    patientName: string;
    patientEmail?: string;
    patientPhotoUrl?: string | null;
    isPediatric?: boolean;
    documentId: string;
    ageLabel: string | null;
    genderLabel: string | null;
    specialtyName: string;
    medicalSpecialtyId?: number | null;
    modality: string;
    modalityLabel: string;
    status: string;
    statusLabel: string;
    consultationReason: string | null;
    formattedDate: string | null;
    formattedTime: string;
    roomLabel: string;
};

const props = withDefaults(
    defineProps<{
        activeBooking?: ActiveBookingProp | null;
        medicalRecord?: ConsultationMedicalRecordContext | null;
        latestVitals?: ConsultationVitals | null;
        historicalConsultations?: HistoricalConsultation[];
        existingResources?: {
            recipes?: ConsultationResourceRecord[];
            estudios?: ConsultationResourceRecord[];
        };
        draftConsultation?: ConsultationSoapDraft | null;
        existingStructuredPrescriptions?: StructuredPrescription[];
        existingStructuredLabOrders?: StructuredLabOrder[];
        existingStructuredCertificates?: StructuredCertificate[];
    }>(),
    {
        activeBooking: null,
        medicalRecord: null,
        latestVitals: null,
        historicalConsultations: () => [],
        existingResources: () => ({}),
        draftConsultation: null,
        existingStructuredPrescriptions: () => [],
        existingStructuredLabOrders: () => [],
        existingStructuredCertificates: () => [],
    },
);

const page = usePage<AuthPageProps>();
const { homeUrl, moduleUrl } = useRoleRouting();

const workstationRef = ref<InstanceType<
    typeof ConsultationWorkstation
> | null>(null);
const splitOpen = ref(false);

const clinicianName = computed(
    () => page.props.auth?.user?.name || 'Dr. Admin',
);

const localAntecedents = ref<PatientAntecedentsPayload | null>(
    props.medicalRecord?.antecedents ?? null,
);
const validatingAntecedentKey = ref<string | null>(null);

const episodes = ref<HistoricalConsultation[]>(
    props.medicalRecord
        ? props.historicalConsultations.map((ep) => ({
              ...ep,
              vitals: { ...ep.vitals },
              diag: ep.diag.map((d) => ({ ...d })),
          }))
        : INITIAL_HISTORICAL_CONSULTATIONS.map((ep) => ({
              ...ep,
              vitals: { ...ep.vitals },
              diag: ep.diag.map((d) => ({ ...d })),
          })),
);

const structuredPrescriptions = ref<StructuredPrescription[]>([
    ...props.existingStructuredPrescriptions,
]);
const structuredLabOrders = ref<StructuredLabOrder[]>([
    ...props.existingStructuredLabOrders,
]);
const structuredCertificates = ref<StructuredCertificate[]>([
    ...props.existingStructuredCertificates,
]);

const genericResources = reactive<
    Record<ConsultationResourceKey, ConsultationResourceRecord[]>
>({
    recipes: [...(props.existingResources?.recipes ?? [])],
    estudios: [...(props.existingResources?.estudios ?? [])],
    fotos: [],
    imagenes: [],
    archivos: [],
    constancias: [],
});

const autosaveState = ref<ConsultationAutosaveState>('idle');
const autosaveAt = ref<string | null>(
    props.draftConsultation?.updatedAt ?? null,
);
const isCommitting = ref(false);
const hceCommitted = ref(false);

// Visor imprimible / PDF
const previewOpen = ref(false);
const previewPrescription = ref<StructuredPrescription | null>(null);
const previewCertificate = ref<StructuredCertificate | null>(null);

// Toast
const toastMessage = ref('');
const toastVisible = ref(false);
let toastTimer: ReturnType<typeof setTimeout> | null = null;
let lastDraftPayload: ConsultationCommitPayload | null = null;

onBeforeUnmount(() => {
    if (toastTimer) {
        clearTimeout(toastTimer);
    }
});

const patientContext = computed<ConsultationPatientContext>(() => ({
    name: props.activeBooking?.patientName || CONSULTATION_PATIENT.name,
    email: props.activeBooking?.patientEmail || '',
    photoUrl: props.activeBooking?.patientPhotoUrl ?? null,
    recordLabel:
        props.medicalRecord?.mrn ||
        props.activeBooking?.code ||
        CONSULTATION_PATIENT.recordNumber,
    recordPrefix: props.medicalRecord
        ? 'NHC'
        : props.activeBooking
          ? 'Cita'
          : 'Exp',
    ageLabel:
        props.activeBooking?.ageLabel || `${CONSULTATION_PATIENT.age} años`,
    genderLabel: props.activeBooking?.genderLabel ?? null,
    isPediatric: props.activeBooking?.isPediatric ?? false,
    metaExtra: props.activeBooking
        ? `${props.activeBooking.documentId} · ${props.activeBooking.specialtyName}`
        : `Grupo ${CONSULTATION_PATIENT.bloodType}`,
    bloodType: props.medicalRecord?.bloodType ?? null,
    allergies: props.medicalRecord?.allergies ?? [],
    hceUrl: props.medicalRecord
        ? moduleUrl(`/clinical-timeline?record=${props.medicalRecord.id}`)
        : null,
    specialtyName: props.activeBooking?.specialtyName || 'Medicina General',
    consultationCode:
        props.activeBooking?.code ||
        props.medicalRecord?.mrn ||
        CONSULTATION_PATIENT.recordNumber,
}));

const patientInitials = computed(() => {
    const parts = patientContext.value.name.trim().split(/\s+/).filter(Boolean);

    if (parts.length === 0) {
        return '?';
    }

    if (parts.length === 1) {
        return parts[0].slice(0, 2).toUpperCase();
    }

    return `${parts[0][0] ?? ''}${parts[1][0] ?? ''}`.toUpperCase();
});

const bookingContext = computed<ConsultationBookingContext | null>(() =>
    props.activeBooking
        ? {
              id: props.activeBooking.id,
              code: props.activeBooking.code,
              formattedDate: props.activeBooking.formattedDate,
              formattedTime: props.activeBooking.formattedTime,
              modality: props.activeBooking.modality,
              modalityLabel: props.activeBooking.modalityLabel,
              roomLabel: props.activeBooking.roomLabel,
              statusLabel: props.activeBooking.statusLabel,
              medicalSpecialtyId: props.activeBooking.medicalSpecialtyId,
              consultationReason: props.activeBooking.consultationReason,
          }
        : null,
);

function showToast(message: string): void {
    toastMessage.value = message;
    toastVisible.value = true;

    if (toastTimer) {
        clearTimeout(toastTimer);
    }

    toastTimer = setTimeout(() => {
        toastVisible.value = false;
    }, 3200);
}

function dismissToast(): void {
    toastVisible.value = false;

    if (toastTimer) {
        clearTimeout(toastTimer);
        toastTimer = null;
    }
}

async function handleValidateAntecedent(payload: {
    type: PatientAntecedentType;
    id: number;
    label: string;
}): Promise<void> {
    if (!props.medicalRecord) {
        return;
    }

    const key = `${payload.type}-${payload.id}`;
    validatingAntecedentKey.value = key;

    try {
        const data = await telemedicineJsonRequest<{
            antecedents: PatientAntecedentsPayload | null;
        }>(
            validateConsultationAntecedentRoute({
                medicalRecord: props.medicalRecord.id,
                type: payload.type,
                id: payload.id,
            }).url,
            'POST',
        );

        if (data.antecedents) {
            localAntecedents.value = data.antecedents;
        }

        showToast(`${payload.label} validado en la historia clínica`);
    } catch {
        showToast('No se pudo validar el antecedente');
    } finally {
        validatingAntecedentKey.value = null;
    }
}

function formatNowTime(): string {
    return new Date().toLocaleTimeString('es-VE', {
        hour: '2-digit',
        minute: '2-digit',
    });
}

async function handleAutosave(
    payload: ConsultationCommitPayload,
): Promise<void> {
    lastDraftPayload = payload;

    if (!props.medicalRecord) {
        return;
    }

    autosaveState.value = 'saving';

    try {
        const res = await telemedicineJsonRequest<{
            draft_note_id: number;
            saved_at: string;
        }>(moduleUrl('/medical-consultation/draft'), 'PATCH', {
            medical_record_id: props.medicalRecord.id,
            appointment_booking_id: props.activeBooking?.id ?? null,
            clinical_episode_id: props.medicalRecord.clinicalEpisodeId ?? null,
            medical_specialty_id:
                props.activeBooking?.medicalSpecialtyId ?? null,
            vitals: payload.vitals,
            motivo: payload.motivo,
            enfermedad: payload.enfermedad,
            examen: payload.examen,
            plan: payload.plan,
            diagnoses: payload.diagnoses,
            structured_prescriptions: structuredPrescriptions.value,
            structured_lab_orders: structuredLabOrders.value,
            structured_certificates: structuredCertificates.value,
        });

        autosaveAt.value = res.saved_at;
        autosaveState.value = 'saved';
    } catch {
        autosaveState.value = 'error';
    }
}

function triggerResourceAutosave(): void {
    if (!props.medicalRecord) {
        return;
    }

    const base = lastDraftPayload ?? {
        vitals: props.latestVitals ?? {
            peso: '',
            talla: '',
            temp: '',
            spo2: '',
            fc: '',
            fr: '',
            glic: '',
            taSis: '',
            taDia: '',
        },
        motivo: props.draftConsultation?.motivo ?? '',
        enfermedad: props.draftConsultation?.enfermedad ?? '',
        examen: props.draftConsultation?.examen ?? '',
        plan: props.draftConsultation?.plan ?? '',
        diagnoses: props.draftConsultation?.diagnoses ?? [],
        prescriptions: structuredPrescriptions.value,
        labOrders: structuredLabOrders.value,
        certificates: structuredCertificates.value,
    };

    void handleAutosave({
        ...base,
        prescriptions: structuredPrescriptions.value,
        labOrders: structuredLabOrders.value,
        certificates: structuredCertificates.value,
    });
}

function handleAddPrescription(payload: {
    notes: string;
    items: StructuredPrescriptionItem[];
}): void {
    const seq = String(structuredPrescriptions.value.length + 1).padStart(
        3,
        '0',
    );
    const code = `RX-${patientContext.value.consultationCode || 'CON'}-${seq}`;
    structuredPrescriptions.value.unshift({
        id: `rx-${Date.now()}-${Math.random().toString(36).slice(2, 6)}`,
        code,
        issued_at: `${new Date().toLocaleDateString('es-VE')} ${formatNowTime()}`,
        doctor_name: clinicianName.value,
        notes: payload.notes,
        items: payload.items,
    });
    triggerResourceAutosave();
    showToast(`Récipe ${code} agregado a la consulta`);
}

function handleRemovePrescription(id: string): void {
    structuredPrescriptions.value = structuredPrescriptions.value.filter(
        (item) => item.id !== id,
    );
    triggerResourceAutosave();
    showToast('Récipe eliminado');
}

function handleAddLabOrder(payload: {
    priority: 'rutina' | 'urgente';
    studies: string[];
    observations: string;
}): void {
    const seq = String(structuredLabOrders.value.length + 1).padStart(3, '0');
    const code = `LAB-${patientContext.value.consultationCode || 'CON'}-${seq}`;
    structuredLabOrders.value.unshift({
        id: `lab-${Date.now()}-${Math.random().toString(36).slice(2, 6)}`,
        code,
        issued_at: `${new Date().toLocaleDateString('es-VE')} ${formatNowTime()}`,
        doctor_name: clinicianName.value,
        priority: payload.priority,
        studies: payload.studies,
        observations: payload.observations,
    });
    triggerResourceAutosave();
    showToast(`Orden ${code} agregada`);
}

function handleRemoveLabOrder(id: string): void {
    structuredLabOrders.value = structuredLabOrders.value.filter(
        (item) => item.id !== id,
    );
    triggerResourceAutosave();
    showToast('Orden eliminada');
}

function handleAddCertificate(payload: {
    type: 'attendance' | 'rest';
    rest_days: number;
    start_date: string;
    cie10_code: string;
    diagnosis: string;
    observations: string;
}): void {
    const seq = String(structuredCertificates.value.length + 1).padStart(
        3,
        '0',
    );
    const code = `CON-${patientContext.value.consultationCode || 'CON'}-${seq}`;
    const restDays = payload.type === 'rest' ? Math.max(1, payload.rest_days) : 0;
    let endDate = payload.start_date;

    if (restDays > 1 && payload.start_date) {
        const [year, month, day] = payload.start_date.split('-').map(Number);

        if (year && month && day) {
            endDate = new Date(Date.UTC(year, month - 1, day + restDays - 1))
                .toISOString()
                .slice(0, 10);
        }
    }

    structuredCertificates.value.unshift({
        id: `cert-${Date.now()}-${Math.random().toString(36).slice(2, 6)}`,
        code,
        issued_at: `${new Date().toLocaleDateString('es-VE')} ${formatNowTime()}`,
        doctor_name: clinicianName.value,
        type: payload.type,
        type_label:
            payload.type === 'rest'
                ? 'Reposo Médico'
                : 'Constancia de Asistencia',
        rest_days: restDays,
        start_date: payload.start_date,
        end_date: endDate,
        cie10_code: payload.cie10_code,
        diagnosis: payload.diagnosis,
        observations: payload.observations,
    });
    triggerResourceAutosave();
    showToast(`${payload.type === 'rest' ? 'Reposo' : 'Constancia'} ${code} agregado`);
}

function handleRemoveCertificate(id: string): void {
    structuredCertificates.value = structuredCertificates.value.filter(
        (item) => item.id !== id,
    );
    triggerResourceAutosave();
    showToast('Constancia eliminada');
}

function handleAddGenericRecord(payload: {
    key: ConsultationResourceKey;
    title: string;
    notes: string;
}): void {
    genericResources[payload.key].unshift({
        id: `res-${Date.now()}-${Math.random().toString(36).slice(2, 6)}`,
        title: payload.title,
        notes: payload.notes,
        createdAt: formatNowTime(),
    });
    showToast(
        `Registro agregado en ${CONSULTATION_RESOURCES_MAP[payload.key].label}`,
    );
}

function handleRemoveGenericRecord(payload: {
    key: ConsultationResourceKey;
    id: string;
}): void {
    genericResources[payload.key] = genericResources[payload.key].filter(
        (item) => item.id !== payload.id,
    );
    showToast('Registro eliminado');
}

function openPrescriptionPreview(prescription: StructuredPrescription): void {
    previewCertificate.value = null;
    previewPrescription.value = prescription;
    previewOpen.value = true;
}

function openCertificatePreview(certificate: StructuredCertificate): void {
    previewPrescription.value = null;
    previewCertificate.value = certificate;
    previewOpen.value = true;
}

async function handleCommit(payload: ConsultationCommitPayload): Promise<void> {
    if (isCommitting.value) {
        return;
    }

    if (props.medicalRecord) {
        isCommitting.value = true;

        try {
            const res = await telemedicineJsonRequest<{
                note_code: string;
                signed_at: string | null;
                historical_consultations: HistoricalConsultation[];
            }>(moduleUrl('/medical-consultation/commit'), 'POST', {
                medical_record_id: props.medicalRecord.id,
                appointment_booking_id: props.activeBooking?.id ?? null,
                clinical_episode_id:
                    props.medicalRecord.clinicalEpisodeId ?? null,
                medical_specialty_id:
                    props.activeBooking?.medicalSpecialtyId ?? null,
                vitals: payload.vitals,
                motivo: payload.motivo,
                enfermedad: payload.enfermedad,
                examen: payload.examen,
                plan: payload.plan,
                diagnoses: payload.diagnoses,
                structured_prescriptions: structuredPrescriptions.value,
                structured_lab_orders: structuredLabOrders.value,
                structured_certificates: structuredCertificates.value,
                sign_now: true,
                finalize_booking: Boolean(props.activeBooking?.id),
            });

            episodes.value = res.historical_consultations;
            hceCommitted.value = true;
            autosaveState.value = 'saved';
            autosaveAt.value = res.signed_at ?? formatNowTime();
            showToast(
                `Consulta ${res.note_code} firmada en ${props.medicalRecord.mrn}`,
            );
        } catch (error) {
            showToast(
                error instanceof Error
                    ? error.message
                    : 'No se pudo guardar y firmar la consulta',
            );
        } finally {
            isCommitting.value = false;
        }

        return;
    }

    // Fallback demostrativo cuando no hay historia vinculada
    const now = new Date();
    const months = [
        'ENE',
        'FEB',
        'MAR',
        'ABR',
        'MAY',
        'JUN',
        'JUL',
        'AGO',
        'SEP',
        'OCT',
        'NOV',
        'DIC',
    ];
    episodes.value.unshift({
        id: Date.now(),
        date: now.toISOString().split('T')[0],
        day: String(now.getDate()).padStart(2, '0'),
        month: months[now.getMonth()],
        year: String(now.getFullYear()),
        doctor: clinicianName.value,
        spec: 'Consulta Actual',
        badge: 'Nueva',
        vitals: { ...payload.vitals },
        motivo: isRichTextEmpty(payload.motivo)
            ? 'Consulta médica general.'
            : payload.motivo.trim(),
        enfermedad: isRichTextEmpty(payload.enfermedad)
            ? 'Sin enfermedad actual detallada.'
            : payload.enfermedad.trim(),
        examen: isRichTextEmpty(payload.examen)
            ? 'Examen físico dentro de parámetros esperados.'
            : payload.examen.trim(),
        diag: payload.diagnoses.map((d) => ({ ...d })),
        plan: isRichTextEmpty(payload.plan)
            ? 'Seguimiento ambulatorio según evolución.'
            : payload.plan.trim(),
    });
    showToast('Cita guardada exitosamente en el historial clínico');
}
</script>

<template>
    <div class="crud-page mc-page">
        <Head title="Consulta Médica" />

        <div class="mc-top-header">
            <div class="mc-header-identity mc-min-w-0">
                <img
                    v-if="patientContext.photoUrl"
                    :src="patientContext.photoUrl"
                    :alt="`Foto de ${patientContext.name}`"
                    class="mc-header-avatar-img flex-shrink-0"
                />
                <span
                    v-else
                    class="mc-header-avatar flex-shrink-0"
                    aria-hidden="true"
                >
                    {{ patientInitials }}
                </span>

                <div class="mc-min-w-0">
                    <div class="mc-header-name-row">
                        <h1 class="mc-header-title text-truncate mb-0">
                            {{ patientContext.name }}
                        </h1>
                        <span
                            class="mc-header-record-pill clinic-text-xs clinic-tabular"
                        >
                            {{ patientContext.recordPrefix }}:
                            {{ patientContext.recordLabel }}
                        </span>
                        <span
                            v-if="patientContext.isPediatric"
                            class="mc-header-pediatric-pill clinic-text-xs"
                        >
                            <Baby :size="13" aria-hidden="true" />
                            <span>Pediátrico</span>
                        </span>
                    </div>

                    <div
                        class="mc-header-meta clinic-text-xs text-body-secondary"
                    >
                        <span class="clinic-tabular">
                            {{ patientContext.ageLabel }}
                        </span>
                        <template v-if="patientContext.genderLabel">
                            <span aria-hidden="true">·</span>
                            <span>{{ patientContext.genderLabel }}</span>
                        </template>
                        <template v-if="patientContext.metaExtra">
                            <span aria-hidden="true">·</span>
                            <span>{{ patientContext.metaExtra }}</span>
                        </template>
                        <template v-if="patientContext.bloodType">
                            <span aria-hidden="true">·</span>
                            <span>Grupo {{ patientContext.bloodType }}</span>
                        </template>
                        <template
                            v-if="
                                bookingContext?.formattedDate ||
                                bookingContext?.formattedTime
                            "
                        >
                            <span aria-hidden="true">·</span>
                            <span class="clinic-tabular">
                                {{
                                    [
                                        bookingContext?.formattedDate,
                                        bookingContext?.formattedTime,
                                    ]
                                        .filter(Boolean)
                                        .join(' ')
                                }}
                            </span>
                        </template>
                        <template v-if="bookingContext?.roomLabel">
                            <span aria-hidden="true">·</span>
                            <span
                                class="mc-header-location-inline d-inline-flex align-items-center gap-1"
                            >
                                <MapPin :size="11" aria-hidden="true" />
                                <span>{{ bookingContext.roomLabel }}</span>
                            </span>
                        </template>
                    </div>
                </div>
            </div>

            <div class="mc-header-actions">
                <span
                    v-if="activeBooking?.code"
                    class="mc-session-static clinic-tabular"
                    :title="`Consulta activa: ${activeBooking.code}`"
                >
                    {{ activeBooking.code }}
                </span>

                <span
                    v-if="bookingContext?.statusLabel"
                    class="mc-status-pill clinic-text-xs"
                >
                    {{ bookingContext.statusLabel }}
                </span>

                <Button
                    type="button"
                    :variant="splitOpen ? 'default' : 'outline'"
                    class="mc-action-btn"
                    @click="workstationRef?.toggleSplitMode()"
                >
                    <Columns2 :size="16" aria-hidden="true" />
                    <span>
                        {{
                            splitOpen
                                ? 'Ocultar Historial'
                                : 'Comparar Historial'
                        }}
                    </span>
                </Button>

                <Button
                    v-if="activeBooking"
                    variant="outline"
                    class="mc-action-btn"
                    as-child
                >
                    <Link :href="homeUrl">
                        <ArrowLeft :size="16" aria-hidden="true" />
                        <span>Volver al panel</span>
                    </Link>
                </Button>
            </div>
        </div>

        <ConsultationWorkstation
            ref="workstationRef"
            mode="in_person"
            hide-patient-identity
            :session-key="
                activeBooking?.id ?? medicalRecord?.id ?? 'mock-in-person'
            "
            :patient="patientContext"
            :booking="bookingContext"
            :antecedents="localAntecedents"
            :validating-antecedent-key="validatingAntecedentKey"
            :latest-vitals="latestVitals"
            :draft="draftConsultation"
            :historical-consultations="episodes"
            :prescriptions="structuredPrescriptions"
            :lab-orders="structuredLabOrders"
            :certificates="structuredCertificates"
            :generic-resources="genericResources"
            :autosave-state="autosaveState"
            :autosave-at="autosaveAt"
            :is-committing="isCommitting"
            :hce-committed="hceCommitted"
            @split-change="splitOpen = $event"
            @autosave="handleAutosave"
            @commit="handleCommit"
            @validate-antecedent="handleValidateAntecedent"
            @add-prescription="handleAddPrescription"
            @remove-prescription="handleRemovePrescription"
            @preview-prescription="openPrescriptionPreview"
            @add-lab-order="handleAddLabOrder"
            @remove-lab-order="handleRemoveLabOrder"
            @add-certificate="handleAddCertificate"
            @remove-certificate="handleRemoveCertificate"
            @preview-certificate="openCertificatePreview"
            @add-generic-record="handleAddGenericRecord"
            @remove-generic-record="handleRemoveGenericRecord"
            @notify="showToast"
        />

        <ClinicalDocumentPreviewDialog
            v-model:open="previewOpen"
            mode="in_person"
            :specialty-name="patientContext.specialtyName || 'Medicina General'"
            :consultation-code="
                patientContext.consultationCode || patientContext.recordLabel
            "
            :patient-name="patientContext.name"
            :patient-email="patientContext.email"
            :patient-record-number="medicalRecord?.mrn ?? null"
            :doctor-name="clinicianName"
            :prescription="previewPrescription"
            :certificate="previewCertificate"
        />

        <Transition name="mc-toast">
            <div
                v-if="toastVisible"
                role="status"
                aria-live="polite"
                class="mc-toast"
            >
                <CheckCircle2
                    :size="18"
                    class="mc-icon-primary flex-shrink-0"
                    aria-hidden="true"
                />
                <span class="clinic-text-sm fw-medium text-body">
                    {{ toastMessage }}
                </span>
                <button
                    type="button"
                    class="mc-toast-close"
                    aria-label="Cerrar notificación"
                    @click="dismissToast"
                >
                    <X :size="15" aria-hidden="true" />
                </button>
            </div>
        </Transition>
    </div>
</template>

<style scoped>
.mc-page {
    overflow-x: clip;
    padding-bottom: 1.5rem;
}

.mc-icon-primary {
    color: var(--bs-primary);
}

.mc-min-w-0 {
    min-width: 0;
}

.mc-top-header {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
}

@media (min-width: 768px) {
    .mc-top-header {
        flex-direction: row;
        align-items: center;
        justify-content: space-between;
    }
}

.mc-header-identity {
    display: flex;
    align-items: center;
    gap: 0.75rem;
}

.mc-header-avatar,
.mc-header-avatar-img {
    width: 2.625rem;
    height: 2.625rem;
    border-radius: var(--bs-border-radius-lg);
}

.mc-header-avatar {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: var(--clinic-text-sm);
    font-weight: 600;
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    border: 1px solid var(--bs-primary-border-subtle);
}

.mc-header-avatar-img {
    object-fit: cover;
    border: 1px solid var(--bs-border-color);
}

.mc-header-name-row {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.45rem;
}

.mc-header-title {
    font-size: var(--clinic-text-title);
    font-weight: 600;
    letter-spacing: -0.015em;
    line-height: 1.2;
    color: var(--bs-body-color);
}

.mc-header-record-pill {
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

.mc-header-pediatric-pill {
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

.mc-header-meta {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.2rem 0.4rem;
    margin-top: 0.15rem;
}

.mc-header-location-inline {
    color: var(--bs-primary-text-emphasis);
    font-weight: 600;
}

.mc-session-static {
    min-height: 2.5rem;
    padding-inline: 0.85rem;
    border-radius: var(--bs-border-radius);
    background-color: var(--clinic-surface);
    border: 1px solid var(--bs-border-color);
    color: var(--bs-body-color);
    font-size: var(--clinic-text-sm);
    font-weight: 600;
    display: inline-flex;
    align-items: center;
    white-space: nowrap;
}

.mc-status-pill {
    min-height: 2.5rem;
    padding-inline: 0.85rem;
    border-radius: 9999px;
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    border: 1px solid var(--bs-primary-border-subtle);
    font-weight: 600;
    display: inline-flex;
    align-items: center;
    white-space: nowrap;
}

.mc-header-actions {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.5rem;
}

.mc-action-btn {
    min-height: 2.5rem;
    border-radius: 0.5rem;
}

@media (max-width: 767.98px) {
    .mc-action-btn {
        min-height: 2.75rem;
    }
}

.mc-toast {
    position: fixed;
    top: 4.5rem;
    right: 1.25rem;
    bottom: auto;
    z-index: 1080;
    display: flex;
    align-items: center;
    gap: 0.625rem;
    max-width: min(calc(100vw - 2.5rem), 26rem);
    padding: 0.75rem 0.875rem 0.75rem 1rem;
    border-radius: 0.75rem;
    background-color: var(--clinic-glass-overlay-bg);
    border: 1px solid var(--bs-primary-border-subtle);
    box-shadow: var(--clinic-shadow-overlay);
    backdrop-filter: blur(18px);
    -webkit-backdrop-filter: blur(18px);
}

@supports not (backdrop-filter: blur(1px)) {
    .mc-toast {
        background-color: var(--clinic-surface);
        backdrop-filter: none;
        -webkit-backdrop-filter: none;
    }
}

@media (prefers-reduced-transparency: reduce) {
    .mc-toast {
        background-color: var(--clinic-surface);
        backdrop-filter: none;
        -webkit-backdrop-filter: none;
    }
}

.mc-toast-close {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 2.25rem;
    min-height: 2.25rem;
    border-radius: 0.4rem;
    border: 0;
    background: transparent;
    color: var(--bs-secondary-color);
    cursor: pointer;
    flex-shrink: 0;
}

.mc-toast-close:hover {
    color: var(--bs-body-color);
    background-color: var(--clinic-surface-hover);
}

.mc-toast-enter-active,
.mc-toast-leave-active {
    transition:
        opacity 200ms var(--clinic-ease-out),
        transform 200ms var(--clinic-ease-out);
}

.mc-toast-enter-from,
.mc-toast-leave-to {
    opacity: 0;
    transform: translate3d(0, 10px, 0);
}

@media (prefers-reduced-motion: reduce) {
    .mc-toast-enter-active,
    .mc-toast-leave-active {
        transition: none;
    }
}
</style>
