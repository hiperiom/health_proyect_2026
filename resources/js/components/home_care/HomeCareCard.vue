<script setup lang="ts">
import {
    AlertTriangle,
    Clock,
    MessageSquare,
    Pill,
    Stethoscope,
    Truck,
} from '@lucide/vue';
import { computed } from 'vue';
import { calculateNews2 } from '@/data/homeCareMock';
import { richTextToPlainText } from '@/lib/richText';
import type { HomeCareEpisode } from '@/types/home_care';

const props = defineProps<{
    episode: HomeCareEpisode;
    isDragging?: boolean;
}>();

const emit = defineEmits<{
    open: [episode: HomeCareEpisode];
    dragstart: [episodeId: string, event: DragEvent];
    dragend: [];
}>();

const news2 = computed(() => calculateNews2(props.episode.vitals));

const acuityBadgeClass = computed(() => {
    if (news2.value.acuity === 'high') {
        return 'bg-rose-500/12 text-rose-700 ring-1 ring-rose-500/25 dark:bg-rose-500/20 dark:text-rose-300';
    }
    if (news2.value.acuity === 'medium') {
        return 'bg-amber-500/15 text-amber-700 ring-1 ring-amber-500/25 dark:bg-amber-500/20 dark:text-amber-300';
    }
    return 'bg-muted text-muted-foreground';
});

const latestDiagnosis = computed(
    () => props.episode.diagnoses[0]?.name ?? null,
);
</script>

<template>
    <article
        draggable="true"
        tabindex="0"
        role="button"
        :aria-label="`Abrir episodio ${episode.code} de ${episode.patientName}`"
        class="app-surface-card group cursor-pointer p-3.5 text-left transition-[border-color,box-shadow,opacity,transform] duration-150 ease-out hover:border-primary/45 hover:shadow-xs focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none active:scale-[0.99]"
        :class="[
            isDragging ? 'opacity-50 ring-2 ring-primary/40' : '',
            news2.acuity === 'high' ? 'border-rose-500/35' : '',
        ]"
        @click="emit('open', episode)"
        @keydown.enter.prevent="emit('open', episode)"
        @keydown.space.prevent="emit('open', episode)"
        @dragstart="emit('dragstart', episode.id, $event)"
        @dragend="emit('dragend')"
    >
        <!-- Fila superior: Código + NEWS2 + Mensajes sin leer -->
        <div class="flex items-center justify-between gap-2">
            <div class="flex flex-wrap items-center gap-1.5">
                <span
                    class="font-mono text-[11px] font-semibold text-muted-foreground tabular-nums"
                >
                    {{ episode.code }}
                </span>

                <span
                    class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[10px] font-semibold tabular-nums"
                    :class="acuityBadgeClass"
                >
                    <AlertTriangle
                        v-if="news2.acuity === 'high'"
                        class="size-2.5"
                    />
                    NEWS2 {{ news2.score }} · {{ news2.label }}
                </span>
            </div>

            <span
                v-if="episode.unreadCount > 0"
                class="inline-flex h-5 min-w-5 shrink-0 items-center justify-center rounded-full bg-primary px-1.5 text-[10px] font-bold text-primary-foreground tabular-nums"
                :title="`${episode.unreadCount} mensaje(s) sin leer`"
            >
                {{ episode.unreadCount }}
            </span>
        </div>

        <!-- Identidad del paciente -->
        <div class="mt-2.5">
            <h3
                class="truncate text-sm font-semibold text-foreground transition-colors group-hover:text-primary"
            >
                {{ episode.patientName }}
            </h3>
            <p class="mt-0.5 text-xs text-muted-foreground tabular-nums">
                {{ episode.age }} años · {{ episode.parish }}
            </p>
        </div>

        <!-- Motivo o diagnóstico activo -->
        <p class="mt-2 line-clamp-2 text-xs leading-relaxed text-foreground/85">
            {{
                latestDiagnosis ??
                richTextToPlainText(episode.chiefComplaint)
            }}
        </p>

        <!-- Telemetría compacta (3 signos clave en tabular-nums) -->
        <div
            class="mt-3 grid grid-cols-3 divide-x divide-border rounded-lg border border-border/80 bg-muted/30 py-1.5 text-center tabular-nums"
        >
            <div class="px-1">
                <span class="block text-[10px] text-muted-foreground">
                    SpO2
                </span>
                <span
                    class="text-xs font-semibold"
                    :class="
                        episode.vitals.spo2 <= 92
                            ? 'text-rose-600 dark:text-rose-400'
                            : 'text-foreground'
                    "
                >
                    {{ episode.vitals.spo2 }}%
                </span>
            </div>
            <div class="px-1">
                <span class="block text-[10px] text-muted-foreground">TA</span>
                <span
                    class="text-xs font-semibold"
                    :class="
                        episode.vitals.systolicBp >= 170
                            ? 'text-rose-600 dark:text-rose-400'
                            : 'text-foreground'
                    "
                >
                    {{ episode.vitals.systolicBp }}/{{
                        episode.vitals.diastolicBp
                    }}
                </span>
            </div>
            <div class="px-1">
                <span class="block text-[10px] text-muted-foreground">
                    Temp
                </span>
                <span
                    class="text-xs font-semibold"
                    :class="
                        episode.vitals.temperature >= 38.1
                            ? 'text-amber-600 dark:text-amber-400'
                            : 'text-foreground'
                    "
                >
                    {{ episode.vitals.temperature.toFixed(1) }}°C
                </span>
            </div>
        </div>

        <!-- Etiquetas operativas sobrias (visita / diagnósticos / récipes) -->
        <div
            v-if="
                episode.homeVisitDispatched ||
                episode.diagnoses.length > 0 ||
                episode.prescriptions.length > 0
            "
            class="mt-2.5 flex flex-wrap items-center gap-1.5 text-[10px] font-medium"
        >
            <span
                v-if="episode.homeVisitDispatched"
                class="inline-flex items-center gap-1 rounded-md bg-primary/10 px-2 py-0.5 text-primary"
            >
                <Truck class="size-3" />
                Visita en ruta
            </span>
            <span
                v-if="episode.diagnoses.length > 0"
                class="inline-flex items-center gap-1 rounded-md bg-muted px-2 py-0.5 text-muted-foreground tabular-nums"
            >
                <Stethoscope class="size-3" />
                {{ episode.diagnoses.length }} CIE-11
            </span>
            <span
                v-if="episode.prescriptions.length > 0"
                class="inline-flex items-center gap-1 rounded-md bg-muted px-2 py-0.5 text-muted-foreground tabular-nums"
            >
                <Pill class="size-3" />
                {{ episode.prescriptions.length }} récipe
            </span>
        </div>

        <!-- Pie de tarjeta: Actividad y acción -->
        <div
            class="mt-3 flex items-center justify-between gap-2 border-t border-border/70 pt-2.5 text-[11px] text-muted-foreground"
        >
            <span class="inline-flex min-w-0 items-center gap-1 truncate">
                <Clock class="size-3 shrink-0" />
                <span class="truncate">{{ episode.lastActivityLabel }}</span>
            </span>

            <span
                class="inline-flex shrink-0 items-center gap-1 font-semibold text-primary"
            >
                <MessageSquare class="size-3" />
                <span>Abrir chat</span>
            </span>
        </div>
    </article>
</template>
