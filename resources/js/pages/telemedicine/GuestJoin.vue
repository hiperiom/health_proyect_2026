<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    AlertTriangle,
    ArrowLeft,
    CameraOff,
    Clock,
    MessageSquare,
    Mic,
    MicOff,
    PhoneOff,
    RefreshCw,
    Send,
    ShieldCheck,
    Stethoscope,
    User,
    Video,
    VideoOff,
    Wifi,
    X,
} from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useAppName } from '@/composables/useAppName';
import {
    classifyMediaError,
    LocalRoomPeerBridge,
    OpenViduSessionHandle,
    requestLocalMediaStream,
    telemedicineJsonRequest,
} from '@/lib/openviduClient';
import { token as guestTokenRoute } from '@/routes/telemedicine/guest';
import type {
    MediaPermissionError,
    OpenViduConnectionPayload,
    RemotePeerPresence,
    RoomChatMessage,
    TelemedicineGuestSessionDto,
} from '@/types/telemedicine';

const { appName } = useAppName();

const props = defineProps<{
    session: TelemedicineGuestSessionDto;
    openviduConfigured: boolean;
    returnUrl?: string | null;
}>();

const guestName = ref(props.session.default_guest_name || 'Paciente Invitado');
const sessionStatus = ref(props.session.status);

const hasJoined = ref(false);
const isConnecting = ref(false);
const isConnected = ref(false);
const connectionMode = ref<'openvidu' | 'local_preview' | 'idle'>('idle');
const connectionDetail = ref(
    'Ingresa tu nombre y únete a la sala segura de teleconsulta.',
);

const localVideoRef = ref<HTMLVideoElement | null>(null);
const remoteVideoRef = ref<HTMLVideoElement | null>(null);
const localStream = ref<MediaStream | null>(null);
const remoteStream = ref<MediaStream | null>(null);
const remoteDoctor = ref<RemotePeerPresence | null>(null);

const isMicMuted = ref(false);
const isCameraOff = ref(false);
const pipMinimized = ref(false);
const mediaError = ref<MediaPermissionError | null>(null);

const chatOpen = ref(false);
const chatInput = ref('');
const chatMessages = ref<RoomChatMessage[]>([]);
const unreadChatCount = ref(0);

const elapsedSeconds = ref(0);
let elapsedTimer: ReturnType<typeof setInterval> | null = null;
let pendingPermissionTimer: ReturnType<typeof setTimeout> | null = null;
let mediaRequestSeq = 0;

const sessionHandle = new OpenViduSessionHandle();
let peerBridge: LocalRoomPeerBridge | null = null;

const formattedElapsed = computed(() => {
    const mins = Math.floor(elapsedSeconds.value / 60);
    const secs = elapsedSeconds.value % 60;
    return `${String(mins).padStart(2, '0')}:${String(secs).padStart(2, '0')}`;
});

const doctorInitials = computed(() => {
    const cleaned = props.session.doctor_name
        .replace(/^(Dr\.|Dra\.)\s+/i, '')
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

const guestInitials = computed(() => {
    return (
        guestName.value
            .trim()
            .split(/\s+/)
            .filter(Boolean)
            .map((p) => p[0])
            .join('')
            .slice(0, 2)
            .toUpperCase() || 'PX'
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
        (remoteDoctor.value === null || remoteDoctor.value.hasVideo) &&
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
    if (stream) {
        void element.play().catch(() => {});
    }
}

watch([localVideoRef, localStream], ([el, stream]) => {
    attachVideoStream(el, stream);

    if (connectionMode.value === 'openvidu') {
        void sessionHandle.syncOutboundStream(stream);
    } else {
        peerBridge?.setOutboundStream(stream);
    }
});

watch([remoteVideoRef, remoteStream], ([el, stream]) => {
    attachVideoStream(el, stream);
});

watch([isCameraOff, isMicMuted, localStream, guestName], () => {
    peerBridge?.updateSelf({
        name: guestName.value.trim() || 'Paciente Invitado',
        hasVideo: hasActiveVideoTrack.value,
        hasAudio:
            !isMicMuted.value &&
            Boolean(localStream.value?.getAudioTracks().length),
        isScreenSharing: false,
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

function clearPendingPermissionTimer(): void {
    if (pendingPermissionTimer) {
        clearTimeout(pendingPermissionTimer);
        pendingPermissionTimer = null;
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

function dismissMediaBanner(): void {
    mediaRequestSeq += 1;
    clearPendingPermissionTimer();
    mediaError.value = null;
    isCameraOff.value = true;
    isMicMuted.value = true;
}

async function initLocalMedia(options: {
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
                'Acepta la solicitud en la barra del navegador o continúa sin cámara para conectarte a la consulta.',
            recoverySteps: [
                'Haz clic en "Permitir" en el aviso de cámara y micrófono del navegador.',
                'Si estás probando sin cámara, selecciona "Continuar sin cámara".',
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

function startPeerBridge(): void {
    peerBridge?.stop();
    peerBridge = new LocalRoomPeerBridge(
        props.session.openvidu_session_id,
        'guest',
        guestName.value.trim() || 'Paciente Invitado',
        {
            onPeerChange: (peer) => {
                remoteDoctor.value = peer;
            },
            onRemoteStream: (stream) => {
                remoteStream.value = stream;
            },
            onSessionStatus: (status) => {
                sessionStatus.value = status;
                if (status === 'completed') {
                    leaveCall(false);
                    connectionDetail.value =
                        'El médico ha finalizado la teleconsulta.';
                } else if (status === 'active') {
                    connectionDetail.value =
                        'El médico reactivó la consulta. Puedes volver a unirte.';
                }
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
}

async function joinCall(withMedia: boolean): Promise<void> {
    if (isConnecting.value || sessionStatus.value === 'completed') {
        return;
    }

    isConnecting.value = true;
    hasJoined.value = true;

    if (withMedia) {
        void initLocalMedia({ video: true, audio: true });
    } else {
        dismissMediaBanner();
    }

    try {
        const response = await telemedicineJsonRequest<{
            connection: OpenViduConnectionPayload;
            guest_name: string;
            session_status: 'scheduled' | 'active' | 'completed';
        }>(guestTokenRoute.url(props.session.invite_token), 'POST', {
            guest_name: guestName.value.trim(),
        });

        sessionStatus.value = response.session_status;

        const usedOpenVidu = await sessionHandle.connect(
            response.connection,
            {
                role: 'guest',
                name: guestName.value.trim() || 'Paciente Invitado',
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
                        peerBridge?.setOutboundStream(localStream.value);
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
                onSessionStatus: (status) => {
                    sessionStatus.value = status;

                    if (status === 'completed') {
                        leaveCall(false);
                        connectionDetail.value =
                            'El médico ha finalizado la teleconsulta.';
                    } else if (status === 'active') {
                        connectionDetail.value =
                            'El médico reactivó la consulta. Puedes volver a unirte.';
                    }
                },
                onChatMessage: (message) => {
                    chatMessages.value.push(message);

                    if (!chatOpen.value) {
                        unreadChatCount.value += 1;
                    }
                },
            },
            localStream.value,
        );

        if (usedOpenVidu) {
            void sessionHandle.syncOutboundStream(localStream.value);
        }

        startCallTimer();
    } catch (error) {
        connectionDetail.value =
            error instanceof Error
                ? error.message
                : 'No se pudo conectar a la sala de teleconsulta.';
        isConnected.value = false;
    } finally {
        isConnecting.value = false;
    }
}

function toggleMic(): void {
    if (!localStream.value || localStream.value.getAudioTracks().length === 0) {
        void initLocalMedia({ video: false, audio: true });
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
        void initLocalMedia({ video: true, audio: true });
        return;
    }
    const nextOff = !isCameraOff.value;
    for (const track of localStream.value.getVideoTracks()) {
        track.enabled = !nextOff;
    }
    isCameraOff.value = nextOff;

    if (connectionMode.value === 'openvidu') {
        sessionHandle.setVideoEnabled(!nextOff);
    }
}

function leaveCall(resetJoined = true): void {
    clearPendingPermissionTimer();
    sessionHandle.disconnect();
    stopStreamTracks(localStream.value);
    localStream.value = null;
    stopCallTimer();
    isConnected.value = false;
    connectionMode.value = 'idle';

    if (resetJoined) {
        peerBridge?.stop();
        hasJoined.value = false;
        elapsedSeconds.value = 0;
        connectionDetail.value = 'Has salido de la videollamada.';
    }
}

function sendChat(): void {
    const text = chatInput.value.trim();

    if (!text) {
        return;
    }

    if (connectionMode.value === 'openvidu') {
        const msg = sessionHandle.sendChatMessage(
            text,
            guestName.value.trim() || 'Paciente Invitado',
            'guest',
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

function toggleChat(): void {
    chatOpen.value = !chatOpen.value;
    if (chatOpen.value) {
        unreadChatCount.value = 0;
    }
}

onMounted(() => {
    // Listen for live doctor presence and consultation reactivation even before clicking "Unirse"
    startPeerBridge();
});

onBeforeUnmount(() => {
    clearPendingPermissionTimer();
    peerBridge?.stop();
    sessionHandle.disconnect();
    stopStreamTracks(localStream.value);
    stopCallTimer();
});
</script>

<template>
    <div
        class="flex min-h-screen flex-col bg-background text-foreground antialiased"
    >
        <Head :title="`Teleconsulta ${session.code} · Sala Paciente`" />

        <!-- Cabecera limpia de sala de paciente/invitado -->
        <header
            class="border-b border-border bg-card px-4 py-3 sm:px-6"
        >
            <div
                class="mx-auto flex max-w-5xl flex-wrap items-center justify-between gap-3"
            >
                <div class="flex items-center gap-3">
                    <div
                        class="flex size-9 items-center justify-center rounded-xl bg-primary text-primary-foreground shadow-xs"
                    >
                        <Stethoscope class="size-5" />
                    </div>
                    <div>
                        <p class="text-sm font-bold text-foreground">
                            {{ appName }} · Sala de Teleconsulta
                        </p>
                        <p class="text-xs text-muted-foreground">
                            {{ session.specialty_name }} ·
                            {{ session.doctor_name }}
                        </p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <Button
                        v-if="returnUrl"
                        as-child
                        variant="outline"
                        size="sm"
                        class="gap-1.5 text-xs"
                    >
                        <Link :href="returnUrl" @click="leaveCall(false)">
                            <ArrowLeft class="size-3.5" />
                            Volver al tablero
                        </Link>
                    </Button>
                    <Badge variant="outline" class="font-mono text-xs">
                        {{ session.code }}
                    </Badge>
                    <Badge
                        :variant="
                            sessionStatus === 'completed'
                                ? 'secondary'
                                : remoteDoctor
                                  ? 'default'
                                  : 'outline'
                        "
                        class="gap-1.5 text-xs"
                    >
                        <span
                            v-if="remoteDoctor && sessionStatus !== 'completed'"
                            class="size-2 rounded-full bg-emerald-300"
                        />
                        {{
                            sessionStatus === 'completed'
                                ? 'Consulta finalizada'
                                : remoteDoctor
                                  ? 'Médico conectado'
                                  : 'Esperando al médico'
                        }}
                    </Badge>
                </div>
            </div>
        </header>

        <!-- Cuerpo principal -->
        <main class="mx-auto flex w-full max-w-5xl flex-1 flex-col p-4 sm:p-6">
            <!-- ESTADO 1: PRE-INGRESO / SALA DE ESPERA -->
            <section
                v-if="!hasJoined"
                class="m-auto w-full max-w-lg rounded-2xl border border-border bg-card p-6 shadow-sm sm:p-8"
            >
                <div class="flex flex-col items-center text-center">
                    <div
                        class="flex size-16 items-center justify-center rounded-2xl bg-primary/12 text-primary"
                    >
                        <Video class="size-8" />
                    </div>

                    <h1 class="mt-4 text-xl font-bold text-foreground">
                        {{
                            sessionStatus === 'completed'
                                ? 'Esta teleconsulta ha finalizado'
                                : 'Unirse a la videoconsulta'
                        }}
                    </h1>

                    <p class="mt-1.5 text-xs leading-relaxed text-muted-foreground">
                        {{
                            sessionStatus === 'completed'
                                ? 'La sesión médica fue cerrada. Si el doctor vuelve a llamarte, esta pantalla se reactivará automáticamente.'
                                : `Consulta con ${session.doctor_name} (${session.specialty_name}).`
                        }}
                    </p>

                    <div
                        class="mt-4 inline-flex items-center gap-2 rounded-full border border-border bg-muted/40 px-3 py-1 text-[11px] font-medium text-foreground"
                    >
                        <ShieldCheck class="size-3.5 text-primary" />
                        <span>
                            {{
                                remoteDoctor
                                    ? `${remoteDoctor.name} ya está en la sala`
                                    : `Sala cifrada · ${session.openvidu_session_id}`
                            }}
                        </span>
                    </div>
                </div>

                <form
                    v-if="sessionStatus !== 'completed'"
                    class="mt-6 space-y-4"
                    @submit.prevent="joinCall(true)"
                >
                    <div class="space-y-1.5">
                        <Label for="guest-display-name" class="text-xs">
                            Tu nombre en la videollamada
                        </Label>
                        <Input
                            id="guest-display-name"
                            name="guest_name"
                            v-model="guestName"
                            placeholder="Ej. María Pérez"
                            required
                        />
                    </div>

                    <div class="flex flex-col gap-2.5 sm:flex-row">
                        <Button
                            type="submit"
                            class="h-11 flex-1 gap-2 text-sm font-semibold"
                            :disabled="isConnecting"
                        >
                            <Video class="size-4" />
                            <span>Unirse a la videollamada</span>
                        </Button>

                        <Button
                            type="button"
                            variant="outline"
                            class="h-11 gap-2 text-xs"
                            :disabled="isConnecting"
                            @click="joinCall(false)"
                        >
                            <CameraOff class="size-4" />
                            <span>Entrar sin cámara</span>
                        </Button>
                    </div>
                </form>
            </section>

            <!-- ESTADO 2: VIDEOLLAMADA ACTIVA DEL PACIENTE / INVITADO -->
            <section
                v-else
                aria-label="Sala de videollamada del paciente"
                class="clinic-tlm-stage relative flex flex-1 flex-col overflow-hidden rounded-2xl border border-border bg-card shadow-sm"
            >
                <!-- Barra superior de la sala -->
                <div
                    class="flex flex-wrap items-center justify-between gap-2 border-b border-border bg-muted/30 px-4 py-2.5 text-xs"
                >
                    <div class="flex flex-wrap items-center gap-2">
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
                                    ? 'Conectando...'
                                    : connectionMode === 'openvidu'
                                      ? 'OpenVidu en vivo'
                                      : 'Sala WebRTC lista'
                            }}
                        </span>

                        <span class="font-medium text-foreground">
                            {{ session.doctor_name }}
                        </span>
                    </div>

                    <div class="flex items-center gap-2">
                        <span
                            class="inline-flex items-center gap-1 rounded-md border border-border bg-card px-2 py-1 text-[11px] font-semibold text-foreground tabular-nums"
                        >
                            <Clock class="size-3 text-primary" />
                            {{ formattedElapsed }}
                        </span>
                    </div>
                </div>

                <!-- Alerta accionable de permisos -->
                <div
                    v-if="mediaError"
                    role="alert"
                    class="border-b border-amber-500/30 bg-amber-500/10 px-4 py-3 text-xs text-foreground"
                >
                    <div
                        class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between"
                    >
                        <div class="flex items-start gap-2">
                            <AlertTriangle
                                class="mt-0.5 size-4 shrink-0 text-amber-600 dark:text-amber-400"
                            />
                            <div>
                                <p class="font-semibold">{{ mediaError.title }}</p>
                                <p class="text-muted-foreground">
                                    {{ mediaError.description }}
                                </p>
                            </div>
                        </div>
                        <div class="flex shrink-0 flex-wrap items-center gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                class="min-h-11 sm:min-h-8 gap-1.5 bg-card text-xs"
                                @click="initLocalMedia({ video: true, audio: true })"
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

                <!-- Escenario principal: Médico + PiP del Paciente -->
                <div
                    class="video-studio-canvas relative flex flex-1 flex-col items-center justify-center overflow-hidden px-5 pt-6 pb-36 sm:p-6"
                >
                    <!-- Video remoto real del Médico (cámara o pantalla compartida) -->
                    <video
                        v-show="hasRemoteVideoTrack"
                        ref="remoteVideoRef"
                        autoplay
                        playsinline
                        class="h-full max-h-[540px] w-full rounded-lg object-contain"
                    />

                    <!-- Insignia de presencia del médico -->
                    <div
                        v-if="remoteDoctor"
                        class="absolute top-4 right-4 z-20 inline-flex items-center gap-1.5 rounded-full border border-emerald-400/40 bg-emerald-500/20 px-3 py-1 text-[11px] font-semibold text-white backdrop-blur-sm"
                    >
                        <span class="size-2 rounded-full bg-emerald-400" />
                        <span>{{ remoteDoctor.name }} en línea</span>
                    </div>

                    <!-- Vista clínica cuando no hay track de video del médico aún -->
                    <div
                        v-show="!hasRemoteVideoTrack"
                        class="flex max-w-md flex-col items-center text-center"
                    >
                        <div
                            class="flex size-24 items-center justify-center rounded-full border bg-white/10 text-2xl font-bold text-white shadow-sm"
                            :class="
                                remoteDoctor
                                    ? 'border-emerald-400/70 ring-4 ring-emerald-400/20'
                                    : 'border-white/15'
                            "
                        >
                            {{ doctorInitials }}
                        </div>

                        <h1 class="mt-4 text-lg font-semibold text-white">
                            {{
                                remoteDoctor
                                    ? remoteDoctor.name
                                    : session.doctor_name
                            }}
                        </h1>

                        <p class="mt-1 text-xs text-white/75">
                            {{ session.specialty_name }} · {{ session.code }}
                        </p>

                        <div
                            class="mt-4 inline-flex items-center gap-1.5 rounded-full border border-white/15 bg-white/10 px-3 py-1 text-[11px] font-medium text-white/90"
                        >
                            <ShieldCheck class="size-3.5 text-emerald-400" />
                            <span>
                                {{
                                    remoteDoctor
                                        ? 'Conectado en tiempo real con tu médico'
                                        : 'Esperando a que el médico se conecte...'
                                }}
                            </span>
                        </div>

                        <p
                            class="mt-2.5 max-w-sm text-[11px] leading-relaxed text-white/65"
                        >
                            {{ connectionDetail }}
                        </p>
                    </div>

                    <!-- Cajón de chat en vivo con el médico -->
                    <div
                        v-if="chatOpen"
                        class="absolute bottom-3 left-3 z-30 flex w-72 max-w-[calc(100%-1.5rem)] flex-col overflow-hidden rounded-xl border border-border bg-card shadow-xl sm:bottom-4 sm:left-4"
                    >
                        <div
                            class="flex items-center justify-between border-b border-border bg-muted/40 px-3 py-2 text-xs font-semibold text-foreground"
                        >
                            <span class="inline-flex items-center gap-1.5">
                                <MessageSquare class="size-3.5 text-primary" />
                                Chat con el médico
                            </span>
                            <button
                                type="button"
                                class="inline-flex min-h-10 min-w-10 items-center justify-center rounded p-1 text-muted-foreground hover:bg-muted hover:text-foreground sm:min-h-0 sm:min-w-0 sm:p-0.5"
                                aria-label="Cerrar chat"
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
                                Escribe un mensaje para verificar la conexión en
                                vivo con el médico.
                            </p>
                            <div
                                v-for="msg in chatMessages"
                                :key="msg.id"
                                class="flex flex-col"
                                :class="
                                    msg.senderRole === 'guest'
                                        ? 'items-end'
                                        : 'items-start'
                                "
                            >
                                <div
                                    class="max-w-[85%] rounded-lg px-2.5 py-1.5"
                                    :class="
                                        msg.senderRole === 'guest'
                                            ? 'bg-primary text-primary-foreground'
                                            : 'bg-muted text-foreground'
                                    "
                                >
                                    <p class="text-[10px] font-semibold opacity-80">
                                        {{ msg.senderName }} · {{ msg.sentAt }}
                                    </p>
                                    <p class="mt-0.5 leading-snug">
                                        {{ msg.text }}
                                    </p>
                                </div>
                            </div>
                        </div>

                        <form
                            class="flex items-center gap-1.5 border-t border-border p-2"
                            @submit.prevent="sendChat"
                        >
                            <input
                                id="tlm-guest-chat-input"
                                name="guest_chat_message"
                                v-model="chatInput"
                                type="text"
                                placeholder="Escribir al médico..."
                                class="min-h-11 flex-1 rounded-md border border-border bg-background px-2.5 text-base text-foreground focus:border-primary focus:outline-none sm:min-h-8 sm:text-xs"
                            />
                            <Button
                                type="submit"
                                size="icon"
                                class="size-11 shrink-0 sm:size-8"
                                aria-label="Enviar mensaje al médico"
                            >
                                <Send class="size-3.5" />
                            </Button>
                        </form>
                    </div>

                    <!-- PiP flotante del Paciente / Invitado -->
                    <div
                        class="absolute right-3 bottom-3 z-20 overflow-hidden rounded-xl border border-white/20 bg-card/95 shadow-lg transition-transform duration-200 sm:right-4 sm:bottom-4"
                        :class="pipMinimized ? 'w-32 sm:w-36' : 'w-36 sm:w-52'"
                    >
                        <div
                            v-show="!pipMinimized"
                            class="relative aspect-video w-full overflow-hidden bg-muted/80"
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
                                class="flex size-full flex-col items-center justify-center gap-1 bg-muted px-2 text-center"
                            >
                                <div
                                    class="flex size-9 items-center justify-center rounded-full bg-primary/15 text-xs font-bold text-primary"
                                >
                                    {{ guestInitials }}
                                </div>
                                <span
                                    class="text-[10px] font-medium text-muted-foreground"
                                >
                                    Cámara apagada
                                </span>
                            </div>
                        </div>
                        <div
                            class="flex items-center justify-between gap-2 bg-card px-2.5 py-1.5 text-[11px]"
                        >
                            <span
                                class="inline-flex min-w-0 items-center gap-1 truncate font-medium text-foreground"
                            >
                                <User class="size-3 shrink-0 text-primary" />
                                <span class="truncate">{{ guestName }}</span>
                            </span>
                            <button
                                type="button"
                                class="rounded px-1 text-[10px] font-semibold text-muted-foreground hover:bg-muted hover:text-foreground"
                                @click="pipMinimized = !pipMinimized"
                            >
                                {{ pipMinimized ? 'Ver' : 'Ocultar' }}
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Barra inferior de controles del paciente -->
                <div
                    class="clinic-tlm-controls-bar clinic-tlm-controls-bar--guest flex flex-wrap items-center justify-center gap-2 border-t border-border bg-card px-4 py-3 sm:justify-between"
                >
                    <div class="hidden text-xs text-muted-foreground sm:block">
                        <span>Participante: </span>
                        <strong class="font-semibold text-foreground">{{
                            guestName
                        }}</strong>
                    </div>

                    <div class="flex flex-wrap items-center justify-center gap-2">
                        <Button
                            type="button"
                            :variant="isMicMuted ? 'destructive' : 'outline'"
                            size="sm"
                            class="min-h-11 min-w-11 gap-1.5 px-3.5 text-xs sm:min-h-10 sm:min-w-0"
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
                            :variant="chatOpen ? 'default' : 'outline'"
                            size="sm"
                            class="relative min-h-11 min-w-11 gap-1.5 px-3.5 text-xs sm:min-h-10 sm:min-w-0"
                            @click="toggleChat"
                        >
                            <MessageSquare class="size-4" />
                            <span class="hidden sm:inline">Chat</span>
                            <span
                                v-if="unreadChatCount > 0"
                                class="inline-flex size-4 items-center justify-center rounded-full bg-destructive text-[10px] font-bold text-white tabular-nums"
                            >
                                {{ unreadChatCount }}
                            </span>
                        </Button>

                        <Button
                            type="button"
                            variant="destructive"
                            size="sm"
                            class="min-h-11 gap-1.5 px-4 text-xs sm:min-h-10"
                            @click="leaveCall(true)"
                        >
                            <PhoneOff class="size-4" />
                            <span>Salir de la llamada</span>
                        </Button>
                    </div>
                </div>
            </section>
        </main>
    </div>
</template>

<style scoped>
.video-studio-canvas {
    background: radial-gradient(
        circle at top,
        oklch(0.28 0.03 200),
        oklch(0.16 0.015 215)
    );
}
</style>
