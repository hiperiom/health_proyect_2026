import axios from 'axios';
import { onMounted, onUnmounted, ref } from 'vue';
import type { DeviceBindingSummary } from '@/services/attendanceCrypto';
import {
    buildCanonicalChallengePayload,
    clearDeviceBinding,
    generateDeviceKeyPair,
    getDeviceBinding,
    isWebCryptoAvailable,
    saveDeviceBinding,
    signChallengePayload,
} from '@/services/attendanceCrypto';

export type AttendanceStateValue =
    | 'FUERA_DE_TURNO'
    | 'EN_JORNADA'
    | 'EN_PAUSA'
    | 'FINALIZADA';

export type AttendanceEventValue =
    | 'clock_in'
    | 'pause_start'
    | 'pause_end'
    | 'clock_out';

export interface AllowedEventOption {
    value: AttendanceEventValue;
    label: string;
}

export interface TotemChallengePayload {
    v: number;
    challenge_uuid: string;
    nonce: string;
    totem_code: string;
    service_area: string;
    issued_at: string;
    expires_at: string;
}

export interface ClockLogSummary {
    id: number;
    event_type: string;
    event_label: string;
    previous_state: string;
    new_state: string;
    service_area: string | null;
    is_coverage_shift: boolean;
    server_occurred_at: string;
    payload_hash_short?: string;
    notes: string | null;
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

function extractAxiosError(error: unknown, fallback: string): string {
    if (axios.isAxiosError(error) && error.response) {
        const data = error.response.data as {
            message?: string;
            errors?: Record<string, string[]>;
        };

        if (data?.errors) {
            const firstKey = Object.keys(data.errors)[0];

            if (firstKey && data.errors[firstKey]?.[0]) {
                return data.errors[firstKey][0];
            }
        }

        if (typeof data?.message === 'string' && data.message !== '') {
            return data.message;
        }
    }

    if (error instanceof Error && error.message !== '') {
        return error.message;
    }

    return fallback;
}

export function parseChallengeInput(raw: string): TotemChallengePayload | null {
    const trimmed = raw.trim();

    if (trimmed === '') {
        return null;
    }

    try {
        const parsed = JSON.parse(trimmed) as Partial<TotemChallengePayload>;

        if (
            typeof parsed.challenge_uuid === 'string' &&
            typeof parsed.nonce === 'string' &&
            typeof parsed.totem_code === 'string'
        ) {
            return {
                v: typeof parsed.v === 'number' ? parsed.v : 1,
                challenge_uuid: parsed.challenge_uuid,
                nonce: parsed.nonce,
                totem_code: parsed.totem_code,
                service_area:
                    typeof parsed.service_area === 'string'
                        ? parsed.service_area
                        : 'General',
                issued_at:
                    typeof parsed.issued_at === 'string'
                        ? parsed.issued_at
                        : '',
                expires_at:
                    typeof parsed.expires_at === 'string'
                        ? parsed.expires_at
                        : '',
            };
        }

        return null;
    } catch {
        return null;
    }
}

export function useAttendancePwa(initial: {
    currentState: AttendanceStateValue;
    currentStateLabel: string;
    allowedEvents: AllowedEventOption[];
    recentLogs: ClockLogSummary[];
}) {
    const webCryptoSupported = ref(isWebCryptoAvailable());
    const localBinding = ref<DeviceBindingSummary | null>(null);
    const loadingBinding = ref(true);

    const currentState = ref<AttendanceStateValue>(initial.currentState);
    const currentStateLabel = ref<string>(initial.currentStateLabel);
    const allowedEvents = ref<AllowedEventOption[]>([...initial.allowedEvents]);
    const recentLogs = ref<ClockLogSummary[]>([...initial.recentLogs]);

    const isSubmitting = ref(false);
    const errorMessage = ref<string | null>(null);
    const successMessage = ref<string | null>(null);
    const lockUntilIso = ref<string | null>(null);

    let feedbackTimer: ReturnType<typeof setTimeout> | null = null;

    function clearMessagesAfterDelay(): void {
        if (feedbackTimer !== null) {
            clearTimeout(feedbackTimer);
        }

        feedbackTimer = setTimeout(() => {
            successMessage.value = null;
            feedbackTimer = null;
        }, 5000);
    }

    async function refreshLocalBinding(): Promise<void> {
        loadingBinding.value = true;

        try {
            const binding = await getDeviceBinding();

            if (!binding) {
                localBinding.value = null;

                return;
            }

            localBinding.value = {
                deviceUuid: binding.deviceUuid,
                deviceLabel: binding.deviceLabel,
                fingerprint: binding.fingerprint,
                enrolledAt: binding.enrolledAt,
            };
        } catch {
            localBinding.value = null;
        } finally {
            loadingBinding.value = false;
        }
    }

    async function enrollThisDevice(params: {
        token: string;
        otp: string;
        pin: string;
        deviceLabel: string;
    }): Promise<boolean> {
        if (isSubmitting.value) {
            return false;
        }

        isSubmitting.value = true;
        errorMessage.value = null;
        successMessage.value = null;

        try {
            const { publicKeyPem, privateKey } = await generateDeviceKeyPair();

            const response = await axios.post<{
                success: boolean;
                message: string;
                data: {
                    device_uuid: string;
                    device_label: string;
                    fingerprint: string;
                    enrolled_at: string;
                };
            }>(
                '/api/v1/attendance/devices/enroll',
                {
                    token: params.token.trim(),
                    otp: params.otp.trim(),
                    public_key_pem: publicKeyPem,
                    pin: params.pin.trim(),
                    device_label: params.deviceLabel.trim(),
                },
                {
                    withCredentials: true,
                    headers: {
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': resolveCsrfToken(),
                    },
                },
            );

            await saveDeviceBinding({
                deviceUuid: response.data.data.device_uuid,
                deviceLabel: response.data.data.device_label,
                fingerprint: response.data.data.fingerprint,
                enrolledAt: response.data.data.enrolled_at,
                privateKey,
            });

            await refreshLocalBinding();
            successMessage.value = response.data.message;
            clearMessagesAfterDelay();

            return true;
        } catch (error) {
            errorMessage.value = extractAxiosError(
                error,
                'No se pudo completar el enrolamiento criptográfico.',
            );

            return false;
        } finally {
            isSubmitting.value = false;
        }
    }

    async function submitClockEvent(params: {
        challenge: TotemChallengePayload;
        eventType: AttendanceEventValue;
        pin: string;
        isCoverageShift: boolean;
        notes?: string;
    }): Promise<boolean> {
        if (isSubmitting.value) {
            return false;
        }

        if (!localBinding.value) {
            errorMessage.value =
                'Este dispositivo no tiene una clave enrolada en el navegador.';

            return false;
        }

        isSubmitting.value = true;
        errorMessage.value = null;
        successMessage.value = null;
        lockUntilIso.value = null;

        try {
            const clientTimestamp = new Date().toISOString();
            const canonicalPayload = buildCanonicalChallengePayload({
                challengeUuid: params.challenge.challenge_uuid,
                nonce: params.challenge.nonce,
                deviceUuid: localBinding.value.deviceUuid,
                eventType: params.eventType,
                clientTimestamp,
            });

            const signature = await signChallengePayload(canonicalPayload);

            const response = await axios.post<{
                success: boolean;
                message: string;
                data: {
                    log: ClockLogSummary;
                    current_state: AttendanceStateValue;
                    current_state_label: string;
                    allowed_events: AllowedEventOption[];
                };
            }>(
                '/api/v1/attendance/clock',
                {
                    device_uuid: localBinding.value.deviceUuid,
                    challenge_uuid: params.challenge.challenge_uuid,
                    nonce: params.challenge.nonce,
                    event_type: params.eventType,
                    pin: params.pin.trim(),
                    signature,
                    client_timestamp: clientTimestamp,
                    client_reported_at: clientTimestamp,
                    is_coverage_shift: params.isCoverageShift,
                    notes: params.notes?.trim() || null,
                },
                {
                    withCredentials: true,
                    headers: {
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': resolveCsrfToken(),
                    },
                },
            );

            currentState.value = response.data.data.current_state;
            currentStateLabel.value = response.data.data.current_state_label;
            allowedEvents.value = response.data.data.allowed_events;
            recentLogs.value.unshift(response.data.data.log);

            if (recentLogs.value.length > 10) {
                recentLogs.value.pop();
            }

            successMessage.value = response.data.message;
            clearMessagesAfterDelay();

            return true;
        } catch (error) {
            if (axios.isAxiosError(error) && error.response) {
                const payload = error.response.data as {
                    locked_until?: string;
                };

                if (typeof payload?.locked_until === 'string') {
                    lockUntilIso.value = payload.locked_until;
                }
            }

            errorMessage.value = extractAxiosError(
                error,
                'No se pudo registrar el fichaje.',
            );

            return false;
        } finally {
            isSubmitting.value = false;
        }
    }

    async function resetLocalKeystore(): Promise<void> {
        await clearDeviceBinding();
        localBinding.value = null;
        errorMessage.value = null;
    }

    onMounted(() => {
        void refreshLocalBinding();
    });

    onUnmounted(() => {
        if (feedbackTimer !== null) {
            clearTimeout(feedbackTimer);
            feedbackTimer = null;
        }
    });

    return {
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
        refreshLocalBinding,
        enrollThisDevice,
        submitClockEvent,
        resetLocalKeystore,
    };
}
