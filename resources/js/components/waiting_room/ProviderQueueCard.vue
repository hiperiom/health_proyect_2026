<script setup lang="ts">
import {
    ArrowRight,
    Bell,
    CalendarCheck,
    Clock,
    DoorOpen,
    Hourglass,
    Loader2,
    Users,
} from '@lucide/vue';
import { computed } from 'vue';
import {
    WAITING_ROOM_PATIENT_STATUS_CONFIG,
    WAITING_ROOM_STATUS_MAP,
} from '@/data/waitingRoomMock';
import type {
    WaitingRoomPatient,
    WaitingRoomProvider,
} from '@/types/waiting_room';

const props = defineProps<{
    provider: WaitingRoomProvider;
    index?: number;
}>();

const statusMeta = computed(() => WAITING_ROOM_STATUS_MAP[props.provider.status]);

const initials = computed(() => {
    const cleaned = props.provider.name
        .replace(/^Dr\.\s*/i, '')
        .replace(/,\s*MD$/i, '')
        .trim();
    const parts = cleaned.split(/\s+/).filter(Boolean);
    return parts
        .map((part) => part[0])
        .join('')
        .slice(0, 2)
        .toUpperCase();
});

const totalPatients = computed(
    () => props.provider.patients.length + props.provider.extra,
);

const waitingCount = computed(
    () =>
        props.provider.patients.filter(
            (patient) =>
                patient.status === 'waiting' || patient.status === 'next-up',
        ).length,
);

function patientRowClass(patient: WaitingRoomPatient): string {
    if (patient.status === 'with-provider' || patient.status === 'next-up') {
        return 'border-primary/25 bg-primary/[0.06] dark:bg-primary/10';
    }
    if (patient.status === 'in-surgery') {
        return 'border-rose-500/20 bg-rose-500/[0.07] dark:bg-rose-500/12';
    }
    return 'border-border/50 bg-muted/35 hover:border-primary/30 hover:bg-muted/60';
}

function patientIdClass(patient: WaitingRoomPatient): string {
    if (patient.status === 'with-provider' || patient.status === 'next-up') {
        return 'border-primary/30 bg-primary/12 text-primary';
    }
    if (patient.status === 'in-surgery') {
        return 'border-rose-500/30 bg-rose-500/12 text-rose-700 dark:text-rose-300';
    }
    return 'border-border bg-card text-foreground';
}
</script>

<template>
    <article
        class="provider-card app-surface-card flex flex-col overflow-hidden transition-shadow hover:shadow-sm"
        :style="{ animationDelay: `${(index ?? 0) * 35}ms` }"
    >
        <!-- Header del proveedor -->
        <div
            class="flex items-center gap-3 border-b border-border px-4 py-3"
            :class="statusMeta.headerClass"
        >
            <div
                class="relative flex h-10 w-10 shrink-0 items-center justify-center rounded-full text-xs font-bold"
                :class="statusMeta.avatarClass"
            >
                <span>{{ initials }}</span>
                <span
                    class="absolute -right-0.5 -bottom-0.5 h-3 w-3 rounded-full border-2 border-card"
                    :class="statusMeta.dotClass"
                />
            </div>

            <div class="min-w-0 flex-1">
                <h3 class="truncate text-sm font-bold leading-tight text-foreground">
                    {{ provider.name }}
                </h3>
                <p class="mt-0.5 truncate text-[11px] font-medium text-muted-foreground">
                    {{ provider.specialty }}
                </p>
            </div>

            <span
                class="shrink-0 rounded-full px-2.5 py-0.5 text-[10px] font-bold tracking-wide uppercase"
                :class="statusMeta.badgeClass"
            >
                {{ statusMeta.label }}
            </span>
        </div>

        <!-- Lista de pacientes -->
        <div
            class="patients-scroll flex max-h-[268px] flex-1 flex-col gap-1.5 overflow-y-auto p-2"
        >
            <div
                v-for="patient in provider.patients"
                :key="`${provider.id}-${patient.id}-${patient.appt}`"
                class="flex items-center gap-2.5 rounded-lg border px-2.5 py-2 transition-colors"
                :class="patientRowClass(patient)"
            >
                <div
                    class="flex h-8 w-9 shrink-0 items-center justify-center rounded-md border text-[11px] font-bold tabular-nums"
                    :class="patientIdClass(patient)"
                >
                    #{{ patient.id }}
                </div>

                <div class="min-w-0 flex-1">
                    <div
                        class="flex flex-wrap items-center gap-1 text-[11px] text-muted-foreground tabular-nums"
                    >
                        <CalendarCheck class="h-3 w-3 shrink-0 text-primary/70" />
                        <span>{{ patient.appt }}</span>
                        <span class="text-border">→</span>
                        <DoorOpen class="h-3 w-3 shrink-0 text-primary/70" />
                        <span>{{ patient.arrival }}</span>
                        <template v-if="patient.time">
                            <span class="text-border">|</span>
                            <Clock class="h-3 w-3 shrink-0 text-primary/70" />
                            <span>{{ patient.time }}</span>
                        </template>
                    </div>

                    <span
                        class="mt-1 inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[10px] font-semibold"
                        :class="[
                            WAITING_ROOM_PATIENT_STATUS_CONFIG[patient.status]
                                .tagClass,
                            WAITING_ROOM_PATIENT_STATUS_CONFIG[patient.status]
                                .pulse
                                ? 'next-up-pulse'
                                : '',
                        ]"
                    >
                        <Hourglass
                            v-if="patient.status === 'waiting'"
                            class="h-2.5 w-2.5"
                        />
                        <ArrowRight
                            v-else-if="patient.status === 'next-up'"
                            class="h-2.5 w-2.5"
                        />
                        <Loader2
                            v-else-if="
                                patient.status === 'with-provider' ||
                                patient.status === 'in-surgery'
                            "
                            class="h-2.5 w-2.5 animate-spin"
                        />
                        <Bell v-else class="h-2.5 w-2.5" />
                        <span>
                            {{
                                WAITING_ROOM_PATIENT_STATUS_CONFIG[
                                    patient.status
                                ].label
                            }}
                        </span>
                    </span>
                </div>
            </div>
        </div>

        <!-- Pie de tarjeta -->
        <div
            class="flex items-center justify-between gap-2 border-t border-border bg-muted/35 px-3.5 py-2 text-[11px] text-muted-foreground tabular-nums"
        >
            <div class="flex items-center gap-1.5">
                <Users class="h-3 w-3 text-primary" />
                <span>{{ totalPatients }} paciente(s)</span>
            </div>

            <div class="flex items-center gap-2">
                <div class="flex items-center gap-1">
                    <Hourglass class="h-3 w-3 text-primary" />
                    <span>{{ waitingCount }} en espera</span>
                </div>

                <span
                    v-if="provider.extra > 0"
                    class="rounded-full bg-primary/15 px-1.5 py-0.5 text-[10px] font-bold text-primary tabular-nums"
                >
                    +{{ provider.extra }}
                </span>
            </div>
        </div>
    </article>
</template>

<style scoped>
.provider-card {
    animation: cardFadeInUp 320ms ease both;
}

@keyframes cardFadeInUp {
    from {
        opacity: 0;
        transform: translateY(10px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.next-up-pulse {
    animation: gentlePulse 2s ease-in-out infinite;
}

@keyframes gentlePulse {
    0%,
    100% {
        box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.25);
    }
    50% {
        box-shadow: 0 0 0 4px rgba(16, 185, 129, 0);
    }
}

.patients-scroll::-webkit-scrollbar {
    width: 4px;
}

.patients-scroll::-webkit-scrollbar-thumb {
    background: var(--border);
    border-radius: 4px;
}

@media (prefers-reduced-motion: reduce) {
    .provider-card,
    .next-up-pulse {
        animation: none;
    }
}
</style>
