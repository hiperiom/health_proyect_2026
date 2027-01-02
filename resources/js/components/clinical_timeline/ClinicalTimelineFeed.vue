<script setup lang="ts">
import type { TimelineEventItem } from '@/types/clinical_timeline';
import { Calendar, FileSearch } from '@lucide/vue';
import TimelineEventCard from './TimelineEventCard.vue';

defineProps<{
    groups: Array<{
        dateKey: string;
        dateLabel: string;
        items: TimelineEventItem[];
    }>;
    selectedEventId: string | null;
    loading?: boolean;
}>();

const emit = defineEmits<{
    select: [event: TimelineEventItem];
}>();
</script>

<template>
    <div v-if="loading" class="d-flex flex-column gap-3" aria-busy="true" aria-label="Cargando línea de tiempo">
        <div v-for="n in 4" :key="n" class="card clinic-glass-surface border p-3">
            <div class="placeholder-glow d-flex flex-column gap-2">
                <span class="placeholder col-4 rounded"></span>
                <span class="placeholder col-7 rounded"></span>
                <span class="placeholder col-10 rounded"></span>
            </div>
        </div>
    </div>

    <div
        v-else-if="groups.length === 0"
        class="card clinic-glass-surface border p-5 text-center d-flex flex-column align-items-center gap-2"
    >
        <FileSearch :size="34" class="text-body-secondary" aria-hidden="true" />
        <h3 class="mb-0 clinic-text-title fw-semibold text-body">
            Sin eventos para los filtros seleccionados
        </h3>
        <p class="mb-0 clinic-text-sm text-body-secondary">
            Ajusta la categoría, especialidad o rango de fechas para explorar otros registros de la historia.
        </p>
    </div>

    <div v-else class="d-flex flex-column gap-4">
        <section v-for="group in groups" :key="group.dateKey" class="d-flex flex-column gap-2">
            <div class="d-flex align-items-center gap-2 clinic-text-xs fw-bold text-uppercase text-body-secondary">
                <Calendar :size="14" aria-hidden="true" />
                <span>{{ group.dateLabel }}</span>
                <span class="badge bg-secondary-subtle text-secondary-emphasis">{{ group.items.length }}</span>
            </div>

            <div class="ct-timeline-group">
                <TransitionGroup name="ct-list">
                    <TimelineEventCard
                        v-for="item in group.items"
                        :key="item.id"
                        :event="item"
                        :selected="selectedEventId === item.id"
                        @select="emit('select', $event)"
                    />
                </TransitionGroup>
            </div>
        </section>
    </div>
</template>
