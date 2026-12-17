<script setup lang="ts">
import {
    Calendar,
    ChevronLeft,
    ChevronRight,
    Clock,
    X,
} from '@lucide/vue';
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import { RichTextContent } from '@/components/ui/rich-text';
import type { HistoricalConsultation } from '@/types/medical_consultation';

defineProps<{
    episodes: HistoricalConsultation[];
    selectedEpisode: HistoricalConsultation | null;
}>();

const emit = defineEmits<{
    select: [episode: HistoricalConsultation];
    close: [];
}>();

const carouselRef = ref<HTMLElement | null>(null);

function scrollEpisodes(direction: number): void {
    carouselRef.value?.scrollBy({
        left: direction * 220,
        behavior: 'smooth',
    });
}

function shortDoctorName(fullName: string): string {
    const parts = fullName.split('. ');
    return parts[parts.length - 1] || fullName;
}
</script>

<template>
    <section
        class="app-surface-card flex min-w-0 flex-col overflow-hidden"
    >
        <!-- Cabecera del Historial -->
        <div
            class="flex items-center justify-between gap-3 border-b border-border bg-muted/40 px-5 py-3.5"
        >
            <div class="flex items-center gap-2 text-sm font-bold text-foreground">
                <Clock class="h-4 w-4 text-primary" />
                <span>Historial:</span>
                <span class="text-primary">
                    {{
                        selectedEpisode
                            ? `${selectedEpisode.day} ${selectedEpisode.month} ${selectedEpisode.year}`
                            : 'Sin episodio'
                    }}
                </span>
            </div>

            <Button
                type="button"
                variant="outline"
                size="icon"
                class="h-8 w-8"
                title="Cerrar comparación"
                aria-label="Cerrar comparación"
                @click="emit('close')"
            >
                <X class="h-4 w-4" />
            </Button>
        </div>

        <!-- Carrusel de Episodios -->
        <div
            class="flex items-center gap-2 border-b border-border bg-primary/8 px-3 py-2.5"
        >
            <button
                type="button"
                class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full border border-primary/25 bg-card text-primary transition-colors hover:bg-primary hover:text-primary-foreground"
                aria-label="Episodios anteriores"
                @click="scrollEpisodes(-1)"
            >
                <ChevronLeft class="h-4 w-4" />
            </button>

            <div
                ref="carouselRef"
                class="episode-carousel flex flex-1 gap-2.5 overflow-x-auto py-0.5"
            >
                <button
                    v-for="episode in episodes"
                    :key="episode.id"
                    type="button"
                    class="flex shrink-0 items-center gap-2.5 rounded-lg border px-3 py-2 text-left transition-colors"
                    :class="
                        selectedEpisode?.id === episode.id
                            ? 'border-primary bg-primary text-primary-foreground shadow-2xs ring-1 ring-primary'
                            : 'border-border bg-card text-foreground shadow-2xs hover:border-primary/50 hover:bg-primary/5'
                    "
                    @click="emit('select', episode)"
                >
                    <div class="min-w-[34px] text-center leading-tight">
                        <span class="block text-sm font-bold tabular-nums">
                            {{ episode.day }}
                        </span>
                        <span
                            class="block text-[9px] font-bold uppercase opacity-75"
                        >
                            {{ episode.month }}
                        </span>
                    </div>

                    <div class="min-w-0">
                        <div class="text-xs font-semibold leading-tight">
                            {{ shortDoctorName(episode.doctor) }}
                        </div>
                        <div class="text-[10px] opacity-75">
                            {{ episode.spec }}
                        </div>
                        <span
                            class="mt-1 inline-block rounded px-1.5 py-0.5 text-[9px] font-bold"
                            :class="
                                selectedEpisode?.id === episode.id
                                    ? 'bg-primary-foreground/20 text-primary-foreground'
                                    : 'bg-primary/12 text-primary'
                            "
                        >
                            {{ episode.badge }}
                        </span>
                    </div>
                </button>
            </div>

            <button
                type="button"
                class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full border border-primary/25 bg-card text-primary transition-colors hover:bg-primary hover:text-primary-foreground"
                aria-label="Episodios siguientes"
                @click="scrollEpisodes(1)"
            >
                <ChevronRight class="h-4 w-4" />
            </button>
        </div>

        <!-- Cuerpo de Vista Previa Solo Lectura -->
        <div class="max-h-[calc(100vh-290px)] flex-1 overflow-y-auto p-5">
            <div
                v-if="!selectedEpisode"
                class="flex flex-col items-center justify-center py-16 text-center text-muted-foreground"
            >
                <Calendar class="mb-3 h-11 w-11 opacity-25" />
                <p class="text-sm">Seleccione un episodio del menú superior</p>
            </div>

            <div v-else class="space-y-4">
                <!-- Signos Vitales -->
                <div class="border-b border-dashed border-border pb-4">
                    <div
                        class="mb-2 text-[11px] font-bold tracking-wider text-muted-foreground uppercase"
                    >
                        Signos Vitales
                    </div>
                    <div
                        class="flex flex-wrap gap-2.5 rounded-xl border border-border bg-muted/40 p-3"
                    >
                        <div class="min-w-[68px] flex-1">
                            <span
                                class="block text-[10px] font-semibold text-muted-foreground uppercase"
                            >
                                Peso
                            </span>
                            <span
                                class="text-sm font-bold text-foreground tabular-nums"
                            >
                                {{ selectedEpisode.vitals.peso || '—' }}
                                <span
                                    class="text-[10px] font-medium text-muted-foreground"
                                >
                                    Kg
                                </span>
                            </span>
                        </div>
                        <div class="min-w-[68px] flex-1">
                            <span
                                class="block text-[10px] font-semibold text-muted-foreground uppercase"
                            >
                                Talla
                            </span>
                            <span
                                class="text-sm font-bold text-foreground tabular-nums"
                            >
                                {{ selectedEpisode.vitals.talla || '—' }}
                                <span
                                    class="text-[10px] font-medium text-muted-foreground"
                                >
                                    m
                                </span>
                            </span>
                        </div>
                        <div class="min-w-[68px] flex-1">
                            <span
                                class="block text-[10px] font-semibold text-muted-foreground uppercase"
                            >
                                Temp
                            </span>
                            <span
                                class="text-sm font-bold text-foreground tabular-nums"
                            >
                                {{ selectedEpisode.vitals.temp || '—' }}
                                <span
                                    class="text-[10px] font-medium text-muted-foreground"
                                >
                                    °C
                                </span>
                            </span>
                        </div>
                        <div class="min-w-[68px] flex-1">
                            <span
                                class="block text-[10px] font-semibold text-muted-foreground uppercase"
                            >
                                SpO2
                            </span>
                            <span
                                class="text-sm font-bold text-foreground tabular-nums"
                            >
                                {{ selectedEpisode.vitals.spo2 || '—' }}
                                <span
                                    class="text-[10px] font-medium text-muted-foreground"
                                >
                                    %
                                </span>
                            </span>
                        </div>
                        <div class="min-w-[68px] flex-1">
                            <span
                                class="block text-[10px] font-semibold text-muted-foreground uppercase"
                            >
                                FC
                            </span>
                            <span
                                class="text-sm font-bold text-foreground tabular-nums"
                            >
                                {{ selectedEpisode.vitals.fc || '—' }}
                                <span
                                    class="text-[10px] font-medium text-muted-foreground"
                                >
                                    lpm
                                </span>
                            </span>
                        </div>
                        <div class="min-w-[68px] flex-1">
                            <span
                                class="block text-[10px] font-semibold text-muted-foreground uppercase"
                            >
                                Fr
                            </span>
                            <span
                                class="text-sm font-bold text-foreground tabular-nums"
                            >
                                {{ selectedEpisode.vitals.fr || '—' }}
                                <span
                                    class="text-[10px] font-medium text-muted-foreground"
                                >
                                    rpm
                                </span>
                            </span>
                        </div>
                        <div class="min-w-[82px] flex-1">
                            <span
                                class="block text-[10px] font-semibold text-muted-foreground uppercase"
                            >
                                Glicemia
                            </span>
                            <span
                                class="text-sm font-bold text-foreground tabular-nums"
                            >
                                {{ selectedEpisode.vitals.glic || '—' }}
                                <span
                                    class="text-[10px] font-medium text-muted-foreground"
                                >
                                    mg/dL
                                </span>
                            </span>
                        </div>
                        <div class="w-full border-t border-border/60 pt-2">
                            <span
                                class="block text-[10px] font-semibold text-muted-foreground uppercase"
                            >
                                Tensión Arterial
                            </span>
                            <span
                                class="text-sm font-bold text-foreground tabular-nums"
                            >
                                {{ selectedEpisode.vitals.taSis || '—' }} /
                                {{ selectedEpisode.vitals.taDia || '—' }}
                                <span
                                    class="text-[10px] font-medium text-muted-foreground"
                                >
                                    mmHg
                                </span>
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Motivo de Consulta -->
                <div class="border-b border-dashed border-border pb-4">
                    <div
                        class="mb-1.5 text-[11px] font-bold tracking-wider text-muted-foreground uppercase"
                    >
                        Motivo de Consulta
                    </div>
                    <div
                        class="rounded-lg bg-muted/40 p-3 text-xs leading-relaxed text-foreground"
                    >
                        <RichTextContent
                            :content="selectedEpisode.motivo"
                            empty-text="Sin registro"
                            compact
                        />
                    </div>
                </div>

                <!-- Enfermedad Actual -->
                <div class="border-b border-dashed border-border pb-4">
                    <div
                        class="mb-1.5 text-[11px] font-bold tracking-wider text-muted-foreground uppercase"
                    >
                        Enfermedad Actual
                    </div>
                    <div
                        class="rounded-lg bg-muted/40 p-3 text-xs leading-relaxed text-foreground"
                    >
                        <RichTextContent
                            :content="selectedEpisode.enfermedad"
                            empty-text="Sin registro"
                            compact
                        />
                    </div>
                </div>

                <!-- Examen Físico -->
                <div class="border-b border-dashed border-border pb-4">
                    <div
                        class="mb-1.5 text-[11px] font-bold tracking-wider text-muted-foreground uppercase"
                    >
                        Examen Físico
                    </div>
                    <div
                        class="rounded-lg bg-muted/40 p-3 text-xs leading-relaxed text-foreground"
                    >
                        <RichTextContent
                            :content="selectedEpisode.examen"
                            empty-text="Sin registro"
                            compact
                        />
                    </div>
                </div>

                <!-- Impresión Diagnóstica -->
                <div class="border-b border-dashed border-border pb-4">
                    <div
                        class="mb-2 text-[11px] font-bold tracking-wider text-muted-foreground uppercase"
                    >
                        Impresión Diagnóstica
                    </div>
                    <div
                        class="overflow-x-auto rounded-lg border border-border"
                    >
                        <table class="w-full border-collapse text-xs">
                            <thead>
                                <tr
                                    class="border-b border-border bg-muted/50 text-left text-muted-foreground"
                                >
                                    <th class="px-3 py-2 font-semibold">
                                        Diagnóstico
                                    </th>
                                    <th class="px-3 py-2 font-semibold">
                                        CIE-11
                                    </th>
                                    <th class="px-3 py-2 font-semibold">
                                        Descripción
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-border/60">
                                <tr
                                    v-if="selectedEpisode.diag.length === 0"
                                >
                                    <td
                                        colspan="3"
                                        class="px-3 py-4 text-center text-muted-foreground"
                                    >
                                        Sin diagnósticos
                                    </td>
                                </tr>
                                <tr
                                    v-for="item in selectedEpisode.diag"
                                    :key="item.id"
                                >
                                    <td class="px-3 py-2 font-medium text-foreground">
                                        {{ item.name }}
                                    </td>
                                    <td
                                        class="px-3 py-2 font-mono text-[11px] font-semibold text-primary"
                                    >
                                        {{ item.code || '—' }}
                                    </td>
                                    <td class="px-3 py-2 text-muted-foreground">
                                        {{ item.desc || '—' }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Plan de Tratamiento -->
                <div>
                    <div
                        class="mb-1.5 text-[11px] font-bold tracking-wider text-muted-foreground uppercase"
                    >
                        Plan de Tratamiento
                    </div>
                    <div
                        class="rounded-lg bg-muted/40 p-3 text-xs leading-relaxed text-foreground"
                    >
                        <RichTextContent
                            :content="selectedEpisode.plan"
                            empty-text="Sin registro"
                            compact
                        />
                    </div>
                </div>
            </div>
        </div>
    </section>
</template>

<style scoped>
.episode-carousel {
    scrollbar-width: none;
    -ms-overflow-style: none;
}

.episode-carousel::-webkit-scrollbar {
    display: none;
}
</style>
