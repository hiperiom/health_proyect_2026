import axios from 'axios';
import QRCode from 'qrcode';
import { computed, onUnmounted, ref } from 'vue';

export interface TotemChallengeState {
    challenge_uuid: string;
    nonce: string;
    totem_code: string;
    service_area: string;
    issued_at: string;
    expires_at: string;
    ttl_seconds: number;
    qr_json: string;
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

export function useTotemDisplay(initial: {
    defaultTotemCode: string;
    defaultServiceArea: string;
    healthCenterId?: number | null;
    ambulatoryId?: number | null;
}) {
    const totemCode = ref(initial.defaultTotemCode);
    const serviceArea = ref(initial.defaultServiceArea);
    const challenge = ref<TotemChallengeState | null>(null);
    const qrDataUrl = ref<string | null>(null);
    const secondsRemaining = ref(0);
    const ttlTotalSeconds = ref(45);
    const isRotating = ref(false);
    const isRunning = ref(false);
    const errorMessage = ref<string | null>(null);

    let rotationTimer: ReturnType<typeof setTimeout> | null = null;
    let countdownTimer: ReturnType<typeof setInterval> | null = null;

    const remainingRatio = computed<number>(() => {
        if (ttlTotalSeconds.value <= 0) {
            return 0;
        }

        return Math.max(
            0,
            Math.min(100, Math.round((secondsRemaining.value / ttlTotalSeconds.value) * 100)),
        );
    });

    function clearTimers(): void {
        if (rotationTimer !== null) {
            clearTimeout(rotationTimer);
            rotationTimer = null;
        }

        if (countdownTimer !== null) {
            clearInterval(countdownTimer);
            countdownTimer = null;
        }
    }

    async function rotateChallenge(): Promise<void> {
        if (isRotating.value) {
            return;
        }

        isRotating.value = true;
        errorMessage.value = null;

        try {
            const response = await axios.post<{
                success: boolean;
                data: TotemChallengeState;
            }>(
                '/api/v1/attendance/totem/challenges',
                {
                    totem_code: totemCode.value.trim(),
                    service_area: serviceArea.value.trim(),
                    health_center_id: initial.healthCenterId ?? null,
                    ambulatory_id: initial.ambulatoryId ?? null,
                    ttl_seconds: 45,
                },
                {
                    withCredentials: true,
                    headers: {
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': resolveCsrfToken(),
                    },
                },
            );

            challenge.value = response.data.data;
            ttlTotalSeconds.value = response.data.data.ttl_seconds;
            secondsRemaining.value = response.data.data.ttl_seconds;

            qrDataUrl.value = await QRCode.toDataURL(
                response.data.data.qr_json,
                {
                    width: 280,
                    margin: 2,
                    errorCorrectionLevel: 'M',
                },
            );

            clearTimers();

            countdownTimer = setInterval(() => {
                if (secondsRemaining.value > 0) {
                    secondsRemaining.value -= 1;
                }
            }, 1000);

            // Rotate before TTL expires so staff always have a fresh nonce on screen.
            const nextRotationMs = Math.max(
                15000,
                (response.data.data.ttl_seconds - 10) * 1000,
            );

            if (isRunning.value) {
                rotationTimer = setTimeout(() => {
                    void rotateChallenge();
                }, nextRotationMs);
            }
        } catch (error) {
            errorMessage.value =
                error instanceof Error
                    ? error.message
                    : 'No se pudo emitir un nuevo reto QR desde el servidor.';
        } finally {
            isRotating.value = false;
        }
    }

    function startAutoRotation(): void {
        isRunning.value = true;
        void rotateChallenge();
    }

    function stopAutoRotation(): void {
        isRunning.value = false;
        clearTimers();
    }

    onUnmounted(() => {
        stopAutoRotation();
    });

    return {
        totemCode,
        serviceArea,
        challenge,
        qrDataUrl,
        secondsRemaining,
        ttlTotalSeconds,
        remainingRatio,
        isRotating,
        isRunning,
        errorMessage,
        rotateChallenge,
        startAutoRotation,
        stopAutoRotation,
    };
}
