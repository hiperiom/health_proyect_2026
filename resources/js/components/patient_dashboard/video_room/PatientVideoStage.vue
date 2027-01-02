<script setup lang="ts">
import {
    AlertTriangle,
    CameraOff,
    Check,
    CheckCircle2,
    EyeOff,
    Mic,
    MicOff,
    PhoneOff,
    RefreshCw,
    Stethoscope,
    Video,
    VideoOff,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import type {
    MediaPermissionError,
    PatientVideoRoomSessionDto,
    RemotePeerPresence,
    TelemedicineAttachment,
} from '@/types/telemedicine';

const props = defineProps<{
    session: PatientVideoRoomSessionDto;
    isLiveStage: boolean;
    isConnecting: boolean;
    isConnected: boolean;
    isFullscreen: boolean;
    remoteDoctor: RemotePeerPresence | null;
    localStream: MediaStream | null;
    remoteStream: MediaStream | null;
    isMicMuted: boolean;
    isCameraOff: boolean;
    isScreenSharing: boolean;
    cameraDetected: 'checking' | 'ready' | 'detected' | 'missing' | 'denied' | 'unsupported';
    micDetected: 'checking' | 'ready' | 'detected' | 'missing' | 'denied' | 'unsupported';
    micLevel: number;
    testingMedia: boolean;
    mediaError: MediaPermissionError | null;
    presentedAttachment: TelemedicineAttachment | null;
    connectionNotice: string | null;
}>();

const emit = defineEmits<{
    'toggle-mic': [];
    'toggle-camera': [];
    'toggle-screen-share': [];
    'toggle-fullscreen': [];
    'test-devices': [];
    'connect-with-media': [];
    'connect-without-camera': [];
    'end-call': [];
    'stop-presenting': [];
    'retry-media': [];
}>();

const localVideoRef = ref<HTMLVideoElement | null>(null);
const remoteVideoRef = ref<HTMLVideoElement | null>(null);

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

const patientName = computed(() => props.session.patient.name.trim() || 'Paciente');

const hasActiveLocalVideo = computed(
    () =>
        !props.isCameraOff &&
        Boolean(
            props.localStream
                ?.getVideoTracks()
                .some((track) => track.readyState === 'live' && track.enabled),
        ),
);

const hasActiveRemoteVideo = computed(
    () =>
        props.isLiveStage &&
        Boolean(
            props.remoteStream
                ?.getVideoTracks()
                .some((track) => track.readyState === 'live'),
        ),
);

const cameraChipLabel = computed(() => {
    switch (props.cameraDetected) {
        case 'checking':
            return 'Cámara web: Verificando...';
        case 'ready':
        case 'detected':
            return 'Cámara web: Detectada';
        case 'missing':
            return 'Cámara web: No detectada';
        case 'denied':
            return 'Cámara web: Sin permiso';
        default:
            return 'Cámara web: No disponible';
    }
});

const micChipLabel = computed(() => {
    switch (props.micDetected) {
        case 'checking':
            return 'Micrófono: Verificando...';
        case 'ready':
            return props.micLevel > 10 ? 'Micrófono: Óptimo' : 'Micrófono: Activo';
        case 'detected':
            return 'Micrófono: Detectado';
        case 'missing':
            return 'Micrófono: No detectado';
        case 'denied':
            return 'Micrófono: Sin permiso';
        default:
            return 'Micrófono: No disponible';
    }
});

const isCameraOk = computed(
    () => props.cameraDetected === 'ready' || props.cameraDetected === 'detected',
);

const isMicOk = computed(
    () => props.micDetected === 'ready' || props.micDetected === 'detected',
);

function attachStream(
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

watch(
    [localVideoRef, () => props.localStream],
    ([el, stream]) => {
        attachStream(el, stream);
    },
    { immediate: true },
);

watch(
    [remoteVideoRef, () => props.remoteStream],
    ([el, stream]) => {
        attachStream(el, stream);
    },
    { immediate: true },
);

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
</script>

<template>
    <div class="tlm-patient-stage-col d-flex flex-column gap-3 min-w-0 h-100">
        <!-- Escenario oscuro principal (mantiene el <video> local montado sin cortes entre Etapa 1 y 2) -->
        <div class="tlm-patient-stage position-relative flex-grow-1 overflow-hidden">
            <!-- Video principal remoto del médico (Etapa 2) -->
            <video
                v-show="hasActiveRemoteVideo"
                ref="remoteVideoRef"
                autoplay
                playsinline
                class="tlm-patient-remote-video"
            />

            <!-- Badge superior izquierdo en Etapa 2 -->
            <Transition name="tlm-fade">
                <div
                    v-if="isLiveStage"
                    class="tlm-patient-live-pill position-absolute top-0 start-0 m-3 d-inline-flex align-items-center gap-2"
                >
                    <span class="tlm-pulse-dot tlm-pulse-dot--live" aria-hidden="true" />
                    <span>
                        {{ doctorDisplayName }} · {{ session.specialty_name }} (HD)
                    </span>
                </div>
            </Transition>

            <!-- Visor superpuesto cuando el paciente pulsa «Mostrar en consulta» -->
            <Transition name="tlm-fade">
                <div
                    v-if="presentedAttachment"
                    class="tlm-patient-doc-overlay position-absolute inset-0 d-flex flex-column"
                    role="region"
                    :aria-label="`Estudio mostrado en consulta: ${presentedAttachment.original_name}`"
                >
                    <div
                        class="tlm-patient-doc-overlay__bar d-flex align-items-center justify-content-between gap-2 px-3 py-2"
                    >
                        <span class="text-truncate clinic-text-sm fw-semibold text-white">
                            Mostrando en consulta: {{ presentedAttachment.original_name }}
                        </span>
                        <button
                            type="button"
                            class="btn btn-sm btn-light d-inline-flex align-items-center gap-1 flex-shrink-0"
                            @click="emit('stop-presenting')"
                        >
                            <EyeOff :size="15" aria-hidden="true" />
                            <span>Dejar de mostrar</span>
                        </button>
                    </div>
                    <div class="flex-grow-1 overflow-hidden d-flex align-items-center justify-content-center p-2">
                        <img
                            v-if="presentedAttachment.file_kind === 'image'"
                            :src="presentedAttachment.preview_url"
                            :alt="presentedAttachment.description"
                            class="tlm-patient-doc-overlay__img"
                        />
                        <iframe
                            v-else
                            :src="presentedAttachment.preview_url"
                            :title="presentedAttachment.original_name"
                            class="tlm-patient-doc-overlay__frame border-0 rounded-3"
                        />
                    </div>
                </div>
            </Transition>

            <!-- Etapa 1: Tarjeta blanca centrada de sala de espera -->
            <Transition name="tlm-fade">
                <div
                    v-if="!hasActiveRemoteVideo && !presentedAttachment"
                    class="tlm-patient-waiting-wrap position-absolute top-0 start-0 w-100 h-100 d-flex align-items-center justify-content-center p-3 p-md-4"
                >
                    <div class="tlm-patient-waiting-card text-center">
                        <div class="tlm-patient-doctor-avatar mx-auto mb-3">
                            <img
                                v-if="session.doctor.photo_url"
                                :src="session.doctor.photo_url"
                                :alt="`Avatar de ${doctorDisplayName}`"
                                class="w-100 h-100 object-fit-cover rounded-circle"
                            />
                            <Stethoscope
                                v-else
                                :size="38"
                                aria-hidden="true"
                            />
                            <span
                                v-if="session.doctor.photo_url"
                                class="visually-hidden"
                            >
                                {{ doctorInitials }}
                            </span>
                        </div>

                        <h2 class="tlm-patient-waiting-title mb-2">
                            <template v-if="isLiveStage">
                                Conectado con {{ doctorDisplayName }}
                            </template>
                            <template v-else>
                                Esperando a que {{ doctorWithArticle }} inicie la transmisión...
                            </template>
                        </h2>

                        <p class="tlm-patient-waiting-subtitle mb-3">
                            <template v-if="isLiveStage">
                                El médico está en la sala · La cámara se mostrará en cuanto active su video
                            </template>
                            <template v-else>
                                Tu llegada ya fue notificada al consultorio · Turno virtual asignado
                            </template>
                        </p>

                        <div
                            class="tlm-patient-waiting-status d-inline-flex align-items-center gap-2"
                            role="status"
                            aria-live="polite"
                        >
                            <span
                                class="tlm-pulse-dot"
                                :class="isConnected ? 'tlm-pulse-dot--live' : 'tlm-pulse-dot--wait'"
                                aria-hidden="true"
                            />
                            <span>
                                <template v-if="isLiveStage">
                                    En vivo · Esperando video del especialista
                                </template>
                                <template v-else-if="isConnected">
                                    En sala de espera · El doctor se unirá pronto
                                </template>
                                <template v-else-if="isConnecting">
                                    Estableciendo conexión segura con la sala...
                                </template>
                                <template v-else>
                                    Verifica tu audio y cámara antes de conectar
                                </template>
                            </span>
                        </div>

                        <p
                            v-if="connectionNotice"
                            class="clinic-text-xs text-body-secondary mt-3 mb-0"
                        >
                            {{ connectionNotice }}
                        </p>
                    </div>
                </div>
            </Transition>

            <!-- Vista previa PiP del Paciente (esquina inferior derecha, persistente entre Etapa 1 y 2) -->
            <div class="tlm-patient-pip position-absolute bottom-0 end-0 m-3">
                <div class="tlm-patient-pip__header px-2 py-1 text-truncate">
                    Vista previa: {{ patientName }} ·
                    {{ hasActiveLocalVideo ? 'Cámara HD activa' : 'Cámara apagada' }}
                </div>

                <div class="tlm-patient-pip__media position-relative">
                    <video
                        v-show="hasActiveLocalVideo"
                        ref="localVideoRef"
                        autoplay
                        playsinline
                        muted
                        class="tlm-patient-pip__video"
                    />

                    <div
                        v-if="!hasActiveLocalVideo"
                        class="tlm-patient-pip__placeholder d-flex flex-column align-items-center justify-content-center gap-1 text-center"
                    >
                        <CameraOff :size="20" aria-hidden="true" />
                        <span class="clinic-text-xs">
                            {{ mediaError ? 'Sin acceso' : 'Cámara apagada' }}
                        </span>
                    </div>

                    <!-- Controles rápidos flotantes sobre el PiP -->
                    <div
                        class="tlm-patient-pip__actions position-absolute top-0 end-0 m-2 d-flex gap-1"
                    >
                        <button
                            type="button"
                            class="tlm-pip-btn"
                            :class="{ 'is-muted': isMicMuted }"
                            :aria-pressed="isMicMuted"
                            :aria-label="
                                isMicMuted
                                    ? 'Activar micrófono'
                                    : 'Silenciar micrófono'
                            "
                            @click="emit('toggle-mic')"
                        >
                            <MicOff v-if="isMicMuted" :size="14" aria-hidden="true" />
                            <Mic v-else :size="14" aria-hidden="true" />
                        </button>
                        <button
                            type="button"
                            class="tlm-pip-btn"
                            :class="{ 'is-muted': isCameraOff }"
                            :aria-pressed="isCameraOff"
                            :aria-label="
                                isCameraOff ? 'Encender cámara' : 'Apagar cámara'
                            "
                            @click="emit('toggle-camera')"
                        >
                            <VideoOff v-if="isCameraOff" :size="14" aria-hidden="true" />
                            <Video v-else :size="14" aria-hidden="true" />
                        </button>
                    </div>

                    <div
                        class="tlm-patient-pip__label position-absolute bottom-0 start-0 m-2 d-inline-flex align-items-center gap-1"
                    >
                        <MicOff v-if="isMicMuted" :size="12" aria-hidden="true" />
                        <Mic v-else :size="12" aria-hidden="true" />
                        <span class="text-truncate">Tú ({{ patientName }})</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Alerta contextual cuando faltan permisos de cámara/micrófono -->
        <Transition name="tlm-fade">
            <div
                v-if="mediaError"
                role="alert"
                class="tlm-patient-media-alert d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2 px-3 py-2"
            >
                <div class="d-flex align-items-start gap-2 min-w-0">
                    <AlertTriangle
                        :size="18"
                        class="flex-shrink-0 mt-1"
                        aria-hidden="true"
                    />
                    <div class="min-w-0">
                        <div class="fw-semibold clinic-text-sm">
                            {{ mediaError.title }}
                        </div>
                        <div class="clinic-text-xs">
                            {{ mediaError.description }}
                        </div>
                    </div>
                </div>
                <button
                    type="button"
                    class="btn btn-sm btn-outline-warning d-inline-flex align-items-center gap-1 flex-shrink-0 tlm-ctrl-btn"
                    @click="emit('retry-media')"
                >
                    <RefreshCw :size="15" aria-hidden="true" />
                    <span>Reintentar</span>
                </button>
            </div>
        </Transition>

        <!-- Barra inferior: Etapa 1 (Pre-chequeo) vs Etapa 2 (Controles en vivo) -->
        <div
            v-if="!isLiveStage"
            class="tlm-patient-bar d-flex flex-column flex-xl-row align-items-stretch align-items-xl-center justify-content-between gap-3 px-3 py-3"
        >
            <div class="d-flex flex-wrap align-items-center gap-2 min-w-0">
                <span
                    class="tlm-hw-chip d-inline-flex align-items-center gap-2"
                    :class="isCameraOk ? 'is-ok' : 'is-warn'"
                >
                    <Check v-if="isCameraOk" :size="15" aria-hidden="true" />
                    <AlertTriangle v-else :size="15" aria-hidden="true" />
                    <span>{{ cameraChipLabel }}</span>
                </span>

                <span
                    class="tlm-hw-chip d-inline-flex align-items-center gap-2"
                    :class="isMicOk ? 'is-ok' : 'is-warn'"
                >
                    <Mic v-if="isMicOk" :size="15" aria-hidden="true" />
                    <MicOff v-else :size="15" aria-hidden="true" />
                    <span>{{ micChipLabel }}</span>
                    <span
                        v-if="isMicOk && !isMicMuted"
                        class="tlm-mic-meter"
                        aria-hidden="true"
                    >
                        <span
                            class="tlm-mic-meter__fill"
                            :style="{ transform: `scaleX(${Math.max(0.08, micLevel / 100)})` }"
                        />
                    </span>
                </span>
            </div>

            <div class="d-flex flex-wrap align-items-center gap-2">
                <button
                    type="button"
                    class="btn btn-outline-secondary tlm-ctrl-btn"
                    :disabled="testingMedia"
                    @click="emit('test-devices')"
                >
                    <span>{{ testingMedia ? 'Probando...' : 'Probar audio/video' }}</span>
                </button>

                <button
                    type="button"
                    class="btn btn-outline-secondary tlm-ctrl-btn"
                    :disabled="isConnecting"
                    @click="emit('connect-without-camera')"
                >
                    <span>Entrar sin cámara</span>
                </button>

                <button
                    type="button"
                    class="btn tlm-btn-primary tlm-ctrl-btn d-inline-flex align-items-center justify-content-center gap-2"
                    :disabled="isConnecting || isConnected"
                    @click="emit('connect-with-media')"
                >
                    <CheckCircle2 :size="17" aria-hidden="true" />
                    <span v-if="isConnecting">Conectando sala...</span>
                    <span v-else-if="isConnected">En sala · Esperando médico</span>
                    <span v-else>Listo en sala · Conectar videollamada</span>
                </button>
            </div>
        </div>

        <div
            v-else
            class="tlm-patient-bar d-flex flex-wrap align-items-center justify-content-between gap-2 px-3 py-3"
        >
            <div class="d-flex flex-wrap align-items-center gap-2">
                <button
                    type="button"
                    class="btn tlm-ctrl-btn d-inline-flex align-items-center gap-2"
                    :class="isMicMuted ? 'tlm-ctrl-btn--danger-soft' : 'tlm-ctrl-btn--active'"
                    :aria-pressed="isMicMuted"
                    @click="emit('toggle-mic')"
                >
                    <MicOff v-if="isMicMuted" :size="17" aria-hidden="true" />
                    <Mic v-else :size="17" aria-hidden="true" />
                    <span>{{ isMicMuted ? 'Silenciado' : 'Micrófono activo' }}</span>
                </button>

                <button
                    type="button"
                    class="btn tlm-ctrl-btn d-inline-flex align-items-center gap-2"
                    :class="isCameraOff ? 'tlm-ctrl-btn--danger-soft' : 'tlm-ctrl-btn--active'"
                    :aria-pressed="isCameraOff"
                    @click="emit('toggle-camera')"
                >
                    <VideoOff v-if="isCameraOff" :size="17" aria-hidden="true" />
                    <Video v-else :size="17" aria-hidden="true" />
                    <span>{{ isCameraOff ? 'Cámara apagada' : 'Cámara activa' }}</span>
                </button>
            </div>

            <div class="d-flex flex-wrap align-items-center gap-2">
                <button
                    type="button"
                    class="btn tlm-btn-danger tlm-ctrl-btn d-inline-flex align-items-center gap-2"
                    @click="emit('end-call')"
                >
                    <PhoneOff :size="17" aria-hidden="true" />
                    <span>Finalizar llamada</span>
                </button>
            </div>
        </div>
    </div>
</template>

<style scoped>
.tlm-patient-stage {
    background-color: var(--tlm-stage-bg);
    border-radius: 1rem;
    min-height: 22rem;
}

.tlm-patient-remote-video {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
}

.tlm-patient-live-pill {
    z-index: 5;
    padding: 0.4rem 0.85rem;
    border-radius: 9999px;
    background-color: rgba(15, 30, 38, 0.72);
    color: #ffffff;
    font-size: var(--clinic-text-xs);
    font-weight: 600;
    border: 1px solid rgba(255, 255, 255, 0.16);
}

.tlm-patient-waiting-wrap {
    z-index: 2;
}

.tlm-patient-waiting-card {
    background-color: var(--tlm-card-bg);
    color: var(--tlm-text);
    border: 1px solid var(--tlm-border);
    border-radius: 1rem;
    padding: clamp(1.25rem, 2.5vw, 2.25rem);
    max-width: 34rem;
    width: 100%;
    box-shadow: 0 18px 40px rgba(0, 0, 0, 0.28);
}

.tlm-patient-doctor-avatar {
    width: 4.5rem;
    height: 4.5rem;
    border-radius: 9999px;
    background-color: var(--tlm-mint-soft);
    color: var(--tlm-accent);
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
    border: 2px solid var(--tlm-border);
}

.tlm-patient-waiting-title {
    font-size: var(--clinic-text-title);
    font-weight: 700;
    line-height: 1.3;
    color: var(--tlm-text);
}

.tlm-patient-waiting-subtitle {
    font-size: var(--clinic-text-sm);
    color: var(--tlm-muted);
}

.tlm-patient-waiting-status {
    padding: 0.35rem 0.9rem;
    border-radius: 9999px;
    background-color: var(--tlm-mint-soft);
    color: var(--tlm-accent-text);
    font-size: var(--clinic-text-xs);
    font-weight: 600;
}

.tlm-patient-pip {
    z-index: 6;
    width: min(14.5rem, 46%);
    border-radius: 0.75rem;
    overflow: hidden;
    background-color: var(--tlm-card-bg);
    border: 2px solid rgba(255, 255, 255, 0.85);
    box-shadow: 0 12px 28px rgba(0, 0, 0, 0.35);
}

.tlm-patient-pip__header {
    background-color: rgba(255, 255, 255, 0.96);
    color: #0f172a;
    font-size: 0.7rem;
    font-weight: 600;
    line-height: 1.25;
}

.tlm-patient-pip__media {
    aspect-ratio: 16 / 10;
    background-color: #162a35;
}

.tlm-patient-pip__video {
    width: 100%;
    height: 100%;
    object-fit: cover;
    transform: scaleX(-1);
    display: block;
}

.tlm-patient-pip__placeholder {
    width: 100%;
    height: 100%;
    color: rgba(255, 255, 255, 0.78);
}

.tlm-pip-btn {
    width: 2rem;
    height: 2rem;
    border-radius: 9999px;
    border: 1px solid rgba(255, 255, 255, 0.25);
    background-color: rgba(255, 255, 255, 0.92);
    color: var(--tlm-accent-text);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    transition:
        background-color 150ms ease,
        color 150ms ease,
        transform 150ms ease;
}

.tlm-pip-btn.is-muted {
    background-color: var(--tlm-danger);
    color: #ffffff;
}

.tlm-pip-btn:focus-visible {
    outline: 3px solid var(--tlm-accent);
    outline-offset: 2px;
}

.tlm-patient-pip__label {
    padding: 0.18rem 0.55rem;
    border-radius: 9999px;
    background-color: rgba(255, 255, 255, 0.92);
    color: #0f172a;
    font-size: 0.72rem;
    font-weight: 600;
    max-width: calc(100% - 1rem);
}

.tlm-patient-doc-overlay {
    z-index: 8;
    inset: 0;
    background-color: rgba(15, 30, 38, 0.94);
}

.tlm-patient-doc-overlay__bar {
    background-color: rgba(15, 30, 38, 0.96);
    border-bottom: 1px solid rgba(255, 255, 255, 0.14);
}

.tlm-patient-doc-overlay__img {
    max-width: 100%;
    max-height: 100%;
    object-fit: contain;
    border-radius: 0.5rem;
}

.tlm-patient-doc-overlay__frame {
    width: 100%;
    height: 100%;
    background-color: #ffffff;
}

.tlm-patient-media-alert {
    background-color: var(--tlm-wait-bg);
    color: var(--tlm-wait-fg);
    border: 1px solid var(--tlm-wait-border);
    border-radius: 0.75rem;
}

.tlm-patient-bar {
    background-color: var(--tlm-card-bg);
    border: 1px solid var(--tlm-border);
    border-radius: 1rem;
}

.tlm-hw-chip {
    min-height: 2.35rem;
    padding: 0.35rem 0.8rem;
    border-radius: 9999px;
    font-size: var(--clinic-text-xs);
    font-weight: 600;
    border: 1px solid transparent;
}

.tlm-hw-chip.is-ok {
    background-color: var(--tlm-live-bg);
    color: var(--tlm-live-fg);
    border-color: var(--tlm-live-border);
}

.tlm-hw-chip.is-warn {
    background-color: var(--tlm-wait-bg);
    color: var(--tlm-wait-fg);
    border-color: var(--tlm-wait-border);
}

.tlm-mic-meter {
    width: 3rem;
    height: 0.4rem;
    border-radius: 9999px;
    background-color: rgba(6, 95, 70, 0.2);
    overflow: hidden;
    display: inline-flex;
}

.tlm-mic-meter__fill {
    width: 100%;
    height: 100%;
    background-color: var(--tlm-accent);
    transform-origin: left center;
    transition: transform 90ms linear;
}

.tlm-ctrl-btn {
    min-height: 2.625rem;
    padding-inline: 0.9rem;
    border-radius: 0.65rem;
    font-size: var(--clinic-text-sm);
    font-weight: 600;
    transition:
        background-color 160ms ease,
        border-color 160ms ease,
        color 160ms ease,
        transform 150ms ease;
}

.tlm-ctrl-btn:focus-visible {
    outline: 3px solid var(--tlm-accent);
    outline-offset: 2px;
}

.tlm-ctrl-btn:active {
    transform: scale(0.985);
}

.tlm-ctrl-btn--active {
    background-color: var(--tlm-live-bg);
    color: var(--tlm-live-fg);
    border-color: var(--tlm-live-border);
}

.tlm-ctrl-btn--danger-soft {
    background-color: rgba(220, 38, 38, 0.12);
    color: var(--tlm-danger);
    border-color: rgba(220, 38, 38, 0.35);
}

.tlm-btn-primary {
    background-color: var(--tlm-accent);
    border-color: var(--tlm-accent);
    color: #ffffff;
}

.tlm-btn-primary:hover:not(:disabled) {
    background-color: var(--tlm-accent-hover);
    border-color: var(--tlm-accent-hover);
    color: #ffffff;
}

.tlm-btn-primary:disabled {
    background-color: var(--tlm-accent-muted);
    border-color: var(--tlm-accent-muted);
    color: var(--tlm-accent-text);
    opacity: 1;
}

.tlm-btn-danger {
    background-color: var(--tlm-danger);
    border-color: var(--tlm-danger);
    color: #ffffff;
}

.tlm-btn-danger:hover:not(:disabled) {
    background-color: #b91c1c;
    border-color: #b91c1c;
    color: #ffffff;
}

.tlm-pulse-dot {
    width: 0.55rem;
    height: 0.55rem;
    border-radius: 9999px;
    flex-shrink: 0;
}

.tlm-pulse-dot--wait {
    background-color: #d97706;
    animation: tlm-pulse 1.8s ease-in-out infinite;
}

.tlm-pulse-dot--live {
    background-color: #10b981;
    animation: tlm-pulse 1.8s ease-in-out infinite;
}

@keyframes tlm-pulse {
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
    transition: opacity 200ms ease, transform 200ms ease;
}

.tlm-fade-enter-from,
.tlm-fade-leave-to {
    opacity: 0;
    transform: translate3d(0, 4px, 0);
}

@media (max-width: 767.98px) {
    .tlm-patient-stage {
        min-height: 20rem;
    }

    .tlm-patient-pip {
        width: 9.5rem;
    }
}

@media (prefers-reduced-motion: reduce) {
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
