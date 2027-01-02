<script setup lang="ts">
import {
    AlertTriangle,
    CameraOff,
    Check,
    ChevronDown,
    Download,
    ExternalLink,
    Eye,
    Link2,
    Mic,
    MicOff,
    MonitorOff,
    MonitorUp,
    PhoneCall,
    PhoneOff,
    RefreshCw,
    UserRound,
    Video,
    VideoOff,
    X,
} from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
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
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    classifyMediaError,
    LocalRoomPeerBridge,
    OpenViduSessionHandle,
    requestLocalMediaStream,
    requestScreenShareStream,
    telemedicineJsonRequest,
} from '@/lib/openviduClient';
import {
    end as telemedicineEndRoute,
    reopen as telemedicineReopenRoute,
    token as telemedicineTokenRoute,
} from '@/routes/telemedicine';
import type {
    MediaPermissionError,
    OpenViduConnectionPayload,
    RemotePeerPresence,
    RoomChatMessage,
    TelemedicineAttachment,
    TelemedicineAttachmentFocusPayload,
    TelemedicineClinicalUpdatePayload,
    TelemedicineSessionDto,
} from '@/types/telemedicine';

const props = withDefaults(
    defineProps<{
        session: TelemedicineSessionDto;
        reviewingAttachment?: TelemedicineAttachment | null;
        patientPresentingAttachment?: TelemedicineAttachment | null;
    }>(),
    {
        reviewingAttachment: null,
        patientPresentingAttachment: null,
    },
);

const emit = defineEmits<{
    'session-ended': [payload: { status: string; ended_at: string | null }];
    'session-reopened': [
        payload: {
            status: string;
            started_at: string | null;
            ended_at: string | null;
        },
    ];
    'attachment-received': [attachment: TelemedicineAttachment];
    'attachment-focus-changed': [payload: TelemedicineAttachmentFocusPayload];
    'patient-arrived': [patientName: string];
    'connection-state-change': [
        payload: {
            isConnected: boolean;
            isConnecting: boolean;
            isLiveStage: boolean;
            remotePeerName: string | null;
            elapsedSeconds: number;
        },
    ];
    'chat-message-received': [message: RoomChatMessage];
    'close-reviewing-attachment': [];
    'open-presented-attachment': [attachment: TelemedicineAttachment];
    notify: [payload: { title: string; message: string }];
}>();

const localVideoRef = ref<HTMLVideoElement | null>(null);
const screenVideoRef = ref<HTMLVideoElement | null>(null);
const remoteVideoRef = ref<HTMLVideoElement | null>(null);

const localStream = ref<MediaStream | null>(null);
const screenStream = ref<MediaStream | null>(null);
const remoteStream = ref<MediaStream | null>(null);
const remotePeer = ref<RemotePeerPresence | null>(null);
const sessionHandle = new OpenViduSessionHandle();
let peerBridge: LocalRoomPeerBridge | null = null;

const inviteLinkCopied = ref(false);
let copyResetTimer: ReturnType<typeof setTimeout> | null = null;

const isConnecting = ref(false);
const isConnected = ref(false);
const connectionMode = ref<'openvidu' | 'local_preview' | 'idle'>('idle');
const connectionDetail = ref(
    'Listo para iniciar la videoconsulta clínica con OpenVidu.',
);

const isMicMuted = ref(false);
const isCameraOff = ref(false);
const isScreenSharing = ref(false);

const mediaError = ref<MediaPermissionError | null>(null);
const endConfirmOpen = ref(false);
const isEnding = ref(false);
const isReopening = ref(false);

const elapsedSeconds = ref(0);
let elapsedTimer: ReturnType<typeof setInterval> | null = null;
let pendingPermissionTimer: ReturnType<typeof setTimeout> | null = null;
let mediaRequestSeq = 0;

const doctorDisplayName = computed(() => {
    const raw = props.session.doctor.name.trim();
    if (/^(Dr\.?|Dra\.?)\s+/i.test(raw)) {
        return raw;
    }
    return `Dr. ${raw}`;
});

const patientName = computed(
    () => remotePeer.value?.name || props.session.patient.name || 'Paciente',
);

const patientInitials = computed(() => {
    const parts = patientName.value.trim().split(/\s+/).filter(Boolean);
    return parts
        .map((p) => p[0])
        .join('')
        .slice(0, 2)
        .toUpperCase() || 'PX';
});

const doctorInitials = computed(() => {
    const cleaned = props.session.doctor.name
        .replace(/^(Dr\.?|Dra\.?)\s+/i, '')
        .trim();
    return (
        cleaned
            .split(/\s+/)
            .filter(Boolean)
            .map((p) => p[0])
            .join('')
            .slice(0, 2)
            .toUpperCase() || 'DR'
    );
});

const hasActiveVideoTrack = computed(
    () =>
        !isCameraOff.value &&
        Boolean(
            localStream.value
                ?.getVideoTracks()
                .some((track) => track.readyState === 'live' && track.enabled),
        ),
);

const hasRemoteVideoTrack = computed(
    () =>
        (remotePeer.value === null || remotePeer.value.hasVideo) &&
        Boolean(
            remoteStream.value
                ?.getVideoTracks()
                .some((track) => track.readyState === 'live'),
        ),
);

const isLiveStage = computed(
    () =>
        props.session.status !== 'completed' &&
        (remotePeer.value !== null || remoteStream.value !== null),
);

const showPresentedBanner = computed(
    () =>
        props.patientPresentingAttachment !== null &&
        props.patientPresentingAttachment.id !== props.reviewingAttachment?.id,
);

const remoteVideoVisible = computed(
    () => !isScreenSharing.value && hasRemoteVideoTrack.value,
);

function emitConnectionSnapshot(): void {
    emit('connection-state-change', {
        isConnected: isConnected.value,
        isConnecting: isConnecting.value,
        isLiveStage: isLiveStage.value,
        remotePeerName: remotePeer.value?.name ?? null,
        elapsedSeconds: elapsedSeconds.value,
    });
}

watch(
    [isConnected, isConnecting, isLiveStage, remotePeer, elapsedSeconds],
    () => {
        emitConnectionSnapshot();
    },
    { immediate: true },
);

function attachVideoStream(
    element: HTMLVideoElement | null,
    stream: MediaStream | null,
): void {
    if (!element) {
        return;
    }
    element.srcObject = stream;
    if (stream) {
        void element.play().catch(() => {});
    }
}

watch([localVideoRef, localStream], ([el, stream]) => {
    attachVideoStream(el, stream);

    if (!isScreenSharing.value) {
        if (connectionMode.value === 'openvidu') {
            void sessionHandle.syncOutboundStream(stream);
        } else {
            peerBridge?.setOutboundStream(stream);
        }
    }
});

watch([screenVideoRef, screenStream], ([el, stream]) => {
    attachVideoStream(el, stream);
    const activeStream = stream ?? localStream.value;

    if (connectionMode.value === 'openvidu') {
        void sessionHandle.syncOutboundStream(activeStream);
    } else {
        peerBridge?.setOutboundStream(activeStream);
    }
});

watch([remoteVideoRef, remoteStream], ([el, stream]) => {
    attachVideoStream(el, stream);
});

watch([isCameraOff, isMicMuted, isScreenSharing, localStream], () => {
    peerBridge?.updateSelf({
        hasVideo: hasActiveVideoTrack.value,
        hasAudio:
            !isMicMuted.value &&
            Boolean(localStream.value?.getAudioTracks().length),
        isScreenSharing: isScreenSharing.value,
    });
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

function startCallTimer(): void {
    if (elapsedTimer) {
        clearInterval(elapsedTimer);
    }
    elapsedTimer = setInterval(() => {
        elapsedSeconds.value += 1;
    }, 1000);
}

function stopCallTimer(): void {
    if (elapsedTimer) {
        clearInterval(elapsedTimer);
        elapsedTimer = null;
    }
}

function clearPendingPermissionTimer(): void {
    if (pendingPermissionTimer) {
        clearTimeout(pendingPermissionTimer);
        pendingPermissionTimer = null;
    }
}

function dismissMediaBanner(): void {
    mediaRequestSeq += 1;
    clearPendingPermissionTimer();
    mediaError.value = null;
    isCameraOff.value = true;
    isMicMuted.value = true;
}

async function initMedia(options: {
    video: boolean;
    audio: boolean;
}): Promise<boolean> {
    const requestId = ++mediaRequestSeq;
    clearPendingPermissionTimer();
    mediaError.value = null;
    stopStreamTracks(localStream.value);
    localStream.value = null;

    if (!options.video && !options.audio) {
        isCameraOff.value = true;
        isMicMuted.value = true;
        return true;
    }

    pendingPermissionTimer = setTimeout(() => {
        if (requestId !== mediaRequestSeq || localStream.value) {
            return;
        }
        mediaError.value = {
            code: 'NotAllowedError',
            title: 'Esperando permiso de cámara y micrófono',
            description:
                'El navegador está esperando tu autorización. La sala OpenVidu y la estación clínica siguen operativas.',
            recoverySteps: [
                'Haz clic en "Permitir" en el aviso del navegador.',
                'Si no deseas usar video, selecciona "Continuar sin cámara".',
            ],
        };
    }, 3000);

    try {
        const stream = await requestLocalMediaStream(options);
        if (requestId !== mediaRequestSeq) {
            stopStreamTracks(stream);
            return false;
        }
        clearPendingPermissionTimer();
        mediaError.value = null;
        localStream.value = stream;
        isCameraOff.value = !options.video || stream.getVideoTracks().length === 0;
        isMicMuted.value = !options.audio || stream.getAudioTracks().length === 0;
        return true;
    } catch (error) {
        if (requestId !== mediaRequestSeq) {
            return false;
        }
        clearPendingPermissionTimer();
        mediaError.value = classifyMediaError(error);
        isCameraOff.value = true;
        isMicMuted.value = true;
        return false;
    }
}

async function joinOpenViduRoom(
    mediaOptions = { video: true, audio: true },
): Promise<void> {
    if (isConnecting.value) {
        return;
    }
    isConnecting.value = true;

    void initMedia(mediaOptions);

    try {
        const response = await telemedicineJsonRequest<{
            connection: OpenViduConnectionPayload;
            participant_role: string;
            session_status: string;
        }>(
            telemedicineTokenRoute.url({
                telemedicineSession: props.session.id,
            }),
            'POST',
        );

        const usedOpenVidu = await sessionHandle.connect(
            response.connection,
            {
                role: 'doctor',
                name: props.session.doctor.name,
            },
            {
                onStateChange: (state, detail) => {
                    connectionDetail.value = detail;

                    if (state === 'connected') {
                        connectionMode.value = 'openvidu';
                        isConnected.value = true;
                        peerBridge?.stop();
                    } else if (state === 'local_preview') {
                        connectionMode.value = 'local_preview';
                        isConnected.value = true;
                        startPeerBridge();
                    } else {
                        connectionMode.value = 'idle';
                        isConnected.value = false;
                    }
                },
                onRemotePeerChange: (peer) => {
                    const wasAbsent = !remotePeer.value;
                    remotePeer.value = peer;

                    if (peer && wasAbsent) {
                        emit('notify', {
                            title: 'Paciente conectado',
                            message: `${peer.name} ingresó a la sala de videollamada.`,
                        });
                    }
                },
                onRemoteStream: (stream) => {
                    remoteStream.value = stream;
                },
                onChatMessage: (message) => {
                    emit('chat-message-received', message);
                },
                onNewAttachment: (attachment) => {
                    emit('attachment-received', attachment);
                },
                onAttachmentFocus: (payload) => {
                    emit('attachment-focus-changed', payload);
                },
                onPatientArrived: (arrivedName) => {
                    emit('patient-arrived', arrivedName);
                },
            },
            screenStream.value ?? localStream.value,
        );

        if (usedOpenVidu) {
            void sessionHandle.syncOutboundStream(
                screenStream.value ?? localStream.value,
            );
        }

        startCallTimer();
    } catch (error) {
        connectionDetail.value =
            error instanceof Error
                ? error.message
                : 'No se pudo obtener el token de OpenVidu.';
        emit('notify', {
            title: 'Error de señalización OpenVidu',
            message: connectionDetail.value,
        });
    } finally {
        isConnecting.value = false;
    }
}

async function retryDevices(audioOnly = false): Promise<void> {
    const ok = await initMedia({ video: !audioOnly, audio: true });
    if (ok) {
        emit('notify', {
            title: audioOnly ? 'Audio activado' : 'Dispositivos conectados',
            message: audioOnly
                ? 'Consulta activa solo con micrófono.'
                : 'Cámara y micrófono listos en la sala.',
        });
    }
}

function toggleMic(): void {
    if (!localStream.value || localStream.value.getAudioTracks().length === 0) {
        void retryDevices(true);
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
}

function toggleCamera(): void {
    if (!localStream.value || localStream.value.getVideoTracks().length === 0) {
        void retryDevices(false);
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
}

function stopScreenShare(): void {
    stopStreamTracks(screenStream.value);
    screenStream.value = null;
    isScreenSharing.value = false;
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

        emit('notify', {
            title: 'Compartiendo pantalla',
            message: 'Tu pantalla se está mostrando al paciente.',
        });
    } catch (error) {
        const errName =
            error && typeof error === 'object' && 'name' in error
                ? String((error as { name: string }).name)
                : '';
        if (errName === 'NotAllowedError') {
            emit('notify', {
                title: 'Compartir pantalla cancelado',
                message: 'No se otorgó permiso para compartir la pantalla.',
            });
        } else {
            emit('notify', {
                title: 'Compartir pantalla no disponible',
                message:
                    'Este navegador o contexto no permite capturar pantalla.',
            });
        }
    }
}

function disconnectAndCleanup(): void {
    clearPendingPermissionTimer();
    peerBridge?.stop();
    peerBridge = null;
    sessionHandle.disconnect();
    stopScreenShare();
    stopStreamTracks(localStream.value);
    localStream.value = null;
    remoteStream.value = null;
    remotePeer.value = null;
    stopCallTimer();
    isConnected.value = false;
    connectionMode.value = 'idle';
}

async function confirmEndConsultation(): Promise<void> {
    isEnding.value = true;
    const wasOpenVidu = connectionMode.value === 'openvidu';
    try {
        if (wasOpenVidu) {
            sessionHandle.broadcastSessionStatus('completed');
        } else {
            peerBridge?.broadcastSessionStatus('completed');
        }

        sessionHandle.disconnect();
        stopScreenShare();
        stopStreamTracks(localStream.value);
        localStream.value = null;
        stopCallTimer();
        isConnected.value = false;
        connectionMode.value = 'idle';

        if (props.session.can_manage_clinical_data) {
            const result = await telemedicineJsonRequest<{
                status: string;
                ended_at: string | null;
            }>(
                telemedicineEndRoute.url({
                    telemedicineSession: props.session.id,
                }),
                'POST',
            );

            emit('session-ended', result);
        }

        endConfirmOpen.value = false;
        emit('notify', {
            title: 'Consulta finalizada',
            message: `La sesión ${props.session.code} se cerró correctamente.`,
        });
    } catch (error) {
        emit('notify', {
            title: 'No se pudo cerrar la consulta',
            message:
                error instanceof Error ? error.message : 'Error inesperado.',
        });
    } finally {
        isEnding.value = false;
    }
}

async function copyInviteLink(): Promise<void> {
    const url = props.session.invite_url;
    try {
        if (navigator.clipboard && window.isSecureContext) {
            await navigator.clipboard.writeText(url);
        } else {
            const temp = document.createElement('textarea');
            temp.value = url;
            temp.setAttribute('readonly', '');
            temp.style.position = 'fixed';
            temp.style.opacity = '0';
            document.body.appendChild(temp);
            temp.select();
            document.execCommand('copy');
            document.body.removeChild(temp);
        }

        inviteLinkCopied.value = true;
        if (copyResetTimer) {
            clearTimeout(copyResetTimer);
        }
        copyResetTimer = setTimeout(() => {
            inviteLinkCopied.value = false;
        }, 2500);

        emit('notify', {
            title: 'Enlace de invitación copiado',
            message:
                'Compártelo con el paciente o ábrelo en otra pestaña para conectarse.',
        });
    } catch {
        emit('notify', {
            title: 'No se pudo copiar automáticamente',
            message: url,
        });
    }
}

function sendChatMessage(text: string): RoomChatMessage | null {
    const trimmed = text.trim();
    if (!trimmed) {
        return null;
    }

    if (connectionMode.value === 'openvidu') {
        return sessionHandle.sendChatMessage(
            trimmed,
            props.session.doctor.name,
            'doctor',
        );
    }

    if (!peerBridge) {
        return null;
    }

    return peerBridge.sendChatMessage(trimmed);
}

function startPeerBridge(): void {
    peerBridge?.stop();
    peerBridge = new LocalRoomPeerBridge(
        props.session.openvidu_session_id,
        'doctor',
        props.session.doctor.name,
        {
            onPeerChange: (peer) => {
                const wasAbsent = !remotePeer.value;
                remotePeer.value = peer;
                if (peer && wasAbsent) {
                    emit('notify', {
                        title: 'Paciente conectado',
                        message: `${peer.name} ingresó a la sala de videollamada.`,
                    });
                }
            },
            onRemoteStream: (stream) => {
                remoteStream.value = stream;
            },
            onChatMessage: (message) => {
                emit('chat-message-received', message);
            },
            onNewAttachment: (attachment) => {
                emit('attachment-received', attachment);
            },
            onAttachmentFocus: (payload) => {
                emit('attachment-focus-changed', payload);
            },
            onPatientArrived: (arrivedName) => {
                emit('patient-arrived', arrivedName);
            },
        },
    );
    peerBridge.start();
    peerBridge.setOutboundStream(screenStream.value ?? localStream.value);
}

function broadcastClinicalUpdate(
    payload: TelemedicineClinicalUpdatePayload,
): void {
    if (connectionMode.value === 'openvidu') {
        sessionHandle.broadcastClinicalUpdate(payload);
    } else {
        peerBridge?.broadcastClinicalUpdate(payload);
    }
}

function broadcastAttachmentFocus(
    payload: TelemedicineAttachmentFocusPayload,
): void {
    if (connectionMode.value === 'openvidu') {
        sessionHandle.broadcastAttachmentFocus(payload);
    } else {
        peerBridge?.broadcastAttachmentFocus(payload);
    }
}

async function recallConsultation(): Promise<void> {
    if (isReopening.value || isEnding.value) {
        return;
    }

    isReopening.value = true;
    try {
        if (props.session.can_manage_clinical_data) {
            const result = await telemedicineJsonRequest<{
                status: string;
                started_at: string | null;
                ended_at: string | null;
            }>(
                telemedicineReopenRoute.url({
                    telemedicineSession: props.session.id,
                }),
                'POST',
            );

            emit('session-reopened', result);
        }

        sessionHandle.disconnect();
        stopCallTimer();
        elapsedSeconds.value = 0;
        isConnected.value = false;
        connectionMode.value = 'idle';

        await joinOpenViduRoom({ video: true, audio: true });

        if (sessionHandle.isConnected()) {
            sessionHandle.broadcastSessionStatus('active');
        } else {
            peerBridge?.broadcastSessionStatus('active');
        }

        emit('notify', {
            title: 'Consulta reactivada',
            message: `Se reactivó la sesión ${props.session.code} y se inició una nueva llamada.`,
        });
    } catch (error) {
        emit('notify', {
            title: 'No se pudo volver a llamar',
            message:
                error instanceof Error ? error.message : 'Error inesperado.',
        });
    } finally {
        isReopening.value = false;
    }
}

defineExpose({
    broadcastClinicalUpdate,
    broadcastAttachmentFocus,
    sendChatMessage,
    disconnectAndCleanup,
});

onMounted(() => {
    startPeerBridge();
    if (props.session.status !== 'completed') {
        void joinOpenViduRoom({ video: true, audio: true });
    }
});

onBeforeUnmount(() => {
    if (copyResetTimer) {
        clearTimeout(copyResetTimer);
    }
    disconnectAndCleanup();
});
</script>

<template>
    <div class="tlm-doc-stage-col d-flex flex-column gap-3 h-100">
        <!-- Escenario oscuro principal (mismo lenguaje que la sala del paciente) -->
        <div class="tlm-doc-stage position-relative flex-grow-1 overflow-hidden">
            <!-- Pantalla compartida del médico -->
            <video
                v-show="isScreenSharing && !reviewingAttachment"
                ref="screenVideoRef"
                autoplay
                playsinline
                muted
                class="tlm-doc-stage__screen"
            />

            <!-- Video remoto del paciente (pasa limpiamente a miniatura PiP cuando se abre el visor integrado) -->
            <video
                v-show="remoteVideoVisible"
                ref="remoteVideoRef"
                autoplay
                playsinline
                :class="
                    reviewingAttachment
                        ? 'tlm-doc-remote-pip'
                        : 'tlm-doc-remote-video'
                "
            />

            <!-- Etiqueta de video del paciente cuando está en miniatura durante revisión -->
            <span
                v-if="reviewingAttachment && remoteVideoVisible"
                class="tlm-doc-remote-pip__label position-absolute d-inline-flex align-items-center gap-1"
            >
                <span class="tlm-pulse-dot tlm-pulse-dot--live" aria-hidden="true" />
                <span class="text-truncate">{{ patientName }}</span>
            </span>

            <!-- Badge superior izquierdo del escenario (sin archivo en revisión) -->
            <Transition name="tlm-fade">
                <div
                    v-if="!reviewingAttachment && (isLiveStage || isScreenSharing)"
                    class="tlm-doc-live-pill position-absolute top-0 start-0 m-3 d-inline-flex align-items-center gap-2"
                >
                    <MonitorUp v-if="isScreenSharing" :size="14" aria-hidden="true" />
                    <span
                        v-else
                        class="tlm-pulse-dot tlm-pulse-dot--live"
                        aria-hidden="true"
                    />
                    <span class="text-truncate">
                        <template v-if="isScreenSharing">
                            Compartiendo tu pantalla
                        </template>
                        <template v-else>
                            {{ patientName }} · {{ session.specialty_name }} (HD)
                        </template>
                    </span>
                </div>
            </Transition>

            <!-- Banner en vivo cuando el paciente pulsa «Mostrar en consulta» -->
            <Transition name="tlm-fade">
                <div
                    v-if="showPresentedBanner && patientPresentingAttachment"
                    class="tlm-doc-present-banner position-absolute d-flex align-items-center gap-2"
                    :class="
                        reviewingAttachment
                            ? 'is-bottom-center'
                            : 'is-top-end'
                    "
                    role="status"
                >
                    <Eye :size="16" class="flex-shrink-0" aria-hidden="true" />
                    <span class="clinic-text-xs fw-semibold text-truncate">
                        El paciente está mostrando: {{ patientPresentingAttachment.original_name }}
                    </span>
                    <button
                        type="button"
                        class="btn btn-sm tlm-present-cta flex-shrink-0"
                        @click="
                            emit(
                                'open-presented-attachment',
                                patientPresentingAttachment,
                            )
                        "
                    >
                        Revisar ahora
                    </button>
                </div>
            </Transition>

            <!-- Visor clínico integrado en el escenario principal -->
            <Transition name="tlm-fade">
                <div
                    v-if="reviewingAttachment"
                    class="tlm-doc-viewer position-absolute d-flex flex-column"
                    role="region"
                    :aria-label="`Revisando estudio: ${reviewingAttachment.original_name}`"
                >
                    <div
                        class="tlm-doc-viewer__bar d-flex flex-wrap align-items-center justify-content-between gap-2 px-3 py-2"
                    >
                        <div class="d-flex align-items-center gap-2 tlm-min-w-0">
                            <span
                                class="tlm-doc-viewer__live-dot flex-shrink-0"
                                aria-hidden="true"
                            />
                            <div class="tlm-min-w-0">
                                <div class="clinic-text-sm fw-semibold tlm-doc-viewer__title text-truncate">
                                    {{ reviewingAttachment.original_name }}
                                </div>
                                <div class="tlm-doc-viewer__hint text-truncate">
                                    El paciente ve en tiempo real que estás revisando este archivo
                                </div>
                            </div>
                        </div>

                        <div class="d-flex flex-wrap align-items-center gap-2 flex-shrink-0">
                            <a
                                :href="reviewingAttachment.preview_url"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="btn btn-sm tlm-viewer-btn d-inline-flex align-items-center gap-1"
                            >
                                <ExternalLink :size="14" aria-hidden="true" />
                                <span>Abrir</span>
                            </a>
                            <a
                                :href="reviewingAttachment.download_url"
                                class="btn btn-sm tlm-viewer-btn d-inline-flex align-items-center gap-1"
                            >
                                <Download :size="14" aria-hidden="true" />
                                <span>Descargar</span>
                            </a>
                            <button
                                type="button"
                                class="btn btn-sm btn-light d-inline-flex align-items-center gap-1 fw-semibold"
                                @click="emit('close-reviewing-attachment')"
                            >
                                <X :size="15" aria-hidden="true" />
                                <span>Cerrar visor</span>
                            </button>
                        </div>
                    </div>

                    <div
                        class="tlm-doc-viewer__body flex-grow-1 overflow-hidden d-flex align-items-center justify-content-center p-2"
                    >
                        <img
                            v-if="reviewingAttachment.file_kind === 'image'"
                            :src="reviewingAttachment.preview_url"
                            :alt="reviewingAttachment.description"
                            class="tlm-doc-viewer__img"
                        />
                        <iframe
                            v-else
                            :src="reviewingAttachment.preview_url"
                            :title="reviewingAttachment.original_name"
                            class="tlm-doc-viewer__frame border-0 rounded-3"
                        />
                    </div>
                </div>
            </Transition>

            <!-- Tarjeta centrada de espera cuando el paciente aún no publica video -->
            <Transition name="tlm-fade">
                <div
                    v-if="!reviewingAttachment && !isScreenSharing && !hasRemoteVideoTrack"
                    class="tlm-doc-waiting-wrap position-absolute top-0 start-0 w-100 h-100 d-flex align-items-center justify-content-center"
                >
                    <div class="tlm-doc-waiting-card text-center">
                        <div class="tlm-doc-patient-avatar mx-auto mb-3">
                            <img
                                v-if="session.patient.photo_url"
                                :src="session.patient.photo_url"
                                :alt="`Foto de ${patientName}`"
                                class="w-100 h-100 object-fit-cover rounded-circle"
                            />
                            <UserRound
                                v-else
                                :size="34"
                                aria-hidden="true"
                            />
                            <span
                                v-if="session.patient.photo_url"
                                class="visually-hidden"
                            >
                                {{ patientInitials }}
                            </span>
                        </div>

                        <h2 class="tlm-doc-waiting-title mb-2">
                            <template v-if="session.status === 'completed'">
                                Teleconsulta finalizada
                            </template>
                            <template v-else-if="isLiveStage">
                                {{ patientName }} está en la sala
                            </template>
                            <template v-else>
                                Esperando a que {{ patientName }} se conecte...
                            </template>
                        </h2>

                        <p class="tlm-doc-waiting-subtitle mb-3">
                            {{ session.specialty_name }} · {{ session.reason }}
                        </p>

                        <div
                            class="tlm-doc-waiting-status d-inline-flex align-items-center gap-2 mb-3"
                            role="status"
                            aria-live="polite"
                        >
                            <span
                                class="tlm-pulse-dot"
                                :class="isLiveStage ? 'tlm-pulse-dot--live' : 'tlm-pulse-dot--wait'"
                                aria-hidden="true"
                            />
                            <span>
                                <template v-if="session.status === 'completed'">
                                    Sesión cerrada · Puedes revisar notas y documentos
                                </template>
                                <template v-else-if="isLiveStage">
                                    Conectado · Sin cámara activa del paciente
                                </template>
                                <template v-else-if="isConnected">
                                    Sala lista · Puedes documentar mientras llega el paciente
                                </template>
                                <template v-else-if="isConnecting">
                                    Estableciendo conexión segura con la sala...
                                </template>
                                <template v-else>
                                    {{ connectionDetail }}
                                </template>
                            </span>
                        </div>

                        <div
                            v-if="session.status !== 'completed'"
                            class="d-flex flex-wrap justify-content-center gap-2"
                        >
                            <button
                                v-if="!isConnected"
                                type="button"
                                class="btn tlm-btn-primary tlm-ctrl-btn d-inline-flex align-items-center gap-2"
                                :disabled="isConnecting"
                                @click="joinOpenViduRoom({ video: true, audio: true })"
                            >
                                <Video :size="16" aria-hidden="true" />
                                <span>
                                    {{
                                        isConnecting
                                            ? 'Conectando...'
                                            : 'Reconectar videollamada'
                                    }}
                                </span>
                            </button>
                            <button
                                type="button"
                                class="btn btn-outline-secondary tlm-ctrl-btn d-inline-flex align-items-center gap-2"
                                @click="copyInviteLink"
                            >
                                <Check v-if="inviteLinkCopied" :size="16" aria-hidden="true" />
                                <Link2 v-else :size="16" aria-hidden="true" />
                                <span>
                                    {{
                                        inviteLinkCopied
                                            ? 'Enlace copiado'
                                            : 'Copiar enlace del paciente'
                                    }}
                                </span>
                            </button>
                        </div>
                    </div>
                </div>
            </Transition>

            <!-- Vista previa PiP del Médico (esquina inferior derecha, persistente y limpia) -->
            <div
                v-if="!reviewingAttachment"
                class="tlm-doc-pip position-absolute bottom-0 end-0 m-3"
            >
                <div class="tlm-doc-pip__media position-relative">
                    <video
                        v-show="hasActiveVideoTrack"
                        ref="localVideoRef"
                        autoplay
                        playsinline
                        muted
                        class="tlm-doc-pip__video"
                    />

                    <div
                        v-if="!hasActiveVideoTrack"
                        class="tlm-doc-pip__placeholder d-flex flex-column align-items-center justify-content-center gap-1 text-center"
                    >
                        <CameraOff :size="20" aria-hidden="true" />
                        <span class="clinic-text-xs">
                            {{ mediaError ? 'Sin acceso' : `Cámara apagada (${doctorInitials})` }}
                        </span>
                    </div>

                    <div
                        class="tlm-doc-pip__label position-absolute bottom-0 start-0 m-2 d-inline-flex align-items-center gap-1"
                    >
                        <MicOff v-if="isMicMuted" :size="12" aria-hidden="true" />
                        <Mic v-else :size="12" aria-hidden="true" />
                        <span class="text-truncate">Tú · {{ doctorDisplayName }}</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Alerta contextual no bloqueante de permisos -->
        <Transition name="tlm-fade">
            <div
                v-if="mediaError"
                role="alert"
                class="tlm-doc-media-alert d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2 px-3 py-2"
            >
                <div class="d-flex align-items-start gap-2 tlm-min-w-0">
                    <AlertTriangle
                        :size="18"
                        class="flex-shrink-0 mt-1"
                        aria-hidden="true"
                    />
                    <div class="tlm-min-w-0">
                        <div class="fw-semibold clinic-text-sm">
                            {{ mediaError.title }}
                        </div>
                        <div class="clinic-text-xs">
                            {{ mediaError.description }}
                        </div>
                    </div>
                </div>
                <div class="d-flex flex-wrap gap-2 flex-shrink-0">
                    <button
                        type="button"
                        class="btn btn-sm btn-outline-warning tlm-ctrl-btn d-inline-flex align-items-center gap-1"
                        @click="retryDevices(false)"
                    >
                        <RefreshCw :size="15" aria-hidden="true" />
                        <span>Reintentar</span>
                    </button>
                    <button
                        type="button"
                        class="btn btn-sm btn-outline-secondary tlm-ctrl-btn"
                        @click="dismissMediaBanner"
                    >
                        Sin cámara
                    </button>
                </div>
            </div>
        </Transition>

        <!-- Barra inferior estandarizada del médico (1 fila en escritorio) -->
        <div
            class="tlm-doc-bar d-flex flex-wrap flex-xl-nowrap align-items-center justify-content-between gap-2 px-3 py-2"
        >
            <div class="d-flex flex-wrap flex-xl-nowrap align-items-center gap-2">
                <button
                    type="button"
                    class="btn tlm-ctrl-btn d-inline-flex align-items-center gap-2"
                    :class="isMicMuted ? 'tlm-ctrl-btn--danger-soft' : 'tlm-ctrl-btn--active'"
                    :aria-pressed="isMicMuted"
                    :aria-label="isMicMuted ? 'Activar micrófono' : 'Silenciar micrófono'"
                    :title="isMicMuted ? 'Micrófono silenciado' : 'Micrófono activo'"
                    @click="toggleMic"
                >
                    <MicOff v-if="isMicMuted" :size="16" aria-hidden="true" />
                    <Mic v-else :size="16" aria-hidden="true" />
                    <span>{{ isMicMuted ? 'Silenciado' : 'Micrófono' }}</span>
                </button>

                <button
                    type="button"
                    class="btn tlm-ctrl-btn d-inline-flex align-items-center gap-2"
                    :class="isCameraOff ? 'tlm-ctrl-btn--danger-soft' : 'tlm-ctrl-btn--active'"
                    :aria-pressed="isCameraOff"
                    :aria-label="isCameraOff ? 'Encender cámara' : 'Apagar cámara'"
                    :title="isCameraOff ? 'Cámara apagada' : 'Cámara activa'"
                    @click="toggleCamera"
                >
                    <VideoOff v-if="isCameraOff" :size="16" aria-hidden="true" />
                    <Video v-else :size="16" aria-hidden="true" />
                    <span>{{ isCameraOff ? 'Sin cámara' : 'Cámara' }}</span>
                </button>

                <button
                    type="button"
                    class="btn tlm-ctrl-btn d-inline-flex align-items-center gap-2"
                    :class="isScreenSharing ? 'tlm-btn-primary' : 'btn-outline-secondary'"
                    :aria-pressed="isScreenSharing"
                    :aria-label="isScreenSharing ? 'Dejar de compartir pantalla' : 'Compartir pantalla'"
                    :title="isScreenSharing ? 'Dejar de compartir pantalla' : 'Compartir pantalla'"
                    @click="toggleScreenShare"
                >
                    <MonitorOff v-if="isScreenSharing" :size="16" aria-hidden="true" />
                    <MonitorUp v-else :size="16" aria-hidden="true" />
                    <span>
                        {{ isScreenSharing ? 'Detener' : 'Compartir' }}
                    </span>
                </button>
            </div>

            <div class="d-flex flex-wrap flex-xl-nowrap align-items-center gap-2">
                <div class="btn-group tlm-split-group" role="group" aria-label="Invitar paciente">
                    <button
                        type="button"
                        class="btn btn-outline-secondary tlm-ctrl-btn tlm-split-group__main d-inline-flex align-items-center gap-2"
                        aria-label="Copiar enlace para invitar al paciente"
                        title="Copiar enlace de invitación"
                        @click="copyInviteLink"
                    >
                        <Check v-if="inviteLinkCopied" :size="16" aria-hidden="true" />
                        <Link2 v-else :size="16" aria-hidden="true" />
                        <span>
                            {{ inviteLinkCopied ? 'Copiado' : 'Invitar' }}
                        </span>
                    </button>
                    <a
                        :href="session.invite_url"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="btn btn-outline-secondary tlm-ctrl-btn tlm-ctrl-btn--icon tlm-split-group__tail d-inline-flex align-items-center justify-content-center"
                        title="Abrir sala de paciente en nueva pestaña"
                        aria-label="Abrir sala de paciente en nueva pestaña"
                    >
                        <ExternalLink :size="16" aria-hidden="true" />
                    </a>
                </div>

                <div class="btn-group tlm-split-group" role="group" aria-label="Finalizar o reactivar consulta">
                    <button
                        type="button"
                        class="btn tlm-btn-danger tlm-ctrl-btn tlm-split-group__main d-inline-flex align-items-center gap-2"
                        aria-label="Finalizar consulta"
                        title="Finalizar consulta"
                        :disabled="
                            session.status === 'completed' ||
                            isEnding ||
                            isReopening
                        "
                        @click="endConfirmOpen = true"
                    >
                        <PhoneOff :size="16" aria-hidden="true" />
                        <span>Finalizar</span>
                    </button>

                    <DropdownMenu>
                        <DropdownMenuTrigger as-child>
                            <button
                                type="button"
                                class="btn tlm-btn-danger tlm-ctrl-btn tlm-split-group__tail tlm-btn-danger--split d-inline-flex align-items-center justify-content-center"
                                :disabled="isEnding || isReopening"
                                aria-label="Más opciones de consulta"
                            >
                                <ChevronDown :size="17" aria-hidden="true" />
                            </button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end" side="top">
                            <DropdownMenuItem
                                :disabled="isReopening || isEnding"
                                @select="recallConsultation"
                            >
                                <PhoneCall :size="15" aria-hidden="true" />
                                <span>Volver a llamar</span>
                            </DropdownMenuItem>
                            <DropdownMenuSeparator />
                            <DropdownMenuItem
                                :disabled="
                                    session.status === 'completed' ||
                                    isEnding ||
                                    isReopening
                                "
                                @select="endConfirmOpen = true"
                            >
                                <PhoneOff :size="15" aria-hidden="true" />
                                <span>Finalizar consulta</span>
                            </DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </div>
            </div>
        </div>

        <!-- Diálogo de confirmación de cierre de videoconsulta -->
        <Dialog v-model:open="endConfirmOpen">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>¿Finalizar la videoconsulta?</DialogTitle>
                    <DialogDescription>
                        Se cerrará la sala OpenVidu
                        <strong>{{ session.code }}</strong> y se desconectarán
                        cámara y micrófono. Las notas, récipes, órdenes y
                        constancias guardadas permanecerán registradas.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <DialogClose as-child>
                        <button
                            type="button"
                            class="btn btn-outline-secondary tlm-ctrl-btn"
                        >
                            Seguir en llamada
                        </button>
                    </DialogClose>
                    <button
                        type="button"
                        class="btn tlm-btn-danger tlm-ctrl-btn"
                        :disabled="isEnding"
                        @click="confirmEndConsultation"
                    >
                        {{ isEnding ? 'Finalizando...' : 'Confirmar cierre' }}
                    </button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>

<style scoped>
.tlm-doc-stage-col,
.tlm-min-w-0 {
    min-width: 0;
}

.tlm-doc-stage {
    background-color: var(--clinic-video-stage-bg);
    border-radius: var(--bs-border-radius-xl);
    border: 1px solid var(--bs-border-color);
    min-height: 22rem;
}

.tlm-doc-stage__screen,
.tlm-doc-remote-video {
    width: 100%;
    height: 100%;
    display: block;
    object-fit: cover;
}

.tlm-doc-stage__screen {
    object-fit: contain;
}

.tlm-doc-remote-pip {
    position: absolute;
    left: 0.75rem;
    bottom: 0.75rem;
    z-index: 12;
    width: 11.5rem;
    aspect-ratio: 16 / 10;
    object-fit: cover;
    border-radius: var(--bs-border-radius-lg);
    border: 1px solid var(--clinic-video-hud-border);
    box-shadow: var(--clinic-shadow-overlay);
    background-color: var(--clinic-video-surface-bg);
}

.tlm-doc-remote-pip__label {
    left: 1.15rem;
    bottom: 1.1rem;
    z-index: 13;
    max-width: 9.75rem;
    padding: 0.18rem 0.55rem;
    border-radius: 9999px;
    background-color: var(--clinic-video-hud-bg);
    color: var(--clinic-video-hud-fg);
    border: 1px solid var(--clinic-video-hud-border);
    font-size: var(--clinic-text-xs);
    font-weight: 600;
}

.tlm-doc-live-pill {
    z-index: 5;
    max-width: calc(100% - 2rem);
    padding: 0.35rem 0.85rem;
    border-radius: 9999px;
    background-color: var(--clinic-video-hud-bg);
    color: var(--clinic-video-hud-fg);
    font-size: var(--clinic-text-xs);
    font-weight: 600;
    border: 1px solid var(--clinic-video-hud-border);
}

.tlm-doc-present-banner {
    z-index: 14;
    max-width: min(26rem, calc(100% - 1.5rem));
    padding: 0.45rem 0.55rem 0.45rem 0.85rem;
    border-radius: 9999px;
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    border: 1px solid var(--bs-primary-border-subtle);
    box-shadow: var(--clinic-shadow-overlay);
}

.tlm-doc-present-banner.is-top-end {
    top: 0.75rem;
    right: 0.75rem;
}

.tlm-doc-present-banner.is-bottom-center {
    bottom: 0.75rem;
    left: 50%;
    transform: translateX(-50%);
}

.tlm-present-cta {
    border-radius: 9999px;
    background-color: var(--bs-primary);
    color: var(--clinic-primary-fg);
    border-color: var(--bs-primary);
    font-size: var(--clinic-text-xs);
    font-weight: 600;
    padding: 0.25rem 0.75rem;
}

.tlm-present-cta:hover {
    background-color: color-mix(in srgb, var(--bs-primary) 88%, var(--bs-black));
    border-color: color-mix(in srgb, var(--bs-primary) 88%, var(--bs-black));
    color: var(--clinic-primary-fg);
}

.tlm-doc-viewer {
    inset: 0;
    z-index: 10;
    background-color: var(--clinic-video-stage-bg);
}

.tlm-doc-viewer__bar {
    background-color: var(--clinic-video-hud-bg);
    border-bottom: 1px solid var(--clinic-video-hud-border);
}

.tlm-doc-viewer__title {
    color: var(--clinic-video-hud-fg);
}

.tlm-doc-viewer__live-dot {
    width: 0.55rem;
    height: 0.55rem;
    border-radius: 9999px;
    background-color: var(--bs-success);
}

.tlm-doc-viewer__hint {
    font-size: var(--clinic-text-xs);
    color: var(--clinic-video-hud-muted);
}

.tlm-viewer-btn {
    background-color: rgba(var(--bs-white-rgb), 0.12);
    color: var(--clinic-video-hud-fg);
    border: 1px solid var(--clinic-video-hud-border);
    font-weight: 600;
}

.tlm-viewer-btn:hover {
    background-color: rgba(var(--bs-white-rgb), 0.22);
    color: var(--clinic-video-hud-fg);
}

.tlm-doc-viewer__body {
    min-height: 0;
}

.tlm-doc-viewer__img {
    max-width: 100%;
    max-height: 100%;
    object-fit: contain;
    border-radius: var(--bs-border-radius);
}

.tlm-doc-viewer__frame {
    width: 100%;
    height: 100%;
    background-color: var(--clinic-surface);
}

.tlm-doc-waiting-wrap {
    z-index: 2;
    padding: 1.25rem 1.25rem clamp(7.75rem, 26%, 11.5rem);
}

.tlm-doc-waiting-card {
    background-color: var(--clinic-glass-overlay-bg);
    color: var(--bs-body-color);
    border: 1px solid var(--bs-border-color);
    border-radius: var(--bs-border-radius-xl);
    padding: clamp(1.25rem, 2.2vw, 2rem);
    max-width: 31rem;
    width: 100%;
    box-shadow: var(--clinic-shadow-overlay);
}

.tlm-doc-patient-avatar {
    width: 4.5rem;
    height: 4.5rem;
    border-radius: 9999px;
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
    border: 1px solid var(--bs-primary-border-subtle);
}

.tlm-doc-waiting-title {
    font-size: var(--clinic-text-title);
    font-weight: 600;
    letter-spacing: -0.015em;
    line-height: 1.3;
    color: var(--bs-body-color);
    text-wrap: balance;
}

.tlm-doc-waiting-subtitle {
    font-size: var(--clinic-text-sm);
    color: var(--bs-secondary-color);
}

.tlm-doc-waiting-status {
    padding: 0.35rem 0.9rem;
    border-radius: 9999px;
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    border: 1px solid var(--bs-primary-border-subtle);
    font-size: var(--clinic-text-xs);
    font-weight: 600;
}

.tlm-doc-pip {
    z-index: 6;
    width: clamp(10.5rem, 24%, 13rem);
    border-radius: var(--bs-border-radius-lg);
    overflow: hidden;
    background-color: var(--clinic-video-surface-bg);
    border: 1px solid var(--clinic-video-hud-border);
    box-shadow: var(--clinic-shadow-overlay);
}

.tlm-doc-pip__media {
    aspect-ratio: 16 / 10;
    background-color: var(--clinic-video-surface-bg);
}

.tlm-doc-pip__video {
    width: 100%;
    height: 100%;
    object-fit: cover;
    transform: scaleX(-1);
    display: block;
}

.tlm-doc-pip__placeholder {
    width: 100%;
    height: 100%;
    color: var(--clinic-video-hud-muted);
}

.tlm-doc-pip__label {
    max-width: calc(100% - 1rem);
    padding: 0.2rem 0.55rem;
    border-radius: 9999px;
    background-color: var(--clinic-video-hud-bg);
    color: var(--clinic-video-hud-fg);
    border: 1px solid var(--clinic-video-hud-border);
    font-size: var(--clinic-text-xs);
    font-weight: 600;
}

.tlm-doc-media-alert {
    background-color: var(--bs-warning-bg-subtle);
    color: var(--bs-warning-text-emphasis);
    border: 1px solid var(--bs-warning-border-subtle);
    border-radius: var(--bs-border-radius-lg);
}

.tlm-doc-bar {
    background-color: var(--clinic-glass-surface-bg);
    border: 1px solid var(--clinic-glass-surface-border);
    border-radius: var(--bs-border-radius-xl);
    box-shadow: var(--clinic-shadow-2xs);
}

.tlm-ctrl-btn {
    min-height: 2.5rem;
    padding-inline: 0.75rem;
    border-radius: var(--bs-border-radius);
    font-size: var(--clinic-text-sm);
    font-weight: 600;
    white-space: nowrap;
    transition:
        background-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        border-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        transform 120ms var(--clinic-ease-out);
}

.tlm-ctrl-btn--icon {
    padding-inline: 0.6rem;
}

.tlm-ctrl-btn:focus-visible {
    outline: none;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.tlm-ctrl-btn:active:not(:disabled) {
    transform: scale(0.98);
}

.tlm-ctrl-btn--active {
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    border-color: var(--bs-primary-border-subtle);
}

.tlm-ctrl-btn--active:hover:not(:disabled) {
    background-color: color-mix(in srgb, var(--bs-primary) 18%, transparent);
    color: var(--bs-primary-text-emphasis);
    border-color: var(--bs-primary);
}

.tlm-ctrl-btn--danger-soft {
    background-color: var(--bs-danger-bg-subtle);
    color: var(--bs-danger-text-emphasis);
    border-color: var(--bs-danger-border-subtle);
}

.tlm-ctrl-btn--danger-soft:hover:not(:disabled) {
    background-color: color-mix(in srgb, var(--bs-danger) 18%, transparent);
    color: var(--bs-danger-text-emphasis);
    border-color: var(--bs-danger);
}

.tlm-btn-primary {
    background-color: var(--bs-primary);
    border-color: var(--bs-primary);
    color: var(--clinic-primary-fg);
}

.tlm-btn-primary:hover:not(:disabled) {
    background-color: color-mix(in srgb, var(--bs-primary) 88%, var(--bs-black));
    border-color: color-mix(in srgb, var(--bs-primary) 88%, var(--bs-black));
    color: var(--clinic-primary-fg);
}

.tlm-btn-primary:disabled {
    background-color: var(--bs-secondary-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-secondary-color);
    opacity: 1;
}

.tlm-btn-danger {
    background-color: color-mix(in srgb, var(--bs-danger) 84%, var(--bs-black));
    border-color: color-mix(in srgb, var(--bs-danger) 84%, var(--bs-black));
    color: var(--bs-white);
}

.tlm-btn-danger:hover:not(:disabled) {
    background-color: color-mix(in srgb, var(--bs-danger) 74%, var(--bs-black));
    border-color: color-mix(in srgb, var(--bs-danger) 74%, var(--bs-black));
    color: var(--bs-white);
}

.tlm-btn-danger:disabled {
    background-color: var(--bs-secondary-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-secondary-color);
    opacity: 1;
}

.tlm-split-group {
    display: inline-flex;
    align-items: stretch;
    vertical-align: middle;
}

.tlm-split-group__main {
    border-top-right-radius: 0;
    border-bottom-right-radius: 0;
}

.tlm-split-group__tail {
    border-top-left-radius: 0;
    border-bottom-left-radius: 0;
    margin-left: -1px;
}

.tlm-split-group .tlm-ctrl-btn:focus-visible {
    position: relative;
    z-index: 2;
}

.tlm-split-group .tlm-ctrl-btn:active:not(:disabled) {
    transform: none;
}

.tlm-btn-danger.tlm-split-group__main {
    border-right: 0;
}

.tlm-btn-danger--split {
    margin-left: 0;
    border-left: 1px solid rgba(var(--bs-white-rgb), 0.24);
    padding-inline: 0.55rem;
}

.tlm-btn-danger--split:disabled {
    border-left-color: var(--bs-border-color);
}

.tlm-pulse-dot {
    width: 0.55rem;
    height: 0.55rem;
    border-radius: 9999px;
    flex-shrink: 0;
}

.tlm-pulse-dot--wait {
    background-color: var(--bs-warning);
    animation: tlm-doc-pulse 1.8s ease-in-out infinite;
}

.tlm-pulse-dot--live {
    background-color: var(--bs-success);
    animation: tlm-doc-pulse 1.8s ease-in-out infinite;
}

@keyframes tlm-doc-pulse {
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

.tlm-fade-enter-active,
.tlm-fade-leave-active {
    transition:
        opacity 180ms var(--clinic-ease-out),
        transform 180ms var(--clinic-ease-out);
}

.tlm-fade-enter-from,
.tlm-fade-leave-to {
    opacity: 0;
    transform: translate3d(0, 4px, 0);
}

@media (max-width: 767.98px) {
    .tlm-doc-stage {
        min-height: 20rem;
    }

    .tlm-doc-waiting-wrap {
        padding-bottom: 7rem;
    }

    .tlm-doc-pip {
        width: 9.5rem;
    }

    .tlm-doc-remote-pip {
        width: 8.5rem;
    }
}

@media (prefers-reduced-motion: reduce) {
    .tlm-ctrl-btn {
        transition: none;
    }

    .tlm-pulse-dot--wait,
    .tlm-pulse-dot--live {
        animation: none;
    }

    .tlm-fade-enter-active,
    .tlm-fade-leave-active {
        transition: none;
    }
}
</style>
