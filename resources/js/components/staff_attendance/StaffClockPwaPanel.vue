<script setup lang="ts">
import {
    AlertTriangle,
    Camera,
    CameraOff,
    CheckCircle2,
    Clock,
    KeyRound,
    QrCode,
    ShieldCheck,
    Trash2,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import type {
    AllowedEventOption,
    AttendanceEventValue,
    AttendanceStateValue,
    ClockLogSummary,
} from '@/composables/useAttendancePwa';
import {
    parseChallengeInput,
    useAttendancePwa,
} from '@/composables/useAttendancePwa';
import { useHybridScanner } from '@/composables/useHybridScanner.js';

export interface ActiveDeviceSummary {
    id: number;
    device_uuid: string;
    device_label: string;
    staff_role_slug: string;
    service_area: string | null;
    enrolled_at: string;
    last_used_at: string | null;
}

const props = defineProps<{
    currentState: AttendanceStateValue;
    currentStateLabel: string;
    allowedEvents: AllowedEventOption[];
    activeDevices: ActiveDeviceSummary[];
    recentLogs: ClockLogSummary[];
    activeRoleName: string;
}>();

const READER_ID = 'attendance-pwa-qr-reader';

const enrollmentToken = ref('');
const enrollmentOtp = ref('');
const enrollmentPin = ref('');
const enrollmentLabel = ref('Navegador PWA Móvil');

const challengeJsonInput = ref('');
const selectedEventType = ref<AttendanceEventValue>(
    props.allowedEvents[0]?.value ?? 'clock_in',
);
const pinInput = ref('');
const isCoverageShift = ref(false);
const eventNotes = ref('');

const {
    webCryptoSupported,
    localBinding,
    loadingBinding,
    currentState,
    currentStateLabel,
    allowedEvents,
    recentLogs,
    isSubmitting,
    errorMessage,
    successMessage,
    lockUntilIso,
    enrollThisDevice,
    submitClockEvent,
    resetLocalKeystore,
} = useAttendancePwa({
    currentState: props.currentState,
    currentStateLabel: props.currentStateLabel,
    allowedEvents: props.allowedEvents,
    recentLogs: props.recentLogs,
});

const {
    isCameraActive,
    cameraError,
    startCamera,
    stopCamera,
    onScanSuccess,
} = useHybridScanner({
    readerElementId: READER_ID,
    hidMaxIntervalMs: 50,
    hidMinLength: 10,
});

const parsedChallenge = computed(() =>
    parseChallengeInput(challengeJsonInput.value),
);

const isLocalDeviceInServerList = computed<boolean>(() => {
    if (!localBinding.value) {
        return false;
    }

    return props.activeDevices.some(
        (d) => d.device_uuid === localBinding.value?.deviceUuid,
    );
});

const stateBadgeClass = computed<string>(() => {
    if (currentState.value === 'EN_JORNADA') {
        return 'text-bg-success';
    }

    if (currentState.value === 'EN_PAUSA') {
        return 'text-bg-warning';
    }

    if (currentState.value === 'FINALIZADA') {
        return 'text-bg-info';
    }

    return 'text-bg-secondary';
});

onScanSuccess((code) => {
    challengeJsonInput.value = code;
});

async function handleEnrollmentSubmit(): Promise<void> {
    const ok = await enrollThisDevice({
        token: enrollmentToken.value,
        otp: enrollmentOtp.value,
        pin: enrollmentPin.value,
        deviceLabel: enrollmentLabel.value,
    });

    if (ok) {
        enrollmentToken.value = '';
        enrollmentOtp.value = '';
        enrollmentPin.value = '';
    }
}

async function handleCameraToggle(): Promise<void> {
    if (isCameraActive.value) {
        await stopCamera();

        return;
    }

    await startCamera(READER_ID);
}

async function handleClockSubmit(): Promise<void> {
    if (!parsedChallenge.value) {
        return;
    }

    const ok = await submitClockEvent({
        challenge: parsedChallenge.value,
        eventType: selectedEventType.value,
        pin: pinInput.value,
        isCoverageShift: isCoverageShift.value,
        notes: eventNotes.value,
    });

    if (ok) {
        pinInput.value = '';
        challengeJsonInput.value = '';
        eventNotes.value = '';

        if (allowedEvents.value[0]) {
            selectedEventType.value = allowedEvents.value[0].value;
        }
    }
}

function formatDateTime(iso: string): string {
    return new Date(iso).toLocaleString('es-VE', {
        dateStyle: 'short',
        timeStyle: 'medium',
    });
}
</script>

<template>
    <div class="staff-clock-pwa row g-4 align-items-start">
        <div class="col-12 col-lg-7">
            <div class="card clinic-glass-surface border">
                <div class="card-body d-flex flex-column gap-3 p-4">
                    <!-- Estado actual de máquina de estados -->
                    <div
                        class="d-flex flex-wrap align-items-center justify-content-between gap-2 pb-2 border-bottom"
                    >
                        <div class="d-flex align-items-center gap-2">
                            <Clock
                                :size="18"
                                class="text-primary"
                                aria-hidden="true"
                            />
                            <div>
                                <h3 class="clinic-text-title fw-semibold mb-0">
                                    Consola PWA de Fichaje ({{
                                        props.activeRoleName
                                    }})
                                </h3>
                                <span
                                    class="clinic-text-xs text-body-secondary"
                                >
                                    Sin biometría · ECDSA P-256 + PIN + Reto
                                    efímero
                                </span>
                            </div>
                        </div>
                        <span class="badge" :class="stateBadgeClass">
                            {{ currentStateLabel }}
                        </span>
                    </div>

                    <div
                        v-if="!webCryptoSupported"
                        role="alert"
                        class="alert alert-danger mb-0 clinic-text-xs"
                    >
                        Web Crypto API requiere un contexto seguro (HTTPS o
                        localhost) para generar la llave asimétrica del
                        dispositivo.
                    </div>

                    <div
                        v-if="successMessage"
                        role="status"
                        class="alert alert-success d-flex align-items-center gap-2 mb-0 clinic-text-sm"
                    >
                        <CheckCircle2 :size="16" aria-hidden="true" />
                        <span>{{ successMessage }}</span>
                    </div>

                    <div
                        v-if="errorMessage"
                        role="alert"
                        class="alert alert-danger attendance-conflict-alert d-flex flex-column gap-1 mb-0 clinic-text-sm"
                    >
                        <div class="d-flex align-items-center gap-2 fw-semibold">
                            <AlertTriangle :size="16" aria-hidden="true" />
                            <span>{{ errorMessage }}</span>
                        </div>
                        <div v-if="lockUntilIso" class="clinic-text-xs">
                            Bloqueo vigente hasta:
                            {{ formatDateTime(lockUntilIso) }}
                        </div>
                    </div>

                    <!-- Skeleton mientras lee IndexedDB -->
                    <div
                        v-if="loadingBinding"
                        class="placeholder-glow py-3 d-flex flex-column gap-2"
                    >
                        <span class="placeholder col-6 rounded"></span>
                        <span class="placeholder col-10 rounded"></span>
                    </div>

                    <!-- Flujo 1: Enrolamiento criptográfico si este navegador no tiene clave -->
                    <form
                        v-else-if="!localBinding"
                        class="d-flex flex-column gap-3"
                        @submit.prevent="handleEnrollmentSubmit"
                    >
                        <div
                            class="p-3 rounded-3 border bg-body-tertiary d-flex align-items-start gap-2"
                        >
                            <KeyRound
                                :size="18"
                                class="text-primary flex-shrink-0 mt-1"
                                aria-hidden="true"
                            />
                            <div class="clinic-text-xs">
                                <strong>Dispositivo no vinculado:</strong>
                                ingresa el Token de un solo uso y el OTP de 6
                                dígitos entregados por administración para
                                generar tu par de claves ECDSA P-256 y fijar tu
                                PIN de fichaje.
                            </div>
                        </div>

                        <div class="row g-2">
                            <div class="col-12 col-sm-7">
                                <label
                                    for="clock-enroll-token"
                                    class="form-label clinic-text-sm fw-semibold"
                                >
                                    Token de enrolamiento
                                </label>
                                <input
                                    id="clock-enroll-token"
                                    v-model="enrollmentToken"
                                    type="text"
                                    class="form-control font-monospace"
                                    autocomplete="off"
                                    required
                                />
                            </div>
                            <div class="col-12 col-sm-5">
                                <label
                                    for="clock-enroll-otp"
                                    class="form-label clinic-text-sm fw-semibold"
                                >
                                    OTP (6 dígitos)
                                </label>
                                <input
                                    id="clock-enroll-otp"
                                    v-model="enrollmentOtp"
                                    type="text"
                                    inputmode="numeric"
                                    maxlength="6"
                                    class="form-control font-monospace"
                                    autocomplete="one-time-code"
                                    required
                                />
                            </div>
                        </div>

                        <div class="row g-2">
                            <div class="col-12 col-sm-6">
                                <label
                                    for="clock-enroll-label"
                                    class="form-label clinic-text-sm fw-semibold"
                                >
                                    Nombre del dispositivo
                                </label>
                                <input
                                    id="clock-enroll-label"
                                    v-model="enrollmentLabel"
                                    type="text"
                                    class="form-control"
                                    required
                                />
                            </div>
                            <div class="col-12 col-sm-6">
                                <label
                                    for="clock-enroll-pin"
                                    class="form-label clinic-text-sm fw-semibold"
                                >
                                    Crear PIN de fichaje (4-8 dígitos)
                                </label>
                                <input
                                    id="clock-enroll-pin"
                                    v-model="enrollmentPin"
                                    type="password"
                                    inputmode="numeric"
                                    minlength="4"
                                    maxlength="8"
                                    class="form-control"
                                    autocomplete="new-password"
                                    required
                                />
                            </div>
                        </div>

                        <button
                            type="submit"
                            class="btn btn-primary"
                            :disabled="isSubmitting || !webCryptoSupported"
                        >
                            {{
                                isSubmitting
                                    ? 'Generando claves y vinculando...'
                                    : 'Vincular Dispositivo Criptográfico'
                            }}
                        </button>
                    </form>

                    <!-- Flujo 2: Fichaje autenticado con firma + QR + PIN -->
                    <form
                        v-else
                        class="d-flex flex-column gap-3"
                        @submit.prevent="handleClockSubmit"
                    >
                        <div
                            class="p-3 rounded-3 border bg-body-tertiary d-flex flex-wrap align-items-center justify-content-between gap-2"
                        >
                            <div class="d-flex align-items-center gap-2">
                                <ShieldCheck
                                    :size="18"
                                    class="text-success"
                                    aria-hidden="true"
                                />
                                <div class="clinic-text-xs">
                                    <div class="fw-semibold">
                                        {{ localBinding.deviceLabel }}
                                    </div>
                                    <div class="text-body-secondary">
                                        Huella:
                                        <code class="font-monospace">
                                            {{
                                                localBinding.fingerprint.slice(
                                                    0,
                                                    16,
                                                )
                                            }}…
                                        </code>
                                        <span
                                            v-if="!isLocalDeviceInServerList"
                                            class="badge text-bg-warning ms-1"
                                        >
                                            Verificar estado en servidor
                                        </span>
                                    </div>
                                </div>
                            </div>

                            <button
                                type="button"
                                class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1"
                                @click="resetLocalKeystore"
                            >
                                <Trash2 :size="13" aria-hidden="true" />
                                <span>Desvincular local</span>
                            </button>
                        </div>

                        <!-- Escáner QR de reto del tótem -->
                        <div class="d-flex flex-column gap-2">
                            <div
                                class="d-flex flex-wrap align-items-center justify-content-between gap-2"
                            >
                                <label
                                    for="clock-challenge-json"
                                    class="form-label clinic-text-sm fw-semibold mb-0"
                                >
                                    Reto QR del Tótem
                                </label>
                                <button
                                    type="button"
                                    class="btn btn-sm d-inline-flex align-items-center gap-1"
                                    :class="
                                        isCameraActive
                                            ? 'btn-danger'
                                            : 'btn-outline-primary'
                                    "
                                    @click="handleCameraToggle"
                                >
                                    <CameraOff
                                        v-if="isCameraActive"
                                        :size="14"
                                        aria-hidden="true"
                                    />
                                    <Camera
                                        v-else
                                        :size="14"
                                        aria-hidden="true"
                                    />
                                    <span>{{
                                        isCameraActive
                                            ? 'Detener cámara'
                                            : 'Escanear QR con cámara'
                                    }}</span>
                                </button>
                            </div>

                            <div
                                v-if="cameraError"
                                role="alert"
                                class="alert alert-danger py-2 px-3 mb-0 clinic-text-xs"
                            >
                                {{ cameraError }}
                            </div>

                            <div
                                v-show="isCameraActive"
                                class="rounded-3 border overflow-hidden bg-body-tertiary"
                            >
                                <div :id="READER_ID"></div>
                            </div>

                            <textarea
                                id="clock-challenge-json"
                                v-model="challengeJsonInput"
                                rows="2"
                                class="form-control font-monospace clinic-text-xs"
                                placeholder="Escanea el QR del tótem o pega el JSON emitido..."
                            ></textarea>

                            <div
                                v-if="parsedChallenge"
                                class="clinic-text-xs text-success d-flex align-items-center gap-1"
                            >
                                <QrCode :size="14" aria-hidden="true" />
                                <span>
                                    Tótem válido:
                                    <strong>{{
                                        parsedChallenge.totem_code
                                    }}</strong>
                                    ({{ parsedChallenge.service_area }})
                                </span>
                            </div>
                        </div>

                        <!-- Acción de transición permitida + PIN -->
                        <div class="row g-2">
                            <div class="col-12 col-sm-7">
                                <span
                                    class="form-label clinic-text-sm fw-semibold d-block"
                                >
                                    Acción de jornada
                                </span>
                                <div class="d-flex flex-wrap gap-2">
                                    <button
                                        v-for="ev in allowedEvents"
                                        :key="ev.value"
                                        type="button"
                                        class="btn btn-sm"
                                        :class="
                                            selectedEventType === ev.value
                                                ? 'btn-primary'
                                                : 'btn-outline-secondary'
                                        "
                                        @click="selectedEventType = ev.value"
                                    >
                                        {{ ev.label }}
                                    </button>
                                </div>
                            </div>

                            <div class="col-12 col-sm-5">
                                <label
                                    for="clock-pin-input"
                                    class="form-label clinic-text-sm fw-semibold"
                                >
                                    PIN de fichaje
                                </label>
                                <input
                                    id="clock-pin-input"
                                    v-model="pinInput"
                                    type="password"
                                    inputmode="numeric"
                                    minlength="4"
                                    maxlength="8"
                                    class="form-control"
                                    autocomplete="current-password"
                                    required
                                />
                            </div>
                        </div>

                        <div class="form-check">
                            <input
                                id="clock-coverage-check"
                                v-model="isCoverageShift"
                                class="form-check-input"
                                type="checkbox"
                            />
                            <label
                                for="clock-coverage-check"
                                class="form-check-label clinic-text-xs"
                            >
                                Marcar como guardia o cobertura clínica rotativa
                                (evita falsos positivos de área/horario)
                            </label>
                        </div>

                        <div>
                            <label
                                for="clock-notes-input"
                                class="form-label clinic-text-xs fw-semibold"
                            >
                                Observación opcional
                            </label>
                            <input
                                id="clock-notes-input"
                                v-model="eventNotes"
                                type="text"
                                class="form-control form-control-sm"
                                placeholder="Ej: Relevo de guardia UCI..."
                            />
                        </div>

                        <button
                            type="submit"
                            class="btn btn-primary"
                            :disabled="
                                isSubmitting ||
                                !parsedChallenge ||
                                pinInput.trim().length < 4
                            "
                        >
                            {{
                                isSubmitting
                                    ? 'Firmando reto y enviando...'
                                    : 'Firmar Reto y Registrar Fichaje'
                            }}
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <!-- Panel lateral: mis últimos registros inmutables -->
        <div class="col-12 col-lg-5">
            <div class="card clinic-glass-surface border">
                <div class="card-body d-flex flex-column gap-3 p-4">
                    <h3 class="clinic-text-title fw-semibold mb-0">
                        Mis Últimos Fichajes
                    </h3>

                    <div
                        v-if="recentLogs.length === 0"
                        class="text-center py-4 text-body-secondary clinic-text-sm"
                    >
                        Sin movimientos registrados aún.
                    </div>

                    <ul v-else class="list-group list-group-flush">
                        <li
                            v-for="item in recentLogs"
                            :key="item.id"
                            class="list-group-item bg-transparent px-0 py-2 d-flex justify-content-between align-items-start gap-2"
                        >
                            <div>
                                <div class="clinic-text-sm fw-semibold">
                                    {{ item.event_label }}
                                </div>
                                <div class="clinic-text-xs text-body-secondary">
                                    {{
                                        formatDateTime(item.server_occurred_at)
                                    }}
                                    · {{ item.service_area ?? 'General' }}
                                </div>
                                <div
                                    v-if="item.notes"
                                    class="clinic-text-xs text-body-secondary"
                                >
                                    {{ item.notes }}
                                </div>
                            </div>
                            <span class="badge text-bg-secondary flex-shrink-0">
                                {{ item.new_state }}
                            </span>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</template>

<style scoped>
.attendance-conflict-alert {
    border: 2px dashed var(--bs-danger);
    background-color: var(--bs-danger-bg-subtle);
    color: var(--bs-danger-text-emphasis);
}
</style>
