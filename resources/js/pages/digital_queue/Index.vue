<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import {
    BellRing,
    Check,
    CheckCircle2,
    Clock,
    MapPin,
    Maximize2,
    Minimize2,
    Search,
    SkipForward,
    Stethoscope,
    Ticket,
    TicketPlus,
    UserX,
    Volume2,
    VolumeX,
    X,
} from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import IssueTicketDialog from '@/components/digital_queue/IssueTicketDialog.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    INITIAL_ACTIVE_TICKET,
    INITIAL_QUEUE_COUNTERS,
    INITIAL_RECENT_HISTORY,
    INITIAL_WAITING_TICKETS,
    QUEUE_SERVICE_MAP,
    QUEUE_SERVICES,
} from '@/data/digitalQueueMock';
import { useAppName } from '@/composables/useAppName';
import { dashboard } from '@/routes';
import { index as digitalQueueIndexRoute } from '@/routes/digital-queue';
import type {
    QueuePriority,
    QueueServiceFilter,
    QueueServiceKey,
    QueueTicket,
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

const counters = reactive<Record<QueueServiceKey, number>>({
    ...INITIAL_QUEUE_COUNTERS,
});

const activeTicket = ref<QueueTicket | null>({ ...INITIAL_ACTIVE_TICKET });
const waitingQueue = ref<QueueTicket[]>(
    INITIAL_WAITING_TICKETS.map((item) => ({ ...item })),
);
const recentHistory = ref<QueueTicket[]>(
    INITIAL_RECENT_HISTORY.map((item) => ({ ...item })),
);

const serviceFilter = ref<QueueServiceFilter>('all');
const searchQuery = ref('');
const soundEnabled = ref(true);
const issueDialogOpen = ref(false);
const callPulseKey = ref(0);

const boardRef = ref<HTMLElement | null>(null);
const isNativeFullscreen = ref(false);
const isPseudoFullscreen = ref(false);
const isFullscreen = computed(
    () => isNativeFullscreen.value || isPseudoFullscreen.value,
);

const clockTime = ref('--:--');
const clockDate = ref('');
let clockInterval: ReturnType<typeof setInterval> | null = null;

const toastTitle = ref('');
const toastMessage = ref('');
const toastVisible = ref(false);
let toastTimer: ReturnType<typeof setTimeout> | null = null;

function formatCurrentTime(): string {
    const now = new Date();
    const hours = now.getHours();
    const minutes = String(now.getMinutes()).padStart(2, '0');
    const ampm = hours >= 12 ? 'PM' : 'AM';
    const hour12 = hours % 12 || 12;
    return `${hour12}:${minutes} ${ampm}`;
}

function updateClock(): void {
    const now = new Date();
    clockTime.value = formatCurrentTime();
    const formatted = now.toLocaleDateString('es-ES', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
    });
    clockDate.value = formatted.charAt(0).toUpperCase() + formatted.slice(1);
}

function showToast(title: string, message: string): void {
    toastTitle.value = title;
    toastMessage.value = message;
    toastVisible.value = true;
    if (toastTimer) {
        clearTimeout(toastTimer);
    }
    toastTimer = setTimeout(() => {
        toastVisible.value = false;
    }, 3000);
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

        const playNote = (freq: number, start: number, duration: number) => {
            const osc = ctx.createOscillator();
            const gain = ctx.createGain();
            osc.type = 'sine';
            osc.frequency.setValueAtTime(freq, start);
            gain.gain.setValueAtTime(0.001, start);
            gain.gain.exponentialRampToValueAtTime(0.12, start + 0.03);
            gain.gain.exponentialRampToValueAtTime(0.001, start + duration);
            osc.connect(gain);
            gain.connect(ctx.destination);
            osc.start(start);
            osc.stop(start + duration);
        };

        playNote(587.33, now, 0.28); // D5
        playNote(880.0, now + 0.16, 0.42); // A5
        setTimeout(() => {
            ctx.close().catch(() => {});
        }, 700);
    } catch {
        // Ignore audio autoplay blocks cleanly
    }
}

function computeInitials(fullName: string): string {
    const parts = fullName.trim().split(/\s+/).filter(Boolean);
    if (parts.length === 0) {
        return 'P. N.';
    }
    if (parts.length === 1) {
        return `${parts[0][0].toUpperCase()}.`;
    }
    return `${parts[0][0].toUpperCase()}. ${parts[parts.length - 1][0].toUpperCase()}.`;
}

function sortQueue(tickets: QueueTicket[]): QueueTicket[] {
    return [...tickets].sort((a, b) => {
        if (a.priority !== b.priority) {
            return a.priority === 'priority' ? -1 : 1;
        }
        return b.waitMinutes - a.waitMinutes;
    });
}

const sortedWaitingQueue = computed(() => sortQueue(waitingQueue.value));

const filteredWaitingQueue = computed(() => {
    const query = searchQuery.value.trim().toLowerCase();

    return sortedWaitingQueue.value.filter((ticket) => {
        if (
            serviceFilter.value !== 'all' &&
            ticket.service !== serviceFilter.value
        ) {
            return false;
        }

        if (!query) {
            return true;
        }

        return (
            ticket.code.toLowerCase().includes(query) ||
            ticket.patientName.toLowerCase().includes(query) ||
            ticket.serviceLabel.toLowerCase().includes(query) ||
            ticket.moduleName.toLowerCase().includes(query)
        );
    });
});

const priorityWaitingCount = computed(
    () =>
        waitingQueue.value.filter((ticket) => ticket.priority === 'priority')
            .length,
);

const averageWaitMinutes = computed(() => {
    if (waitingQueue.value.length === 0) {
        return 0;
    }
    const sum = waitingQueue.value.reduce(
        (acc, ticket) => acc + ticket.waitMinutes,
        0,
    );
    return Math.round(sum / waitingQueue.value.length);
});

const attendedTodayCount = computed(
    () =>
        recentHistory.value.filter((ticket) => ticket.status === 'attended')
            .length + 24,
);

const nextTicketCandidate = computed<QueueTicket | null>(
    () => filteredWaitingQueue.value[0] ?? sortedWaitingQueue.value[0] ?? null,
);

function archiveActiveTicket(finalStatus: 'attended' | 'absent'): void {
    if (!activeTicket.value) {
        return;
    }

    const archived: QueueTicket = {
        ...activeTicket.value,
        status: finalStatus,
    };

    recentHistory.value = [archived, ...recentHistory.value].slice(0, 8);
    activeTicket.value = null;
}

function callTicket(ticket: QueueTicket): void {
    if (activeTicket.value) {
        archiveActiveTicket('attended');
    }

    waitingQueue.value = waitingQueue.value.filter(
        (item) => item.id !== ticket.id,
    );

    activeTicket.value = {
        ...ticket,
        status: 'calling',
        calledAt: formatCurrentTime(),
        recallCount: 0,
    };

    callPulseKey.value += 1;
    playCallChime();
    showToast(
        `Turno ${ticket.code} llamado`,
        `Dirigirse a ${ticket.moduleName} (${ticket.serviceLabel}).`,
    );
}

function callNextTicket(): void {
    const next = nextTicketCandidate.value;
    if (!next) {
        showToast(
            'Cola sin turnos pendientes',
            'Emite un nuevo turno para continuar llamando.',
        );
        return;
    }

    callTicket(next);
}

function recallActiveTicket(): void {
    if (!activeTicket.value) {
        return;
    }

    activeTicket.value = {
        ...activeTicket.value,
        calledAt: formatCurrentTime(),
        recallCount: activeTicket.value.recallCount + 1,
    };

    callPulseKey.value += 1;
    playCallChime();
    showToast(
        `Re-llamado ${activeTicket.value.code}`,
        `Anuncio repetido en ${activeTicket.value.moduleName}.`,
    );
}

function completeActiveTicket(): void {
    if (!activeTicket.value) {
        return;
    }

    const code = activeTicket.value.code;
    archiveActiveTicket('attended');
    showToast(
        `Turno ${code} atendido`,
        'Registrado en el historial de atención del día.',
    );
}

function markActiveAbsent(): void {
    if (!activeTicket.value) {
        return;
    }

    const code = activeTicket.value.code;
    archiveActiveTicket('absent');
    showToast(
        `Turno ${code} marcado ausente`,
        'Puedes llamar al siguiente paciente en cola.',
    );
}

function handleIssueTicket(payload: {
    service: QueueServiceKey;
    patientName: string;
    priority: QueuePriority;
    moduleName: string;
}): void {
    const meta = QUEUE_SERVICE_MAP[payload.service];
    const nextNumber = counters[payload.service];
    counters[payload.service] = nextNumber + 1;

    const code = `${meta.prefix}-${String(nextNumber).padStart(3, '0')}`;
    const created: QueueTicket = {
        id: `tk-${Date.now()}-${nextNumber}`,
        code,
        service: payload.service,
        serviceLabel: meta.label,
        patientName: payload.patientName,
        initials: computeInitials(payload.patientName),
        priority: payload.priority,
        moduleName: payload.moduleName,
        floor: meta.defaultFloor,
        doctorName: meta.doctorName,
        status: 'waiting',
        waitMinutes: 1,
        issuedAt: formatCurrentTime(),
        calledAt: null,
        recallCount: 0,
    };

    waitingQueue.value = [created, ...waitingQueue.value];
    showToast(
        `Turno ${code} emitido`,
        `${meta.label} · ${payload.priority === 'priority' ? 'Prioridad preferencial' : 'Cola general'}.`,
    );
}

function handleFullscreenChange(): void {
    isNativeFullscreen.value = Boolean(document.fullscreenElement);
    if (!document.fullscreenElement) {
        isPseudoFullscreen.value = false;
    }
}

function handleKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape' && isPseudoFullscreen.value) {
        isPseudoFullscreen.value = false;
    }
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
    updateClock();
    clockInterval = setInterval(updateClock, 1000);
    document.addEventListener('fullscreenchange', handleFullscreenChange);
    window.addEventListener('keydown', handleKeydown);
});

onBeforeUnmount(() => {
    if (clockInterval) {
        clearInterval(clockInterval);
    }
    if (toastTimer) {
        clearTimeout(toastTimer);
    }
    document.removeEventListener('fullscreenchange', handleFullscreenChange);
    window.removeEventListener('keydown', handleKeydown);
});
</script>

<template>
    <div class="crud-page pb-6">
        <Head title="Turnero Digital" />

        <!-- Cabecera Operativa -->
        <div
            class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between"
        >
            <Heading
                variant="page"
                title="Turnero Digital"
                description="Llamado de turnos por servicio, priorización clínica y modo pantalla para sala de espera."
            />

            <div class="flex flex-wrap items-center gap-2">
                <Button
                    type="button"
                    variant="outline"
                    size="icon"
                    class="size-9 bg-card"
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
                    <Volume2 v-if="soundEnabled" class="size-4 text-primary" />
                    <VolumeX v-else class="size-4 text-muted-foreground" />
                </Button>

                <Button
                    type="button"
                    variant="outline"
                    class="gap-1.5 bg-card"
                    @click="issueDialogOpen = true"
                >
                    <TicketPlus class="size-4" />
                    <span>Nuevo turno</span>
                </Button>

                <Button
                    type="button"
                    variant="outline"
                    class="gap-1.5 bg-card"
                    @click="toggleFullscreen"
                >
                    <Maximize2 class="size-4" />
                    <span>Pantalla TV</span>
                </Button>

                <Button
                    type="button"
                    class="gap-1.5"
                    :disabled="!nextTicketCandidate"
                    @click="callNextTicket"
                >
                    <BellRing class="size-4" />
                    <span>Llamar siguiente</span>
                </Button>
            </div>
        </div>

        <!-- Barra compacta de pulso operativo (sin plantilla repetitiva de 4 tarjetas hero) -->
        <section
            aria-label="Resumen de la cola"
            class="app-surface-card grid grid-cols-2 divide-y divide-border sm:grid-cols-4 sm:divide-x sm:divide-y-0"
        >
            <div class="flex items-center justify-between gap-2 px-4 py-3">
                <span class="text-xs font-medium text-muted-foreground">
                    En espera
                </span>
                <span
                    class="text-lg font-bold tracking-tight text-foreground tabular-nums"
                >
                    {{ waitingQueue.length }}
                </span>
            </div>

            <div class="flex items-center justify-between gap-2 px-4 py-3">
                <span class="text-xs font-medium text-muted-foreground">
                    Preferenciales
                </span>
                <span
                    class="text-lg font-bold tracking-tight text-primary tabular-nums"
                >
                    {{ priorityWaitingCount }}
                </span>
            </div>

            <div class="flex items-center justify-between gap-2 px-4 py-3">
                <span class="text-xs font-medium text-muted-foreground">
                    Espera promedio
                </span>
                <span
                    class="shrink-0 text-lg font-bold tracking-tight whitespace-nowrap text-foreground tabular-nums"
                >
                    {{ averageWaitMinutes }} min
                </span>
            </div>

            <div class="flex items-center justify-between gap-2 px-4 py-3">
                <span class="text-xs font-medium text-muted-foreground">
                    Atendidos hoy
                </span>
                <span
                    class="text-lg font-bold tracking-tight text-foreground tabular-nums"
                >
                    {{ attendedTodayCount }}
                </span>
            </div>
        </section>

        <!-- Tablero Principal (Entra limpio en Pantalla TV / Fullscreen) -->
        <div
            ref="boardRef"
            class="flex flex-col gap-5"
            :class="[
                isPseudoFullscreen
                    ? 'fixed inset-0 z-50 h-screen w-screen overflow-y-auto bg-background p-5 sm:p-7'
                    : '',
                isNativeFullscreen
                    ? 'h-screen w-screen overflow-y-auto bg-background p-5 sm:p-7'
                    : '',
            ]"
        >
            <!-- Cabecera exclusiva de Pantalla TV en Fullscreen -->
            <header
                v-if="isFullscreen"
                class="flex flex-wrap items-center justify-between gap-4 border-b border-border pb-4"
            >
                <div class="flex items-center gap-3">
                    <div
                        class="flex size-10 items-center justify-center rounded-lg bg-primary text-primary-foreground"
                    >
                        <Ticket class="size-5" />
                    </div>
                    <div>
                        <div
                            class="text-lg font-semibold tracking-tight text-foreground"
                        >
                            {{ appName }} · Turnero Digital
                        </div>
                        <p class="text-xs text-muted-foreground">
                            {{ clockDate }}
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-3">
                    <div
                        class="rounded-lg border border-border bg-card px-3.5 py-1.5 text-lg font-bold text-foreground tabular-nums"
                    >
                        {{ clockTime }}
                    </div>

                    <Button
                        type="button"
                        variant="outline"
                        size="icon"
                        class="size-9 bg-card"
                        :aria-pressed="soundEnabled"
                        :aria-label="
                            soundEnabled
                                ? 'Silenciar timbre'
                                : 'Activar timbre'
                        "
                        @click="soundEnabled = !soundEnabled"
                    >
                        <Volume2
                            v-if="soundEnabled"
                            class="size-4 text-primary"
                        />
                        <VolumeX v-else class="size-4 text-muted-foreground" />
                    </Button>

                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        class="h-9 gap-1.5 bg-card"
                        @click="toggleFullscreen"
                    >
                        <Minimize2 class="size-4" />
                        <span>Salir (Esc)</span>
                    </Button>
                </div>
            </header>

            <!-- Grid Asimétrico 7 / 5: Llamado Actual + Historial a la izquierda, Cola a la derecha -->
            <div
                class="grid grid-cols-1 items-start gap-6 lg:grid-cols-12"
                :class="isFullscreen ? 'flex-1 lg:items-stretch' : ''"
            >
                <!-- COLUMNA DOMINANTE: Llamado Actual + Últimos Llamados -->
                <div class="flex flex-col gap-5 lg:col-span-7">
                    <!-- Tarjeta Focal de Llamado Actual -->
                    <section
                        :key="callPulseKey"
                        aria-live="assertive"
                        class="clinical-banner-surface call-stage rounded-xl p-6 shadow-xs sm:p-7"
                        :class="isFullscreen ? 'flex-1 flex flex-col justify-between p-8' : ''"
                    >
                        <div
                            class="flex flex-wrap items-center justify-between gap-2"
                        >
                            <div
                                class="inline-flex items-center gap-2 text-xs font-semibold text-white/90"
                            >
                                <span
                                    class="live-indicator size-2 rounded-full bg-emerald-400"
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
                                    class="rounded-full bg-[rgba(var(--bs-white-rgb),0.15)] px-2 py-0.5 text-[11px] font-medium text-white tabular-nums"
                                >
                                    Re-llamado ×{{ activeTicket.recallCount }}
                                </span>
                            </div>

                            <div
                                v-if="!isFullscreen"
                                class="inline-flex items-center gap-1.5 text-xs font-medium text-white/80 tabular-nums"
                            >
                                <Clock class="size-3.5" />
                                <span>{{ clockTime }}</span>
                            </div>
                        </div>

                        <div
                            v-if="activeTicket"
                            class="mt-6 flex flex-col gap-6 sm:flex-row sm:items-end sm:justify-between"
                            :class="isFullscreen ? 'my-auto py-4' : ''"
                        >
                            <div>
                                <div class="flex flex-wrap items-center gap-2.5">
                                    <span
                                        class="rounded-md border border-white/20 bg-[rgba(var(--bs-white-rgb),0.1)] px-2.5 py-0.5 text-xs font-semibold text-white"
                                    >
                                        {{ activeTicket.serviceLabel }}
                                    </span>
                                    <span
                                        v-if="
                                            activeTicket.priority === 'priority'
                                        "
                                        class="rounded-md bg-amber-400/20 px-2.5 py-0.5 text-xs font-semibold text-amber-200 ring-1 ring-amber-300/35"
                                    >
                                        Preferencial
                                    </span>
                                </div>

                                <div
                                    class="mt-3 font-bold leading-none tracking-tight text-white tabular-nums"
                                    :class="
                                        isFullscreen
                                            ? 'text-7xl xl:text-8xl'
                                            : 'text-5xl sm:text-6xl'
                                    "
                                >
                                    {{ activeTicket.code }}
                                </div>

                                <p
                                    class="mt-3 text-sm font-medium text-white/90"
                                    :class="isFullscreen ? 'text-lg' : ''"
                                >
                                    {{
                                        isFullscreen
                                            ? `Paciente ${activeTicket.initials}`
                                            : activeTicket.patientName
                                    }}
                                </p>
                            </div>

                            <div
                                class="rounded-lg border border-white/15 bg-[rgba(var(--bs-white-rgb),0.1)] px-4 py-3.5 sm:min-w-[230px]"
                            >
                                <div
                                    class="flex items-center gap-1.5 text-[11px] font-medium text-white/75"
                                >
                                    <MapPin class="size-3.5" />
                                    <span>Dirigirse a</span>
                                </div>
                                <div
                                    class="mt-1 font-bold tracking-tight text-white"
                                    :class="
                                        isFullscreen ? 'text-2xl' : 'text-xl'
                                    "
                                >
                                    {{ activeTicket.moduleName }}
                                </div>
                                <div
                                    class="mt-1 flex items-center gap-1.5 text-xs text-white/80"
                                >
                                    <Stethoscope class="size-3.5 shrink-0" />
                                    <span class="truncate">
                                        {{ activeTicket.floor }} ·
                                        {{ activeTicket.doctorName }}
                                    </span>
                                </div>
                            </div>
                        </div>

                        <div
                            v-else
                            class="my-8 flex flex-col items-start gap-3"
                        >
                            <p class="text-lg font-semibold text-white">
                                Ningún turno activo en pantalla
                            </p>
                            <p class="max-w-md text-xs text-white/80">
                                Selecciona un paciente desde la cola o presiona
                                el botón para anunciar el siguiente turno
                                disponible.
                            </p>
                            <button
                                v-if="!isFullscreen && nextTicketCandidate"
                                type="button"
                                class="mt-1 inline-flex h-9 items-center gap-1.5 rounded-md bg-card px-4 text-xs font-semibold text-primary shadow-xs transition-colors hover:bg-card/90 active:scale-[0.98]"
                                @click="callNextTicket"
                            >
                                <BellRing class="size-3.5" />
                                Llamar {{ nextTicketCandidate.code }}
                            </button>
                        </div>

                        <!-- Controles del turno activo (solo en modo operador) -->
                        <div
                            v-if="activeTicket && !isFullscreen"
                            class="mt-6 flex flex-wrap items-center justify-between gap-2 border-t border-white/15 pt-4"
                        >
                            <span
                                class="text-xs text-white/75 tabular-nums"
                            >
                                Llamado a las {{ activeTicket.calledAt }} ·
                                Espera previa {{ activeTicket.waitMinutes }} min
                            </span>

                            <div class="flex flex-wrap items-center gap-2">
                                <button
                                    type="button"
                                    class="inline-flex h-9 items-center gap-1.5 rounded-md border border-white/25 bg-[rgba(var(--bs-white-rgb),0.1)] px-3 text-xs font-semibold text-white transition-colors hover:bg-[rgba(var(--bs-white-rgb),0.2)] active:scale-[0.98]"
                                    @click="recallActiveTicket"
                                >
                                    <BellRing class="size-3.5" />
                                    Re-llamar
                                </button>

                                <button
                                    type="button"
                                    class="inline-flex h-9 items-center gap-1.5 rounded-md border border-white/25 bg-[rgba(var(--bs-white-rgb),0.1)] px-3 text-xs font-semibold text-white transition-colors hover:bg-[rgba(var(--bs-white-rgb),0.2)] active:scale-[0.98]"
                                    @click="markActiveAbsent"
                                >
                                    <UserX class="size-3.5" />
                                    Ausente
                                </button>

                                <button
                                    type="button"
                                    class="inline-flex h-9 items-center gap-1.5 rounded-md bg-card px-3.5 text-xs font-semibold text-primary shadow-xs transition-colors hover:bg-card/90 active:scale-[0.98]"
                                    @click="completeActiveTicket"
                                >
                                    <Check class="size-3.5" />
                                    Atendido
                                </button>
                            </div>
                        </div>
                    </section>

                    <!-- Últimos Llamados -->
                    <section class="app-surface-card overflow-hidden">
                        <div
                            class="flex items-center justify-between border-b border-border px-5 py-3.5"
                        >
                            <h2
                                class="text-sm font-semibold tracking-tight text-foreground"
                            >
                                Últimos llamados
                            </h2>
                            <span
                                class="text-xs text-muted-foreground tabular-nums"
                            >
                                {{ recentHistory.length }} recientes
                            </span>
                        </div>

                        <div
                            v-if="recentHistory.length === 0"
                            class="px-5 py-8 text-center text-xs text-muted-foreground"
                        >
                            Aún no se han registrado llamados finalizados en
                            esta jornada.
                        </div>

                        <div v-else class="divide-y divide-border">
                            <div
                                v-for="item in recentHistory.slice(0, 5)"
                                :key="item.id"
                                class="flex items-center justify-between gap-3 px-5 py-3 text-xs transition-colors hover:bg-muted/30"
                            >
                                <div class="flex min-w-0 items-center gap-3">
                                    <span
                                        class="inline-flex min-w-[70px] justify-center rounded-md border border-border bg-muted/40 px-2 py-1 text-xs font-bold text-foreground tabular-nums"
                                    >
                                        {{ item.code }}
                                    </span>

                                    <div class="min-w-0">
                                        <p
                                            class="truncate font-semibold text-foreground"
                                        >
                                            {{ item.moduleName }}
                                            <span
                                                class="font-normal text-muted-foreground"
                                            >
                                                · {{ item.serviceLabel }}
                                            </span>
                                        </p>
                                        <p
                                            class="truncate text-[11px] text-muted-foreground"
                                        >
                                            {{
                                                isFullscreen
                                                    ? `Paciente ${item.initials}`
                                                    : item.patientName
                                            }}
                                        </p>
                                    </div>
                                </div>

                                <div class="flex shrink-0 items-center gap-2.5">
                                    <span
                                        class="hidden text-[11px] text-muted-foreground tabular-nums sm:inline"
                                    >
                                        {{ item.calledAt }}
                                    </span>
                                    <span
                                        class="inline-flex items-center rounded-full px-2.5 py-0.5 text-[11px] font-medium"
                                        :class="
                                            item.status === 'attended'
                                                ? 'bg-primary/10 text-primary'
                                                : 'bg-muted text-muted-foreground'
                                        "
                                    >
                                        {{
                                            item.status === 'attended'
                                                ? 'Atendido'
                                                : 'Ausente'
                                        }}
                                    </span>
                                </div>
                            </div>
                        </div>
                    </section>
                </div>

                <!-- COLUMNA LATERAL: Cola de Espera -->
                <aside
                    class="app-surface-card flex flex-col overflow-hidden lg:col-span-5"
                >
                    <div
                        class="flex items-center justify-between gap-2 border-b border-border px-5 py-3.5"
                    >
                        <div class="flex items-center gap-2">
                            <h2
                                class="text-sm font-semibold tracking-tight text-foreground"
                            >
                                {{
                                    isFullscreen
                                        ? 'Próximos turnos'
                                        : 'Cola de espera'
                                }}
                            </h2>
                            <span
                                class="rounded-full bg-muted px-2 py-0.5 text-[11px] font-semibold text-muted-foreground tabular-nums"
                            >
                                {{ filteredWaitingQueue.length }}
                            </span>
                        </div>

                        <button
                            v-if="!isFullscreen"
                            type="button"
                            class="rounded-md px-2 py-1.5 text-xs font-semibold text-primary transition-colors hover:bg-primary/10"
                            @click="issueDialogOpen = true"
                        >
                            + Emitir turno
                        </button>
                    </div>

                    <!-- Filtros de Cola (solo operador) -->
                    <div
                        v-if="!isFullscreen"
                        class="flex flex-col gap-2.5 border-b border-border bg-muted/20 p-4 sm:flex-row"
                    >
                        <div class="relative min-w-0 flex-1">
                            <Search
                                class="pointer-events-none absolute top-1/2 left-3 z-10 size-3.5 -translate-y-1/2 text-muted-foreground"
                            />
                            <Input
                                id="digital-queue-search"
                                name="queue_search"
                                v-model="searchQuery"
                                type="text"
                                placeholder="Buscar turno o paciente..."
                                aria-label="Buscar turno o paciente en cola"
                                class="h-9 bg-background pr-8 pl-8 text-xs"
                            />
                            <button
                                v-if="searchQuery"
                                type="button"
                                class="absolute top-1/2 right-2 -translate-y-1/2 rounded p-1 text-muted-foreground hover:text-foreground"
                                aria-label="Limpiar búsqueda de cola"
                                @click="searchQuery = ''"
                            >
                                <X class="size-3.5" />
                            </button>
                        </div>

                        <div class="sm:w-[158px]">
                            <Select v-model="serviceFilter">
                                <SelectTrigger
                                    id="digital-queue-service-filter"
                                    aria-label="Filtrar cola por servicio"
                                    class="h-9 w-full bg-background text-xs"
                                >
                                    <SelectValue placeholder="Todas las áreas" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">
                                        Todas las áreas
                                    </SelectItem>
                                    <SelectItem
                                        v-for="svc in QUEUE_SERVICES"
                                        :key="svc.key"
                                        :value="svc.key"
                                    >
                                        {{ svc.label }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                    </div>

                    <!-- Estado vacío -->
                    <div
                        v-if="filteredWaitingQueue.length === 0"
                        class="flex flex-col items-center justify-center px-6 py-12 text-center"
                    >
                        <Ticket class="mb-3 size-8 text-muted-foreground/40" />
                        <p class="text-sm font-medium text-foreground">
                            No hay turnos pendientes en esta vista
                        </p>
                        <p class="mt-1 text-xs text-muted-foreground">
                            {{
                                searchQuery || serviceFilter !== 'all'
                                    ? 'Ajusta los filtros para ver otros servicios en espera.'
                                    : 'Puedes emitir un nuevo turno cuando llegue un paciente.'
                            }}
                        </p>
                        <div class="mt-4 flex flex-wrap justify-center gap-2">
                            <Button
                                v-if="searchQuery || serviceFilter !== 'all'"
                                type="button"
                                variant="outline"
                                size="sm"
                                @click="
                                    searchQuery = '';
                                    serviceFilter = 'all';
                                "
                            >
                                Restablecer filtros
                            </Button>
                            <Button
                                v-if="!isFullscreen"
                                type="button"
                                size="sm"
                                class="gap-1.5"
                                @click="issueDialogOpen = true"
                            >
                                <TicketPlus class="size-3.5" />
                                Emitir turno
                            </Button>
                        </div>
                    </div>

                    <!-- Lista de Turnos en Espera -->
                    <div
                        v-else
                        class="divide-y divide-border overflow-y-auto pb-2"
                        :class="isFullscreen ? 'flex-1' : 'max-h-[488px]'"
                    >
                        <div
                            v-for="(ticket, index) in filteredWaitingQueue"
                            :key="ticket.id"
                            class="flex items-center justify-between gap-3 px-4 py-3.5 transition-colors hover:bg-muted/35 sm:px-5"
                            :class="
                                index === 0
                                    ? 'bg-primary/[0.04]'
                                    : ''
                            "
                        >
                            <div class="flex min-w-0 items-center gap-3">
                                <span
                                    class="inline-flex min-w-[70px] shrink-0 justify-center rounded-md border px-2 py-1.5 text-xs font-bold tabular-nums"
                                    :class="
                                        index === 0
                                            ? 'border-primary/35 bg-primary/10 text-primary'
                                            : 'border-border bg-muted/40 text-foreground'
                                    "
                                >
                                    {{ ticket.code }}
                                </span>

                                <div class="min-w-0">
                                    <div
                                        class="flex flex-wrap items-center gap-1.5"
                                    >
                                        <span
                                            class="truncate text-sm font-medium text-foreground"
                                        >
                                            {{
                                                isFullscreen
                                                    ? `Paciente ${ticket.initials}`
                                                    : ticket.patientName
                                            }}
                                        </span>
                                        <span
                                            v-if="
                                                ticket.priority === 'priority'
                                            "
                                            class="inline-flex items-center rounded-full bg-amber-500/15 px-2 py-0.5 text-[10px] font-semibold text-amber-700 dark:text-amber-300"
                                        >
                                            Preferencial
                                        </span>
                                    </div>

                                    <div
                                        class="mt-0.5 flex flex-wrap items-center gap-x-2 text-xs text-muted-foreground tabular-nums"
                                    >
                                        <span>{{ ticket.serviceLabel }}</span>
                                        <span aria-hidden="true">·</span>
                                        <span>{{ ticket.moduleName }}</span>
                                        <span aria-hidden="true">·</span>
                                        <span>{{ ticket.waitMinutes }} min</span>
                                    </div>
                                </div>
                            </div>

                            <Button
                                v-if="!isFullscreen"
                                type="button"
                                variant="outline"
                                size="sm"
                                class="h-8 shrink-0 gap-1 bg-card px-2.5 text-xs hover:border-primary/50 hover:text-primary"
                                :aria-label="`Llamar turno ${ticket.code}`"
                                @click="callTicket(ticket)"
                            >
                                <SkipForward class="size-3.5" />
                                <span>Llamar</span>
                            </Button>
                        </div>
                    </div>
                </aside>
            </div>
        </div>

        <!-- Diálogo para emitir nuevo turno -->
        <IssueTicketDialog
            v-model:open="issueDialogOpen"
            @issue="handleIssueTicket"
        />

        <!-- Toast flotante (sin border-l-4) -->
        <Transition name="queue-toast">
            <div
                v-if="toastVisible"
                role="status"
                aria-live="polite"
                class="fixed right-5 bottom-5 z-50 flex max-w-sm items-center gap-3 rounded-xl border border-border bg-card px-4 py-3 shadow-lg"
            >
                <span
                    class="flex size-8 shrink-0 items-center justify-center rounded-full bg-primary/12 text-primary"
                >
                    <CheckCircle2 class="size-4" />
                </span>
                <div class="min-w-0">
                    <p class="text-xs font-semibold text-foreground">
                        {{ toastTitle }}
                    </p>
                    <p class="mt-0.5 text-[11px] text-muted-foreground">
                        {{ toastMessage }}
                    </p>
                </div>
            </div>
        </Transition>
    </div>
</template>

<style scoped>
.call-stage {
    animation: callHighlight 260ms cubic-bezier(0.23, 1, 0.32, 1);
}

@keyframes callHighlight {
    0% {
        opacity: 0.88;
        transform: translateY(3px);
    }
    100% {
        opacity: 1;
        transform: none;
    }
}

.live-indicator {
    animation: queueLivePulse 2.2s ease-in-out infinite;
}

@keyframes queueLivePulse {
    0%,
    100% {
        opacity: 1;
    }
    50% {
        opacity: 0.45;
    }
}

.queue-toast-enter-active,
.queue-toast-leave-active {
    transition:
        opacity 180ms ease-out,
        transform 180ms ease-out;
}

.queue-toast-enter-from,
.queue-toast-leave-to {
    opacity: 0;
    transform: translateY(12px);
}

@media (prefers-reduced-motion: reduce) {
    .call-stage,
    .live-indicator {
        animation: none;
    }
    .queue-toast-enter-active,
    .queue-toast-leave-active {
        transition: none;
    }
}
</style>
