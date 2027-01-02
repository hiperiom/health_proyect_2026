<script setup lang="ts">
import type { TimelineEventItem } from '@/types/clinical_timeline';
import { RichTextContent } from '@/components/ui/rich-text';

defineProps<{
    event: TimelineEventItem;
    expanded?: boolean;
}>();
</script>

<template>
    <div class="d-flex flex-column gap-2">
        <template v-if="event.payload.subkind === 'admission'">
            <div class="d-flex flex-wrap gap-2">
                <span v-if="event.payload.ward_or_room" class="badge bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle">
                    {{ event.payload.ward_or_room }}
                </span>
                <span
                    class="badge"
                    :class="event.payload.discharged_at ? 'bg-success-subtle text-success-emphasis' : 'bg-danger-subtle text-danger-emphasis'"
                >
                    {{ event.payload.discharged_at ? 'Egresado' : 'Hospitalizado' }}
                </span>
            </div>
            <div v-if="expanded && event.payload.epicrisis" class="p-2 rounded bg-body-secondary bg-opacity-50">
                <div class="clinic-text-xs fw-semibold text-body-secondary mb-1">Epicrisis / Resumen de Alta</div>
                <RichTextContent :content="event.payload.epicrisis" />
            </div>
            <div v-if="expanded && event.payload.discharge_instructions" class="clinic-text-sm text-body">
                <strong>Indicaciones al alta:</strong>
                <RichTextContent :content="event.payload.discharge_instructions" />
            </div>
        </template>
        <template v-else>
            <div class="d-flex flex-wrap gap-2">
                <span v-if="event.payload.anesthesia_type" class="badge bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle">
                    Anestesia: {{ event.payload.anesthesia_type }}
                </span>
                <span v-if="event.payload.procedure_code_std" class="badge bg-light text-body border font-monospace">
                    {{ event.payload.procedure_code_std }}
                </span>
            </div>
            <div v-if="expanded && event.payload.operative_note" class="p-2 rounded bg-body-secondary bg-opacity-50">
                <div class="clinic-text-xs fw-semibold text-body-secondary mb-1">Nota Operatoria</div>
                <RichTextContent :content="event.payload.operative_note" />
            </div>
            <div v-if="expanded && event.payload.findings" class="clinic-text-sm text-body">
                <strong>Hallazgos:</strong>
                <RichTextContent :content="event.payload.findings" />
            </div>
            <div v-if="expanded && event.payload.complications" class="clinic-text-sm text-danger-emphasis">
                <strong>Complicaciones:</strong> {{ event.payload.complications }}
            </div>
        </template>
    </div>
</template>
