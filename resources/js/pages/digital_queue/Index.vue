<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import {
    AlertCircle,
    CheckCircle2,
    Clock,
    MapPin,
    Maximize2,
    Minimize2,
    RefreshCw,
    Stethoscope,
    Ticket,
    Volume2,
    VolumeX,
    X,
} from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import { useAppName } from '@/composables/useAppName';
import { resolveAppointmentStatusIcon } from '@/lib/appointmentStatus';
import { dashboard } from '@/routes';
import {
    index as digitalQueueIndexRoute,
    state as digitalQueueStateRoute,
    stream as digitalQueueStreamRoute,
} from '@/routes/digital-queue';
import type {
    DigitalQueueBoardState,
    DigitalQueueFacilityContext,
    DigitalQueueStats,
    DigitalQueueTicket,
} from '@/types/digital_queue';

const { appName } = useAppName();

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: dashboard().url },
            {
                title: 'Turnero Digital',
                href: digitalQueueIndexRoute().url,
            },
        ],
    }),
});

const props = withDefaults(
    defineProps<{
        activeTicket?: DigitalQueueTicket | null;
        waitingQueue?: DigitalQueueTicket[];
        recentHistory?: DigitalQueueTicket[];
        stats?: DigitalQueueStats;
        availableSpecialties?: string[];
        facilityContext?: DigitalQueueFacilityContext;
        selectedDate?: string;
        serverTimestamp?: string;
    }>(),
    {
        activeTicket: null,
        waitingQueue: () => [],
        recentHistory: () => [],
        stats: () => ({
            waitingCount: 0,
            deferredCount: 0,
            averageWaitMinutes: 0,
            attendedTodayCount: 0,
        }),
        availableSpecialties: () => [],
        facilityContext: () => ({
            healthCenterName: null,
            branchName: null,
        }),
        selectedDate: '',
        serverTimestamp: '',
    },
);

const activeTicket = ref<DigitalQueueTicket | null>(props.activeTicket);
const waitingQueue = ref<DigitalQueueTicket[]>([...props.waitingQueue]);
const recentHistory = ref<DigitalQueueTicket[]>([...props.recentHistory]);
const stats = ref<DigitalQueueStats>({ ...props.stats });
const facilityContext = ref<DigitalQueueFacilityContext>({
    ...props.facilityContext,
});

const soundEnabled = ref(true);
const callPulseKey = ref(0);
const isSyncing = ref(false);
const syncError = ref<string | null>(null);
const lastCallVersion = ref<string | null>(
    props.activeTicket?.callVersion ?? null,
);
const streamStatus = ref<'connecting' | 'live' | 'reconnecting'>('connecting');

const boardRef = ref<HTMLElement | null>(null);
const isNativeFullscreen = ref(false);
const isPseudoFullscreen = ref(false);
const isFullscreen = computed(
    () => isNativeFullscreen.value || isPseudoFullscreen.value,
);

const clockTime = ref('--:--');
const clockDate = ref('');
let eventSource: EventSource | null = null;
let broadcastChannel: BroadcastChannel | null = null;

const toastTitle = ref('');
const toastMessage = ref('');
const toastVisible = ref(false);
const toastKey = ref(0);

const facilitySubtitle = computed(() => {
    const parts = [
        facilityContext.value.healthCenterName,
        facilityContext.value.branchName,
    ].filter((val): val is string => Boolean(val && val.trim()));

    return parts.length > 0 ? parts.join(' · ') : appName.value;
});

const streamStatusLabel = computed(() => {
    switch (streamStatus.value) {
        case 'live':
            return 'En vivo';
        case 'reconnecting':
            return 'Reconectando…';
        default:
            return 'Conectando…';
    }
});

const showInitialSkeleton = computed(
    () =>
        isSyncing.value &&
        !activeTicket.value &&
        waitingQueue.value.length === 0 &&
        recentHistory.value.length === 0,
);

function formatTime(date: Date): string {
    const hours = date.getHours();
    const minutes = String(date.getMinutes()).padStart(2, '0');
    const ampm = hours >= 12 ? 'PM' : 'AM';
    const hour12 = hours % 12 || 12;
    return `${hour12}:${minutes} ${ampm}`;
}

function updateClock(sourceDate?: Date): void {
    const now = sourceDate ?? new Date();
    if (Number.isNaN(now.getTime())) {
        return;
    }

    clockTime.value = formatTime(now);
    const formatted = now.toLocaleDateString('es-ES', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
    });
    clockDate.value = formatted.charAt(0).toUpperCase() + formatted.slice(1);
}

function updateClockFromIso(iso?: string | null): void {
    if (!iso) {
        updateClock();
        return;
    }

    const parsed = new Date(iso);
    updateClock(Number.isNaN(parsed.getTime()) ? new Date() : parsed);
}

function showToast(title: string, message: string): void {
    toastTitle.value = title;
    toastMessage.value = message;
    toastKey.value++;
    toastVisible.value = true;
}

function dismissToast(): void {
    toastVisible.value = false;
}

function dismissSyncError(): void {
    syncError.value = null;
}

function playCallChime(): void {
    if (!soundEnabled.value || typeof window === 'undefined') {
        return;
    }

    const AudioCtx =
        window.AudioContext ||
        (window as unknown as { webkitAudioContext?: typeof AudioContext })
            .webkitAudioContext;
    if (!AudioCtx) {
        return;
    }

    try {
        const ctx = new AudioCtx();
        const now = ctx.currentTime;

        const playNote = (
            freq: number,
            start: number,
            duration: number,
        ): OscillatorNode => {
            const osc = ctx.createOscillator();
            const gain = ctx.createGain();
            osc.type = 'sine';
            osc.frequency.setValueAtTime(freq, start);
            gain.gain.setValueAtTime(0.001, start);
            gain.gain.exponentialRampToValueAtTime(0.14, start + 0.03);
            gain.gain.exponentialRampToValueAtTime(0.001, start + duration);
            osc.connect(gain);
            gain.connect(ctx.destination);
            osc.start(start);
            osc.stop(start + duration);
            return osc;
        };

        playNote(587.33, now, 0.28);
        const closingNote = playNote(880.0, now + 0.16, 0.42);
        closingNote.addEventListener(
            'ended',
            () => {
                ctx.close().catch(() => {});
            },
            { once: true },
        );
    } catch {
        // Ignore audio autoplay blocks cleanly
    }
}

function applyBoardState(
    payload: DigitalQueueBoardState,
    announceNewCall: boolean,
): void {
    const incomingActive = payload.activeTicket;
    const incomingVersion = incomingActive?.callVersion ?? null;

    syncError.value = null;
    activeTicket.value = incomingActive;
    waitingQueue.value = payload.waitingQueue;
    recentHistory.value = payload.recentHistory;
    stats.value = payload.stats;
    facilityContext.value = payload.facilityContext;
    updateClockFromIso(payload.serverTimestamp);

    if (
        announceNewCall &&
        incomingActive &&
        incomingVersion !== null &&
        incomingVersion !== lastCallVersion.value
    ) {
        callPulseKey.value++;
        playCallChime();
        showToast(
            `${incomingActive.code} en llamado`,
            `Paciente ${incomingActive.initials} · ${incomingActive.roomLabel}`,
        );
    }

    lastCallVersion.value = incomingVersion;
}

async function fetchBoardState(announceNewCall = true): Promise<void> {
    if (isSyncing.value) {
        return;
    }

    isSyncing.value = true;
    syncError.value = null;
    try {
        const response = await fetch(digitalQueueStateRoute.url(), {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });

        if (!response.ok) {
            syncError.value =
                'No se pudo sincronizar el turnero en este momento. Intenta actualizar nuevamente.';
            return;
        }

        const payload = (await response.json()) as DigitalQueueBoardState;
        applyBoardState(payload, announceNewCall);
    } catch {
        syncError.value =
            'Sin conexión con el servidor. Se muestra el último estado válido del turnero.';
    } finally {
        isSyncing.value = false;
    }
}

function connectEventStream(): void {
    if (typeof EventSource === 'undefined') {
        streamStatus.value = 'reconnecting';
        return;
    }

    streamStatus.value = 'connecting';
    const source = new EventSource(digitalQueueStreamRoute.url());

    source.addEventListener('open', () => {
        streamStatus.value = 'live';
        syncError.value = null;
    });

    source.addEventListener('snapshot', (event: MessageEvent) => {
        streamStatus.value = 'live';
        syncError.value = null;
        try {
            const payload = JSON.parse(event.data) as DigitalQueueBoardState;
            const shouldAnnounce = lastCallVersion.value !== null;
            applyBoardState(payload, shouldAnnounce);
        } catch {
            // Ignore malformed SSE frames
        }
    });

    source.addEventListener('queue-updated', (event: MessageEvent) => {
        streamStatus.value = 'live';
        syncError.value = null;
        try {
            const payload = JSON.parse(event.data) as DigitalQueueBoardState;
            applyBoardState(payload, true);
        } catch {
            // Ignore malformed SSE frames
        }
    });

    source.addEventListener('heartbeat', (event: MessageEvent) => {
        streamStatus.value = 'live';
        try {
            const data = JSON.parse(event.data) as {
                serverTimestamp?: string;
            };
            updateClockFromIso(data.serverTimestamp);
        } catch {
            updateClock();
        }
    });

    source.addEventListener('error', () => {
        streamStatus.value = 'reconnecting';
    });

    eventSource = source;
}

function handleFullscreenChange(): void {
    isNativeFullscreen.value = document.fullscreenElement === boardRef.value;
    if (!isNativeFullscreen.value) {
        isPseudoFullscreen.value = false;
    }
}

function handleKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape' && isPseudoFullscreen.value) {
        isPseudoFullscreen.value = false;
    }
}

function handleVisibilityChange(): void {
    if (!document.hidden) {
        updateClock();
        void fetchBoardState(true);
    }
}

function handleWindowFocus(): void {
    updateClock();
    void fetchBoardState(true);
}

async function toggleFullscreen(): Promise<void> {
    if (isNativeFullscreen.value) {
        try {
            await document.exitFullscreen();
        } catch {
            isNativeFullscreen.value = false;
        }
        return;
    }

    if (isPseudoFullscreen.value) {
        isPseudoFullscreen.value = false;
        return;
    }

    const element = boardRef.value;
    if (element && typeof element.requestFullscreen === 'function') {
        try {
            await element.requestFullscreen();
            return;
        } catch {
            isPseudoFullscreen.value = true;
            return;
        }
    }

    isPseudoFullscreen.value = true;
}

onMounted(() => {
    updateClockFromIso(props.serverTimestamp);
    connectEventStream();

    if (typeof BroadcastChannel !== 'undefined') {
        try {
            broadcastChannel = new BroadcastChannel('medicalapp-digital-queue');
            broadcastChannel.addEventListener('message', () => {
                void fetchBoardState(true);
            });
        } catch {
            broadcastChannel = null;
        }
    }

    document.addEventListener('fullscreenchange', handleFullscreenChange);
    document.addEventListener('visibilitychange', handleVisibilityChange);
    window.addEventListener('focus', handleWindowFocus);
    window.addEventListener('keydown', handleKeydown);
});

onBeforeUnmount(() => {
    if (eventSource) {
        eventSource.close();
        eventSource = null;
    }
    if (broadcastChannel) {
        broadcastChannel.close();
        broadcastChannel = null;
    }
    document.removeEventListener('fullscreenchange', handleFullscreenChange);
    document.removeEventListener('visibilitychange', handleVisibilityChange);
    window.removeEventListener('focus', handleWindowFocus);
    window.removeEventListener('keydown', handleKeydown);
});
</script>

<template>
    <div class="crud-page clinic-overflow-x-clip dq-page">
        <Head title="Turnero Digital" />

        <!-- Cabecera Operativa -->
        <div class="dq-header">
            <Heading
                variant="page"
                title="Turnero Digital"
                :description="`Pantalla en vivo de llamados · ${facilitySubtitle}`"
            />

            <div class="dq-header-actions">
                <span
                    class="dq-stream-pill"
                    :class="`is-${streamStatus}`"
                    role="status"
                    aria-live="polite"
                >
                    <span
                        class="dq-live-dot"
                        :class="`is-${streamStatus}`"
                        aria-hidden="true"
                    />
                    <span>{{ streamStatusLabel }}</span>
                </span>

                <button
                    type="button"
                    class="dq-btn dq-btn-outline dq-btn-icon"
                    :aria-pressed="soundEnabled"
                    :aria-label="
                        soundEnabled
                            ? 'Silenciar timbre de llamado'
                            : 'Activar timbre de llamado'
                    "
                    :title="
                        soundEnabled
                            ? 'Timbre de llamado activo'
                            : 'Timbre de llamado silenciado'
                    "
                    @click="soundEnabled = !soundEnabled"
                >
                    <Volume2
                        v-if="soundEnabled"
                        class="dq-icon-sm dq-icon-primary"
                        aria-hidden="true"
                    />
                    <VolumeX
                        v-else
                        class="dq-icon-sm dq-icon-muted"
                        aria-hidden="true"
                    />
                </button>

                <button
                    type="button"
                    class="dq-btn dq-btn-outline"
                    @click="toggleFullscreen"
                >
                    <Maximize2 class="dq-icon-sm" aria-hidden="true" />
                    <span>Pantalla TV</span>
                </button>
            </div>
        </div>

        <!-- Aviso de error de sincronización -->
        <Transition name="dq-fade">
            <div v-if="syncError" class="dq-error-banner" role="alert">
                <div class="dq-error-content">
                    <AlertCircle class="dq-icon-sm dq-error-icon" aria-hidden="true" />
                    <span class="dq-error-text">{{ syncError }}</span>
                </div>
                <div class="dq-error-actions">
                    <button
                        type="button"
                        class="dq-btn dq-btn-outline dq-btn-sm"
                        :disabled="isSyncing"
                        @click="fetchBoardState(true)"
                    >
                        <RefreshCw
                            class="dq-icon-xs"
                            :class="{ 'dq-spin': isSyncing }"
                            aria-hidden="true"
                        />
                        <span>Reintentar</span>
                    </button>
                    <button
                        type="button"
                        class="dq-icon-dismiss"
                        aria-label="Ocultar aviso de error"
                        @click="dismissSyncError"
                    >
                        <X class="dq-icon-xs" aria-hidden="true" />
                    </button>
                </div>
            </div>
        </Transition>

        <!-- Barra compacta de pulso operativo -->
        <section
            aria-label="Resumen de la cola"
            class="app-surface-card dq-pulse-bar"
        >
            <div class="dq-pulse-item">
                <span class="dq-pulse-label">En espera</span>
                <span class="dq-pulse-value clinic-tabular">
                    {{ stats.waitingCount }}
                </span>
            </div>

            <div class="dq-pulse-item">
                <span class="dq-pulse-label">Rezagados</span>
                <span
                    class="dq-pulse-value clinic-tabular"
                    :class="{ 'is-warning': stats.deferredCount > 0 }"
                >
                    {{ stats.deferredCount }}
                </span>
            </div>

            <div class="dq-pulse-item">
                <span class="dq-pulse-label">Espera promedio</span>
                <span class="dq-pulse-value dq-nowrap clinic-tabular">
                    {{ stats.averageWaitMinutes }} min
                </span>
            </div>

            <div class="dq-pulse-item">
                <span class="dq-pulse-label">Atendidos hoy</span>
                <span class="dq-pulse-value is-primary clinic-tabular">
                    {{ stats.attendedTodayCount }}
                </span>
            </div>
        </section>

        <!-- Tablero Principal -->
        <div
            ref="boardRef"
            class="dq-board"
            :class="{
                'is-fullscreen': isFullscreen,
                'is-pseudo-fullscreen': isPseudoFullscreen,
            }"
            :aria-busy="isSyncing"
        >
            <!-- Cabecera exclusiva de Pantalla TV en Fullscreen -->
            <header v-if="isFullscreen" class="dq-tv-header">
                <div class="dq-tv-brand">
                    <div class="dq-tv-brand-icon" aria-hidden="true">
                        <Ticket class="dq-icon-md" />
                    </div>
                    <div class="dq-tv-brand-copy">
                        <div class="dq-tv-brand-title">
                            {{ appName }} · Turnero Digital
                        </div>
                        <p class="dq-tv-brand-subtitle">
                            {{ facilitySubtitle }} · {{ clockDate }}
                        </p>
                    </div>
                </div>

                <div class="dq-tv-controls">
                    <div class="dq-tv-clock clinic-tabular">
                        {{ clockTime }}
                    </div>

                    <button
                        type="button"
                        class="dq-btn dq-btn-outline dq-btn-icon"
                        :aria-pressed="soundEnabled"
                        :aria-label="
                            soundEnabled ? 'Silenciar timbre' : 'Activar timbre'
                        "
                        @click="soundEnabled = !soundEnabled"
                    >
                        <Volume2
                            v-if="soundEnabled"
                            class="dq-icon-sm dq-icon-primary"
                            aria-hidden="true"
                        />
                        <VolumeX
                            v-else
                            class="dq-icon-sm dq-icon-muted"
                            aria-hidden="true"
                        />
                    </button>

                    <button
                        type="button"
                        class="dq-btn dq-btn-outline"
                        @click="toggleFullscreen"
                    >
                        <Minimize2 class="dq-icon-sm" aria-hidden="true" />
                        <span>Salir (Esc)</span>
                    </button>
                </div>
            </header>

            <!-- Skeleton estructural durante sincronización inicial -->
            <div
                v-if="showInitialSkeleton"
                class="dq-board-grid"
                aria-hidden="true"
            >
                <div class="dq-primary-col">
                    <div class="app-surface-card dq-skeleton-stage">
                        <div class="clinic-skeleton dq-skel-line-short" />
                        <div class="dq-skel-stage-row">
                            <div class="dq-skel-stack">
                                <div class="clinic-skeleton dq-skel-pill" />
                                <div class="clinic-skeleton dq-skel-hero" />
                                <div class="clinic-skeleton dq-skel-line-med" />
                            </div>
                            <div class="clinic-skeleton dq-skel-card" />
                        </div>
                    </div>
                    <div class="app-surface-card dq-panel">
                        <div class="dq-panel-header">
                            <div class="clinic-skeleton dq-skel-line-med" />
                        </div>
                        <div class="dq-skeleton-list">
                            <div
                                v-for="n in 3"
                                :key="n"
                                class="clinic-skeleton dq-skel-row"
                            />
                        </div>
                    </div>
                </div>

                <aside class="app-surface-card dq-panel dq-queue-col">
                    <div class="dq-panel-header">
                        <div class="clinic-skeleton dq-skel-line-med" />
                    </div>
                    <div class="dq-skeleton-list">
                        <div
                            v-for="n in 4"
                            :key="n"
                            class="clinic-skeleton dq-skel-row-lg"
                        />
                    </div>
                </aside>
            </div>

            <!-- Grid asimétrico 7fr / 5fr: Llamado Actual + Últimos Llamados | Cola de Espera -->
            <div
                v-else
                class="dq-board-grid"
                :class="{ 'is-fullscreen': isFullscreen }"
            >
                <!-- COLUMNA DOMINANTE -->
                <div class="dq-primary-col">
                    <section
                        :key="callPulseKey"
                        aria-live="assertive"
                        class="dq-call-stage"
                        :class="{ 'is-fullscreen': isFullscreen }"
                    >
                        <div class="dq-stage-topbar">
                            <div class="dq-stage-status">
                                <span
                                    class="dq-live-dot is-stage"
                                    aria-hidden="true"
                                />
                                <span>
                                    {{
                                        activeTicket
                                            ? 'Llamado en curso'
                                            : 'Sin turno en llamado'
                                    }}
                                </span>
                                <span
                                    v-if="
                                        activeTicket &&
                                        activeTicket.recallCount > 0
                                    "
                                    class="dq-stage-recall-pill clinic-tabular"
                                >
                                    Re-llamado ×{{ activeTicket.recallCount }}
                                </span>
                            </div>

                            <div
                                v-if="!isFullscreen"
                                class="dq-stage-clock clinic-tabular"
                            >
                                <Clock class="dq-icon-xs" aria-hidden="true" />
                                <span>{{ clockTime }}</span>
                            </div>
                        </div>

                        <div
                            v-if="activeTicket"
                            class="dq-stage-body"
                            :class="{ 'is-fullscreen': isFullscreen }"
                        >
                            <div class="dq-stage-identity">
                                <div class="dq-stage-badges">
                                    <span class="dq-stage-badge">
                                        {{ activeTicket.specialtyName }}
                                    </span>
                                    <span
                                        v-if="activeTicket.isDeferred"
                                        class="dq-stage-badge is-deferred"
                                    >
                                        Rezagado
                                    </span>
                                </div>

                                <div
                                    class="dq-stage-code clinic-tabular"
                                    :class="{ 'is-fullscreen': isFullscreen }"
                                >
                                    {{ activeTicket.code }}
                                </div>

                                <p
                                    class="dq-stage-patient"
                                    :class="{ 'is-fullscreen': isFullscreen }"
                                >
                                    Paciente {{ activeTicket.initials }}
                                </p>
                            </div>

                            <div class="dq-destination-card">
                                <div class="dq-destination-eyebrow">
                                    <MapPin class="dq-icon-xs" aria-hidden="true" />
                                    <span>Dirigirse a</span>
                                </div>
                                <div
                                    class="dq-destination-room"
                                    :class="{ 'is-fullscreen': isFullscreen }"
                                >
                                    {{ activeTicket.roomLabel }}
                                </div>
                                <div class="dq-destination-meta">
                                    <Stethoscope
                                        class="dq-icon-xs dq-shrink-0"
                                        aria-hidden="true"
                                    />
                                    <span class="dq-truncate">
                                        {{ activeTicket.floorLabel }} ·
                                        {{ activeTicket.doctorName }}
                                    </span>
                                </div>
                            </div>
                        </div>

                        <div v-else class="dq-stage-empty">
                            <p class="dq-stage-empty-title">
                                Ningún turno en llamado en este momento
                            </p>
                            <p class="dq-stage-empty-text">
                                Cuando el personal asistencial presione
                                «Llamar» en una cita con turno asignado,
                                aparecerá aquí al instante.
                            </p>
                        </div>

                        <!-- Controles del turno activo -->
                        <div
                            v-if="activeTicket && !isFullscreen"
                            class="dq-stage-footer"
                        >
                            <span class="dq-stage-footer-meta clinic-tabular">
                                Llamado a las
                                {{ activeTicket.calledAtFormatted ?? '--:--' }}
                                · Espera previa
                                {{ activeTicket.waitMinutes }} min
                            </span>
                        </div>
                    </section>

                    <!-- Últimos Llamados -->
                    <section class="app-surface-card dq-panel">
                        <div class="dq-panel-header">
                            <h2 class="dq-panel-title">Últimos llamados</h2>
                            <span class="dq-panel-meta clinic-tabular">
                                {{
                                    recentHistory.length === 1
                                        ? '1 reciente'
                                        : `${recentHistory.length} recientes`
                                }}
                            </span>
                        </div>

                        <div
                            v-if="recentHistory.length === 0"
                            class="dq-empty-state is-compact"
                        >
                            <Clock class="dq-empty-icon is-compact" aria-hidden="true" />
                            <p class="dq-empty-text">
                                Aún no se han registrado llamados previos en
                                esta jornada.
                            </p>
                        </div>

                        <TransitionGroup
                            v-else
                            name="dq-list"
                            tag="div"
                            class="dq-list"
                        >
                            <div
                                v-for="item in recentHistory"
                                :key="item.id"
                                class="dq-history-row"
                                :class="{
                                    'is-active-call':
                                        activeTicket &&
                                        item.id === activeTicket.id,
                                }"
                            >
                                <div class="dq-row-main">
                                    <span class="dq-ticket-chip clinic-tabular">
                                        {{ item.code }}
                                    </span>

                                    <div class="dq-row-copy">
                                        <p class="dq-row-title">
                                            {{ item.roomLabel }}
                                            <span class="dq-row-title-muted">
                                                · {{ item.specialtyName }}
                                            </span>
                                        </p>
                                        <p class="dq-row-subtitle">
                                            Paciente {{ item.initials }} ·
                                            {{ item.doctorName }}
                                        </p>
                                    </div>
                                </div>

                                <div class="dq-history-aside">
                                    <span class="dq-history-time clinic-tabular">
                                        {{
                                            item.calledAtFormatted ??
                                            item.issuedAtFormatted
                                        }}
                                    </span>
                                    <span
                                        class="dq-status-pill"
                                        :class="
                                            item.isDeferred
                                                ? 'is-deferred'
                                                : activeTicket &&
                                                    item.id === activeTicket.id
                                                  ? 'is-live-call'
                                                  : 'is-primary'
                                        "
                                    >
                                        <component
                                            :is="
                                                resolveAppointmentStatusIcon(
                                                    item.isDeferred
                                                        ? 'deferred'
                                                        : activeTicket &&
                                                            item.id ===
                                                                activeTicket.id
                                                          ? 'called'
                                                          : item.status,
                                                    item.isDeferred
                                                        ? 'Rezagado'
                                                        : activeTicket &&
                                                            item.id ===
                                                                activeTicket.id
                                                          ? 'En llamado'
                                                          : item.statusLabel,
                                                )
                                            "
                                            class="dq-status-icon"
                                            aria-hidden="true"
                                        />
                                        <span>
                                            {{
                                                item.isDeferred
                                                    ? 'Rezagado'
                                                    : activeTicket &&
                                                        item.id ===
                                                            activeTicket.id
                                                      ? 'En llamado'
                                                      : item.statusLabel
                                            }}
                                        </span>
                                    </span>
                                </div>
                            </div>
                        </TransitionGroup>
                    </section>
                </div>

                <!-- COLUMNA LATERAL: Cola de Espera -->
                <aside class="app-surface-card dq-panel dq-queue-col">
                    <div class="dq-panel-header">
                        <div class="dq-panel-title-group">
                            <h2 class="dq-panel-title">
                                {{
                                    isFullscreen
                                        ? 'Próximos turnos'
                                        : 'Turnos en espera'
                                }}
                            </h2>
                            <span class="dq-count-badge clinic-tabular">
                                {{ waitingQueue.length }}
                            </span>
                        </div>
                    </div>

                    <!-- Estado vacío -->
                    <div
                        v-if="waitingQueue.length === 0"
                        class="dq-empty-state"
                    >
                        <Ticket class="dq-empty-icon" aria-hidden="true" />
                        <p class="dq-empty-title">No hay turnos en espera</p>
                        <p class="dq-empty-text">
                            Los turnos asignados desde el Dashboard Asistencial
                            aparecerán aquí automáticamente.
                        </p>
                    </div>

                    <!-- Lista de Turnos en Espera -->
                    <TransitionGroup
                        v-else
                        name="dq-list"
                        tag="div"
                        class="dq-list dq-queue-list"
                        :class="{ 'is-fullscreen': isFullscreen }"
                    >
                        <div
                            v-for="(ticket, index) in waitingQueue"
                            :key="ticket.id"
                            class="dq-queue-row"
                            :class="{
                                'is-next': index === 0,
                                'is-deferred': ticket.isDeferred,
                            }"
                        >
                            <div class="dq-row-main">
                                <span
                                    class="dq-ticket-chip is-queue clinic-tabular"
                                    :class="{
                                        'is-deferred': ticket.isDeferred,
                                        'is-next':
                                            !ticket.isDeferred && index === 0,
                                    }"
                                >
                                    {{ ticket.code }}
                                </span>

                                <div class="dq-row-copy">
                                    <div class="dq-queue-name-row">
                                        <span class="dq-queue-patient">
                                            Paciente {{ ticket.initials }}
                                        </span>
                                        <span
                                            v-if="ticket.isDeferred"
                                            class="dq-status-pill is-deferred is-compact"
                                        >
                                            <component
                                                :is="
                                                    resolveAppointmentStatusIcon(
                                                        'deferred',
                                                        'Rezagado',
                                                    )
                                                "
                                                class="dq-status-icon"
                                                aria-hidden="true"
                                            />
                                            <span>Rezagado</span>
                                        </span>
                                    </div>

                                    <div class="dq-queue-meta clinic-tabular">
                                        <span>{{ ticket.specialtyName }}</span>
                                        <span aria-hidden="true">·</span>
                                        <span>{{ ticket.roomLabel }}</span>
                                        <span aria-hidden="true">·</span>
                                        <span>{{ ticket.waitMinutes }} min</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </TransitionGroup>
                </aside>
            </div>
        </div>

        <!-- Toast flotante auto-descartado por evento CSS animationend (sin temporizadores JS) -->
        <Transition name="dq-toast">
            <div
                v-if="toastVisible"
                :key="toastKey"
                role="status"
                aria-live="polite"
                class="dq-toast"
            >
                <div class="dq-toast-body">
                    <span class="dq-toast-icon-wrap" aria-hidden="true">
                        <CheckCircle2 class="dq-icon-sm" />
                    </span>
                    <div class="dq-toast-copy">
                        <p class="dq-toast-title">{{ toastTitle }}</p>
                        <p class="dq-toast-message">{{ toastMessage }}</p>
                    </div>
                    <button
                        type="button"
                        class="dq-icon-dismiss"
                        aria-label="Cerrar notificación"
                        @click="dismissToast"
                    >
                        <X class="dq-icon-xs" aria-hidden="true" />
                    </button>
                </div>
                <div
                    class="dq-toast-progress"
                    @animationend="dismissToast"
                />
            </div>
        </Transition>
    </div>
</template>

<style scoped>
.dq-page {
    padding-bottom: 1.5rem;
}

.dq-icon-xs {
    width: 0.875rem;
    height: 0.875rem;
    flex-shrink: 0;
}

.dq-icon-sm {
    width: 1rem;
    height: 1rem;
    flex-shrink: 0;
}

.dq-icon-md {
    width: 1.25rem;
    height: 1.25rem;
    flex-shrink: 0;
}

.dq-icon-primary {
    color: var(--bs-primary);
}

.dq-icon-muted {
    color: var(--bs-secondary-color);
}

.dq-shrink-0 {
    flex-shrink: 0;
}

.dq-nowrap {
    white-space: nowrap;
}

.dq-truncate {
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

/* ---------- Cabecera Operativa ---------- */
.dq-header {
    display: flex;
    flex-direction: column;
    gap: 1rem;
}

.dq-header-actions {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.5rem;
}

/* ---------- Indicador de estado en vivo ---------- */
.dq-stream-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.4375rem;
    padding: 0.375rem 0.75rem;
    border-radius: 9999px;
    border: 1px solid var(--bs-border-color);
    font-size: var(--clinic-text-xs);
    font-weight: 600;
    line-height: 1.2;
    white-space: nowrap;
}

.dq-stream-pill.is-live {
    background-color: var(--bs-success-bg-subtle);
    border-color: var(--bs-success-border-subtle);
    color: var(--bs-success-text-emphasis);
}

.dq-stream-pill.is-connecting,
.dq-stream-pill.is-reconnecting {
    background-color: var(--bs-warning-bg-subtle);
    border-color: var(--bs-warning-border-subtle);
    color: var(--bs-warning-text-emphasis);
}

.dq-live-dot {
    width: 0.5rem;
    height: 0.5rem;
    border-radius: 9999px;
    flex-shrink: 0;
    background-color: var(--bs-warning);
}

.dq-live-dot.is-live {
    background-color: var(--bs-success);
    animation: dqLivePulse 2.2s ease-in-out infinite;
}

.dq-live-dot.is-stage {
    background-color: var(--bs-success);
    animation: dqLivePulse 2.2s ease-in-out infinite;
}

/* ---------- Botones nativos clínicos (6 estados interactivos) ---------- */
.dq-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.4375rem;
    min-height: 2.75rem;
    padding: 0.5rem 0.875rem;
    border-radius: var(--bs-border-radius);
    border: 1px solid transparent;
    font-size: var(--clinic-text-sm);
    font-weight: 600;
    line-height: 1.2;
    white-space: nowrap;
    cursor: pointer;
    transition:
        background-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        border-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        box-shadow var(--clinic-duration-fast) var(--clinic-ease-smooth),
        transform var(--clinic-duration-fast) var(--clinic-ease-out);
}

.dq-btn:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.dq-btn:active:not(:disabled) {
    transform: scale(0.98);
}

.dq-btn:disabled {
    cursor: not-allowed;
    background-color: var(--bs-secondary-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-secondary-color);
    box-shadow: none;
    transform: none;
}

.dq-btn-outline {
    background-color: var(--clinic-surface);
    border-color: var(--bs-border-color);
    color: var(--bs-body-color);
}

.dq-btn-outline:hover:not(:disabled) {
    background-color: var(--clinic-surface-hover);
    border-color: rgba(var(--bs-primary-rgb), 0.45);
    color: var(--bs-primary-text-emphasis);
    box-shadow: var(--clinic-shadow-2xs);
}

.dq-btn-sm {
    min-height: 2.5rem;
    padding: 0.375rem 0.75rem;
    font-size: var(--clinic-text-xs);
}

.dq-btn-icon {
    min-width: 2.75rem;
    width: 2.75rem;
    padding: 0;
}

.dq-icon-dismiss {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 2rem;
    min-height: 2rem;
    padding: 0.25rem;
    border: 0;
    border-radius: var(--bs-border-radius-sm);
    background-color: transparent;
    color: var(--bs-secondary-color);
    cursor: pointer;
    transition:
        background-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        color var(--clinic-duration-fast) var(--clinic-ease-smooth);
}

.dq-icon-dismiss:hover {
    background-color: var(--clinic-surface-hover);
    color: var(--bs-body-color);
}

.dq-icon-dismiss:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

/* ---------- Banner inline de error ---------- */
.dq-error-banner {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    padding: 0.75rem 1rem;
    border-radius: var(--bs-border-radius-lg);
    border: 1px solid var(--bs-danger-border-subtle);
    background-color: var(--bs-danger-bg-subtle);
    color: var(--bs-danger-text-emphasis);
}

.dq-error-content {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    min-width: 0;
    flex: 1 1 auto;
}

.dq-error-icon {
    color: var(--bs-danger);
}

.dq-error-text {
    font-size: var(--clinic-text-sm);
    font-weight: 500;
}

.dq-error-actions {
    display: flex;
    align-items: center;
    gap: 0.375rem;
    flex-shrink: 0;
}

/* ---------- Barra de pulso operativo ---------- */
.dq-pulse-bar {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    overflow: hidden;
}

.dq-pulse-item {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    min-width: 0;
    padding: 0.875rem 1rem;
    border-bottom: 1px solid var(--bs-border-color);
    border-right: 1px solid var(--bs-border-color);
}

.dq-pulse-item:nth-child(2n) {
    border-right: 0;
}

.dq-pulse-item:nth-last-child(-n + 2) {
    border-bottom: 0;
}

.dq-pulse-label {
    min-width: 0;
    font-size: var(--clinic-text-xs);
    font-weight: 500;
    color: var(--bs-secondary-color);
}

.dq-pulse-value {
    font-size: var(--clinic-text-section);
    font-weight: 700;
    line-height: 1.1;
    letter-spacing: -0.02em;
    color: var(--bs-emphasis-color);
}

.dq-pulse-value.is-primary {
    color: var(--bs-primary-text-emphasis);
}

.dq-pulse-value.is-warning {
    color: var(--bs-warning-text-emphasis);
}

/* ---------- Tablero Principal y Fullscreen TV ---------- */
.dq-board {
    display: flex;
    flex-direction: column;
    gap: 1.25rem;
    min-width: 0;
}

.dq-board.is-fullscreen {
    min-height: 100dvh;
    width: 100%;
    overflow-y: auto;
    padding: 1.25rem;
    background-color: var(--bs-body-bg);
    color: var(--bs-body-color);
}

.dq-board.is-pseudo-fullscreen {
    position: fixed;
    top: 0;
    right: 0;
    bottom: 0;
    left: 0;
    z-index: 1060;
}

.dq-tv-header {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    padding-bottom: 1rem;
    border-bottom: 1px solid var(--bs-border-color);
}

.dq-tv-brand {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    min-width: 0;
}

.dq-tv-brand-icon {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 2.5rem;
    height: 2.5rem;
    border-radius: var(--bs-border-radius);
    background-color: var(--bs-primary);
    color: var(--clinic-primary-fg);
    flex-shrink: 0;
}

.dq-tv-brand-copy {
    min-width: 0;
}

.dq-tv-brand-title {
    font-size: var(--clinic-text-title);
    font-weight: 700;
    letter-spacing: -0.015em;
    color: var(--bs-emphasis-color);
}

.dq-tv-brand-subtitle {
    margin: 0;
    font-size: var(--clinic-text-xs);
    color: var(--bs-secondary-color);
}

.dq-tv-controls {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.625rem;
}

.dq-tv-clock {
    padding: 0.4375rem 0.875rem;
    border-radius: var(--bs-border-radius);
    border: 1px solid var(--clinic-glass-surface-border);
    background-color: var(--clinic-glass-overlay-bg);
    backdrop-filter: blur(12px) saturate(135%);
    -webkit-backdrop-filter: blur(12px) saturate(135%);
    font-size: var(--clinic-text-title);
    font-weight: 700;
    color: var(--bs-emphasis-color);
}

/* ---------- Grid asimétrico 7fr / 5fr ---------- */
.dq-board-grid {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    align-items: start;
    gap: 1.5rem;
    min-width: 0;
}

.dq-board-grid.is-fullscreen {
    flex: 1 1 auto;
}

.dq-primary-col {
    display: flex;
    flex-direction: column;
    gap: 1.25rem;
    min-width: 0;
}

/* ---------- Escenario Focal de Llamado ---------- */
.dq-call-stage {
    border-radius: var(--bs-border-radius-xl);
    border: 1px solid var(--clinic-booking-banner-border);
    background: var(--clinic-booking-banner-bg);
    box-shadow: var(--clinic-booking-banner-shadow);
    color: var(--clinic-booking-title-color);
    padding: 1.5rem;
    animation: dqCallHighlight 260ms var(--clinic-ease-out);
}

.dq-call-stage.is-fullscreen {
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    flex: 1 1 auto;
    padding: 2rem;
}

.dq-stage-topbar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
}

.dq-stage-status {
    display: inline-flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.5rem;
    font-size: var(--clinic-text-xs);
    font-weight: 600;
    color: var(--clinic-booking-subtitle-color);
}

.dq-stage-recall-pill {
    padding: 0.1875rem 0.625rem;
    border-radius: 9999px;
    border: 1px solid rgba(var(--bs-white-rgb), 0.28);
    background-color: rgba(var(--bs-white-rgb), 0.14);
    font-size: var(--clinic-text-xs);
    font-weight: 600;
    color: var(--clinic-booking-title-color);
}

.dq-stage-clock {
    display: inline-flex;
    align-items: center;
    gap: 0.375rem;
    font-size: var(--clinic-text-xs);
    font-weight: 600;
    color: var(--clinic-booking-subtitle-color);
}

.dq-stage-body {
    display: flex;
    flex-direction: column;
    gap: 1.5rem;
    margin-top: 1.5rem;
}

.dq-stage-body.is-fullscreen {
    margin-top: auto;
    margin-bottom: auto;
    padding-top: 1rem;
    padding-bottom: 1rem;
}

.dq-stage-identity {
    min-width: 0;
}

.dq-stage-badges {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.5rem;
}

.dq-stage-badge {
    display: inline-flex;
    align-items: center;
    padding: 0.25rem 0.6875rem;
    border-radius: var(--bs-border-radius-sm);
    border: 1px solid rgba(var(--bs-white-rgb), 0.28);
    background-color: rgba(var(--bs-white-rgb), 0.14);
    font-size: var(--clinic-text-xs);
    font-weight: 600;
    color: var(--clinic-booking-title-color);
}

.dq-stage-badge.is-deferred {
    background-color: var(--bs-warning-bg-subtle);
    border-color: var(--bs-warning-border-subtle);
    color: var(--bs-warning-text-emphasis);
}

.dq-stage-code {
    margin-top: 0.75rem;
    font-size: clamp(2.5rem, 4.5vw, 3.75rem);
    font-weight: 800;
    line-height: 1.02;
    letter-spacing: -0.03em;
    color: var(--clinic-booking-title-color);
}

.dq-stage-code.is-fullscreen {
    font-size: clamp(3.5rem, 6.5vw, 5.75rem);
}

.dq-stage-patient {
    margin: 0.75rem 0 0;
    font-size: var(--clinic-text-base);
    font-weight: 600;
    color: var(--clinic-booking-subtitle-color);
}

.dq-stage-patient.is-fullscreen {
    font-size: var(--clinic-text-section);
}

.dq-destination-card {
    padding: 1rem 1.125rem;
    border-radius: var(--bs-border-radius-lg);
    border: 1px solid rgba(var(--bs-white-rgb), 0.24);
    background-color: rgba(var(--bs-white-rgb), 0.12);
}

:global([data-bs-theme='dark']) .dq-destination-card,
:global(.dark) .dq-destination-card {
    border-color: rgba(var(--bs-primary-rgb), 0.26);
    background-color: rgba(var(--bs-primary-rgb), 0.08);
}

:global([data-bs-theme='dark']) .dq-stage-badge:not(.is-deferred),
:global(.dark) .dq-stage-badge:not(.is-deferred),
:global([data-bs-theme='dark']) .dq-stage-recall-pill,
:global(.dark) .dq-stage-recall-pill {
    border-color: rgba(var(--bs-primary-rgb), 0.34);
    background-color: rgba(var(--bs-primary-rgb), 0.14);
}

.dq-destination-eyebrow {
    display: flex;
    align-items: center;
    gap: 0.375rem;
    font-size: var(--clinic-text-xs);
    font-weight: 600;
    color: var(--clinic-booking-subtitle-color);
}

.dq-destination-room {
    margin-top: 0.25rem;
    font-size: clamp(1.25rem, 1.5vw, 1.5rem);
    font-weight: 700;
    letter-spacing: -0.02em;
    color: var(--clinic-booking-title-color);
}

.dq-destination-room.is-fullscreen {
    font-size: clamp(1.5rem, 2.2vw, 2rem);
}

.dq-destination-meta {
    display: flex;
    align-items: center;
    gap: 0.375rem;
    margin-top: 0.375rem;
    font-size: var(--clinic-text-xs);
    color: var(--clinic-booking-subtitle-color);
}

.dq-stage-empty {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 0.75rem;
    margin: 2rem 0;
}

.dq-stage-empty-title {
    margin: 0;
    font-size: var(--clinic-text-section);
    font-weight: 700;
    color: var(--clinic-booking-title-color);
}

.dq-stage-empty-text {
    margin: 0;
    max-width: 30rem;
    font-size: var(--clinic-text-sm);
    color: var(--clinic-booking-subtitle-color);
}

.dq-stage-footer {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    margin-top: 1.5rem;
    padding-top: 1rem;
    border-top: 1px solid rgba(var(--bs-white-rgb), 0.2);
}

:global([data-bs-theme='dark']) .dq-stage-footer,
:global(.dark) .dq-stage-footer {
    border-top-color: rgba(var(--bs-primary-rgb), 0.24);
}

.dq-stage-footer-meta {
    font-size: var(--clinic-text-xs);
    color: var(--clinic-booking-subtitle-color);
}

/* ---------- Paneles (Últimos llamados y Cola) ---------- */
.dq-panel {
    display: flex;
    flex-direction: column;
    overflow: hidden;
    min-width: 0;
}

.dq-queue-col {
    min-width: 0;
}

.dq-panel-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    padding: 0.9375rem 1.25rem;
    border-bottom: 1px solid var(--bs-border-color);
}

.dq-panel-title-group {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    min-width: 0;
}

.dq-panel-title {
    margin: 0;
    font-size: var(--clinic-text-title);
    font-weight: 700;
    letter-spacing: -0.015em;
    color: var(--bs-emphasis-color);
}

.dq-panel-meta {
    font-size: var(--clinic-text-xs);
    font-weight: 500;
    color: var(--bs-secondary-color);
    white-space: nowrap;
}

.dq-count-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 1.75rem;
    padding: 0.1875rem 0.5625rem;
    border-radius: 9999px;
    background-color: var(--bs-secondary-bg);
    font-size: var(--clinic-text-xs);
    font-weight: 700;
    color: var(--bs-body-color);
}

/* ---------- Listas ---------- */
.dq-list {
    position: relative;
    display: flex;
    flex-direction: column;
}

.dq-queue-list {
    max-height: 31rem;
    overflow-y: auto;
    padding-bottom: 0.375rem;
}

.dq-queue-list.is-fullscreen {
    max-height: none;
    flex: 1 1 auto;
}

.dq-history-row,
.dq-queue-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    padding: 0.8125rem 1rem;
    border-bottom: 1px solid var(--bs-border-color);
    transition: background-color var(--clinic-duration-fast)
        var(--clinic-ease-smooth);
}

.dq-history-row:last-child,
.dq-queue-row:last-child {
    border-bottom: 0;
}

.dq-history-row:hover,
.dq-queue-row:hover {
    background-color: var(--clinic-surface-hover);
}

.dq-history-row.is-active-call {
    background-color: rgba(var(--bs-primary-rgb), 0.06);
}

.dq-history-row.is-active-call:hover {
    background-color: rgba(var(--bs-primary-rgb), 0.1);
}

.dq-queue-row.is-next {
    background-color: rgba(var(--bs-primary-rgb), 0.05);
}

.dq-queue-row.is-next:hover {
    background-color: rgba(var(--bs-primary-rgb), 0.09);
}

.dq-row-main {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    min-width: 0;
    flex: 1 1 auto;
}

.dq-row-copy {
    min-width: 0;
    flex: 1 1 auto;
}

.dq-row-title {
    margin: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    font-size: var(--clinic-text-sm);
    font-weight: 600;
    color: var(--bs-emphasis-color);
}

.dq-row-title-muted {
    font-weight: 400;
    color: var(--bs-secondary-color);
}

.dq-row-subtitle {
    margin: 0.125rem 0 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    font-size: var(--clinic-text-xs);
    color: var(--bs-secondary-color);
}

.dq-ticket-chip {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 5.25rem;
    padding: 0.3125rem 0.625rem;
    border-radius: var(--bs-border-radius-sm);
    border: 1px solid var(--bs-border-color);
    background-color: var(--bs-secondary-bg);
    font-size: var(--clinic-text-xs);
    font-weight: 700;
    color: var(--bs-emphasis-color);
    flex-shrink: 0;
    white-space: nowrap;
}

.dq-ticket-chip.is-queue {
    padding: 0.4375rem 0.625rem;
}

.dq-ticket-chip.is-next {
    border-color: var(--bs-primary-border-subtle);
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
}

.dq-ticket-chip.is-deferred {
    border-color: var(--bs-warning-border-subtle);
    background-color: var(--bs-warning-bg-subtle);
    color: var(--bs-warning-text-emphasis);
}

.dq-history-aside {
    display: flex;
    align-items: center;
    gap: 0.625rem;
    flex-shrink: 0;
}

.dq-history-time {
    display: none;
    font-size: var(--clinic-text-xs);
    color: var(--bs-secondary-color);
    white-space: nowrap;
}

.dq-queue-name-row {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.4375rem;
}

.dq-queue-patient {
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    font-size: var(--clinic-text-sm);
    font-weight: 600;
    color: var(--bs-emphasis-color);
}

.dq-queue-meta {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.25rem 0.4375rem;
    margin-top: 0.1875rem;
    font-size: var(--clinic-text-xs);
    color: var(--bs-secondary-color);
}

.dq-status-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.32em;
    padding: 0.25rem 0.625rem;
    border-radius: 9999px;
    border: 1px solid transparent;
    font-size: var(--clinic-text-xs);
    font-weight: 600;
    line-height: 1.15;
    white-space: nowrap;
}

.dq-status-pill.is-compact {
    padding: 0.1875rem 0.5rem;
}

.dq-status-icon {
    width: 1em;
    height: 1em;
    flex-shrink: 0;
}

.dq-status-pill.is-primary {
    border-color: var(--bs-primary-border-subtle);
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
}

.dq-status-pill.is-live-call {
    border-color: var(--bs-success-border-subtle);
    background-color: var(--bs-success-bg-subtle);
    color: var(--bs-success-text-emphasis);
}

.dq-status-pill.is-deferred {
    border-color: var(--bs-warning-border-subtle);
    background-color: var(--bs-warning-bg-subtle);
    color: var(--bs-warning-text-emphasis);
}

/* ---------- Estados vacíos ---------- */
.dq-empty-state {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    padding: 3rem 1.5rem;
    text-align: center;
}

.dq-empty-state.is-compact {
    padding: 2rem 1.25rem;
}

.dq-empty-icon {
    width: 2.25rem;
    height: 2.25rem;
    color: var(--bs-tertiary-color);
    margin-bottom: 0.25rem;
}

.dq-empty-icon.is-compact {
    width: 1.5rem;
    height: 1.5rem;
    margin-bottom: 0;
}

.dq-empty-title {
    margin: 0;
    font-size: var(--clinic-text-base);
    font-weight: 600;
    color: var(--bs-emphasis-color);
}

.dq-empty-text {
    margin: 0;
    max-width: 24rem;
    font-size: var(--clinic-text-xs);
    color: var(--bs-secondary-color);
}

/* ---------- Skeleton estructural ---------- */
.dq-skeleton-stage {
    display: flex;
    flex-direction: column;
    gap: 1.5rem;
    padding: 1.5rem;
}

.dq-skel-stage-row {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 1.25rem;
}

.dq-skel-stack {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
}

.dq-skel-line-short {
    height: 0.875rem;
    width: 8.5rem;
    border-radius: var(--bs-border-radius-sm);
}

.dq-skel-line-med {
    height: 1rem;
    width: 12rem;
    border-radius: var(--bs-border-radius-sm);
}

.dq-skel-pill {
    height: 1.5rem;
    width: 7.5rem;
    border-radius: var(--bs-border-radius-sm);
}

.dq-skel-hero {
    height: 3.75rem;
    width: 15rem;
    max-width: 100%;
    border-radius: var(--bs-border-radius);
}

.dq-skel-card {
    height: 6.25rem;
    width: 100%;
    border-radius: var(--bs-border-radius-lg);
}

.dq-skeleton-list {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
    padding: 1rem 1.25rem;
}

.dq-skel-row {
    height: 2.75rem;
    width: 100%;
    border-radius: var(--bs-border-radius);
}

.dq-skel-row-lg {
    height: 3.5rem;
    width: 100%;
    border-radius: var(--bs-border-radius);
}

/* ---------- Toast flotante con glassmorphism de capa única ---------- */
.dq-toast {
    position: fixed;
    right: 1.25rem;
    bottom: 1.25rem;
    z-index: 1080;
    display: flex;
    flex-direction: column;
    width: min(24rem, calc(100vw - 2.5rem));
    overflow: hidden;
    border-radius: var(--bs-border-radius-xl);
    border: 1px solid var(--clinic-glass-surface-border);
    background-color: var(--clinic-glass-overlay-bg);
    backdrop-filter: blur(18px) saturate(140%);
    -webkit-backdrop-filter: blur(18px) saturate(140%);
    box-shadow: var(--clinic-shadow-overlay);
    color: var(--bs-body-color);
}

.dq-toast-body {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    padding: 0.875rem 1rem;
}

.dq-toast-icon-wrap {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 2rem;
    height: 2rem;
    border-radius: 9999px;
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    flex-shrink: 0;
}

.dq-toast-copy {
    min-width: 0;
    flex: 1 1 auto;
}

.dq-toast-title {
    margin: 0;
    font-size: var(--clinic-text-sm);
    font-weight: 700;
    color: var(--bs-emphasis-color);
}

.dq-toast-message {
    margin: 0.125rem 0 0;
    font-size: var(--clinic-text-xs);
    color: var(--bs-secondary-color);
}

.dq-toast-progress {
    height: 0.1875rem;
    width: 100%;
    transform-origin: left center;
    background-color: var(--bs-primary);
    animation: dqToastCountdown 3.2s linear forwards;
}

/* ---------- Animaciones y Vue Transitions ---------- */
.dq-spin {
    animation: dqSpin 0.9s linear infinite;
}

@keyframes dqSpin {
    from {
        transform: rotate(0deg);
    }
    to {
        transform: rotate(360deg);
    }
}

@keyframes dqCallHighlight {
    0% {
        opacity: 0.88;
        transform: translateY(3px);
    }
    100% {
        opacity: 1;
        transform: none;
    }
}

@keyframes dqLivePulse {
    0%,
    100% {
        opacity: 1;
    }
    50% {
        opacity: 0.45;
    }
}

@keyframes dqToastCountdown {
    from {
        transform: scaleX(1);
    }
    to {
        transform: scaleX(0);
    }
}

.dq-toast-enter-active,
.dq-toast-leave-active {
    transition:
        opacity var(--clinic-duration-panel) var(--clinic-ease-out),
        transform var(--clinic-duration-panel) var(--clinic-ease-out);
}

.dq-toast-enter-from,
.dq-toast-leave-to {
    opacity: 0;
    transform: translateY(12px);
}

.dq-fade-enter-active,
.dq-fade-leave-active {
    transition:
        opacity var(--clinic-duration-fast) var(--clinic-ease-smooth),
        transform var(--clinic-duration-fast) var(--clinic-ease-smooth);
}

.dq-fade-enter-from,
.dq-fade-leave-to {
    opacity: 0;
    transform: translateY(-4px);
}

.dq-list-enter-active,
.dq-list-leave-active {
    transition:
        opacity var(--clinic-duration-panel) var(--clinic-ease-out),
        transform var(--clinic-duration-panel) var(--clinic-ease-out);
}

.dq-list-enter-from,
.dq-list-leave-to {
    opacity: 0;
    transform: translateY(6px);
}

.dq-list-move {
    transition: transform var(--clinic-duration-panel) var(--clinic-ease-smooth);
}

/* ---------- Breakpoints Mobile-First ---------- */
@media (min-width: 640px) {
    .dq-pulse-bar {
        grid-template-columns: repeat(4, minmax(0, 1fr));
    }

    .dq-pulse-item {
        border-bottom: 0;
    }

    .dq-pulse-item:nth-child(2n) {
        border-right: 1px solid var(--bs-border-color);
    }

    .dq-pulse-item:last-child {
        border-right: 0;
    }

    .dq-stage-body {
        flex-direction: row;
        align-items: flex-end;
        justify-content: space-between;
    }

    .dq-destination-card {
        min-width: 15rem;
    }

    .dq-skel-stage-row {
        grid-template-columns: minmax(0, 1fr) 15rem;
        align-items: end;
    }

    .dq-history-time {
        display: inline;
    }

    .dq-history-row,
    .dq-queue-row {
        padding: 0.875rem 1.25rem;
    }

    .dq-call-stage {
        padding: 1.75rem;
    }

    .dq-board.is-fullscreen {
        padding: 1.75rem;
    }
}

@media (min-width: 768px) {
    .dq-btn {
        min-height: 2.5rem;
    }

    .dq-btn-sm {
        min-height: 2.25rem;
    }

    .dq-btn-icon {
        min-width: 2.5rem;
        width: 2.5rem;
    }
}

@media (min-width: 992px) {
    .dq-header {
        flex-direction: row;
        align-items: center;
        justify-content: space-between;
    }

    .dq-board-grid {
        grid-template-columns: minmax(0, 7fr) minmax(0, 5fr);
    }

    .dq-board-grid.is-fullscreen {
        align-items: stretch;
    }
}

/* ---------- Fallbacks de accesibilidad y transparencia ---------- */
@supports not (backdrop-filter: blur(1px)) {
    .dq-toast,
    .dq-tv-clock {
        background-color: var(--clinic-surface);
        backdrop-filter: none;
        -webkit-backdrop-filter: none;
    }
}

@media (prefers-reduced-transparency: reduce) {
    .dq-toast,
    .dq-tv-clock {
        background-color: var(--clinic-surface);
        backdrop-filter: none;
        -webkit-backdrop-filter: none;
    }
}

@media (prefers-reduced-motion: reduce) {
    .dq-call-stage,
    .dq-live-dot,
    .dq-live-dot.is-live,
    .dq-live-dot.is-stage,
    .dq-spin,
    .dq-toast-progress {
        animation: none;
    }

    .dq-btn,
    .dq-icon-dismiss,
    .dq-history-row,
    .dq-queue-row,
    .dq-toast-enter-active,
    .dq-toast-leave-active,
    .dq-fade-enter-active,
    .dq-fade-leave-active,
    .dq-list-enter-active,
    .dq-list-leave-active,
    .dq-list-move {
        transition: none;
    }

    .dq-btn:active:not(:disabled) {
        transform: none;
    }
}
</style>
