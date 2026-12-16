<script setup lang="ts">
import {
    Check,
    Copy,
    Pause,
    Play,
    QrCode,
    RefreshCw,
    ShieldCheck,
} from '@lucide/vue';
import { onMounted, ref } from 'vue';
import { useTotemDisplay } from '@/composables/useTotemDisplay';

const props = defineProps<{
    serviceAreas: string[];
    defaultTotemCode: string;
    healthCenterId?: number | null;
    healthCenterName?: string | null;
    ambulatoryId?: number | null;
    ambulatoryName?: string | null;
}>();

const copiedChallenge = ref(false);

const {
    totemCode,
    serviceArea,
    challenge,
    qrDataUrl,
    secondsRemaining,
    ttlTotalSeconds,
    isRotating,
    isRunning,
    errorMessage,
    rotateChallenge,
    startAutoRotation,
    stopAutoRotation,
} = useTotemDisplay({
    defaultTotemCode: props.defaultTotemCode,
    defaultServiceArea: props.serviceAreas[0] ?? 'Emergencias',
    healthCenterId: props.healthCenterId,
    ambulatoryId: props.ambulatoryId,
});

function toggleRotation(): void {
    if (isRunning.value) {
        stopAutoRotation();

        return;
    }

    startAutoRotation();
}

async function copyChallengeJson(): Promise<void> {
    if (
        !challenge.value?.qr_json ||
        typeof navigator === 'undefined' ||
        !navigator.clipboard
    ) {
        return;
    }

    await navigator.clipboard.writeText(challenge.value.qr_json);
    copiedChallenge.value = true;
}

onMounted(() => {
    startAutoRotation();
});
</script>

<template>
    <div class="totem-qr-display row g-4 align-items-start">
        <div class="col-12 col-lg-5">
            <div class="card clinic-glass-surface border">
                <div class="card-body d-flex flex-column gap-3 p-4">
                    <div class="d-flex align-items-center gap-2">
                        <QrCode
                            :size="18"
                            class="text-primary"
                            aria-hidden="true"
                        />
                        <h3 class="clinic-text-title fw-semibold mb-0">
                            Configuración de Tótem de Acceso
                        </h3>
                    </div>

                    <p class="clinic-text-xs text-body-secondary mb-0">
                        Emite nonces criptográficos efímeros firmables desde la
                        PWA del colaborador. El reloj y expiración provienen
                        exclusivamente del servidor.
                    </p>

                    <div>
                        <label
                            for="totem-code-input"
                            class="form-label clinic-text-sm fw-semibold"
                        >
                            Código del Tótem / Puerta
                        </label>
                        <input
                            id="totem-code-input"
                            v-model="totemCode"
                            type="text"
                            class="form-control"
                        />
                    </div>

                    <div>
                        <label
                            for="totem-service-area"
                            class="form-label clinic-text-sm fw-semibold"
                        >
                            Área / Servicio Clínico
                        </label>
                        <select
                            id="totem-service-area"
                            v-model="serviceArea"
                            class="form-select"
                            @change="rotateChallenge"
                        >
                            <option
                                v-for="area in props.serviceAreas"
                                :key="area"
                                :value="area"
                            >
                                {{ area }}
                            </option>
                        </select>
                    </div>

                    <div
                        v-if="props.healthCenterName || props.ambulatoryName"
                        class="p-2 rounded-3 border bg-body-tertiary clinic-text-xs text-body-secondary"
                    >
                        Sede activa:
                        <strong>{{
                            props.healthCenterName ?? 'Centro principal'
                        }}</strong>
                        <span v-if="props.ambulatoryName">
                            · {{ props.ambulatoryName }}</span
                        >
                    </div>

                    <div class="d-flex flex-wrap gap-2">
                        <button
                            type="button"
                            class="btn btn-primary d-inline-flex align-items-center gap-1"
                            :disabled="isRotating"
                            @click="rotateChallenge"
                        >
                            <RefreshCw :size="14" aria-hidden="true" />
                            <span>Rotar QR ahora</span>
                        </button>

                        <button
                            type="button"
                            class="btn btn-outline-secondary d-inline-flex align-items-center gap-1"
                            @click="toggleRotation"
                        >
                            <Pause
                                v-if="isRunning"
                                :size="14"
                                aria-hidden="true"
                            />
                            <Play v-else :size="14" aria-hidden="true" />
                            <span>{{
                                isRunning
                                    ? 'Pausar rotación'
                                    : 'Reanudar rotación'
                            }}</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-7">
            <div class="card clinic-glass-surface border">
                <div
                    class="card-body d-flex flex-column align-items-center gap-3 p-4 text-center"
                >
                    <div
                        class="d-flex align-items-center gap-2 text-success fw-semibold clinic-text-sm"
                    >
                        <ShieldCheck :size="18" aria-hidden="true" />
                        <span
                            >{{ totemCode }} · {{ serviceArea }}</span
                        >
                    </div>

                    <div
                        v-if="errorMessage"
                        role="alert"
                        class="alert alert-danger w-100 mb-0 clinic-text-xs"
                    >
                        {{ errorMessage }}
                    </div>

                    <div
                        v-if="qrDataUrl"
                        class="p-3 rounded-4 border bg-white d-inline-flex"
                    >
                        <img
                            :src="qrDataUrl"
                            alt="Código QR dinámico de reto de asistencia"
                            class="totem-qr-image"
                        />
                    </div>

                    <div
                        v-else
                        class="placeholder-glow w-100 py-5 d-flex justify-content-center"
                    >
                        <span class="placeholder col-4 py-5 rounded-3"></span>
                    </div>

                    <div class="w-100 d-flex flex-column gap-1">
                        <div
                            class="d-flex justify-content-between clinic-text-xs text-body-secondary"
                        >
                            <span>Vigencia del reto efímero</span>
                            <strong>{{ secondsRemaining }} s</strong>
                        </div>
                        <progress
                            class="totem-ttl-progress w-100"
                            :value="secondsRemaining"
                            :max="ttlTotalSeconds"
                        ></progress>
                    </div>

                    <div
                        v-if="challenge"
                        class="w-100 p-3 rounded-3 border bg-body-tertiary text-start d-flex flex-column gap-2"
                    >
                        <div
                            class="d-flex align-items-center justify-content-between gap-2"
                        >
                            <span
                                class="clinic-text-xs fw-semibold text-body-secondary"
                            >
                                Nonce efímero (para pruebas de escritorio o lector
                                HID)
                            </span>
                            <button
                                type="button"
                                class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1"
                                @click="copyChallengeJson"
                            >
                                <Check
                                    v-if="copiedChallenge"
                                    :size="13"
                                    aria-hidden="true"
                                />
                                <Copy v-else :size="13" aria-hidden="true" />
                                <span>{{
                                    copiedChallenge ? 'Copiado' : 'Copiar JSON'
                                }}</span>
                            </button>
                        </div>
                        <code class="clinic-text-xs font-monospace text-break">
                            {{ challenge.qr_json }}
                        </code>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<style scoped>
.totem-qr-image {
    width: 260px;
    height: 260px;
    display: block;
}

.totem-ttl-progress {
    height: 0.6rem;
    accent-color: var(--bs-primary);
}
</style>
