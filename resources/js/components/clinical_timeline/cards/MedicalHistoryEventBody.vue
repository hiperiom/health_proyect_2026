<script setup lang="ts">
import type { TimelineEventItem } from '@/types/clinical_timeline';

defineProps<{
    event: TimelineEventItem;
    expanded?: boolean;
}>();
</script>

<template>
    <div class="d-flex flex-column gap-2">
        <div class="d-flex flex-wrap gap-2">
            <span class="badge bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle">
                {{ event.payload.category_label }}
            </span>
            <span
                v-if="event.payload.code"
                class="badge bg-light text-body border font-monospace"
            >
                {{ event.payload.coding_system || 'CIE' }}: {{ event.payload.code }}
            </span>
            <span
                v-if="event.payload.event_date"
                class="badge bg-body-secondary text-body-secondary"
            >
                Fecha: {{ event.payload.event_date }}
            </span>
        </div>

        <p
            v-if="event.payload.description"
            class="mb-0 clinic-text-sm text-body"
            :class="{ 'text-truncate': !expanded }"
        >
            {{ event.payload.description }}
        </p>
    </div>
</template>
