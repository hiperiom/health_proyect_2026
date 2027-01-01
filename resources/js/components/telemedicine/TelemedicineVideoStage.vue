<script setup lang="ts">
import {
    AlertTriangle,
    CameraOff,
    Check,
    ChevronDown,
    Clock,
    ExternalLink,
    Link2,
    MessageSquare,
    Mic,
    MicOff,
    MonitorOff,
    MonitorUp,
    PanelRightClose,
    PanelRightOpen,
    PhoneCall,
    PhoneOff,
    RefreshCw,
    Send,
    ShieldCheck,
    User,
    Video,
    VideoOff,
    Wifi,
    X,
} from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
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
    TelemedicineSessionDto,
} from '@/types/telemedicine';

const props = defineProps<{
    session: TelemedicineSessionDto;
    panelOpen: boolean;
}>();

const emit = defineEmits<{
    'toggle-panel': [];
    'session-ended': [payload: { status: string; ended_at: string | null }];
    'session-reopened': [
        payload: {
            status: string;
            started_at: string | null;
            ended_at: string | null;
        },
    ];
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

const chatOpen = ref(false);
const chatInput = ref('');
const chatMessages = ref<RoomChatMessage[]>([]);
const unreadChatCount = ref(0);

const isConnecting = ref(false);
const isConnected = ref(false);
const connectionMode = ref<'openvidu' | 'local_preview' | 'idle'>('idle');
const connectionDetail = ref(
    'Listo para iniciar la videoconsulta clínica con OpenVidu.',
);

const isMicMuted = ref(false);
const isCameraOff = ref(false);
const isScreenSharing = ref(false);
const pipMinimized = ref(false);

const mediaError = ref<MediaPermissionError | null>(null);
const endConfirmOpen = ref(false);
const isEnding = ref(false);
const isReopening = ref(false);

const elapsedSeconds = ref(0);
let elapsedTimer: ReturnType<typeof setInterval> | null = null;
let pendingPermissionTimer: ReturnType<typeof setTimeout> | null = null;
let mediaRequestSeq = 0;

const formattedElapsed = computed(() => {
    const mins = Math.floor(elapsedSeconds.value / 60);
    const secs = elapsedSeconds.value % 60;
    return `${String(mins).padStart(2, '0')}:${String(secs).padStart(2, '0')}`;
});

const patientInitials = computed(() => {
    const parts = props.session.patient.name.trim().split(/\s+/).filter(Boolean);
    return parts
        .map((p) => p[0])
        .join('')
        .slice(0, 2)
        .toUpperCase();
});

const doctorInitials = computed(() => {
    const parts = props.session.doctor.name.trim().split(/\s+/).filter(Boolean);
    return parts
        .map((p) => p[0])
        .join('')
        .slice(0, 2)
        .toUpperCase();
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

const hasRemoteVideoTrack = computed(() =>
    Boolean(
        remoteStream.value
            ?.getVideoTracks()
            .some((track) => track.readyState === 'live'),
    ),
);

function attachVideoStream(
    element: HTMLVideoElement | null,
    stream: MediaStream | null,
): void {
    if (!element) {
        return;
    }
    element.srcObject = stream;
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
        track.stop();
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
                'El navegador está esperando tu autorización para acceder a la cámara y al micrófono. La sala OpenVidu y el panel clínico siguen activos.',
            recoverySteps: [
                'Haz clic en "Permitir" en el aviso del navegador junto a la barra de direcciones.',
                'Si no deseas usar video en este momento, selecciona "Continuar sin cámara".',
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

async function joinOpenViduRoom(mediaOptions = { video: true, audio: true }): Promise<void> {
    if (isConnecting.value) {
        return;
    }
    isConnecting.value = true;

    // Solicitamos los medios locales en paralelo para que un aviso pendiente del navegador
    // nunca bloquee la señalización con OpenVidu ni el temporizador de la consulta.
    void initMedia(mediaOptions);

    try {
        const response = await telemedicineJsonRequest<{
            connection: OpenViduConnectionPayload;
            participant_role: string;
            session_status: string;
        }>(telemedicineTokenRoute.url({ telemedicineSession: props.session.id }), 'POST');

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
                            title: 'Participante conectado',
                            message: `${peer.name} ingresó a la sala de videollamada.`,
                        });
                    }
                },
                onRemoteStream: (stream) => {
                    remoteStream.value = stream;
                },
                onChatMessage: (message) => {
                    chatMessages.value.push(message);

                    if (!chatOpen.value) {
                        unreadChatCount.value += 1;
                    }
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
            message: 'Tu pantalla se está mostrando en el escenario principal.',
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

async function confirmEndConsultation(): Promise<void> {
    isEnding.value = true;
    try {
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
            }>(telemedicineEndRoute.url({ telemedicineSession: props.session.id }), 'POST');

            emit('session-ended', result);
        }

        endConfirmOpen.value = false;

        if (connectionMode.value === 'openvidu') {
            sessionHandle.broadcastSessionStatus('completed');
        } else {
            peerBridge?.broadcastSessionStatus('completed');
        }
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
                'Compártelo con el paciente o ábrelo en otra pestaña para iniciar la prueba.',
        });
    } catch {
        emit('notify', {
            title: 'No se pudo copiar automáticamente',
            message: url,
        });
    }
}

function sendRoomChat(): void {
    const text = chatInput.value.trim();

    if (!text) {
        return;
    }

    if (connectionMode.value === 'openvidu') {
        const msg = sessionHandle.sendChatMessage(
            text,
            props.session.doctor.name,
            'doctor',
        );

        if (msg) {
            chatMessages.value.push(msg);
            chatInput.value = '';
        }

        return;
    }

    if (!peerBridge) {
        return;
    }

    const msg = peerBridge.sendChatMessage(text);
    chatMessages.value.push(msg);
    chatInput.value = '';
}

function toggleChatDrawer(): void {
    chatOpen.value = !chatOpen.value;
    if (chatOpen.value) {
        unreadChatCount.value = 0;
    }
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
                        title: 'Participante conectado',
                        message: `${peer.name} ingresó a la sala de videollamada.`,
                    });
                }
            },
            onRemoteStream: (stream) => {
                remoteStream.value = stream;
            },
            onChatMessage: (message) => {
                chatMessages.value.push(message);
                if (!chatOpen.value) {
                    unreadChatCount.value += 1;
                }
            },
        },
    );
    peerBridge.start();
    peerBridge.setOutboundStream(screenStream.value ?? localStream.value);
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
            }>(telemedicineReopenRoute.url({ telemedicineSession: props.session.id }), 'POST');

            emit('session-reopened', result);
        }

        sessionHandle.disconnect();
        stopCallTimer();
        elapsedSeconds.value = 0;
        isConnected.value = false;
        connectionMode.value = 'idle';

        await joinOpenViduRoom({ video: true, audio: true });

        if (connectionMode.value === 'openvidu') {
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
    clearPendingPermissionTimer();
    peerBridge?.stop();
    sessionHandle.disconnect();
    stopScreenShare();
    stopStreamTracks(localStream.value);
    stopCallTimer();
});
</script>

<template>
    <section
        aria-label="Escenario de videollamada OpenVidu"
        class="clinic-tlm-stage relative flex flex-col overflow-hidden rounded-xl border border-border bg-card shadow-xs lg:min-h-[680px]"
    >
        <!-- Barra superior del escenario -->
        <div
            class="flex flex-wrap items-center justify-between gap-2 border-b border-border bg-muted/30 px-4 py-2.5 text-xs"
        >
            <div class="flex min-w-0 flex-wrap items-center gap-2">
                <span
                    class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-[11px] font-semibold"
                    :class="
                        connectionMode === 'openvidu'
                            ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300'
                            : connectionMode === 'local_preview'
                              ? 'bg-primary/12 text-primary'
                              : 'bg-muted text-muted-foreground'
                    "
                >
                    <Wifi class="size-3" />
                    {{
                        isConnecting
                            ? 'Conectando OpenVidu...'
                            : connectionMode === 'openvidu'
                              ? 'OpenVidu en vivo'
                              : connectionMode === 'local_preview'
                                ? 'Sala WebRTC lista'
                                : 'Sesión inactiva'
                    }}
                </span>

                <span
                    class="font-mono text-[11px] font-semibold text-muted-foreground tabular-nums"
                >
                    {{ session.code }}
                </span>

                <span
                    class="hidden text-muted-foreground sm:inline"
                    aria-hidden="true"
                >
                    ·
                </span>

                <span class="truncate font-medium text-foreground">
                    {{ session.patient.name }}
                </span>
            </div>

            <div class="flex shrink-0 items-center gap-2">
                <span
                    class="inline-flex items-center gap-1.5 rounded-md border border-border bg-card px-2 py-1 text-[11px] font-semibold text-foreground tabular-nums"
                >
                    <Clock class="size-3 text-primary" />
                    {{ formattedElapsed }}
                </span>

                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    class="min-h-11 sm:min-h-8 gap-1.5 bg-card text-xs"
                    :aria-label="
                        panelOpen
                            ? 'Ocultar panel clínico lateral'
                            : 'Mostrar panel clínico lateral'
                    "
                    @click="emit('toggle-panel')"
                >
                    <PanelRightClose v-if="panelOpen" class="size-3.5" />
                    <PanelRightOpen v-else class="size-3.5" />
                    <span class="d-inline d-sm-none">
                        {{ panelOpen ? 'Cerrar' : 'Panel' }}
                    </span>
                    <span class="hidden sm:inline">
                        {{ panelOpen ? 'Ocultar panel' : 'Panel clínico' }}
                    </span>
                </Button>
            </div>
        </div>

        <!-- Alerta de permisos de cámara / micrófono (no bloquea el panel clínico) -->
        <div
            v-if="mediaError"
            role="alert"
            class="border-b border-amber-500/30 bg-amber-500/10 px-4 py-3 text-xs text-foreground"
        >
            <div class="flex flex-col gap-2.5 sm:flex-row sm:items-start sm:justify-between">
                <div class="flex items-start gap-2.5">
                    <AlertTriangle
                        class="mt-0.5 size-4 shrink-0 text-amber-600 dark:text-amber-400"
                    />
                    <div class="space-y-1">
                        <p class="font-semibold text-foreground">
                            {{ mediaError.title }}
                        </p>
                        <p class="text-muted-foreground">
                            {{ mediaError.description }}
                        </p>
                        <ul
                            class="list-disc space-y-0.5 pl-4 text-[11px] text-muted-foreground"
                        >
                            <li
                                v-for="step in mediaError.recoverySteps"
                                :key="step"
                            >
                                {{ step }}
                            </li>
                        </ul>
                    </div>
                </div>

                <div class="flex shrink-0 flex-wrap items-center gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        class="min-h-11 sm:min-h-8 gap-1.5 bg-card text-xs"
                        @click="retryDevices(false)"
                    >
                        <RefreshCw class="size-3.5" />
                        Reintentar dispositivos
                    </Button>
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        class="min-h-11 sm:min-h-8 text-xs"
                        @click="dismissMediaBanner"
                    >
                        Continuar sin cámara
                    </Button>
                </div>
            </div>
        </div>

        <!-- Escenario Principal: Video del Paciente / Pantalla compartida + PiP del Médico -->
        <div
            class="video-studio-canvas relative flex flex-1 flex-col items-center justify-center overflow-hidden px-5 pt-6 pb-36 sm:p-5 sm:pb-6"
        >
            <!-- Stream de pantalla compartida cuando está activo -->
            <video
                v-show="isScreenSharing"
                ref="screenVideoRef"
                autoplay
                playsinline
                muted
                class="h-full max-h-[520px] w-full rounded-lg object-contain"
            />

            <!-- Stream de video WebRTC en vivo del paciente/invitado (desde otra pestaña o dispositivo) -->
            <video
                v-show="!isScreenSharing && hasRemoteVideoTrack"
                ref="remoteVideoRef"
                autoplay
                playsinline
                class="h-full max-h-[520px] w-full rounded-lg object-cover"
            />

            <!-- Insignia de presencia en vivo del paciente/invitado -->
            <div
                v-if="remotePeer"
                class="absolute top-4 right-4 z-20 inline-flex items-center gap-1.5 rounded-full border border-emerald-400/40 bg-emerald-500/20 px-3 py-1 text-[11px] font-semibold text-white backdrop-blur-sm"
            >
                <span class="size-2 rounded-full bg-emerald-400" />
                <span>{{ remotePeer.name }} en sala</span>
            </div>

            <!-- Vista principal del paciente (stream remoto o sala clínica de espera) -->
            <div
                v-show="!isScreenSharing && !hasRemoteVideoTrack"
                class="flex max-w-md flex-col items-center text-center"
            >
                <div
                    class="flex size-24 items-center justify-center rounded-full border bg-white/10 text-2xl font-bold text-white shadow-sm"
                    :class="
                        remotePeer
                            ? 'border-emerald-400/70 ring-4 ring-emerald-400/20'
                            : 'border-white/15'
                    "
                >
                    {{ patientInitials }}
                </div>

                <h2 class="mt-4 text-lg font-semibold text-white">
                    {{ remotePeer ? remotePeer.name : session.patient.name }}
                </h2>

                <p class="mt-1 text-xs text-white/75">
                    {{ session.specialty_name }} · {{ session.reason }}
                </p>

                <div
                    class="mt-4 inline-flex items-center gap-1.5 rounded-full border border-white/15 bg-white/10 px-3 py-1 text-[11px] font-medium text-white/90"
                >
                    <ShieldCheck class="size-3.5 text-emerald-400" />
                    <span>
                        {{
                            remotePeer
                                ? `Conectado en tiempo real con ${remotePeer.name}`
                                : `Sala cifrada OpenVidu · ${session.openvidu_session_id}`
                        }}
                    </span>
                </div>

                <p class="mt-2.5 max-w-sm text-[11px] leading-relaxed text-white/65">
                    {{ connectionDetail }}
                </p>

                <Button
                    v-if="!isConnected && session.status !== 'completed'"
                    type="button"
                    size="sm"
                    class="mt-4 gap-1.5"
                    :disabled="isConnecting"
                    @click="joinOpenViduRoom({ video: true, audio: true })"
                >
                    <Video class="size-4" />
                    {{
                        isConnecting
                            ? 'Conectando...'
                            : 'Reconectar videollamada'
                    }}
                </Button>
            </div>

            <!-- Insignia superior izquierda cuando comparte pantalla -->
            <div
                v-if="isScreenSharing"
                class="absolute top-4 left-4 inline-flex items-center gap-1.5 rounded-full bg-primary px-3 py-1 text-xs font-semibold text-primary-foreground shadow-sm"
            >
                <MonitorUp class="size-3.5" />
                Compartiendo pantalla
            </div>

            <!-- Cajón de chat en vivo entre pestañas (Médico <-> Paciente/Invitado) -->
            <div
                v-if="chatOpen"
                class="absolute bottom-3 left-3 z-30 flex w-72 max-w-[calc(100%-1.5rem)] flex-col overflow-hidden rounded-xl border border-border bg-card shadow-xl sm:bottom-4 sm:left-4"
            >
                <div
                    class="flex items-center justify-between border-b border-border bg-muted/40 px-3 py-2 text-xs font-semibold text-foreground"
                >
                    <span class="inline-flex items-center gap-1.5">
                        <MessageSquare class="size-3.5 text-primary" />
                        Chat de la videollamada
                    </span>
                    <button
                        type="button"
                        class="inline-flex min-h-10 min-w-10 items-center justify-center rounded p-1 text-muted-foreground hover:bg-muted hover:text-foreground sm:min-h-0 sm:min-w-0 sm:p-0.5"
                        aria-label="Cerrar chat de videollamada"
                        @click="chatOpen = false"
                    >
                        <X class="size-3.5" />
                    </button>
                </div>

                <div class="max-h-44 space-y-2 overflow-y-auto p-3 text-xs">
                    <p
                        v-if="chatMessages.length === 0"
                        class="text-center text-[11px] text-muted-foreground"
                    >
                        Envía un mensaje de prueba al paciente conectado en la
                        otra pestaña.
                    </p>
                    <div
                        v-for="msg in chatMessages"
                        :key="msg.id"
                        class="flex flex-col"
                        :class="
                            msg.senderRole === 'doctor'
                                ? 'items-end'
                                : 'items-start'
                        "
                    >
                        <div
                            class="max-w-[85%] rounded-lg px-2.5 py-1.5"
                            :class="
                                msg.senderRole === 'doctor'
                                    ? 'bg-primary text-primary-foreground'
                                    : 'bg-muted text-foreground'
                            "
                        >
                            <p class="text-[10px] font-semibold opacity-80">
                                {{ msg.senderName }} · {{ msg.sentAt }}
                            </p>
                            <p class="mt-0.5 leading-snug">{{ msg.text }}</p>
                        </div>
                    </div>
                </div>

                <form
                    class="flex items-center gap-1.5 border-t border-border p-2"
                    @submit.prevent="sendRoomChat"
                >
                    <input
                        id="tlm-doctor-chat-input"
                        name="doctor_chat_message"
                        v-model="chatInput"
                        type="text"
                        placeholder="Escribir al paciente..."
                        class="min-h-11 flex-1 rounded-md border border-border bg-background px-2.5 text-base text-foreground focus:border-primary focus:outline-none sm:min-h-8 sm:text-xs"
                    />
                    <Button
                        type="submit"
                        size="icon"
                        class="size-11 shrink-0 sm:size-8"
                        aria-label="Enviar mensaje al paciente"
                    >
                        <Send class="size-3.5" />
                    </Button>
                </form>
            </div>

            <!-- Picture-in-Picture (PiP) flotante del Médico -->
            <div
                class="absolute right-3 bottom-3 z-20 overflow-hidden rounded-xl border border-white/20 bg-card/95 shadow-lg transition-transform duration-200 sm:right-4 sm:bottom-4"
                :class="pipMinimized ? 'w-32 sm:w-36' : 'w-36 sm:w-56'"
            >
                <div
                    class="relative aspect-video w-full overflow-hidden bg-muted/80"
                    v-show="!pipMinimized"
                >
                    <video
                        v-show="hasActiveVideoTrack"
                        ref="localVideoRef"
                        autoplay
                        playsinline
                        muted
                        class="size-full -scale-x-100 object-cover"
                    />

                    <div
                        v-show="!hasActiveVideoTrack"
                        class="flex size-full flex-col items-center justify-center gap-1.5 bg-muted px-2 text-center"
                    >
                        <div
                            class="flex size-10 items-center justify-center rounded-full bg-primary/15 text-xs font-bold text-primary"
                        >
                            <CameraOff v-if="mediaError" class="size-4" />
                            <span v-else>{{ doctorInitials }}</span>
                        </div>
                        <span class="text-[10px] font-medium text-muted-foreground">
                            {{
                                mediaError
                                    ? 'Sin cámara local'
                                    : 'Cámara apagada'
                            }}
                        </span>
                    </div>
                </div>

                <div
                    class="flex items-center justify-between gap-2 bg-card px-2.5 py-1.5 text-[11px]"
                >
                    <span
                        class="inline-flex min-w-0 items-center gap-1.5 truncate font-medium text-foreground"
                    >
                        <User class="size-3 shrink-0 text-primary" />
                        <span class="truncate">{{ session.doctor.name }}</span>
                    </span>

                    <div class="flex shrink-0 items-center gap-1">
                        <MicOff
                            v-if="isMicMuted"
                            class="size-3 text-rose-500"
                            aria-label="Micrófono silenciado"
                        />
                        <button
                            type="button"
                            class="rounded px-1 text-[10px] font-semibold text-muted-foreground hover:bg-muted hover:text-foreground"
                            :aria-label="
                                pipMinimized
                                    ? 'Expandir vista previa del médico'
                                    : 'Minimizar vista previa del médico'
                            "
                            @click="pipMinimized = !pipMinimized"
                        >
                            {{ pipMinimized ? 'Ver' : 'Ocultar' }}
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Barra inferior de controles personalizados de videollamada -->
        <div
            class="clinic-tlm-controls-bar flex flex-wrap items-center justify-center gap-2 border-t border-border bg-card px-4 py-3 sm:justify-between"
        >
            <div class="hidden text-xs text-muted-foreground sm:block">
                <span>Participante: </span>
                <strong class="font-semibold text-foreground">
                    {{ session.doctor.name }}
                </strong>
            </div>

            <div class="flex flex-wrap items-center justify-center gap-2">
                <Button
                    type="button"
                    :variant="isMicMuted ? 'destructive' : 'outline'"
                    size="sm"
                    class="min-h-11 min-w-11 gap-1.5 px-3.5 text-xs sm:min-h-10 sm:min-w-0"
                    :aria-pressed="isMicMuted"
                    :aria-label="
                        isMicMuted
                            ? 'Activar micrófono'
                            : 'Silenciar micrófono'
                    "
                    @click="toggleMic"
                >
                    <MicOff v-if="isMicMuted" class="size-4" />
                    <Mic v-else class="size-4" />
                    <span class="hidden sm:inline">
                        {{ isMicMuted ? 'Activar mic' : 'Silenciar' }}
                    </span>
                </Button>

                <Button
                    type="button"
                    :variant="isCameraOff ? 'destructive' : 'outline'"
                    size="sm"
                    class="min-h-11 min-w-11 gap-1.5 px-3.5 text-xs sm:min-h-10 sm:min-w-0"
                    :aria-pressed="isCameraOff"
                    :aria-label="
                        isCameraOff ? 'Encender cámara' : 'Apagar cámara'
                    "
                    @click="toggleCamera"
                >
                    <VideoOff v-if="isCameraOff" class="size-4" />
                    <Video v-else class="size-4" />
                    <span class="hidden sm:inline">
                        {{ isCameraOff ? 'Encender cam' : 'Cámara' }}
                    </span>
                </Button>

                <Button
                    type="button"
                    :variant="isScreenSharing ? 'default' : 'outline'"
                    size="sm"
                    class="min-h-11 min-w-11 gap-1.5 px-3.5 text-xs sm:min-h-10 sm:min-w-0"
                    :aria-pressed="isScreenSharing"
                    :aria-label="
                        isScreenSharing
                            ? 'Detener pantalla compartida'
                            : 'Compartir pantalla'
                    "
                    @click="toggleScreenShare"
                >
                    <MonitorOff v-if="isScreenSharing" class="size-4" />
                    <MonitorUp v-else class="size-4" />
                    <span class="hidden sm:inline">
                        {{
                            isScreenSharing
                                ? 'Dejar de compartir'
                                : 'Compartir pantalla'
                        }}
                    </span>
                </Button>

                <!-- Chat en sala -->
                <Button
                    type="button"
                    :variant="chatOpen ? 'default' : 'outline'"
                    size="sm"
                    class="relative min-h-11 min-w-11 gap-1.5 px-3 text-xs sm:min-h-10 sm:min-w-0"
                    aria-label="Abrir chat con paciente"
                    @click="toggleChatDrawer"
                >
                    <MessageSquare class="size-4" />
                    <span class="hidden xl:inline">Chat</span>
                    <span
                        v-if="unreadChatCount > 0"
                        class="inline-flex size-4 items-center justify-center rounded-full bg-destructive text-[10px] font-bold text-white tabular-nums"
                    >
                        {{ unreadChatCount }}
                    </span>
                </Button>

                <!-- Enlace compartible para paciente / invitado + abrir segunda pestaña -->
                <div class="inline-flex items-stretch">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        class="min-h-11 min-w-11 gap-1.5 rounded-r-none px-3 text-xs sm:min-h-10 sm:min-w-0"
                        aria-label="Copiar enlace de invitación para paciente o invitado"
                        @click="copyInviteLink"
                    >
                        <Check
                            v-if="inviteLinkCopied"
                            class="size-4 text-emerald-600 dark:text-emerald-400"
                        />
                        <Link2 v-else class="size-4 text-primary" />
                        <span class="hidden sm:inline">
                            {{
                                inviteLinkCopied
                                    ? 'Enlace copiado'
                                    : 'Invitar paciente'
                            }}
                        </span>
                    </Button>

                    <Button
                        as-child
                        variant="outline"
                        size="sm"
                        class="min-h-11 min-w-11 rounded-l-none border-l-0 px-2.5 text-xs sm:min-h-10 sm:min-w-0"
                    >
                        <a
                            :href="session.invite_url"
                            target="_blank"
                            rel="noopener noreferrer"
                            title="Abrir sala de paciente en nueva pestaña"
                            aria-label="Abrir sala de paciente en nueva pestaña"
                        >
                            <ExternalLink class="size-4 text-primary" />
                        </a>
                    </Button>
                </div>

                <div class="inline-flex items-stretch">
                    <Button
                        type="button"
                        variant="destructive"
                        size="sm"
                        class="min-h-11 gap-1.5 rounded-r-none px-4 text-xs sm:min-h-10"
                        :disabled="
                            session.status === 'completed' ||
                            isEnding ||
                            isReopening
                        "
                        @click="endConfirmOpen = true"
                    >
                        <PhoneOff class="size-4" />
                        <span>Finalizar consulta</span>
                    </Button>

                    <DropdownMenu>
                        <DropdownMenuTrigger as-child>
                            <Button
                                type="button"
                                variant="destructive"
                                size="sm"
                                class="min-h-11 min-w-11 rounded-l-none border-l border-white/20 px-2.5 text-xs sm:min-h-10 sm:min-w-0"
                                :disabled="isEnding || isReopening"
                                aria-label="Más opciones de consulta"
                            >
                                <ChevronDown class="size-4" />
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent
                            align="end"
                            side="top"
                            class="w-60"
                        >
                            <DropdownMenuItem
                                class="cursor-pointer items-start gap-2.5 py-2 text-xs"
                                :disabled="isReopening || isEnding"
                                @select="recallConsultation"
                            >
                                <PhoneCall
                                    class="mt-0.5 size-4 shrink-0 text-primary"
                                />
                                <div class="flex flex-col gap-0.5">
                                    <span class="font-medium text-foreground">
                                        Volver a llamar
                                    </span>
                                    <span
                                        class="text-[11px] text-muted-foreground"
                                    >
                                        Reactiva la consulta y reconecta la
                                        sala
                                    </span>
                                </div>
                            </DropdownMenuItem>

                            <DropdownMenuSeparator />

                            <DropdownMenuItem
                                class="cursor-pointer gap-2.5 text-xs text-destructive focus:text-destructive"
                                :disabled="
                                    session.status === 'completed' ||
                                    isEnding ||
                                    isReopening
                                "
                                @select="endConfirmOpen = true"
                            >
                                <PhoneOff class="size-4 shrink-0" />
                                <span>Finalizar consulta</span>
                            </DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </div>
            </div>
        </div>

        <!-- Confirmación de cierre de videoconsulta -->
        <Dialog v-model:open="endConfirmOpen">
            <DialogContent class="sm:max-w-[420px]">
                <DialogHeader>
                    <DialogTitle class="text-base font-semibold">
                        ¿Finalizar la videoconsulta?
                    </DialogTitle>
                    <DialogDescription class="text-xs text-muted-foreground">
                        Se cerrará la sala OpenVidu
                        <strong>{{ session.code }}</strong> y se desconectarán
                        cámara y micrófono. Las notas, récipes, órdenes y
                        constancias guardadas permanecerán registradas.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter class="pt-2">
                    <DialogClose as-child>
                        <Button type="button" variant="outline">
                            Seguir en llamada
                        </Button>
                    </DialogClose>
                    <Button
                        type="button"
                        variant="destructive"
                        :disabled="isEnding"
                        @click="confirmEndConsultation"
                    >
                        {{
                            isEnding ? 'Finalizando...' : 'Confirmar cierre'
                        }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </section>
</template>

<style scoped>
.video-studio-canvas {
    background: linear-gradient(
        155deg,
        hsl(220 35% 13%) 0%,
        hsl(214 38% 10%) 60%,
        hsl(188 38% 13%) 100%
    );
}
</style>
