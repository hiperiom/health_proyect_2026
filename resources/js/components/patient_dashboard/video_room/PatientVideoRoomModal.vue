<script setup lang="ts">
import axios from 'axios';
import {
    AlertTriangle,
    Lock,
    Maximize2,
    Minimize2,
    Stethoscope,
    X,
} from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import {
    classifyMediaError,
    LocalRoomPeerBridge,
    OpenViduSessionHandle,
    requestLocalMediaStream,
    requestScreenShareStream,
    telemedicineJsonRequest,
} from '@/lib/openviduClient';
import {
    state as videoRoomStateRoute,
    token as videoRoomTokenRoute,
} from '@/routes/patient-dashboard/appointments/video-room';
import { store as videoRoomDocumentStoreRoute } from '@/routes/patient-dashboard/appointments/video-room/documents';
import type {
    MediaPermissionError,
    OpenViduConnectionPayload,
    PatientVideoRoomSessionDto,
    PatientVideoRoomStateResponse,
    RemotePeerPresence,
    RoomChatMessage,
    TelemedicineAttachment,
    TelemedicineAttachmentFocusPayload,
    TelemedicineCertificate,
    TelemedicineClinicalUpdatePayload,
    TelemedicineLabOrder,
    TelemedicinePrescription,
    TelemedicineStorageQuota,
} from '@/types/telemedicine';
import PatientClinicalSidebar from './PatientClinicalSidebar.vue';
import PatientVideoStage from './PatientVideoStage.vue';

const props = defineProps<{
    open: boolean;
    bookingId: number | null;
    bookingCode?: string | null;
    specialtyFallback?: string | null;
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
    'document-uploaded': [bookingId: number];
    toast: [message: string];
}>();

const modalRootRef = ref<HTMLElement | null>(null);
const loadingState = ref(false);
const loadError = ref<string | null>(null);

const session = ref<PatientVideoRoomSessionDto | null>(null);
const attachments = ref<TelemedicineAttachment[]>([]);
const storageQuota = ref<TelemedicineStorageQuota | null>(null);
const prescriptions = ref<TelemedicinePrescription[]>([]);
const labOrders = ref<TelemedicineLabOrder[]>([]);
const certificates = ref<TelemedicineCertificate[]>([]);

const isFullscreen = ref(false);
const confirmExitOpen = ref(false);
const hasDoctorEnded = ref(false);

const isConnecting = ref(false);
const isConnected = ref(false);
const connectionMode = ref<'idle' | 'openvidu' | 'local_preview'>('idle');
const connectionNotice = ref<string | null>(null);

const localStream = ref<MediaStream | null>(null);
const screenStream = ref<MediaStream | null>(null);
const remoteStream = ref<MediaStream | null>(null);
const remoteDoctor = ref<RemotePeerPresence | null>(null);

const isMicMuted = ref(false);
const isCameraOff = ref(false);
const isScreenSharing = ref(false);
const cameraDetected = ref<
    'checking' | 'ready' | 'detected' | 'missing' | 'denied' | 'unsupported'
>('checking');
const micDetected = ref<
    'checking' | 'ready' | 'detected' | 'missing' | 'denied' | 'unsupported'
>('checking');
const micLevel = ref(0);
const testingMedia = ref(false);
const mediaError = ref<MediaPermissionError | null>(null);

const chatMessages = ref<RoomChatMessage[]>([]);
const unreadChatCount = ref(0);
const chatTabActive = ref(false);

const presentingDocumentId = ref<number | null>(null);
const doctorReviewingDocumentId = ref<number | null>(null);
const hasNewClinicalUpdate = ref(false);
const clinicalUpdateBannerText = ref<string | null>(null);

const elapsedSeconds = ref(0);
let elapsedTimer: ReturnType<typeof setInterval> | null = null;
let audioContext: AudioContext | null = null;
let analyser: AnalyserNode | null = null;
let micRafId: number | null = null;
let mediaCheckSeq = 0;

const sessionHandle = new OpenViduSessionHandle();
let peerBridge: LocalRoomPeerBridge | null = null;

const isLiveStage = computed(
    () =>
        !hasDoctorEnded.value &&
        (remoteDoctor.value !== null || remoteStream.value !== null),
);

const presentedAttachment = computed<TelemedicineAttachment | null>(() => {
    if (presentingDocumentId.value === null) {
        return null;
    }
    return (
        attachments.value.find((doc) => doc.id === presentingDocumentId.value) ??
        null
    );
});

const uploadUrl = computed(() =>
    props.bookingId
        ? videoRoomDocumentStoreRoute.url({ booking: props.bookingId })
        : '',
);

const formattedElapsed = computed(() => {
    const mins = Math.floor(elapsedSeconds.value / 60);
    const secs = elapsedSeconds.value % 60;
    return `${String(mins).padStart(2, '0')}:${String(secs).padStart(2, '0')}`;
});

const headerSpecialty = computed(
    () =>
        session.value?.specialty_name ||
        props.specialtyFallback ||
        'Teleconsulta',
);

const headerCode = computed(
    () => session.value?.booking_code || props.bookingCode || '---',
);

function startElapsedTimer(): void {
    if (elapsedTimer) {
        return;
    }
    elapsedTimer = setInterval(() => {
        elapsedSeconds.value += 1;
    }, 1000);
}

function stopElapsedTimer(): void {
    if (elapsedTimer) {
        clearInterval(elapsedTimer);
        elapsedTimer = null;
    }
}

watch(isLiveStage, (live) => {
    if (live) {
        startElapsedTimer();
    } else {
        stopElapsedTimer();
    }
});

function stopStreamTracks(stream: MediaStream | null): void {
    if (!stream) {
        return;
    }
    for (const track of stream.getTracks()) {
        try {
            track.stop();
        } catch {
            // ignore
        }
    }
}

function stopMicMeter(): void {
    if (micRafId !== null) {
        cancelAnimationFrame(micRafId);
        micRafId = null;
    }
    analyser = null;
    micLevel.value = 0;
    if (audioContext) {
        void audioContext.close().catch(() => {});
        audioContext = null;
    }
}

function startMicMeter(stream: MediaStream): void {
    stopMicMeter();
    if (typeof window === 'undefined') {
        return;
    }
    const audioTracks = stream.getAudioTracks();
    if (audioTracks.length === 0) {
        return;
    }

    try {
        const AudioCtx =
            window.AudioContext ||
            (window as unknown as { webkitAudioContext: typeof AudioContext })
                .webkitAudioContext;
        if (!AudioCtx) {
            return;
        }
        audioContext = new AudioCtx();
        const source = audioContext.createMediaStreamSource(stream);
        analyser = audioContext.createAnalyser();
        analyser.fftSize = 256;
        source.connect(analyser);

        const data = new Uint8Array(analyser.frequencyBinCount);
        const tick = (): void => {
            if (!analyser) {
                return;
            }
            analyser.getByteFrequencyData(data);
            let sum = 0;
            for (let i = 0; i < data.length; i += 1) {
                sum += data[i];
            }
            const avg = sum / data.length;
            micLevel.value = Math.min(100, Math.round((avg / 90) * 100));
            micRafId = requestAnimationFrame(tick);
        };
        micRafId = requestAnimationFrame(tick);
    } catch {
        // Ignore AudioContext restriction errors
    }
}

async function inspectHardwareAndStartPreview(options = { video: true, audio: true }): Promise<void> {
    const seq = ++mediaCheckSeq;
    mediaError.value = null;

    if (
        typeof navigator === 'undefined' ||
        !navigator.mediaDevices?.enumerateDevices
    ) {
        cameraDetected.value = 'unsupported';
        micDetected.value = 'unsupported';
        return;
    }

    cameraDetected.value = 'checking';
    micDetected.value = 'checking';

    try {
        const devices = await navigator.mediaDevices.enumerateDevices();
        if (seq !== mediaCheckSeq) {
            return;
        }
        const hasCam = devices.some((d) => d.kind === 'videoinput');
        const hasMic = devices.some((d) => d.kind === 'audioinput');
        cameraDetected.value = hasCam ? 'detected' : 'missing';
        micDetected.value = hasMic ? 'detected' : 'missing';
    } catch {
        cameraDetected.value = 'unsupported';
        micDetected.value = 'unsupported';
    }

    if (!options.video && !options.audio) {
        isCameraOff.value = true;
        isMicMuted.value = true;
        return;
    }

    try {
        const stream = await requestLocalMediaStream(options);
        if (seq !== mediaCheckSeq || !props.open) {
            stopStreamTracks(stream);
            return;
        }

        stopStreamTracks(localStream.value);
        localStream.value = stream;
        isCameraOff.value = !options.video || stream.getVideoTracks().length === 0;
        isMicMuted.value = !options.audio || stream.getAudioTracks().length === 0;
        cameraDetected.value =
            stream.getVideoTracks().length > 0 ? 'ready' : cameraDetected.value;
        micDetected.value =
            stream.getAudioTracks().length > 0 ? 'ready' : micDetected.value;

        startMicMeter(stream);
        syncOutboundMedia();
    } catch (error) {
        if (seq !== mediaCheckSeq) {
            return;
        }
        const classified = classifyMediaError(error);
        mediaError.value = classified;
        if (classified.code === 'NotAllowedError') {
            cameraDetected.value = 'denied';
            micDetected.value = 'denied';
        } else if (classified.code === 'NotFoundError') {
            cameraDetected.value = 'missing';
            micDetected.value = 'missing';
        }
        isCameraOff.value = true;
        isMicMuted.value = true;
    }
}

async function handleTestDevices(): Promise<void> {
    if (testingMedia.value) {
        return;
    }
    testingMedia.value = true;
    try {
        await inspectHardwareAndStartPreview({ video: true, audio: true });
        if (!mediaError.value) {
            emit('toast', 'Cámara y micrófono verificados correctamente.');
        }
    } finally {
        testingMedia.value = false;
    }
}

function syncOutboundMedia(): void {
    const outbound = screenStream.value ?? localStream.value;
    if (connectionMode.value === 'openvidu') {
        void sessionHandle.syncOutboundStream(outbound);
    } else {
        peerBridge?.setOutboundStream(outbound);
    }
    peerBridge?.updateSelf({
        name: session.value?.patient.name || 'Paciente',
        hasVideo:
            !isCameraOff.value &&
            Boolean(
                localStream.value
                    ?.getVideoTracks()
                    .some((t) => t.readyState === 'live' && t.enabled),
            ),
        hasAudio:
            !isMicMuted.value &&
            Boolean(localStream.value?.getAudioTracks().length),
        isScreenSharing: isScreenSharing.value,
    });
}

function handleIncomingClinicalUpdate(
    payload: TelemedicineClinicalUpdatePayload,
): void {
    if (payload.prescriptions) {
        prescriptions.value = payload.prescriptions;
    }
    if (payload.lab_orders) {
        labOrders.value = payload.lab_orders;
    }
    if (payload.certificates) {
        certificates.value = payload.certificates;
    }

    hasNewClinicalUpdate.value = true;
    const rawDoc = (payload.doctorName || session.value?.doctor.name || 'médico').trim();
    const docFormatted = /^(Dr\.?|Dra\.?)\s+/i.test(rawDoc) ? rawDoc : `Dr. ${rawDoc}`;
    const docArticle = /^Dra\.?\s+/i.test(docFormatted) ? 'La' : 'El';
    clinicalUpdateBannerText.value = `${docArticle} ${docFormatted} acaba de emitir una actualización en la pestaña Récipe e Indicaciones`;
}

function handleIncomingAttachmentFocus(
    payload: TelemedicineAttachmentFocusPayload,
): void {
    if (payload.action === 'doctor_reviewing') {
        doctorReviewingDocumentId.value = payload.documentId;
    } else if (
        payload.action === 'doctor_stopped_reviewing' &&
        doctorReviewingDocumentId.value === payload.documentId
    ) {
        doctorReviewingDocumentId.value = null;
    }
}

function handleIncomingChat(message: RoomChatMessage): void {
    if (chatMessages.value.some((m) => m.id === message.id)) {
        return;
    }
    chatMessages.value.push(message);
    if (!chatTabActive.value) {
        unreadChatCount.value += 1;
    }
}

function handleSessionStatusSignal(status: 'active' | 'completed'): void {
    if (status === 'completed') {
        hasDoctorEnded.value = true;
        connectionNotice.value =
            'El médico finalizó la videoconsulta. Puedes revisar y descargar tus documentos.';
        stopElapsedTimer();
    } else if (status === 'active') {
        hasDoctorEnded.value = false;
        connectionNotice.value = null;
    }
}

function startPeerBridge(): void {
    if (!session.value) {
        return;
    }
    peerBridge?.stop();
    peerBridge = new LocalRoomPeerBridge(
        session.value.openvidu_session_id,
        'guest',
        session.value.patient.name || 'Paciente',
        {
            onPeerChange: (peer) => {
                remoteDoctor.value = peer;
            },
            onRemoteStream: (stream) => {
                remoteStream.value = stream;
            },
            onSessionStatus: handleSessionStatusSignal,
            onChatMessage: handleIncomingChat,
            onAttachmentFocus: handleIncomingAttachmentFocus,
            onClinicalUpdate: handleIncomingClinicalUpdate,
        },
    );
    peerBridge.start();
    peerBridge.setOutboundStream(screenStream.value ?? localStream.value);
}

async function connectRoom(withCamera: boolean): Promise<void> {
    if (!props.bookingId || !session.value || isConnecting.value) {
        return;
    }

    isConnecting.value = true;
    connectionNotice.value = null;
    hasDoctorEnded.value = false;

    if (!withCamera) {
        stopStreamTracks(localStream.value);
        localStream.value = null;
        stopMicMeter();
        isCameraOff.value = true;
        isMicMuted.value = true;
    } else if (!localStream.value) {
        void inspectHardwareAndStartPreview({ video: true, audio: true });
    }

    try {
        const res = await telemedicineJsonRequest<{
            connection: OpenViduConnectionPayload;
            participant_role: string;
            session_status: string;
        }>(videoRoomTokenRoute.url({ booking: props.bookingId }), 'POST');

        const usedOpenVidu = await sessionHandle.connect(
            res.connection,
            {
                role: 'guest',
                name: session.value.patient.name || 'Paciente',
            },
            {
                onStateChange: (state, detail) => {
                    if (state === 'connected') {
                        connectionMode.value = 'openvidu';
                        isConnected.value = true;
                        connectionNotice.value = null;
                        peerBridge?.stop();
                    } else if (state === 'local_preview') {
                        connectionMode.value = 'local_preview';
                        isConnected.value = true;
                        connectionNotice.value = detail;
                        startPeerBridge();
                    } else {
                        connectionMode.value = 'idle';
                        isConnected.value = false;
                    }
                },
                onRemotePeerChange: (peer) => {
                    remoteDoctor.value = peer;
                },
                onRemoteStream: (stream) => {
                    remoteStream.value = stream;
                },
                onSessionStatus: handleSessionStatusSignal,
                onChatMessage: handleIncomingChat,
                onAttachmentFocus: handleIncomingAttachmentFocus,
                onClinicalUpdate: handleIncomingClinicalUpdate,
            },
            screenStream.value ?? localStream.value,
        );

        const patientName = session.value.patient.name || 'Paciente';
        if (usedOpenVidu) {
            sessionHandle.broadcastPatientArrived(patientName);
            syncOutboundMedia();
        } else {
            peerBridge?.broadcastPatientArrived(patientName);
        }
    } catch (error) {
        connectionNotice.value =
            error instanceof Error
                ? error.message
                : 'No se pudo conectar a la sala de videoconsulta.';
    } finally {
        isConnecting.value = false;
    }
}

function toggleMic(): void {
    if (!localStream.value || localStream.value.getAudioTracks().length === 0) {
        void inspectHardwareAndStartPreview({
            video: !isCameraOff.value,
            audio: true,
        });
        return;
    }
    const nextMuted = !isMicMuted.value;
    for (const track of localStream.value.getAudioTracks()) {
        track.enabled = !nextMuted;
    }
    isMicMuted.value = nextMuted;
    if (connectionMode.value === 'openvidu') {
        sessionHandle.setAudioEnabled(!nextMuted);
    }
    syncOutboundMedia();
}

function toggleCamera(): void {
    if (!localStream.value || localStream.value.getVideoTracks().length === 0) {
        void inspectHardwareAndStartPreview({ video: true, audio: true });
        return;
    }
    const nextOff = !isCameraOff.value;
    for (const track of localStream.value.getVideoTracks()) {
        track.enabled = !nextOff;
    }
    isCameraOff.value = nextOff;
    if (connectionMode.value === 'openvidu' && !isScreenSharing.value) {
        sessionHandle.setVideoEnabled(!nextOff);
    }
    syncOutboundMedia();
}

function stopScreenShare(): void {
    stopStreamTracks(screenStream.value);
    screenStream.value = null;
    isScreenSharing.value = false;
    syncOutboundMedia();
}

async function toggleScreenShare(): Promise<void> {
    if (isScreenSharing.value) {
        stopScreenShare();
        return;
    }
    try {
        const display = await requestScreenShareStream();
        screenStream.value = display;
        isScreenSharing.value = true;
        const [videoTrack] = display.getVideoTracks();
        if (videoTrack) {
            videoTrack.onended = () => {
                stopScreenShare();
            };
        }
        syncOutboundMedia();
    } catch {
        emit('toast', 'No se pudo compartir la pantalla en este navegador.');
    }
}

function handleSendChat(text: string): void {
    if (!session.value) {
        return;
    }
    if (connectionMode.value === 'openvidu') {
        const msg = sessionHandle.sendChatMessage(
            text,
            session.value.patient.name || 'Paciente',
            'guest',
        );
        if (msg) {
            chatMessages.value.push(msg);
        }
        return;
    }
    if (peerBridge) {
        const msg = peerBridge.sendChatMessage(text);
        chatMessages.value.push(msg);
    }
}

function handleAttachmentUploaded(payload: {
    document: TelemedicineAttachment;
    storageQuota: TelemedicineStorageQuota | null;
}): void {
    attachments.value = [
        payload.document,
        ...attachments.value.filter((d) => d.id !== payload.document.id),
    ];
    if (payload.storageQuota) {
        storageQuota.value = payload.storageQuota;
    }
    if (props.bookingId) {
        emit('document-uploaded', props.bookingId);
    }

    if (connectionMode.value === 'openvidu') {
        sessionHandle.broadcastNewAttachment(payload.document);
    } else {
        peerBridge?.broadcastNewAttachment(payload.document);
    }
    emit('toast', `Estudio sincronizado: ${payload.document.original_name}`);
}

function handleTogglePresentAttachment(attachment: TelemedicineAttachment): void {
    const patientName = session.value?.patient.name || 'Paciente';
    if (presentingDocumentId.value === attachment.id) {
        presentingDocumentId.value = null;
        const payload: TelemedicineAttachmentFocusPayload = {
            documentId: attachment.id,
            originalName: attachment.original_name,
            action: 'patient_stopped_presenting',
            actorName: patientName,
        };
        if (connectionMode.value === 'openvidu') {
            sessionHandle.broadcastAttachmentFocus(payload);
        } else {
            peerBridge?.broadcastAttachmentFocus(payload);
        }
        return;
    }

    presentingDocumentId.value = attachment.id;
    const payload: TelemedicineAttachmentFocusPayload = {
        documentId: attachment.id,
        originalName: attachment.original_name,
        action: 'patient_presenting',
        actorName: patientName,
    };
    if (connectionMode.value === 'openvidu') {
        sessionHandle.broadcastAttachmentFocus(payload);
    } else {
        peerBridge?.broadcastAttachmentFocus(payload);
    }
}

function handleStopPresenting(): void {
    if (presentedAttachment.value) {
        handleTogglePresentAttachment(presentedAttachment.value);
    } else {
        presentingDocumentId.value = null;
    }
}

function onFullscreenChange(): void {
    isFullscreen.value = Boolean(document.fullscreenElement);
}

function onEscapeKey(event: KeyboardEvent): void {
    if (event.key !== 'Escape') {
        return;
    }
    if (document.fullscreenElement || confirmExitOpen.value) {
        return;
    }
    requestClose();
}

async function toggleFullscreen(): Promise<void> {
    if (typeof document === 'undefined') {
        return;
    }
    try {
        if (document.fullscreenElement) {
            await document.exitFullscreen();
        } else {
            const target = modalRootRef.value ?? document.documentElement;
            await target.requestFullscreen();
        }
    } catch {
        emit('toast', 'Tu navegador no permitió cambiar a pantalla completa.');
    }
}

function cleanupMediaAndConnections(): void {
    mediaCheckSeq += 1;
    stopElapsedTimer();
    stopMicMeter();
    stopStreamTracks(screenStream.value);
    screenStream.value = null;
    stopStreamTracks(localStream.value);
    localStream.value = null;
    remoteStream.value = null;
    remoteDoctor.value = null;
    isScreenSharing.value = false;
    isConnected.value = false;
    isConnecting.value = false;
    connectionMode.value = 'idle';
    presentingDocumentId.value = null;
    doctorReviewingDocumentId.value = null;
    elapsedSeconds.value = 0;

    sessionHandle.disconnect();
    peerBridge?.stop();
    peerBridge = null;

    if (typeof document !== 'undefined' && document.fullscreenElement) {
        void document.exitFullscreen().catch(() => {});
    }
}

function requestClose(): void {
    if (isLiveStage.value || isConnected.value) {
        confirmExitOpen.value = true;
        return;
    }
    finalizeAndClose();
}

function finalizeAndClose(): void {
    confirmExitOpen.value = false;
    cleanupMediaAndConnections();
    emit('update:open', false);
}

async function loadRoomState(bookingId: number): Promise<void> {
    loadingState.value = true;
    loadError.value = null;
    session.value = null;
    attachments.value = [];
    prescriptions.value = [];
    labOrders.value = [];
    certificates.value = [];
    chatMessages.value = [];
    unreadChatCount.value = 0;
    hasNewClinicalUpdate.value = false;
    clinicalUpdateBannerText.value = null;
    hasDoctorEnded.value = false;
    connectionNotice.value = null;

    try {
        const res = await axios.get<PatientVideoRoomStateResponse>(
            videoRoomStateRoute.url({ booking: bookingId }),
            {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            },
        );
        if (!props.open || props.bookingId !== bookingId) {
            return;
        }
        session.value = res.data.session;
        attachments.value = res.data.attachments ?? [];
        storageQuota.value = res.data.storage_quota ?? null;
        prescriptions.value = res.data.prescriptions ?? [];
        labOrders.value = res.data.lab_orders ?? [];
        certificates.value = res.data.certificates ?? [];

        startPeerBridge();
        void inspectHardwareAndStartPreview({ video: true, audio: true });
    } catch (error) {
        if (axios.isAxiosError(error)) {
            const data = error.response?.data as { message?: string } | undefined;
            loadError.value =
                data?.message ||
                'No fue posible abrir la sala de videoconsulta en este momento.';
        } else {
            loadError.value =
                'No fue posible abrir la sala de videoconsulta en este momento.';
        }
    } finally {
        loadingState.value = false;
    }
}

watch(
    () => [props.open, props.bookingId] as const,
    ([isOpen, bookingId]) => {
        if (typeof document !== 'undefined') {
            document.body.style.overflow = isOpen ? 'hidden' : '';
            if (isOpen) {
                document.addEventListener('fullscreenchange', onFullscreenChange);
                document.addEventListener('keydown', onEscapeKey);
            } else {
                document.removeEventListener('fullscreenchange', onFullscreenChange);
                document.removeEventListener('keydown', onEscapeKey);
            }
        }

        if (isOpen && bookingId) {
            void loadRoomState(bookingId);
        } else if (!isOpen) {
            confirmExitOpen.value = false;
            cleanupMediaAndConnections();
        }
    },
    { immediate: true },
);

onBeforeUnmount(() => {
    if (typeof document !== 'undefined') {
        document.body.style.overflow = '';
        document.removeEventListener('fullscreenchange', onFullscreenChange);
        document.removeEventListener('keydown', onEscapeKey);
    }
    cleanupMediaAndConnections();
});
</script>

<template>
    <Teleport to="body">
        <Transition name="tlm-modal">
            <div
                v-if="open"
                ref="modalRootRef"
                class="tlm-modal-shell d-flex flex-column"
                role="dialog"
                aria-modal="true"
                aria-label="Sala de Videoconsulta del Paciente"
            >
                <!-- Header fijo 100% ancho -->
                <header
                    class="tlm-modal-header d-flex flex-wrap align-items-center justify-content-between gap-2 px-3 px-lg-4 py-2 flex-shrink-0"
                >
                    <div class="d-flex align-items-center gap-3 min-w-0">
                        <span class="tlm-header-icon flex-shrink-0" aria-hidden="true">
                            <Stethoscope :size="22" />
                        </span>
                        <div class="min-w-0">
                            <h1 class="tlm-header-title text-truncate mb-1">
                                Sala de Videoconsulta · {{ headerSpecialty }}
                            </h1>
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <span class="tlm-pill tlm-pill--code">
                                    Código: {{ headerCode }}
                                </span>
                                <span class="tlm-pill tlm-pill--encrypted d-inline-flex align-items-center gap-1">
                                    <Lock :size="12" aria-hidden="true" />
                                    <span>Sala cifrada OpenVidu</span>
                                </span>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <span
                            class="tlm-status-pill d-inline-flex align-items-center gap-2"
                            :class="isLiveStage ? 'is-live' : 'is-wait'"
                            role="status"
                            aria-live="polite"
                        >
                            <span
                                class="tlm-status-dot"
                                :class="isLiveStage ? 'is-live' : 'is-wait'"
                                aria-hidden="true"
                            />
                            <template v-if="isLiveStage">
                                En vivo · {{ formattedElapsed }}
                            </template>
                            <template v-else>
                                Esperando al médico
                            </template>
                        </span>

                        <button
                            type="button"
                            class="btn tlm-header-btn d-inline-flex align-items-center gap-2"
                            @click="toggleFullscreen"
                        >
                            <Minimize2 v-if="isFullscreen" :size="16" aria-hidden="true" />
                            <Maximize2 v-else :size="16" aria-hidden="true" />
                            <span>
                                {{
                                    isFullscreen
                                        ? 'Salir de pantalla completa'
                                        : 'Pantalla completa'
                                }}
                            </span>
                        </button>

                        <button
                            type="button"
                            class="btn tlm-header-btn d-inline-flex align-items-center gap-2"
                            @click="requestClose"
                        >
                            <X :size="16" aria-hidden="true" />
                            <span>
                                {{ isLiveStage ? 'Minimizar / Volver' : 'Volver al panel' }}
                            </span>
                        </button>
                    </div>
                </header>

                <!-- Cuerpo principal asimétrico 62% / 38% -->
                <main class="tlm-modal-body flex-grow-1 p-3 p-lg-4 min-h-0">
                    <!-- Skeleton de carga -->
                    <div
                        v-if="loadingState"
                        class="tlm-modal-grid h-100"
                        aria-busy="true"
                        aria-label="Preparando sala de videoconsulta"
                    >
                        <div class="tlm-skeleton-box h-100" />
                        <div class="tlm-skeleton-box h-100" />
                    </div>

                    <!-- Error de acceso / cita no confirmada -->
                    <div
                        v-else-if="loadError"
                        class="h-100 d-flex align-items-center justify-content-center p-4"
                    >
                        <div class="tlm-error-card text-center">
                            <AlertTriangle :size="36" class="mb-3 text-warning" aria-hidden="true" />
                            <h2 class="clinic-text-title fw-bold mb-2">
                                No se pudo abrir la sala
                            </h2>
                            <p class="clinic-text-sm text-body-secondary mb-4">
                                {{ loadError }}
                            </p>
                            <button
                                type="button"
                                class="btn tlm-header-btn"
                                @click="finalizeAndClose"
                            >
                                Volver al panel
                            </button>
                        </div>
                    </div>

                    <!-- Layout 62% Escenario Video / 38% Panel Clínico -->
                    <div v-else-if="session" class="tlm-modal-grid h-100 min-h-0">
                        <div class="min-w-0 min-h-0 h-100">
                            <PatientVideoStage
                                :session="session"
                                :is-live-stage="isLiveStage"
                                :is-connecting="isConnecting"
                                :is-connected="isConnected"
                                :is-fullscreen="isFullscreen"
                                :remote-doctor="remoteDoctor"
                                :local-stream="localStream"
                                :remote-stream="remoteStream"
                                :is-mic-muted="isMicMuted"
                                :is-camera-off="isCameraOff"
                                :is-screen-sharing="isScreenSharing"
                                :camera-detected="cameraDetected"
                                :mic-detected="micDetected"
                                :mic-level="micLevel"
                                :testing-media="testingMedia"
                                :media-error="mediaError"
                                :presented-attachment="presentedAttachment"
                                :connection-notice="connectionNotice"
                                @toggle-mic="toggleMic"
                                @toggle-camera="toggleCamera"
                                @toggle-screen-share="toggleScreenShare"
                                @toggle-fullscreen="toggleFullscreen"
                                @test-devices="handleTestDevices"
                                @connect-with-media="connectRoom(true)"
                                @connect-without-camera="connectRoom(false)"
                                @end-call="requestClose"
                                @stop-presenting="handleStopPresenting"
                                @retry-media="handleTestDevices"
                            />
                        </div>

                        <div class="min-w-0 min-h-0 h-100">
                            <PatientClinicalSidebar
                                :session="session"
                                :upload-url="uploadUrl"
                                :attachments="attachments"
                                :storage-quota="storageQuota"
                                :chat-messages="chatMessages"
                                :unread-chat-count="unreadChatCount"
                                :prescriptions="prescriptions"
                                :lab-orders="labOrders"
                                :certificates="certificates"
                                :presenting-document-id="presentingDocumentId"
                                :doctor-reviewing-document-id="doctorReviewingDocumentId"
                                :has-new-clinical-update="hasNewClinicalUpdate"
                                :clinical-update-banner-text="clinicalUpdateBannerText"
                                @send-chat="handleSendChat"
                                @chat-opened="
                                    chatTabActive = true;
                                    unreadChatCount = 0;
                                "
                                @attachment-uploaded="handleAttachmentUploaded"
                                @toggle-present-attachment="handleTogglePresentAttachment"
                                @recipes-opened="
                                    chatTabActive = false;
                                    hasNewClinicalUpdate = false;
                                "
                                @dismiss-clinical-banner="clinicalUpdateBannerText = null"
                            />
                        </div>
                    </div>
                </main>

                <!-- Confirmación preventiva de salida si la llamada está activa -->
                <Transition name="tlm-modal">
                    <div
                        v-if="confirmExitOpen"
                        class="tlm-confirm-backdrop d-flex align-items-center justify-content-center p-3"
                        role="alertdialog"
                        aria-modal="true"
                        aria-labelledby="tlm-exit-title"
                        @click.self="confirmExitOpen = false"
                    >
                        <div class="tlm-confirm-card">
                            <h2 id="tlm-exit-title" class="clinic-text-title fw-bold mb-2">
                                ¿Salir de la videoconsulta?
                            </h2>
                            <p class="clinic-text-sm text-body-secondary mb-4">
                                Si sales ahora, se cerrará la conexión de audio y video y se liberarán tu cámara y micrófono. Los estudios y récipes guardados permanecerán disponibles.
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
                                    @click="finalizeAndClose"
                                >
                                    Salir y finalizar
                                </button>
                            </div>
                        </div>
                    </div>
                </Transition>
            </div>
        </Transition>
    </Teleport>
</template>

<style scoped>
.tlm-modal-shell {
    --tlm-bg: #ecf5f4;
    --tlm-header-bg: #eef7f6;
    --tlm-card-bg: #ffffff;
    --tlm-surface-subtle: #f1f6f5;
    --tlm-border: #d1e7e4;
    --tlm-text: #0f172a;
    --tlm-muted: #475569;
    --tlm-accent: #1e9e89;
    --tlm-accent-hover: #17806f;
    --tlm-accent-text: #0f6b5c;
    --tlm-accent-muted: #d1ebe6;
    --tlm-mint-soft: #e6f6f3;
    --tlm-dropzone-bg: #f0fdfa;
    --tlm-stage-bg: #0f1e26;
    --tlm-code-bg: #e0f2fe;
    --tlm-code-fg: #0369a1;
    --tlm-wait-bg: #fef3c7;
    --tlm-wait-fg: #92400e;
    --tlm-wait-border: #fde68a;
    --tlm-live-bg: #d1fae5;
    --tlm-live-fg: #065f46;
    --tlm-live-border: #a7f3d0;
    --tlm-danger: #dc2626;

    position: fixed;
    inset: 0;
    z-index: 1080;
    width: 100vw;
    height: 100dvh;
    background-color: var(--tlm-bg);
    color: var(--tlm-text);
    overflow: hidden;
}

:global([data-bs-theme='dark']) .tlm-modal-shell {
    --tlm-bg: #0b161d;
    --tlm-header-bg: #0f1e26;
    --tlm-card-bg: #13252f;
    --tlm-surface-subtle: #182f3c;
    --tlm-border: rgba(148, 163, 184, 0.2);
    --tlm-text: #f1f5f9;
    --tlm-muted: #cbd5e1;
    --tlm-accent: #22b39c;
    --tlm-accent-hover: #1e9e89;
    --tlm-accent-text: #6ee7d2;
    --tlm-accent-muted: #1b3b39;
    --tlm-mint-soft: rgba(34, 179, 156, 0.14);
    --tlm-dropzone-bg: rgba(34, 179, 156, 0.08);
    --tlm-stage-bg: #081218;
    --tlm-code-bg: rgba(14, 165, 233, 0.18);
    --tlm-code-fg: #7dd3fc;
    --tlm-wait-bg: rgba(217, 119, 6, 0.22);
    --tlm-wait-fg: #fde68a;
    --tlm-wait-border: rgba(217, 119, 6, 0.42);
    --tlm-live-bg: rgba(16, 185, 129, 0.2);
    --tlm-live-fg: #6ee7b7;
    --tlm-live-border: rgba(16, 185, 129, 0.4);
}

.tlm-modal-header {
    background-color: var(--tlm-header-bg);
    border-bottom: 1px solid var(--tlm-border);
}

.tlm-header-icon {
    width: 2.75rem;
    height: 2.75rem;
    border-radius: 0.75rem;
    background-color: var(--tlm-mint-soft);
    color: var(--tlm-accent);
    display: inline-flex;
    align-items: center;
    justify-content: center;
}

.tlm-header-title {
    font-size: var(--clinic-text-title);
    font-weight: 700;
    line-height: 1.2;
    color: var(--tlm-text);
}

.tlm-pill {
    padding: 0.22rem 0.65rem;
    border-radius: 9999px;
    font-size: var(--clinic-text-xs);
    font-weight: 600;
}

.tlm-pill--code {
    background-color: var(--tlm-code-bg);
    color: var(--tlm-code-fg);
}

.tlm-pill--encrypted {
    background-color: var(--tlm-mint-soft);
    color: var(--tlm-accent-text);
}

.tlm-header-btn {
    min-height: 2.625rem;
    padding-inline: 0.9rem;
    border-radius: 0.65rem;
    background-color: var(--tlm-card-bg);
    color: var(--tlm-text);
    border: 1px solid var(--tlm-border);
    font-size: var(--clinic-text-sm);
    font-weight: 600;
}

.tlm-header-btn:hover {
    background-color: var(--tlm-surface-subtle);
    color: var(--tlm-text);
}

.tlm-header-btn:focus-visible {
    outline: 3px solid var(--tlm-accent);
    outline-offset: 2px;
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
    background-color: var(--tlm-wait-bg);
    color: var(--tlm-wait-fg);
    border: 1px solid var(--tlm-wait-border);
}

.tlm-status-pill.is-live {
    background-color: var(--tlm-live-bg);
    color: var(--tlm-live-fg);
    border: 1px solid var(--tlm-live-border);
}

.tlm-status-dot {
    width: 0.55rem;
    height: 0.55rem;
    border-radius: 9999px;
}

.tlm-status-dot.is-wait {
    background-color: #d97706;
    animation: tlm-status-pulse 1.8s ease-in-out infinite;
}

.tlm-status-dot.is-live {
    background-color: #10b981;
}

@keyframes tlm-status-pulse {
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

.tlm-modal-body {
    overflow: hidden;
}

.tlm-modal-grid {
    display: grid;
    grid-template-columns: minmax(0, 62%) minmax(0, 38%);
    gap: 1.25rem;
    height: 100%;
}

.tlm-skeleton-box {
    border-radius: 1rem;
    background: linear-gradient(
        90deg,
        var(--tlm-card-bg) 25%,
        var(--tlm-surface-subtle) 50%,
        var(--tlm-card-bg) 75%
    );
    background-size: 200% 100%;
    animation: tlm-shimmer 1.4s ease infinite;
}

@keyframes tlm-shimmer {
    0% {
        background-position: 200% 0;
    }
    100% {
        background-position: -200% 0;
    }
}

.tlm-error-card,
.tlm-confirm-card {
    max-width: 28rem;
    width: 100%;
    padding: 1.5rem;
    border-radius: 1rem;
    background-color: var(--tlm-card-bg);
    color: var(--tlm-text);
    border: 1px solid var(--tlm-border);
    box-shadow: 0 20px 50px rgba(0, 0, 0, 0.25);
}

.tlm-confirm-backdrop {
    position: fixed;
    inset: 0;
    z-index: 1090;
    background-color: rgba(15, 23, 42, 0.55);
}

.tlm-exit-danger-btn {
    min-height: 2.625rem;
    padding-inline: 1rem;
    border-radius: 0.65rem;
    background-color: var(--tlm-danger);
    color: #ffffff;
    font-weight: 600;
}

.tlm-modal-enter-active,
.tlm-modal-leave-active {
    transition: opacity 220ms ease, transform 220ms ease;
}

.tlm-modal-enter-from,
.tlm-modal-leave-to {
    opacity: 0;
    transform: translate3d(0, 8px, 0);
}

@media (max-width: 991.98px) {
    .tlm-modal-body {
        overflow-y: auto;
    }

    .tlm-modal-grid {
        grid-template-columns: minmax(0, 1fr);
        height: auto;
    }
}

@media (prefers-reduced-motion: reduce) {
    .tlm-status-dot.is-wait,
    .tlm-skeleton-box {
        animation: none;
    }

    .tlm-modal-enter-active,
    .tlm-modal-leave-active {
        transition: none;
    }
}
</style>
