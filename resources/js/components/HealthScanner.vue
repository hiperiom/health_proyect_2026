<script setup lang="ts">
import {
    AlertTriangle,
    Barcode,
    Camera,
    CameraOff,
    CheckCircle2,
    FlaskConical,
    Keyboard,
    Pill,
    QrCode,
    RefreshCw,
    ShieldAlert,
    Trash2,
    UserCheck,
    Volume2,
    VolumeX,
    XCircle,
} from '@lucide/vue';
import axios from 'axios';
import { computed, onUnmounted, ref } from 'vue';
import type { HybridScannerSource } from '@/composables/useHybridScanner';
import { useHybridScanner } from '@/composables/useHybridScanner.js';

export type ScanInputSource = HybridScannerSource | 'manual';

export interface SampleCodeOption {
    label: string;
    code: string;
    category: string;
    note: string;
}

export interface Gs1DecodedPayload {
    is_gs1: boolean;
    gtin: string | null;
    lot: string | null;
    expiry_date: string | null;
    raw_expiry: string | null;
    serial: string | null;
    production_date: string | null;
    ais: Record<string, string>;
}

export interface ScannerResolveResponse {
    success: boolean;
    entity_type: 'patient' | 'medication' | 'lab_order' | 'unknown';
    status: 'resolved' | 'expired' | 'blocked' | 'not_found' | 'invalid';
    code: string;
    message: string;
    data: Record<string, unknown>;
    gs1: Gs1DecodedPayload | null;
    warnings: string[];
}

interface ScanHistoryEntry {
    id: number;
    code: string;
    source: ScanInputSource;
    httpStatus: number;
    entityType: ScannerResolveResponse['entity_type'];
    status: ScannerResolveResponse['status'];
    message: string;
    timestamp: string;
}

const props = withDefaults(
    defineProps<{
        sampleCodes?: SampleCodeOption[];
    }>(),
    {
        sampleCodes: () => [],
    },
);

const READER_ELEMENT_ID = 'health-scanner-camera-reader';

const manualCode = ref('');
const soundEnabled = ref(true);
const isResolving = ref(false);
const activeSource = ref<ScanInputSource | null>(null);
const feedbackState = ref<'idle' | 'success' | 'warning' | 'danger'>('idle');
const lastResult = ref<ScannerResolveResponse | null>(null);
const lastHttpStatus = ref<number | null>(null);
const networkError = ref<string | null>(null);
const history = ref<ScanHistoryEntry[]>([]);

let audioContext: AudioContext | null = null;
let feedbackResetTimer: ReturnType<typeof setTimeout> | null = null;
let nextHistoryId = 1;

const {
    isCameraActive,
    cameraError,
    isHidListening,
    startCamera,
    stopCamera,
    onScanSuccess,
} = useHybridScanner({
    readerElementId: READER_ELEMENT_ID,
    hidMaxIntervalMs: 50,
    hidMinLength: 3,
});

const statusBannerClass = computed(() => {
    if (feedbackState.value === 'success') {
        return 'scanner-flash-success';
    }

    if (feedbackState.value === 'warning') {
        return 'scanner-flash-warning';
    }

    if (feedbackState.value === 'danger') {
        return 'scanner-flash-danger';
    }

    return '';
});

const isClinicalConflict = computed(
    () =>
        lastResult.value !== null &&
        (lastResult.value.status === 'expired' ||
            lastResult.value.status === 'blocked'),
);

const patientAllergies = computed<string[]>(() => {
    const raw = lastResult.value?.data?.allergies;

    return Array.isArray(raw) ? raw.map((item) => String(item)) : [];
});

const gs1Entries = computed<Array<[string, string]>>(() => {
    const ais = lastResult.value?.gs1?.ais;

    if (!ais) {
        return [];
    }

    return Object.entries(ais);
});

function ensureAudioContext(): AudioContext | null {
    if (typeof window === 'undefined' || !soundEnabled.value) {
        return null;
    }

    const AudioCtx =
        window.AudioContext ||
        (window as unknown as { webkitAudioContext?: typeof AudioContext })
            .webkitAudioContext;

    if (!AudioCtx) {
        return null;
    }

    if (audioContext === null) {
        audioContext = new AudioCtx();
    }

    if (audioContext.state === 'suspended') {
        void audioContext.resume();
    }

    return audioContext;
}

function playToneSequence(
    notes: Array<{ freq: number; start: number; duration: number; gain: number }>,
    waveform: OscillatorType,
): void {
    const ctx = ensureAudioContext();

    if (!ctx) {
        return;
    }

    const baseTime = ctx.currentTime;

    for (const note of notes) {
        const oscillator = ctx.createOscillator();
        const gainNode = ctx.createGain();

        oscillator.type = waveform;
        oscillator.frequency.setValueAtTime(
            note.freq,
            baseTime + note.start,
        );

        gainNode.gain.setValueAtTime(0.001, baseTime + note.start);
        gainNode.gain.exponentialRampToValueAtTime(
            note.gain,
            baseTime + note.start + 0.015,
        );
        gainNode.gain.exponentialRampToValueAtTime(
            0.001,
            baseTime + note.start + note.duration,
        );

        oscillator.connect(gainNode);
        gainNode.connect(ctx.destination);

        oscillator.start(baseTime + note.start);
        oscillator.stop(baseTime + note.start + note.duration + 0.02);
    }
}

function playSuccessTone(): void {
    playToneSequence(
        [
            { freq: 880, start: 0, duration: 0.09, gain: 0.14 },
            { freq: 1318.5, start: 0.1, duration: 0.14, gain: 0.16 },
        ],
        'sine',
    );
}

function playErrorTone(): void {
    playToneSequence(
        [
            { freq: 240, start: 0, duration: 0.14, gain: 0.16 },
            { freq: 175, start: 0.15, duration: 0.22, gain: 0.18 },
        ],
        'triangle',
    );
}

function triggerVisualFeedback(
    state: 'success' | 'warning' | 'danger',
): void {
    feedbackState.value = state;

    if (feedbackResetTimer !== null) {
        clearTimeout(feedbackResetTimer);
    }

    feedbackResetTimer = setTimeout(() => {
        feedbackState.value = 'idle';
        feedbackResetTimer = null;
    }, 1400);
}

function resolveCsrfToken(): string {
    if (typeof document === 'undefined') {
        return '';
    }

    return (
        document
            .querySelector('meta[name="csrf-token"]')
            ?.getAttribute('content') ?? ''
    );
}

function pushHistory(
    result: ScannerResolveResponse,
    source: ScanInputSource,
    httpStatus: number,
): void {
    history.value.unshift({
        id: nextHistoryId++,
        code: formatDisplayCode(result.code),
        source,
        httpStatus,
        entityType: result.entity_type,
        status: result.status,
        message: result.message,
        timestamp: new Date().toLocaleTimeString('es-VE', {
            hour: '2-digit',
            minute: '2-digit',
            second: '2-digit',
        }),
    });

    if (history.value.length > 8) {
        history.value.pop();
    }
}

function formatDisplayCode(rawCode: string): string {
    return rawCode.replace(/\x1D/g, '<GS>');
}

function formatSourceLabel(source: ScanInputSource | null): string {
    if (source === 'hid') {
        return 'Lector físico (USB/BT)';
    }

    if (source === 'camera') {
        return 'Cámara trasera';
    }

    if (source === 'manual') {
        return 'Ingreso manual';
    }

    return 'Sin lectura aún';
}

function formatEntityLabel(
    entityType: ScannerResolveResponse['entity_type'],
): string {
    if (entityType === 'patient') {
        return 'Paciente';
    }

    if (entityType === 'medication') {
        return 'Medicamento / Insumo';
    }

    if (entityType === 'lab_order') {
        return 'Orden de Laboratorio';
    }

    return 'Código no clasificado';
}

function dataString(key: string): string | null {
    const value = lastResult.value?.data?.[key];

    if (value === null || value === undefined || value === '') {
        return null;
    }

    return String(value);
}

async function resolveCode(
    rawCode: string,
    source: ScanInputSource,
): Promise<void> {
    const cleaned = rawCode.replace(/^[\r\n\t ]+|[\r\n\t ]+$/g, '');

    if (cleaned.length < 2 || isResolving.value) {
        return;
    }

    isResolving.value = true;
    activeSource.value = source;
    networkError.value = null;

    try {
        const response = await axios.post<ScannerResolveResponse>(
            '/api/v1/scanner/resolve',
            {
                codigo: cleaned,
                source,
            },
            {
                withCredentials: true,
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': resolveCsrfToken(),
                },
            },
        );

        lastResult.value = response.data;
        lastHttpStatus.value = response.status;
        pushHistory(response.data, source, response.status);

        if (response.data.warnings && response.data.warnings.length > 0) {
            triggerVisualFeedback('warning');
        } else {
            triggerVisualFeedback('success');
        }

        playSuccessTone();
    } catch (error) {
        if (axios.isAxiosError(error) && error.response) {
            const payload = error.response.data as
                | Partial<ScannerResolveResponse>
                | undefined;

            if (payload && typeof payload.status === 'string') {
                const resolvedError: ScannerResolveResponse = {
                    success: false,
                    entity_type: payload.entity_type ?? 'unknown',
                    status: payload.status,
                    code: payload.code ?? cleaned,
                    message:
                        payload.message ??
                        'No se pudo validar el código escaneado.',
                    data: payload.data ?? {},
                    gs1: payload.gs1 ?? null,
                    warnings: payload.warnings ?? [],
                };

                lastResult.value = resolvedError;
                lastHttpStatus.value = error.response.status;
                pushHistory(resolvedError, source, error.response.status);
            } else {
                const validationMsg =
                    (
                        error.response.data as {
                            message?: string;
                            errors?: { codigo?: string[] };
                        }
                    )?.errors?.codigo?.[0] ??
                    (error.response.data as { message?: string })?.message ??
                    `Error HTTP ${error.response.status} al resolver el código.`;

                networkError.value = validationMsg;
                lastHttpStatus.value = error.response.status;
            }
        } else {
            networkError.value =
                'No se pudo conectar con /api/v1/scanner/resolve. Verifica tu sesión e intenta de nuevo.';
            lastHttpStatus.value = null;
        }

        triggerVisualFeedback('danger');
        playErrorTone();
    } finally {
        isResolving.value = false;
    }
}

async function handleCameraToggle(): Promise<void> {
    if (isCameraActive.value) {
        await stopCamera();

        return;
    }

    await startCamera(READER_ELEMENT_ID);
}

async function handleManualSubmit(): Promise<void> {
    if (manualCode.value.trim().length < 2 || isResolving.value) {
        return;
    }

    await resolveCode(manualCode.value, 'manual');
}

function applySampleCode(sampleCode: string): void {
    manualCode.value = sampleCode;
    void resolveCode(sampleCode, 'manual');
}

function clearCurrentResult(): void {
    lastResult.value = null;
    lastHttpStatus.value = null;
    networkError.value = null;
    feedbackState.value = 'idle';
    manualCode.value = '';
}

const unsubscribeScan = onScanSuccess((code, source) => {
    manualCode.value = formatDisplayCode(code);
    void resolveCode(code, source);
});

onUnmounted(() => {
    unsubscribeScan();

    if (feedbackResetTimer !== null) {
        clearTimeout(feedbackResetTimer);
        feedbackResetTimer = null;
    }

    if (audioContext !== null) {
        void audioContext.close().catch(() => {});
        audioContext = null;
    }
});
</script>

<template>
    <div class="health-scanner" :class="statusBannerClass">
        <div class="row g-4 align-items-start">
            <!-- Columna Principal: Modos Híbridos (HID Pasivo + Cámara bajo demanda) -->
            <div class="col-12 col-lg-7 d-flex flex-column gap-3">
                <div class="card clinic-glass-surface border">
                    <div class="card-body d-flex flex-column gap-3 p-4">
                        <div
                            class="d-flex flex-wrap align-items-center justify-content-between gap-2"
                        >
                            <div class="d-flex align-items-center gap-2">
                                <span
                                    class="scanner-icon-pill d-inline-flex align-items-center justify-content-center rounded-3"
                                    aria-hidden="true"
                                >
                                    <QrCode :size="20" />
                                </span>
                                <div>
                                    <h2
                                        class="clinic-text-title fw-semibold mb-0"
                                    >
                                        Captura Híbrida (HID + Cámara)
                                    </h2>
                                    <p
                                        class="clinic-text-sm text-body-secondary mb-0"
                                    >
                                        Escanea con pistola USB/Bluetooth en
                                        cualquier momento o activa la cámara
                                        trasera.
                                    </p>
                                </div>
                            </div>

                            <button
                                type="button"
                                class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1 scanner-btn"
                                :aria-pressed="soundEnabled"
                                @click="soundEnabled = !soundEnabled"
                            >
                                <Volume2
                                    v-if="soundEnabled"
                                    :size="15"
                                    aria-hidden="true"
                                />
                                <VolumeX
                                    v-else
                                    :size="15"
                                    aria-hidden="true"
                                />
                                <span>{{
                                    soundEnabled
                                        ? 'Audio activo'
                                        : 'Audio silenciado'
                                }}</span>
                            </button>
                        </div>

                        <!-- Barra de estado dual en tiempo real -->
                        <div class="row g-2">
                            <div class="col-12 col-sm-6">
                                <div
                                    class="scanner-mode-tile p-3 rounded-3 border d-flex align-items-center justify-content-between gap-2"
                                >
                                    <div class="d-flex align-items-center gap-2">
                                        <Keyboard
                                            :size="18"
                                            class="text-success flex-shrink-0"
                                            aria-hidden="true"
                                        />
                                        <div>
                                            <div class="clinic-text-sm fw-semibold">
                                                Lector Físico (HID)
                                            </div>
                                            <div
                                                class="clinic-text-xs text-body-secondary"
                                            >
                                                Escucha pasiva (&lt; 50 ms/tecla)
                                            </div>
                                        </div>
                                    </div>
                                    <span
                                        class="badge"
                                        :class="
                                            isHidListening
                                                ? 'text-bg-success'
                                                : 'text-bg-secondary'
                                        "
                                    >
                                        {{
                                            isHidListening
                                                ? 'Activo'
                                                : 'Pausado'
                                        }}
                                    </span>
                                </div>
                            </div>

                            <div class="col-12 col-sm-6">
                                <div
                                    class="scanner-mode-tile p-3 rounded-3 border d-flex align-items-center justify-content-between gap-2"
                                >
                                    <div class="d-flex align-items-center gap-2">
                                        <Camera
                                            :size="18"
                                            :class="
                                                isCameraActive
                                                    ? 'text-primary'
                                                    : 'text-body-secondary'
                                            "
                                            aria-hidden="true"
                                        />
                                        <div>
                                            <div class="clinic-text-sm fw-semibold">
                                                Cámara Trasera
                                            </div>
                                            <div
                                                class="clinic-text-xs text-body-secondary"
                                            >
                                                Cierre automático tras lectura
                                            </div>
                                        </div>
                                    </div>
                                    <button
                                        type="button"
                                        class="btn btn-sm scanner-btn"
                                        :class="
                                            isCameraActive
                                                ? 'btn-danger'
                                                : 'btn-primary'
                                        "
                                        :disabled="isResolving"
                                        @click="handleCameraToggle"
                                    >
                                        <span
                                            class="d-inline-flex align-items-center gap-1"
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
                                                    ? 'Detener'
                                                    : 'Activar'
                                            }}</span>
                                        </span>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- Alerta accionable si falla permiso o dispositivo de cámara -->
                        <div
                            v-if="cameraError"
                            role="alert"
                            class="alert alert-danger scanner-conflict-box d-flex flex-column gap-2 mb-0"
                        >
                            <div class="d-flex align-items-start gap-2">
                                <AlertTriangle
                                    :size="18"
                                    class="flex-shrink-0 mt-1"
                                    aria-hidden="true"
                                />
                                <div class="clinic-text-sm fw-medium">
                                    {{ cameraError }}
                                </div>
                            </div>
                            <div class="d-flex flex-wrap gap-2">
                                <button
                                    type="button"
                                    class="btn btn-sm btn-outline-danger rounded-pill scanner-btn d-inline-flex align-items-center gap-1"
                                    @click="startCamera(READER_ELEMENT_ID)"
                                >
                                    <RefreshCw :size="13" aria-hidden="true" />
                                    <span>Reintentar cámara</span>
                                </button>
                            </div>
                        </div>

                        <!-- Visor de cámara bajo demanda -->
                        <div
                            v-show="isCameraActive"
                            class="scanner-camera-shell rounded-3 border overflow-hidden position-relative"
                        >
                            <div
                                :id="READER_ELEMENT_ID"
                                class="scanner-camera-viewport"
                            ></div>
                            <div
                                class="scanner-camera-caption px-3 py-2 d-flex align-items-center justify-content-between border-top"
                            >
                                <span class="clinic-text-xs text-body-secondary">
                                    Soporta EAN-13, Code 128, QR y GS1
                                    DataMatrix
                                </span>
                                <button
                                    type="button"
                                    class="btn btn-sm btn-outline-secondary scanner-btn"
                                    @click="stopCamera"
                                >
                                    Cerrar cámara
                                </button>
                            </div>
                        </div>

                        <!-- Entrada manual (también valida que el HID ignora input enfocado) -->
                        <form
                            class="d-flex flex-column gap-2"
                            @submit.prevent="handleManualSubmit"
                        >
                            <label
                                for="health-scanner-manual-input"
                                class="form-label clinic-text-sm fw-semibold mb-0"
                            >
                                Código manual o ráfaga de prueba
                            </label>
                            <div class="input-group">
                                <span class="input-group-text">
                                    <Barcode :size="16" aria-hidden="true" />
                                </span>
                                <input
                                    id="health-scanner-manual-input"
                                    v-model="manualCode"
                                    type="text"
                                    class="form-control"
                                    placeholder="Ej: PAC-4, LAB-..., 7501234567893 o (01)07501234567893(17)280630(10)LOTE"
                                    autocomplete="off"
                                />
                                <button
                                    type="submit"
                                    class="btn btn-primary scanner-btn"
                                    :disabled="
                                        isResolving ||
                                        manualCode.trim().length < 2
                                    "
                                >
                                    {{
                                        isResolving
                                            ? 'Validando...'
                                            : 'Resolver'
                                    }}
                                </button>
                            </div>
                            <div class="clinic-text-xs text-body-secondary">
                                Mientras escribes dentro de este campo, el
                                listener HID global se suspende automáticamente
                                para no interferir con la captura humana.
                            </div>
                        </form>

                        <!-- Chips rápidos de prueba con datos reales del entorno -->
                        <div
                            v-if="props.sampleCodes.length > 0"
                            class="d-flex flex-column gap-2 pt-2 border-top"
                        >
                            <span
                                class="clinic-text-xs fw-semibold text-body-secondary text-uppercase"
                            >
                                Códigos de prueba rápida (datos en vivo)
                            </span>
                            <div class="d-flex flex-wrap gap-2">
                                <button
                                    v-for="sample in props.sampleCodes"
                                    :key="sample.code"
                                    type="button"
                                    class="btn btn-sm btn-outline-secondary rounded-pill scanner-btn"
                                    :disabled="isResolving"
                                    :title="sample.note"
                                    @click="applySampleCode(sample.code)"
                                >
                                    {{ sample.label }}
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Columna Inspector (Maestro-Detalle Sticky) -->
            <div class="col-12 col-lg-5 scanner-inspector-sticky">
                <div class="card clinic-glass-surface border">
                    <div class="card-body d-flex flex-column gap-3 p-4">
                        <div
                            class="d-flex align-items-center justify-content-between gap-2"
                        >
                            <div>
                                <h3 class="clinic-text-title fw-semibold mb-0">
                                    Resultado de Validación
                                </h3>
                                <span
                                    class="clinic-text-xs text-body-secondary"
                                >
                                    Origen: {{ formatSourceLabel(activeSource) }}
                                </span>
                            </div>

                            <button
                                v-if="lastResult || networkError"
                                type="button"
                                class="btn btn-sm btn-outline-secondary scanner-btn d-inline-flex align-items-center gap-1"
                                @click="clearCurrentResult"
                            >
                                <Trash2 :size="14" aria-hidden="true" />
                                <span>Limpiar</span>
                            </button>
                        </div>

                        <!-- Estado 6: Loading con Skeleton estructural -->
                        <div
                            v-if="isResolving"
                            class="d-flex flex-column gap-2 placeholder-glow py-2"
                            aria-live="polite"
                        >
                            <span class="placeholder col-5 rounded"></span>
                            <span class="placeholder col-10 rounded"></span>
                            <span class="placeholder col-8 rounded"></span>
                            <div class="row g-2 mt-1">
                                <div class="col-6">
                                    <span
                                        class="placeholder col-12 rounded py-3"
                                    ></span>
                                </div>
                                <div class="col-6">
                                    <span
                                        class="placeholder col-12 rounded py-3"
                                    ></span>
                                </div>
                            </div>
                        </div>

                        <!-- Error de red / validación request -->
                        <div
                            v-else-if="networkError"
                            role="alert"
                            class="alert alert-danger scanner-conflict-box d-flex flex-column gap-2 mb-0"
                        >
                            <div class="d-flex align-items-start gap-2">
                                <XCircle
                                    :size="18"
                                    class="flex-shrink-0 mt-1"
                                    aria-hidden="true"
                                />
                                <span class="clinic-text-sm fw-medium">{{
                                    networkError
                                }}</span>
                            </div>
                            <div class="d-flex flex-wrap gap-2">
                                <button
                                    type="button"
                                    class="btn btn-sm btn-outline-danger rounded-pill scanner-btn"
                                    @click="clearCurrentResult"
                                >
                                    Descartar
                                </button>
                            </div>
                        </div>

                        <!-- Resultado clínico estructurado -->
                        <div
                            v-else-if="lastResult"
                            class="d-flex flex-column gap-3"
                            aria-live="polite"
                        >
                            <!-- Alerta crítica por vencimiento o lote bloqueado (HTTP 422) -->
                            <div
                                v-if="isClinicalConflict"
                                role="alert"
                                class="alert alert-danger scanner-conflict-box d-flex flex-column gap-2 mb-0"
                            >
                                <div
                                    class="d-flex align-items-center justify-content-between gap-2"
                                >
                                    <span
                                        class="d-inline-flex align-items-center gap-1 fw-semibold clinic-text-sm"
                                    >
                                        <ShieldAlert
                                            :size="18"
                                            aria-hidden="true"
                                        />
                                        <span>{{
                                            lastResult.status === 'expired'
                                                ? 'Medicamento Vencido'
                                                : 'Lote Bloqueado'
                                        }}</span>
                                    </span>
                                    <span class="badge text-bg-danger">
                                        HTTP {{ lastHttpStatus }}
                                    </span>
                                </div>
                                <p class="clinic-text-sm mb-0">
                                    {{ lastResult.message }}
                                </p>
                                <div class="d-flex flex-wrap gap-2">
                                    <button
                                        type="button"
                                        class="btn btn-sm btn-outline-danger rounded-pill scanner-btn"
                                        @click="handleCameraToggle"
                                    >
                                        Escanear otro envase
                                    </button>
                                    <button
                                        type="button"
                                        class="btn btn-sm btn-outline-secondary rounded-pill scanner-btn"
                                        @click="clearCurrentResult"
                                    >
                                        Limpiar alerta
                                    </button>
                                </div>
                            </div>

                            <!-- Tarjeta estándar (200 OK o 404 No encontrado) -->
                            <div
                                v-else
                                class="p-3 rounded-3 border d-flex flex-column gap-2"
                                :class="
                                    lastResult.success
                                        ? 'border-success-subtle bg-success-subtle text-success-emphasis'
                                        : 'border-warning-subtle bg-warning-subtle text-warning-emphasis'
                                "
                            >
                                <div
                                    class="d-flex align-items-center justify-content-between gap-2"
                                >
                                    <span
                                        class="d-inline-flex align-items-center gap-2 fw-semibold clinic-text-sm"
                                    >
                                        <CheckCircle2
                                            v-if="lastResult.success"
                                            :size="18"
                                            aria-hidden="true"
                                        />
                                        <AlertTriangle
                                            v-else
                                            :size="18"
                                            aria-hidden="true"
                                        />
                                        <span>{{
                                            formatEntityLabel(
                                                lastResult.entity_type,
                                            )
                                        }}</span>
                                    </span>
                                    <span
                                        class="badge"
                                        :class="
                                            lastResult.success
                                                ? 'text-bg-success'
                                                : 'text-bg-warning'
                                        "
                                    >
                                        HTTP {{ lastHttpStatus }}
                                    </span>
                                </div>
                                <p class="clinic-text-sm mb-0">
                                    {{ lastResult.message }}
                                </p>
                            </div>

                            <!-- Soft warnings no bloqueantes -->
                            <div
                                v-if="lastResult.warnings.length > 0"
                                class="d-flex flex-column gap-1"
                            >
                                <span
                                    v-for="(warning, idx) in lastResult.warnings"
                                    :key="idx"
                                    class="badge text-bg-warning text-wrap text-start py-2 px-3 fw-medium"
                                >
                                    {{ warning }}
                                </span>
                            </div>

                            <!-- Detalle de Paciente -->
                            <div
                                v-if="
                                    lastResult.entity_type === 'patient' &&
                                    dataString('full_name')
                                "
                                class="p-3 rounded-3 border bg-body-tertiary d-flex flex-column gap-2"
                            >
                                <div
                                    class="d-flex align-items-center gap-2 fw-semibold clinic-text-sm"
                                >
                                    <UserCheck :size="16" aria-hidden="true" />
                                    <span>{{ dataString('full_name') }}</span>
                                </div>
                                <div class="row g-2 clinic-text-xs">
                                    <div class="col-6">
                                        <span class="text-body-secondary">
                                            Historia (MRN):
                                        </span>
                                        <div class="fw-semibold">
                                            {{ dataString('mrn') ?? 'Sin MRN' }}
                                        </div>
                                    </div>
                                    <div class="col-6">
                                        <span class="text-body-secondary">
                                            Cédula:
                                        </span>
                                        <div class="fw-semibold">
                                            {{ dataString('dni') ?? 'N/D' }}
                                        </div>
                                    </div>
                                    <div class="col-6">
                                        <span class="text-body-secondary">
                                            Grupo Sanguíneo:
                                        </span>
                                        <div class="fw-semibold">
                                            {{
                                                dataString('blood_type') ??
                                                'N/D'
                                            }}
                                        </div>
                                    </div>
                                    <div class="col-6">
                                        <span class="text-body-secondary">
                                            Alergias:
                                        </span>
                                        <div class="fw-semibold">
                                            {{
                                                patientAllergies.length > 0
                                                    ? patientAllergies.join(
                                                          ', ',
                                                      )
                                                    : 'Ninguna registrada'
                                            }}
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Detalle de Medicamento / Insumo -->
                            <div
                                v-else-if="
                                    lastResult.entity_type === 'medication' &&
                                    dataString('item_name')
                                "
                                class="p-3 rounded-3 border bg-body-tertiary d-flex flex-column gap-2"
                            >
                                <div
                                    class="d-flex align-items-center gap-2 fw-semibold clinic-text-sm"
                                >
                                    <Pill :size="16" aria-hidden="true" />
                                    <span>{{ dataString('item_name') }}</span>
                                </div>
                                <div class="row g-2 clinic-text-xs">
                                    <div class="col-6">
                                        <span class="text-body-secondary">
                                            Ubicación:
                                        </span>
                                        <div class="fw-semibold">
                                            {{ dataString('cart_name') }}
                                        </div>
                                    </div>
                                    <div class="col-6">
                                        <span class="text-body-secondary">
                                            Stock disponible:
                                        </span>
                                        <div class="fw-semibold">
                                            {{ dataString('quantity') }}
                                            {{ dataString('unit') }}
                                        </div>
                                    </div>
                                    <div class="col-6">
                                        <span class="text-body-secondary">
                                            Lote (AI 10):
                                        </span>
                                        <div class="fw-semibold">
                                            {{
                                                dataString('lot_number') ??
                                                'N/D'
                                            }}
                                        </div>
                                    </div>
                                    <div class="col-6">
                                        <span class="text-body-secondary">
                                            Vencimiento (AI 17):
                                        </span>
                                        <div class="fw-semibold">
                                            {{
                                                dataString('expires_at') ??
                                                'N/D'
                                            }}
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Detalle de Orden de Laboratorio -->
                            <div
                                v-else-if="
                                    lastResult.entity_type === 'lab_order' &&
                                    dataString('activity_code')
                                "
                                class="p-3 rounded-3 border bg-body-tertiary d-flex flex-column gap-2"
                            >
                                <div
                                    class="d-flex align-items-center gap-2 fw-semibold clinic-text-sm"
                                >
                                    <FlaskConical
                                        :size="16"
                                        aria-hidden="true"
                                    />
                                    <span>{{
                                        dataString('lab_test_name') ??
                                        dataString('title')
                                    }}</span>
                                </div>
                                <div class="row g-2 clinic-text-xs">
                                    <div class="col-6">
                                        <span class="text-body-secondary">
                                            Código Orden:
                                        </span>
                                        <div class="fw-semibold">
                                            {{ dataString('activity_code') }}
                                        </div>
                                    </div>
                                    <div class="col-6">
                                        <span class="text-body-secondary">
                                            Paciente:
                                        </span>
                                        <div class="fw-semibold">
                                            {{ dataString('patient_name') }}
                                        </div>
                                    </div>
                                    <div class="col-6">
                                        <span class="text-body-secondary">
                                            MRN:
                                        </span>
                                        <div class="fw-semibold">
                                            {{ dataString('mrn') }}
                                        </div>
                                    </div>
                                    <div class="col-6">
                                        <span class="text-body-secondary">
                                            Bandera / Estado:
                                        </span>
                                        <div class="fw-semibold">
                                            {{
                                                dataString('lab_flag') ??
                                                'Pendiente'
                                            }}
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Desglose de Identificadores GS1 si aplica -->
                            <div
                                v-if="gs1Entries.length > 0"
                                class="p-3 rounded-3 border d-flex flex-column gap-2"
                            >
                                <span
                                    class="clinic-text-xs fw-semibold text-body-secondary text-uppercase"
                                >
                                    Segmentos GS1 decodificados
                                </span>
                                <div class="d-flex flex-wrap gap-2">
                                    <span
                                        v-for="[ai, value] in gs1Entries"
                                        :key="ai"
                                        class="badge text-bg-secondary font-monospace"
                                    >
                                        ({{ ai }}) {{ value }}
                                    </span>
                                </div>
                            </div>
                        </div>

                        <!-- Estado 5: Vacío inicial -->
                        <div
                            v-else
                            class="text-center py-4 px-2 d-flex flex-column align-items-center gap-2 text-body-secondary"
                        >
                            <QrCode :size="28" aria-hidden="true" />
                            <div class="clinic-text-sm fw-medium">
                                Esperando primera lectura
                            </div>
                            <p class="clinic-text-xs mb-0">
                                Dispara el lector físico, abre la cámara o elige
                                uno de los códigos de prueba rápida.
                            </p>
                        </div>

                        <!-- Historial reciente de lecturas -->
                        <div
                            v-if="history.length > 0"
                            class="pt-3 border-top d-flex flex-column gap-2"
                        >
                            <span
                                class="clinic-text-xs fw-semibold text-body-secondary text-uppercase"
                            >
                                Historial de esta sesión
                            </span>
                            <ul class="list-group list-group-flush">
                                <li
                                    v-for="entry in history"
                                    :key="entry.id"
                                    class="list-group-item bg-transparent px-0 py-2 d-flex align-items-center justify-content-between gap-2"
                                >
                                    <div class="text-truncate">
                                        <div
                                            class="clinic-text-xs fw-semibold font-monospace text-truncate"
                                        >
                                            {{ entry.code }}
                                        </div>
                                        <div
                                            class="clinic-text-xs text-body-secondary text-truncate"
                                        >
                                            {{ entry.timestamp }} ·
                                            {{ formatSourceLabel(entry.source) }}
                                        </div>
                                    </div>
                                    <span
                                        class="badge flex-shrink-0"
                                        :class="
                                            entry.httpStatus === 200
                                                ? 'text-bg-success'
                                                : entry.httpStatus === 422
                                                  ? 'text-bg-danger'
                                                  : 'text-bg-warning'
                                        "
                                    >
                                        {{ entry.httpStatus }}
                                    </span>
                                </li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<style scoped>
.health-scanner {
    border-radius: var(--bs-border-radius-lg);
    transition: box-shadow 150ms cubic-bezier(0.16, 1, 0.3, 1);
}

.scanner-flash-success {
    box-shadow: 0 0 0 2px var(--bs-success);
}

.scanner-flash-warning {
    box-shadow: 0 0 0 2px var(--bs-warning);
}

.scanner-flash-danger {
    box-shadow: 0 0 0 2px var(--bs-danger);
}

.scanner-icon-pill {
    width: 2.5rem;
    height: 2.5rem;
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    border: 1px solid var(--bs-primary-border-subtle);
}

.scanner-mode-tile {
    background-color: var(--bs-tertiary-bg);
    border-color: var(--bs-border-color);
}

.scanner-camera-shell {
    background-color: var(--bs-tertiary-bg);
}

.scanner-camera-viewport {
    width: 100%;
    min-height: 240px;
}

.scanner-camera-caption {
    background-color: var(--bs-secondary-bg);
}

.scanner-conflict-box {
    border: 2px dashed var(--bs-danger);
    background-color: var(--bs-danger-bg-subtle);
    color: var(--bs-danger-text-emphasis);
}

.scanner-inspector-sticky {
    position: sticky;
    top: calc(var(--app-header-height, 3.5rem) + 1rem);
}

.scanner-btn {
    transition:
        background-color 150ms cubic-bezier(0.16, 1, 0.3, 1),
        border-color 150ms cubic-bezier(0.16, 1, 0.3, 1),
        color 150ms cubic-bezier(0.16, 1, 0.3, 1),
        transform 150ms cubic-bezier(0.16, 1, 0.3, 1);
}

.scanner-btn:hover:not(:disabled) {
    transform: translateY(-1px);
}

.scanner-btn:focus-visible {
    outline: 2px solid var(--bs-primary);
    outline-offset: 2px;
}

.scanner-btn:active:not(:disabled) {
    transform: scale(0.98);
}

.scanner-btn:disabled {
    background-color: var(--bs-secondary-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-secondary-color);
    opacity: 1;
    cursor: not-allowed;
}

@media (max-width: 991.98px) {
    .scanner-inspector-sticky {
        position: static;
    }
}

@media (prefers-reduced-motion: reduce) {
    .health-scanner,
    .scanner-btn {
        transition: none;
    }

    .scanner-btn:hover:not(:disabled),
    .scanner-btn:active:not(:disabled) {
        transform: none;
    }
}
</style>
