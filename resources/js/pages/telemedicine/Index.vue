<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import {
    ArrowLeft,
    Baby,
    CheckCircle2,
    Lock,
    Maximize2,
    Minimize2,
    Stethoscope,
    Video,
} from '@lucide/vue';
import axios from 'axios';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import ConsultationWorkstation from '@/components/medical_consultation/ConsultationWorkstation.vue';
import TelemedicineDocumentPreviewDialog from '@/components/telemedicine/TelemedicineDocumentPreviewDialog.vue';
import TelemedicineVideoStage from '@/components/telemedicine/TelemedicineVideoStage.vue';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { telemedicineJsonRequest } from '@/lib/openviduClient';
import { end as telemedicineEndRoute } from '@/routes/telemedicine';
import { validate as validateAntecedentRoute } from '@/routes/telemedicine/antecedents';
import { index as telemedicineAttachmentsRoute } from '@/routes/telemedicine/attachments';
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
    ConsultationAutosaveState,
    ConsultationCommitPayload,
    ConsultationPatientContext,
    HistoricalConsultation,
    StructuredPrescriptionItem,
} from '@/types/medical_consultation';
import type { PatientAntecedentType } from '@/types/patient_medical_history';
import type {
    RoomChatMessage,
    TelemedicineAttachment,
    TelemedicineAttachmentFocusPayload,
    TelemedicineCertificate,
    TelemedicineHistorySnapshot,
    TelemedicineLabOrder,
    TelemedicinePrescription,
    TelemedicineSessionDto,
} from '@/types/telemedicine';

const props = withDefaults(
    defineProps<{
        sessions: TelemedicineSessionDto[];
        initialSessionId?: number | null;
        openviduConfigured: boolean;
        returnUrl?: string;
    }>(),
    {
        initialSessionId: null,
        returnUrl: '/dashboard',
    },
);

const shellRef = ref<HTMLElement | null>(null);
const videoStageRef = ref<InstanceType<typeof TelemedicineVideoStage> | null>(
    null,
);
const workstationRef = ref<InstanceType<
    typeof ConsultationWorkstation
> | null>(null);

const localSessions = ref<TelemedicineSessionDto[]>(
    props.sessions.map((s) => ({
        ...s,
        prescriptions: [...(s.prescriptions ?? [])],
        lab_orders: [...(s.lab_orders ?? [])],
        certificates: [...(s.certificates ?? [])],
        attachments: [...(s.attachments ?? [])],
        historical_consultations: [...(s.historical_consultations ?? [])],
    })),
);

function resolveInitialSessionId(preferredId?: number | null): string {
    if (
        preferredId !== null &&
        preferredId !== undefined &&
        localSessions.value.some((s) => s.id === preferredId)
    ) {
        return String(preferredId);
    }

    return localSessions.value[0] ? String(localSessions.value[0].id) : '';
}

const activeSessionId = ref<string>(
    resolveInitialSessionId(props.initialSessionId),
);

watch(
    () => props.initialSessionId,
    (nextId) => {
        if (
            nextId !== null &&
            nextId !== undefined &&
            localSessions.value.some((s) => s.id === nextId)
        ) {
            activeSessionId.value = String(nextId);
        }
    },
);

const activeSession = computed<TelemedicineSessionDto | null>(
    () =>
        localSessions.value.find(
            (s) => String(s.id) === activeSessionId.value,
        ) ?? null,
);

// Estado sincronizado del escenario de video
const isConnected = ref(false);
const isLiveStage = ref(false);
const elapsedSeconds = ref(0);
const isFullscreen = ref(false);
const confirmExitOpen = ref(false);

// Estado de chat bidireccional
const chatMessages = ref<RoomChatMessage[]>([]);
const unreadChatCount = ref(0);
const chatTabActive = ref(false);

// Estado de archivos en tiempo real
const patientPresentingDocumentId = ref<number | null>(null);
const reviewingAttachment = ref<TelemedicineAttachment | null>(null);
const hasNewAttachments = ref(false);
const refreshingAttachments = ref(false);

// Estados clínicos compartidos
const autosaveState = ref<ConsultationAutosaveState>('idle');
const autosaveAt = ref<string | null>(null);
const isCommittingHce = ref(false);
const savingRx = ref(false);
const savingLab = ref(false);
const savingCert = ref(false);
const validatingAntecedentKey = ref<string | null>(null);

// Visor imprimible de récipes y constancias
const previewOpen = ref(false);
const previewPrescription = ref<TelemedicinePrescription | null>(null);
const previewCertificate = ref<TelemedicineCertificate | null>(null);

// Toast flotante
const toastTitle = ref('');
const toastMessage = ref('');
const toastVisible = ref(false);
let toastTimer: ReturnType<typeof setTimeout> | null = null;

const formattedElapsed = computed(() => {
    const mins = Math.floor(elapsedSeconds.value / 60);
    const secs = elapsedSeconds.value % 60;

    return `${String(mins).padStart(2, '0')}:${String(secs).padStart(2, '0')}`;
});

const activePatientContext = computed<ConsultationPatientContext | null>(() => {
    const session = activeSession.value;

    if (!session) {
        return null;
    }

    const mrn =
        session.patient.medical_record_number ||
        session.medical_record?.mrn ||
        session.medical_history_snapshot.mrn ||
        '';
    const allergies =
        session.medical_record?.allergies?.length
            ? session.medical_record.allergies
            : (session.medical_history_snapshot.allergy_names ?? []);

    return {
        name: session.patient.short_name || session.patient.name,
        email: session.patient.email,
        photoUrl: session.patient.photo_url ?? null,
        recordLabel: mrn || session.booking_code || session.code,
        recordPrefix: mrn ? 'NHC' : 'Cita',
        ageLabel: session.patient.age_label || 'Edad N/D',
        genderLabel:
            session.patient.gender === 'F'
                ? 'Femenino'
                : session.patient.gender === 'M'
                  ? 'Masculino'
                  : null,
        isPediatric: Boolean(session.patient.is_pediatric),
        representativeName: session.patient.representative_name ?? null,
        metaExtra: session.specialty_name,
        bloodType: session.medical_record?.bloodType ?? null,
        allergies,
        hceUrl: session.patient.hce_url ?? null,
        specialtyName: session.specialty_name,
        consultationCode: session.booking_code || session.code,
    };
});

const activePatientInitials = computed(() => {
    const raw = activePatientContext.value?.name?.trim() ?? '';
    const parts = raw.split(/\s+/).filter(Boolean);

    if (parts.length === 0) {
        return '?';
    }

    if (parts.length === 1) {
        return parts[0].slice(0, 2).toUpperCase();
    }

    return `${parts[0][0] ?? ''}${parts[1][0] ?? ''}`.toUpperCase();
});

const patientPresentingAttachment = computed<TelemedicineAttachment | null>(
    () => {
        if (
            !activeSession.value ||
            patientPresentingDocumentId.value === null
        ) {
            return null;
        }

        return (
            activeSession.value.attachments?.find(
                (doc) => doc.id === patientPresentingDocumentId.value,
            ) ?? null
        );
    },
);

const headerStatusLabel = computed(() => {
    if (activeSession.value?.status === 'completed') {
        return 'Consulta finalizada';
    }

    if (isLiveStage.value) {
        return `En vivo · ${formattedElapsed.value}`;
    }

    return 'Esperando al paciente';
});

const headerStatusClass = computed(() => {
    if (activeSession.value?.status === 'completed') {
        return 'is-ended';
    }

    if (isLiveStage.value) {
        return 'is-live';
    }

    return 'is-wait';
});

watch(activeSessionId, () => {
    chatMessages.value = [];
    unreadChatCount.value = 0;
    patientPresentingDocumentId.value = null;
    reviewingAttachment.value = null;
    hasNewAttachments.value = false;
    elapsedSeconds.value = 0;
    isLiveStage.value = false;
    autosaveState.value = 'idle';
    autosaveAt.value = activeSession.value?.soap_draft?.updatedAt ?? null;
});

function showToast(payload: { title: string; message: string }): void {
    toastTitle.value = payload.title;
    toastMessage.value = payload.message;
    toastVisible.value = true;

    if (toastTimer) {
        clearTimeout(toastTimer);
    }

    toastTimer = setTimeout(() => {
        toastVisible.value = false;
    }, 3400);
}

function handleConnectionStateChange(payload: {
    isConnected: boolean;
    isConnecting: boolean;
    isLiveStage: boolean;
    remotePeerName: string | null;
    elapsedSeconds: number;
}): void {
    isConnected.value = payload.isConnected;
    isLiveStage.value = payload.isLiveStage;
    elapsedSeconds.value = payload.elapsedSeconds;
}

function handleChatMessageReceived(message: RoomChatMessage): void {
    if (chatMessages.value.some((m) => m.id === message.id)) {
        return;
    }

    chatMessages.value.push(message);

    if (!chatTabActive.value) {
        unreadChatCount.value += 1;
    }
}

function handleSendChat(text: string): void {
    const sent = videoStageRef.value?.sendChatMessage(text);

    if (sent) {
        chatMessages.value.push(sent);
    }
}

async function refreshSessionAttachments(sessionId: number): Promise<void> {
    refreshingAttachments.value = true;

    try {
        const res = await axios.get<{ attachments: TelemedicineAttachment[] }>(
            telemedicineAttachmentsRoute.url({
                telemedicineSession: sessionId,
            }),
            {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            },
        );
        const target = localSessions.value.find((s) => s.id === sessionId);

        if (target) {
            target.attachments = res.data.attachments;
        }
    } catch {
        // Ignore transient refresh failure
    } finally {
        refreshingAttachments.value = false;
    }
}

function handleAttachmentReceived(attachment: TelemedicineAttachment): void {
    if (!activeSession.value) {
        return;
    }

    hasNewAttachments.value = true;
    showToast({
        title: 'Nuevo archivo del paciente',
        message: `${attachment.original_name} ya está disponible en «2. Archivos».`,
    });
    void refreshSessionAttachments(activeSession.value.id);
}

function handleAttachmentFocusChanged(
    payload: TelemedicineAttachmentFocusPayload,
): void {
    if (payload.action === 'patient_presenting') {
        patientPresentingDocumentId.value = payload.documentId;
        showToast({
            title: 'Paciente mostrando estudio',
            message: `${payload.actorName} está mostrando ${payload.originalName || 'un documento'}.`,
        });
    } else if (
        payload.action === 'patient_stopped_presenting' &&
        patientPresentingDocumentId.value === payload.documentId
    ) {
        patientPresentingDocumentId.value = null;
    }
}

function handlePatientArrived(patientName: string): void {
    showToast({
        title: 'Paciente en sala de espera',
        message: `${patientName} confirmó que está listo para la videoconsulta.`,
    });
}

function stopReviewingCurrentAttachment(): void {
    if (!reviewingAttachment.value || !activeSession.value) {
        reviewingAttachment.value = null;

        return;
    }

    videoStageRef.value?.broadcastAttachmentFocus({
        documentId: reviewingAttachment.value.id,
        originalName: reviewingAttachment.value.original_name,
        action: 'doctor_stopped_reviewing',
        actorName: activeSession.value.doctor.name,
    });
    reviewingAttachment.value = null;
}

function handleToggleReviewAttachment(
    attachment: TelemedicineAttachment,
): void {
    if (!activeSession.value) {
        return;
    }

    if (reviewingAttachment.value?.id === attachment.id) {
        stopReviewingCurrentAttachment();

        return;
    }

    if (reviewingAttachment.value) {
        videoStageRef.value?.broadcastAttachmentFocus({
            documentId: reviewingAttachment.value.id,
            originalName: reviewingAttachment.value.original_name,
            action: 'doctor_stopped_reviewing',
            actorName: activeSession.value.doctor.name,
        });
    }

    reviewingAttachment.value = attachment;
    videoStageRef.value?.broadcastAttachmentFocus({
        documentId: attachment.id,
        originalName: attachment.original_name,
        action: 'doctor_reviewing',
        actorName: activeSession.value.doctor.name,
    });
}

function handleOpenPresentedAttachment(
    attachment: TelemedicineAttachment,
): void {
    if (reviewingAttachment.value?.id === attachment.id) {
        return;
    }

    handleToggleReviewAttachment(attachment);
}

// =========================================================================
// Persistencia SOAP + HCE sin cortar OpenVidu
// =========================================================================
async function handleAutosave(
    payload: ConsultationCommitPayload,
): Promise<void> {
    const session = activeSession.value;

    if (!session || !session.can_manage_clinical_data) {
        return;
    }

    autosaveState.value = 'saving';

    try {
        const res = await telemedicineJsonRequest<{
            clinical_notes: string;
            saved_at: string;
        }>(updateNotesRoute.url({ telemedicineSession: session.id }), 'PATCH', {
            clinical_notes: '',
            soap: {
                motivo: payload.motivo,
                enfermedad: payload.enfermedad,
                examen: payload.examen,
                plan: payload.plan,
            },
            vitals: payload.vitals,
            diagnoses: payload.diagnoses,
        });

        session.clinical_notes = res.clinical_notes;
        autosaveAt.value = res.saved_at;
        autosaveState.value = 'saved';
    } catch {
        autosaveState.value = 'error';
    }
}

async function handleCommitHce(
    payload: ConsultationCommitPayload,
): Promise<void> {
    const session = activeSession.value;

    if (!session || !session.can_manage_clinical_data || isCommittingHce.value) {
        return;
    }

    isCommittingHce.value = true;

    try {
        const commitUrl = telemedicineEndRoute
            .url({ telemedicineSession: session.id })
            .replace(/\/end$/, '/commit-hce');

        const res = await telemedicineJsonRequest<{
            note_code: string;
            signed_at: string | null;
            historical_consultations: HistoricalConsultation[];
            already_committed?: boolean;
        }>(commitUrl, 'POST', {
            vitals: payload.vitals,
            motivo: payload.motivo,
            enfermedad: payload.enfermedad,
            examen: payload.examen,
            plan: payload.plan,
            diagnoses: payload.diagnoses,
            finalize_booking: false,
        });

        session.historical_consultations = res.historical_consultations;
        session.hce_committed = true;
        autosaveState.value = 'saved';
        autosaveAt.value = res.signed_at ?? autosaveAt.value;

        showToast({
            title: res.already_committed
                ? `Consulta ${res.note_code} ya firmada`
                : `Consulta ${res.note_code} firmada en HCE`,
            message: 'Registrada en la historia clínica sin interrumpir el video.',
        });
    } catch (error) {
        showToast({
            title: 'No se pudo firmar en HCE',
            message:
                error instanceof Error
                    ? error.message
                    : 'Verifica la conexión e intenta nuevamente.',
        });
    } finally {
        isCommittingHce.value = false;
    }
}

async function handleValidateAntecedent(payload: {
    type: PatientAntecedentType;
    id: number;
    label: string;
}): Promise<void> {
    const session = activeSession.value;

    if (!session || !session.can_manage_clinical_data) {
        return;
    }

    const key = `${payload.type}-${payload.id}`;
    validatingAntecedentKey.value = key;

    try {
        const res = await telemedicineJsonRequest<{
            medical_history_snapshot: TelemedicineHistorySnapshot;
        }>(
            validateAntecedentRoute({
                telemedicineSession: session.id,
                type: payload.type,
                id: payload.id,
            }).url,
            'POST',
        );
        session.medical_history_snapshot = res.medical_history_snapshot;

        if (session.medical_record && res.medical_history_snapshot.summary) {
            session.medical_record = {
                ...session.medical_record,
                allergies:
                    res.medical_history_snapshot.allergy_names ??
                    session.medical_record.allergies,
                antecedents: {
                    medical_record_id:
                        res.medical_history_snapshot.medical_record_id ??
                        session.medical_record.id,
                    mrn:
                        res.medical_history_snapshot.mrn ??
                        session.medical_record.mrn,
                    allergies: (
                        res.medical_history_snapshot.allergies ?? []
                    ).filter(
                        (item): item is Exclude<typeof item, string> =>
                            typeof item === 'object' && item !== null,
                    ),
                    conditions: res.medical_history_snapshot.conditions ?? [],
                    surgeries: res.medical_history_snapshot.surgeries ?? [],
                    hospitalizations:
                        res.medical_history_snapshot.hospitalizations ?? [],
                    medications: res.medical_history_snapshot.medications ?? [],
                    summary: res.medical_history_snapshot.summary,
                },
            };
        }

        showToast({
            title: 'Antecedente verificado',
            message: `${payload.label} quedó validado y firmado en la historia clínica.`,
        });
    } catch {
        showToast({
            title: 'No se pudo validar',
            message: 'Intenta validar el antecedente nuevamente en unos segundos.',
        });
    } finally {
        validatingAntecedentKey.value = null;
    }
}

async function handleAddPrescription(payload: {
    notes: string;
    items: StructuredPrescriptionItem[];
}): Promise<void> {
    const session = activeSession.value;

    if (!session || !session.can_manage_clinical_data) {
        return;
    }

    savingRx.value = true;

    try {
        const res = await telemedicineJsonRequest<{
            prescription: TelemedicinePrescription;
            prescriptions: TelemedicinePrescription[];
        }>(
            storePrescriptionRoute.url({ telemedicineSession: session.id }),
            'POST',
            payload,
        );
        session.prescriptions = res.prescriptions;
        videoStageRef.value?.broadcastClinicalUpdate({
            kind: 'prescription',
            label: 'Récipe médico',
            doctorName: session.doctor.name,
            prescriptions: res.prescriptions,
        });
        showToast({
            title: `Récipe ${res.prescription.code} emitido`,
            message: 'Sincronizado al instante con la sala del paciente.',
        });
    } catch (error) {
        showToast({
            title: 'Error al emitir récipe',
            message:
                error instanceof Error ? error.message : 'Verifica los datos.',
        });
    } finally {
        savingRx.value = false;
    }
}

async function handleRemovePrescription(prescriptionId: string): Promise<void> {
    const session = activeSession.value;

    if (!session) {
        return;
    }

    try {
        const res = await telemedicineJsonRequest<{
            prescriptions: TelemedicinePrescription[];
        }>(
            destroyPrescriptionRoute.url({
                telemedicineSession: session.id,
                prescriptionId,
            }),
            'DELETE',
        );
        session.prescriptions = res.prescriptions;
        videoStageRef.value?.broadcastClinicalUpdate({
            kind: 'prescription',
            label: 'Récipe médico',
            doctorName: session.doctor.name,
            prescriptions: res.prescriptions,
        });
    } catch (error) {
        showToast({
            title: 'No se pudo eliminar',
            message:
                error instanceof Error ? error.message : 'Error inesperado.',
        });
    }
}

async function handleAddLabOrder(payload: {
    priority: 'rutina' | 'urgente';
    studies: string[];
    observations: string;
}): Promise<void> {
    const session = activeSession.value;

    if (!session || !session.can_manage_clinical_data) {
        return;
    }

    savingLab.value = true;

    try {
        const res = await telemedicineJsonRequest<{
            lab_order: TelemedicineLabOrder;
            lab_orders: TelemedicineLabOrder[];
        }>(
            storeLabOrderRoute.url({ telemedicineSession: session.id }),
            'POST',
            payload,
        );
        session.lab_orders = res.lab_orders;
        videoStageRef.value?.broadcastClinicalUpdate({
            kind: 'lab_order',
            label: 'Orden de laboratorio',
            doctorName: session.doctor.name,
            lab_orders: res.lab_orders,
        });
        showToast({
            title: `Orden ${res.lab_order.code} registrada`,
            message: `${res.lab_order.studies.length} estudio(s) enviados al paciente.`,
        });
    } catch (error) {
        showToast({
            title: 'Error al registrar orden',
            message:
                error instanceof Error ? error.message : 'Verifica los datos.',
        });
    } finally {
        savingLab.value = false;
    }
}

async function handleRemoveLabOrder(orderId: string): Promise<void> {
    const session = activeSession.value;

    if (!session) {
        return;
    }

    try {
        const res = await telemedicineJsonRequest<{
            lab_orders: TelemedicineLabOrder[];
        }>(
            destroyLabOrderRoute.url({
                telemedicineSession: session.id,
                orderId,
            }),
            'DELETE',
        );
        session.lab_orders = res.lab_orders;
        videoStageRef.value?.broadcastClinicalUpdate({
            kind: 'lab_order',
            label: 'Orden de laboratorio',
            doctorName: session.doctor.name,
            lab_orders: res.lab_orders,
        });
    } catch (error) {
        showToast({
            title: 'No se pudo eliminar',
            message:
                error instanceof Error ? error.message : 'Error inesperado.',
        });
    }
}

async function handleAddCertificate(payload: {
    type: 'attendance' | 'rest';
    rest_days: number;
    start_date: string;
    cie10_code: string;
    diagnosis: string;
    observations: string;
}): Promise<void> {
    const session = activeSession.value;

    if (!session || !session.can_manage_clinical_data) {
        return;
    }

    savingCert.value = true;

    try {
        const res = await telemedicineJsonRequest<{
            certificate: TelemedicineCertificate;
            certificates: TelemedicineCertificate[];
        }>(
            storeCertificateRoute.url({ telemedicineSession: session.id }),
            'POST',
            payload,
        );
        session.certificates = res.certificates;
        videoStageRef.value?.broadcastClinicalUpdate({
            kind: 'certificate',
            label: 'Constancia médica',
            doctorName: session.doctor.name,
            certificates: res.certificates,
        });
        showToast({
            title:
                res.certificate.type === 'rest'
                    ? 'Reposo Médico emitido'
                    : 'Constancia de Asistencia emitida',
            message: `Código ${res.certificate.code} sincronizado con el paciente.`,
        });
    } catch (error) {
        showToast({
            title: 'Error al emitir constancia',
            message:
                error instanceof Error ? error.message : 'Verifica los datos.',
        });
    } finally {
        savingCert.value = false;
    }
}

async function handleRemoveCertificate(certificateId: string): Promise<void> {
    const session = activeSession.value;

    if (!session) {
        return;
    }

    try {
        const res = await telemedicineJsonRequest<{
            certificates: TelemedicineCertificate[];
        }>(
            destroyCertificateRoute.url({
                telemedicineSession: session.id,
                certificateId,
            }),
            'DELETE',
        );
        session.certificates = res.certificates;
        videoStageRef.value?.broadcastClinicalUpdate({
            kind: 'certificate',
            label: 'Constancia médica',
            doctorName: session.doctor.name,
            certificates: res.certificates,
        });
    } catch (error) {
        showToast({
            title: 'No se pudo eliminar',
            message:
                error instanceof Error ? error.message : 'Error inesperado.',
        });
    }
}

function openPrescriptionPreview(prescription: TelemedicinePrescription): void {
    previewCertificate.value = null;
    previewPrescription.value = prescription;
    previewOpen.value = true;
}

function openCertificatePreview(certificate: TelemedicineCertificate): void {
    previewPrescription.value = null;
    previewCertificate.value = certificate;
    previewOpen.value = true;
}

function handleSessionEnded(payload: {
    status: string;
    ended_at: string | null;
}): void {
    if (!activeSession.value) {
        return;
    }

    activeSession.value.status =
        payload.status as TelemedicineSessionDto['status'];
    activeSession.value.ended_at = payload.ended_at;
    activeSession.value.hce_committed = true;
    stopReviewingCurrentAttachment();
}

function handleSessionReopened(payload: {
    status: string;
    started_at: string | null;
    ended_at: string | null;
}): void {
    if (!activeSession.value) {
        return;
    }

    activeSession.value.status =
        payload.status as TelemedicineSessionDto['status'];
    activeSession.value.started_at = payload.started_at;
    activeSession.value.ended_at = payload.ended_at;
}

function onFullscreenChange(): void {
    isFullscreen.value = Boolean(document.fullscreenElement);
}

async function toggleFullscreen(): Promise<void> {
    if (typeof document === 'undefined') {
        return;
    }

    try {
        if (document.fullscreenElement) {
            await document.exitFullscreen();
        } else {
            const target = shellRef.value ?? document.documentElement;
            await target.requestFullscreen();
        }
    } catch {
        showToast({
            title: 'Pantalla completa no disponible',
            message:
                'Tu navegador no permitió activar el modo pantalla completa.',
        });
    }
}

function requestExit(): void {
    if (
        activeSession.value &&
        activeSession.value.status !== 'completed' &&
        (isLiveStage.value || isConnected.value)
    ) {
        confirmExitOpen.value = true;

        return;
    }

    leaveAndReturn();
}

function leaveAndReturn(): void {
    confirmExitOpen.value = false;
    stopReviewingCurrentAttachment();
    videoStageRef.value?.disconnectAndCleanup();

    if (typeof document !== 'undefined' && document.fullscreenElement) {
        void document.exitFullscreen().catch(() => {});
    }

    router.visit(props.returnUrl);
}

onMounted(() => {
    if (typeof document !== 'undefined') {
        document.addEventListener('fullscreenchange', onFullscreenChange);
    }
});

onBeforeUnmount(() => {
    if (typeof document !== 'undefined') {
        document.removeEventListener('fullscreenchange', onFullscreenChange);
    }

    if (toastTimer) {
        clearTimeout(toastTimer);
    }
});
</script>

<template>
    <div ref="shellRef" class="tlm-doctor-shell d-flex flex-column">
        <Head
            :title="
                activeSession
                    ? `Videoconsulta · ${activeSession.specialty_name}`
                    : 'Telemedicina'
            "
        />

        <!-- Cabecera fija estandarizada -->
        <header
            class="tlm-doctor-header d-flex flex-wrap align-items-center justify-content-between gap-2 px-3 px-lg-4 py-2 flex-shrink-0"
        >
            <div class="d-flex align-items-center gap-3 tlm-min-w-0">
                <template v-if="activeSession && activePatientContext">
                    <img
                        v-if="activePatientContext.photoUrl"
                        :src="activePatientContext.photoUrl"
                        :alt="`Foto de ${activePatientContext.name}`"
                        class="tlm-patient-avatar-img flex-shrink-0"
                    />
                    <span
                        v-else
                        class="tlm-patient-avatar flex-shrink-0"
                        aria-hidden="true"
                    >
                        {{ activePatientInitials }}
                    </span>

                    <div class="tlm-min-w-0">
                        <div class="tlm-patient-name-row">
                            <h1 class="tlm-header-title text-truncate mb-0">
                                {{ activePatientContext.name }}
                            </h1>
                            <span
                                class="tlm-record-pill clinic-text-xs clinic-tabular"
                            >
                                {{ activePatientContext.recordPrefix }}:
                                {{ activePatientContext.recordLabel }}
                            </span>
                            <span
                                v-if="activePatientContext.isPediatric"
                                class="tlm-pediatric-pill clinic-text-xs"
                            >
                                <Baby :size="13" aria-hidden="true" />
                                <span>Pediátrico</span>
                            </span>
                        </div>

                        <div
                            class="tlm-patient-meta clinic-text-xs text-body-secondary"
                        >
                            <span class="clinic-tabular">
                                {{ activePatientContext.ageLabel }}
                            </span>
                            <template v-if="activePatientContext.genderLabel">
                                <span aria-hidden="true">·</span>
                                <span>{{ activePatientContext.genderLabel }}</span>
                            </template>
                            <template
                                v-if="activePatientContext.representativeName"
                            >
                                <span aria-hidden="true">·</span>
                                <span>
                                    Rep:
                                    {{ activePatientContext.representativeName }}
                                </span>
                            </template>
                            <template v-if="activePatientContext.metaExtra">
                                <span aria-hidden="true">·</span>
                                <span>{{ activePatientContext.metaExtra }}</span>
                            </template>
                            <template v-if="activePatientContext.bloodType">
                                <span aria-hidden="true">·</span>
                                <span>
                                    Grupo {{ activePatientContext.bloodType }}
                                </span>
                            </template>
                            <span aria-hidden="true">·</span>
                            <span
                                class="tlm-encrypted-inline d-inline-flex align-items-center gap-1"
                                title="Sala cifrada OpenVidu"
                            >
                                <Lock :size="11" aria-hidden="true" />
                                <span>OpenVidu</span>
                            </span>
                        </div>
                    </div>
                </template>

                <template v-else>
                    <span class="tlm-header-icon flex-shrink-0" aria-hidden="true">
                        <Stethoscope :size="22" />
                    </span>
                    <div class="tlm-min-w-0">
                        <h1 class="tlm-header-title text-truncate mb-0">
                            Sala de Videoconsulta
                        </h1>
                    </div>
                </template>
            </div>

            <div class="d-flex flex-wrap align-items-center gap-2">
                <div v-if="localSessions.length > 1" class="tlm-session-picker">
                    <Select v-model="activeSessionId">
                        <SelectTrigger
                            id="tlm-session-select"
                            aria-label="Seleccionar teleconsulta"
                            class="w-100"
                        >
                            <SelectValue placeholder="Cambiar consulta" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem
                                v-for="item in localSessions"
                                :key="item.id"
                                :value="String(item.id)"
                            >
                                {{ item.booking_code || item.code }} ·
                                {{
                                    item.patient.short_name || item.patient.name
                                }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                </div>
                <span
                    v-else-if="activeSession"
                    class="tlm-session-static clinic-tabular"
                    :title="`Consulta activa: ${activeSession.booking_code || activeSession.code}`"
                >
                    {{ activeSession.booking_code || activeSession.code }}
                </span>

                <span
                    v-if="activeSession"
                    class="tlm-status-pill d-inline-flex align-items-center gap-2"
                    :class="headerStatusClass"
                    role="status"
                    aria-live="polite"
                >
                    <span
                        class="tlm-status-dot"
                        :class="headerStatusClass"
                        aria-hidden="true"
                    />
                    <span>{{ headerStatusLabel }}</span>
                </span>

                <button
                    type="button"
                    class="btn tlm-header-btn tlm-header-icon-btn d-inline-flex align-items-center justify-content-center"
                    :aria-label="
                        isFullscreen
                            ? 'Salir de pantalla completa'
                            : 'Pantalla completa'
                    "
                    :title="
                        isFullscreen
                            ? 'Salir de pantalla completa'
                            : 'Pantalla completa'
                    "
                    @click="toggleFullscreen"
                >
                    <Minimize2 v-if="isFullscreen" :size="16" aria-hidden="true" />
                    <Maximize2 v-else :size="16" aria-hidden="true" />
                </button>

                <button
                    type="button"
                    class="btn tlm-header-btn d-inline-flex align-items-center gap-2"
                    @click="requestExit"
                >
                    <ArrowLeft :size="16" aria-hidden="true" />
                    <span>Volver al panel</span>
                </button>
            </div>
        </header>

        <!-- Cuerpo principal asimétrico 55% Video / 45% Estación Clínica Compartida -->
        <main class="tlm-doctor-body flex-grow-1 p-3 p-lg-4">
            <section
                v-if="!activeSession || !activePatientContext"
                class="tlm-empty-room h-100 d-flex flex-column align-items-center justify-content-center text-center p-4"
            >
                <span class="tlm-empty-room__icon mb-3" aria-hidden="true">
                    <Video :size="30" />
                </span>
                <h2 class="clinic-text-section fw-bold mb-2">
                    No tienes teleconsultas asignadas en este momento
                </h2>
                <p
                    class="clinic-text-sm text-body-secondary mb-4 tlm-empty-room__text"
                >
                    Solo el médico y el paciente asignados a una sesión activa
                    pueden ingresar a la sala cifrada OpenVidu.
                </p>
                <button
                    type="button"
                    class="btn tlm-header-btn"
                    @click="leaveAndReturn"
                >
                    Volver al panel
                </button>
            </section>

            <div v-else class="tlm-doctor-grid h-100">
                <div class="tlm-doctor-pane h-100">
                    <TelemedicineVideoStage
                        ref="videoStageRef"
                        :key="activeSession.id"
                        :session="activeSession"
                        :reviewing-attachment="reviewingAttachment"
                        :patient-presenting-attachment="
                            patientPresentingAttachment
                        "
                        @connection-state-change="handleConnectionStateChange"
                        @chat-message-received="handleChatMessageReceived"
                        @session-ended="handleSessionEnded"
                        @session-reopened="handleSessionReopened"
                        @attachment-received="handleAttachmentReceived"
                        @attachment-focus-changed="handleAttachmentFocusChanged"
                        @patient-arrived="handlePatientArrived"
                        @close-reviewing-attachment="
                            stopReviewingCurrentAttachment
                        "
                        @open-presented-attachment="
                            handleOpenPresentedAttachment
                        "
                        @notify="showToast"
                    />
                </div>

                <div class="tlm-doctor-pane h-100">
                    <ConsultationWorkstation
                        ref="workstationRef"
                        mode="virtual"
                        :session-key="activeSession.id"
                        :patient="activePatientContext"
                        hide-patient-identity
                        :antecedents="
                            activeSession.medical_record?.antecedents ?? null
                        "
                        :validating-antecedent-key="validatingAntecedentKey"
                        :latest-vitals="activeSession.latest_vitals ?? null"
                        :draft="activeSession.soap_draft ?? null"
                        :historical-consultations="
                            activeSession.historical_consultations ?? []
                        "
                        :prescriptions="activeSession.prescriptions"
                        :lab-orders="activeSession.lab_orders"
                        :certificates="activeSession.certificates"
                        :readonly="!activeSession.can_manage_clinical_data"
                        :autosave-state="autosaveState"
                        :autosave-at="autosaveAt"
                        :is-committing="isCommittingHce"
                        :hce-committed="Boolean(activeSession.hce_committed)"
                        :saving-rx="savingRx"
                        :saving-lab="savingLab"
                        :saving-cert="savingCert"
                        :attachments="activeSession.attachments ?? []"
                        :chat-messages="chatMessages"
                        :unread-chat-count="unreadChatCount"
                        :patient-presenting-document-id="
                            patientPresentingDocumentId
                        "
                        :reviewing-document-id="reviewingAttachment?.id ?? null"
                        :has-new-attachments="hasNewAttachments"
                        :refreshing-attachments="refreshingAttachments"
                        @autosave="handleAutosave"
                        @commit="handleCommitHce"
                        @validate-antecedent="handleValidateAntecedent"
                        @add-prescription="handleAddPrescription"
                        @remove-prescription="handleRemovePrescription"
                        @preview-prescription="openPrescriptionPreview"
                        @add-lab-order="handleAddLabOrder"
                        @remove-lab-order="handleRemoveLabOrder"
                        @add-certificate="handleAddCertificate"
                        @remove-certificate="handleRemoveCertificate"
                        @preview-certificate="openCertificatePreview"
                        @toggle-review-attachment="handleToggleReviewAttachment"
                        @refresh-attachments="
                            activeSession &&
                                refreshSessionAttachments(activeSession.id)
                        "
                        @send-chat="handleSendChat"
                        @chat-opened="
                            chatTabActive = true;
                            unreadChatCount = 0;
                        "
                        @files-opened="
                            chatTabActive = false;
                            hasNewAttachments = false;
                        "
                        @notify="
                            (msg) =>
                                showToast({
                                    title: 'Consulta Virtual',
                                    message: msg,
                                })
                        "
                    />
                </div>
            </div>
        </main>

        <!-- Confirmación preventiva de salida -->
        <Transition name="tlm-toast">
            <div
                v-if="confirmExitOpen"
                class="tlm-confirm-backdrop d-flex align-items-center justify-content-center p-3"
                role="alertdialog"
                aria-modal="true"
                aria-labelledby="tlm-doc-exit-title"
                @click.self="confirmExitOpen = false"
            >
                <div class="tlm-confirm-card">
                    <h2
                        id="tlm-doc-exit-title"
                        class="clinic-text-title fw-bold mb-2"
                    >
                        ¿Salir al panel principal?
                    </h2>
                    <p class="clinic-text-sm text-body-secondary mb-4">
                        Si sales ahora se desconectará tu audio y video y se
                        liberará la cámara. La sesión permanecerá abierta para
                        que puedas volver cuando lo necesites.
                    </p>
                    <div class="d-flex flex-wrap justify-content-end gap-2">
                        <button
                            type="button"
                            class="btn tlm-header-btn"
                            @click="confirmExitOpen = false"
                        >
                            Seguir en la sala
                        </button>
                        <button
                            type="button"
                            class="btn tlm-exit-danger-btn"
                            @click="leaveAndReturn"
                        >
                            Volver al panel
                        </button>
                    </div>
                </div>
            </div>
        </Transition>

        <!-- Visor imprimible / PDF para Récipes y Constancias -->
        <TelemedicineDocumentPreviewDialog
            v-if="activeSession"
            v-model:open="previewOpen"
            :session="activeSession"
            :prescription="previewPrescription"
            :certificate="previewCertificate"
        />

        <!-- Toast flotante -->
        <Transition name="tlm-toast">
            <div
                v-if="toastVisible"
                role="status"
                aria-live="polite"
                class="tlm-toast d-flex align-items-center gap-3"
            >
                <span class="tlm-toast__icon flex-shrink-0" aria-hidden="true">
                    <CheckCircle2 :size="18" />
                </span>
                <div class="tlm-min-w-0">
                    <div class="clinic-text-sm fw-bold">{{ toastTitle }}</div>
                    <div class="clinic-text-xs text-body-secondary">
                        {{ toastMessage }}
                    </div>
                </div>
            </div>
        </Transition>
    </div>
</template>

<style scoped>
.tlm-doctor-shell {
    width: 100%;
    height: 100dvh;
    min-height: 100dvh;
    background-color: var(--bs-body-bg);
    color: var(--bs-body-color);
    overflow: hidden;
}

.tlm-doctor-header {
    background-color: var(--clinic-glass-shell-bg);
    border-bottom: 1px solid var(--bs-border-color);
    backdrop-filter: blur(16px);
    -webkit-backdrop-filter: blur(16px);
}

.tlm-header-icon {
    width: 2.75rem;
    height: 2.75rem;
    border-radius: 0.75rem;
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    border: 1px solid var(--bs-primary-border-subtle);
    display: inline-flex;
    align-items: center;
    justify-content: center;
}

.tlm-min-w-0 {
    min-width: 0;
}

.tlm-header-title {
    font-size: var(--clinic-text-title);
    font-weight: 600;
    letter-spacing: -0.015em;
    line-height: 1.2;
    color: var(--bs-body-color);
}

.tlm-patient-avatar,
.tlm-patient-avatar-img {
    width: 2.625rem;
    height: 2.625rem;
    border-radius: var(--bs-border-radius-lg);
}

.tlm-patient-avatar {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: var(--clinic-text-sm);
    font-weight: 600;
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    border: 1px solid var(--bs-primary-border-subtle);
}

.tlm-patient-avatar-img {
    object-fit: cover;
    border: 1px solid var(--bs-border-color);
}

.tlm-patient-name-row {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.45rem;
}

.tlm-record-pill {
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

.tlm-pediatric-pill {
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

.tlm-patient-meta {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.2rem 0.4rem;
    margin-top: 0.15rem;
}

.tlm-encrypted-inline {
    color: var(--bs-primary-text-emphasis);
    font-weight: 600;
}

.tlm-session-picker {
    min-width: 17.5rem;
    width: auto;
    max-width: 24rem;
}

.tlm-session-static {
    min-height: 2.625rem;
    padding-inline: 0.85rem;
    border-radius: 0.65rem;
    background-color: var(--clinic-surface);
    border: 1px solid var(--bs-border-color);
    color: var(--bs-body-color);
    font-size: var(--clinic-text-sm);
    font-weight: 600;
    display: inline-flex;
    align-items: center;
    white-space: nowrap;
}

.tlm-header-btn {
    min-height: 2.625rem;
    padding-inline: 0.9rem;
    border-radius: 0.65rem;
    background-color: var(--clinic-surface);
    color: var(--bs-body-color);
    border: 1px solid var(--bs-border-color);
    font-size: var(--clinic-text-sm);
    font-weight: 600;
    transition:
        background-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        border-color var(--clinic-duration-fast) var(--clinic-ease-smooth);
}

.tlm-header-icon-btn {
    min-width: 2.625rem;
    padding-inline: 0;
}

.tlm-header-btn:hover {
    background-color: var(--clinic-surface-hover);
    color: var(--bs-body-color);
}

.tlm-header-btn:focus-visible {
    outline: none;
    box-shadow: 0 0 0 3px var(--bs-focus-ring-color);
}

.tlm-status-pill {
    min-height: 2.625rem;
    padding-inline: 0.95rem;
    border-radius: 9999px;
    font-size: var(--clinic-text-sm);
    font-weight: 600;
    font-variant-numeric: tabular-nums;
}

.tlm-status-pill.is-wait {
    background-color: var(--bs-warning-bg-subtle);
    color: var(--bs-warning-text-emphasis);
    border: 1px solid var(--bs-warning-border-subtle);
}

.tlm-status-pill.is-live {
    background-color: var(--bs-success-bg-subtle);
    color: var(--bs-success-text-emphasis);
    border: 1px solid var(--bs-success-border-subtle);
}

.tlm-status-pill.is-ended {
    background-color: var(--bs-secondary-bg);
    color: var(--bs-secondary-color);
    border: 1px solid var(--bs-border-color);
}

.tlm-status-dot {
    width: 0.55rem;
    height: 0.55rem;
    border-radius: 9999px;
}

.tlm-status-dot.is-wait {
    background-color: var(--bs-warning);
    animation: tlm-doc-status-pulse 1.8s ease-in-out infinite;
}

.tlm-status-dot.is-live {
    background-color: var(--bs-success);
}

.tlm-status-dot.is-ended {
    background-color: var(--bs-secondary-color);
}

@keyframes tlm-doc-status-pulse {
    0%,
    100% {
        opacity: 1;
        transform: scale(1);
    }

    50% {
        opacity: 0.45;
        transform: scale(0.85);
    }
}

.tlm-doctor-body {
    overflow: hidden;
    min-height: 0;
}

.tlm-doctor-grid {
    display: grid;
    grid-template-columns: minmax(0, 55%) minmax(0, 45%);
    gap: 1.25rem;
    height: 100%;
    min-height: 0;
}

.tlm-doctor-pane {
    min-width: 0;
    min-height: 0;
}

.tlm-empty-room {
    border-radius: 1rem;
    background-color: var(--clinic-surface);
    border: 1px solid var(--bs-border-color);
}

.tlm-empty-room__icon {
    width: 4rem;
    height: 4rem;
    border-radius: 1rem;
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    display: inline-flex;
    align-items: center;
    justify-content: center;
}

.tlm-empty-room__text {
    max-width: 30rem;
}

.tlm-confirm-backdrop {
    position: fixed;
    inset: 0;
    z-index: 1090;
    background-color: rgba(var(--bs-body-color-rgb), 0.45);
}

.tlm-confirm-card {
    max-width: 28rem;
    width: 100%;
    padding: 1.5rem;
    border-radius: 1rem;
    background-color: var(--clinic-glass-overlay-bg);
    color: var(--bs-body-color);
    border: 1px solid var(--bs-border-color);
    box-shadow: var(--clinic-shadow-overlay);
}

.tlm-exit-danger-btn {
    min-height: 2.625rem;
    padding-inline: 1rem;
    border-radius: 0.65rem;
    background-color: color-mix(in srgb, var(--bs-danger) 82%, var(--bs-black));
    color: var(--bs-white);
    font-weight: 600;
}

.tlm-toast {
    position: fixed;
    top: 4.5rem;
    right: 1.25rem;
    bottom: auto;
    z-index: 1085;
    max-width: 24rem;
    padding: 0.8rem 1rem;
    border-radius: 0.85rem;
    background-color: var(--clinic-glass-overlay-bg);
    color: var(--bs-body-color);
    border: 1px solid var(--bs-primary-border-subtle);
    box-shadow: var(--clinic-shadow-overlay);
    backdrop-filter: blur(18px);
    -webkit-backdrop-filter: blur(18px);
}

@supports not (backdrop-filter: blur(1px)) {
    .tlm-doctor-header,
    .tlm-toast {
        background-color: var(--clinic-surface);
        backdrop-filter: none;
        -webkit-backdrop-filter: none;
    }
}

@media (prefers-reduced-transparency: reduce) {
    .tlm-doctor-header,
    .tlm-toast {
        background-color: var(--clinic-surface);
        backdrop-filter: none;
        -webkit-backdrop-filter: none;
    }
}

.tlm-toast__icon {
    width: 2.1rem;
    height: 2.1rem;
    border-radius: 9999px;
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    display: inline-flex;
    align-items: center;
    justify-content: center;
}

.tlm-toast-enter-active,
.tlm-toast-leave-active {
    transition:
        opacity 180ms var(--clinic-ease-out),
        transform 180ms var(--clinic-ease-out);
}

.tlm-toast-enter-from,
.tlm-toast-leave-to {
    opacity: 0;
    transform: translate3d(0, 10px, 0);
}

@media (max-width: 991.98px) {
    .tlm-doctor-shell {
        height: auto;
        overflow: visible;
    }

    .tlm-doctor-body {
        overflow: visible;
    }

    .tlm-doctor-grid {
        grid-template-columns: minmax(0, 1fr);
        height: auto;
    }

    .tlm-session-picker {
        width: 100%;
    }
}

@media (prefers-reduced-motion: reduce) {
    .tlm-header-btn {
        transition: none;
    }

    .tlm-status-dot.is-wait {
        animation: none;
    }

    .tlm-toast-enter-active,
    .tlm-toast-leave-active {
        transition: none;
    }
}
</style>
