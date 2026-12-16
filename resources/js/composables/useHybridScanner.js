import {
    Html5Qrcode,
    Html5QrcodeScannerState,
    Html5QrcodeSupportedFormats,
} from 'html5-qrcode';
import { nextTick, onMounted, onUnmounted, ref } from 'vue';

const DEFAULT_HID_MAX_INTERVAL_MS = 50;
const DEFAULT_HID_MIN_LENGTH = 3;
const DEFAULT_DUPLICATE_COOLDOWN_MS = 1200;
const HID_IDLE_RESET_MS = 180;

const MODIFIER_KEYS = new Set([
    'Shift',
    'Control',
    'Alt',
    'Meta',
    'CapsLock',
    'NumLock',
    'ScrollLock',
    'Escape',
    'ArrowUp',
    'ArrowDown',
    'ArrowLeft',
    'ArrowRight',
]);

const SUPPORTED_CLINICAL_FORMATS = [
    Html5QrcodeSupportedFormats.QR_CODE,
    Html5QrcodeSupportedFormats.DATA_MATRIX,
    Html5QrcodeSupportedFormats.CODE_128,
    Html5QrcodeSupportedFormats.CODE_39,
    Html5QrcodeSupportedFormats.CODE_93,
    Html5QrcodeSupportedFormats.EAN_13,
    Html5QrcodeSupportedFormats.EAN_8,
    Html5QrcodeSupportedFormats.UPC_A,
    Html5QrcodeSupportedFormats.UPC_E,
    Html5QrcodeSupportedFormats.ITF,
    Html5QrcodeSupportedFormats.PDF_417,
    Html5QrcodeSupportedFormats.AZTEC,
];

function isEditableElement(target) {
    if (!(target instanceof HTMLElement)) {
        return false;
    }

    const tagName = target.tagName;

    if (
        tagName === 'INPUT' ||
        tagName === 'TEXTAREA' ||
        tagName === 'SELECT'
    ) {
        return true;
    }

    if (target.isContentEditable) {
        return true;
    }

    return Boolean(
        target.closest('input, textarea, select, [contenteditable="true"]'),
    );
}

function mapCameraErrorMessage(error) {
    const rawName =
        error && typeof error === 'object' && 'name' in error
            ? String(error.name)
            : '';
    const rawMessage =
        error instanceof Error ? error.message : String(error ?? '');

    if (
        rawName === 'NotAllowedError' ||
        rawName === 'PermissionDeniedError' ||
        /permission/i.test(rawMessage)
    ) {
        return 'Permiso de cámara denegado. Habilita el acceso a la cámara en el navegador para escanear códigos.';
    }

    if (
        rawName === 'NotFoundError' ||
        rawName === 'DevicesNotFoundError' ||
        /not found|requested device/i.test(rawMessage)
    ) {
        return 'No se detectó ninguna cámara disponible en este dispositivo.';
    }

    if (
        rawName === 'NotReadableError' ||
        rawName === 'TrackStartError' ||
        /in use|could not start/i.test(rawMessage)
    ) {
        return 'La cámara está siendo utilizada por otra aplicación o pestaña.';
    }

    if (rawName === 'OverconstrainedError') {
        return 'No se pudo inicializar la cámara trasera solicitada en este dispositivo.';
    }

    return rawMessage !== ''
        ? `No se pudo iniciar la cámara: ${rawMessage}`
        : 'No se pudo iniciar la cámara del dispositivo.';
}

function releaseContainerVideoStreams(elementId) {
    if (typeof document === 'undefined' || !elementId) {
        return;
    }

    const container = document.getElementById(elementId);

    if (!container) {
        return;
    }

    const videos = container.querySelectorAll('video');

    for (const video of videos) {
        const stream = video.srcObject;

        if (stream && typeof stream.getTracks === 'function') {
            for (const track of stream.getTracks()) {
                track.stop();
            }
        }

        video.srcObject = null;
    }
}

export function useHybridScanner(options = {}) {
    const defaultElementId =
        options.readerElementId ?? 'health-scanner-camera-reader';
    const hidMaxIntervalMs =
        options.hidMaxIntervalMs ?? DEFAULT_HID_MAX_INTERVAL_MS;
    const hidMinLength = options.hidMinLength ?? DEFAULT_HID_MIN_LENGTH;
    const duplicateCooldownMs =
        options.duplicateCooldownMs ?? DEFAULT_DUPLICATE_COOLDOWN_MS;
    const enableHid = options.enableHid ?? true;

    const isCameraActive = ref(false);
    const cameraError = ref(null);
    const isHidListening = ref(false);
    const lastSource = ref(null);

    const scanListeners = new Set();

    if (typeof options.onScanSuccess === 'function') {
        scanListeners.add(options.onScanSuccess);
    }

    let hidBuffer = '';
    let keyIntervals = [];
    let lastKeyTimestamp = 0;
    let idleTimerId = null;

    let lastEmittedCode = '';
    let lastEmittedAt = 0;

    let html5QrcodeInstance = null;
    let activeReaderElementId = defaultElementId;
    let isStartingCamera = false;
    let isProcessingCameraDecode = false;

    function resetHidBuffer() {
        hidBuffer = '';
        keyIntervals = [];
        lastKeyTimestamp = 0;

        if (idleTimerId !== null) {
            clearTimeout(idleTimerId);
            idleTimerId = null;
        }
    }

    function scheduleIdleReset() {
        if (idleTimerId !== null) {
            clearTimeout(idleTimerId);
        }

        idleTimerId = setTimeout(() => {
            resetHidBuffer();
        }, HID_IDLE_RESET_MS);
    }

    function emitScanSuccess(rawCode, source) {
        const code = String(rawCode ?? '').replace(/^[\r\n]+|[\r\n]+$/g, '');

        if (code.trim() === '') {
            return;
        }

        const now = Date.now();

        if (
            code === lastEmittedCode &&
            now - lastEmittedAt < duplicateCooldownMs
        ) {
            return;
        }

        lastEmittedCode = code;
        lastEmittedAt = now;
        lastSource.value = source;

        for (const listener of scanListeners) {
            listener(code, source);
        }
    }

    function hasScannerSpeed() {
        if (keyIntervals.length === 0) {
            return false;
        }

        const averageInterval =
            keyIntervals.reduce((acc, value) => acc + value, 0) /
            keyIntervals.length;

        return averageInterval <= hidMaxIntervalMs;
    }

    function handleGlobalKeydown(event) {
        if (!isHidListening.value || event.isComposing) {
            return;
        }

        if (isEditableElement(event.target)) {
            resetHidBuffer();

            return;
        }

        if (MODIFIER_KEYS.has(event.key)) {
            return;
        }

        const now = performance.now();

        // Physical GS1 scanners often transmit FNC1 (ASCII 29 / GS) as Ctrl + ].
        if (event.ctrlKey && !event.altKey && !event.metaKey && event.key === ']') {
            if (
                hidBuffer.length > 0 &&
                now - lastKeyTimestamp <= hidMaxIntervalMs
            ) {
                event.preventDefault();
                keyIntervals.push(now - lastKeyTimestamp);
                hidBuffer += String.fromCharCode(29);
                lastKeyTimestamp = now;
                scheduleIdleReset();
            }

            return;
        }

        if (event.ctrlKey || event.altKey || event.metaKey) {
            resetHidBuffer();

            return;
        }

        if (event.key === 'Enter' || event.key === 'Tab') {
            const deltaFromLast = now - lastKeyTimestamp;
            const validScan =
                hidBuffer.length >= hidMinLength &&
                deltaFromLast <= hidMaxIntervalMs * 2 &&
                hasScannerSpeed();

            if (validScan) {
                event.preventDefault();
                const capturedCode = hidBuffer;
                resetHidBuffer();
                emitScanSuccess(capturedCode, 'hid');

                return;
            }

            resetHidBuffer();

            return;
        }

        if (event.key.length !== 1) {
            resetHidBuffer();

            return;
        }

        if (hidBuffer.length > 0) {
            const delta = now - lastKeyTimestamp;

            if (delta > hidMaxIntervalMs) {
                resetHidBuffer();
            } else {
                keyIntervals.push(delta);
            }
        }

        hidBuffer += event.key;
        lastKeyTimestamp = now;
        scheduleIdleReset();
    }

    function onScanSuccess(callback) {
        if (typeof callback !== 'function') {
            return () => {};
        }

        scanListeners.add(callback);

        return () => {
            scanListeners.delete(callback);
        };
    }

    async function stopCamera() {
        isStartingCamera = false;
        const instance = html5QrcodeInstance;
        html5QrcodeInstance = null;

        if (instance) {
            try {
                const state = instance.getState();

                if (
                    state === Html5QrcodeScannerState.SCANNING ||
                    state === Html5QrcodeScannerState.PAUSED
                ) {
                    await instance.stop();
                }
            } catch {
                // Ignore stop errors if stream already closed by browser.
            }

            try {
                instance.clear();
            } catch {
                // Ignore DOM cleanup errors if component already unmounted.
            }
        }

        releaseContainerVideoStreams(activeReaderElementId);
        isCameraActive.value = false;
        isProcessingCameraDecode = false;
    }

    async function startCamera(elementId = defaultElementId) {
        if (isCameraActive.value || isStartingCamera) {
            return;
        }

        if (
            typeof window === 'undefined' ||
            typeof navigator === 'undefined' ||
            !navigator.mediaDevices ||
            typeof navigator.mediaDevices.getUserMedia !== 'function'
        ) {
            cameraError.value =
                'Este navegador o contexto (requiere HTTPS o localhost) no permite acceso a la cámara.';

            return;
        }

        isStartingCamera = true;
        isProcessingCameraDecode = false;
        cameraError.value = null;
        activeReaderElementId = elementId;

        try {
            await nextTick();

            const targetContainer = document.getElementById(
                activeReaderElementId,
            );

            if (!targetContainer) {
                throw new Error(
                    `No se encontró el contenedor de cámara #${activeReaderElementId}.`,
                );
            }

            const scanner = new Html5Qrcode(activeReaderElementId, {
                verbose: false,
                formatsToSupport: SUPPORTED_CLINICAL_FORMATS,
            });

            html5QrcodeInstance = scanner;

            await scanner.start(
                { facingMode: 'environment' },
                {
                    fps: 10,
                    qrbox: (viewfinderWidth, viewfinderHeight) => {
                        const minEdge = Math.min(
                            viewfinderWidth,
                            viewfinderHeight,
                        );
                        const boxSize = Math.max(
                            160,
                            Math.min(300, Math.floor(minEdge * 0.72)),
                        );

                        return {
                            width: boxSize,
                            height: boxSize,
                        };
                    },
                    aspectRatio: 1.333334,
                },
                async (decodedText) => {
                    if (isProcessingCameraDecode) {
                        return;
                    }

                    isProcessingCameraDecode = true;
                    await stopCamera();
                    emitScanSuccess(decodedText, 'camera');
                },
                () => {
                    // Per-frame decode misses are expected while framing a barcode.
                },
            );

            isCameraActive.value = true;
        } catch (error) {
            cameraError.value = mapCameraErrorMessage(error);
            await stopCamera();
        } finally {
            isStartingCamera = false;
        }
    }

    onMounted(() => {
        if (enableHid && typeof window !== 'undefined') {
            window.addEventListener('keydown', handleGlobalKeydown, true);
            isHidListening.value = true;
        }
    });

    onUnmounted(() => {
        if (typeof window !== 'undefined') {
            window.removeEventListener('keydown', handleGlobalKeydown, true);
        }

        isHidListening.value = false;
        resetHidBuffer();
        scanListeners.clear();
        void stopCamera();
    });

    return {
        isCameraActive,
        cameraError,
        isHidListening,
        lastSource,
        startCamera,
        stopCamera,
        onScanSuccess,
    };
}
