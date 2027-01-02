<script setup lang="ts">
import type { TimelineEventItem } from '@/types/clinical_timeline';
import { RichTextContent } from '@/components/ui/rich-text';
import { richTextToPlainText } from '@/lib/richText';

defineProps<{
    event: TimelineEventItem;
    expanded?: boolean;
}>();
</script>

<template>
    <div class="d-flex flex-column gap-2">
        <div
            v-if="event.payload.diagnosis_code || event.payload.diagnosis_name"
            class="d-flex flex-wrap align-items-center gap-2"
        >
            <span class="badge bg-primary-subtle text-primary-emphasis border border-primary-subtle">
                {{ event.payload.coding_system || 'ICD-11' }} · {{ event.payload.diagnosis_code || 'Dx' }}
            </span>
            <span v-if="event.payload.diagnosis_name" class="clinic-text-xs fw-semibold text-body">
                {{ event.payload.diagnosis_name }}
            </span>
        </div>

        <template v-if="expanded">
            <div v-if="event.payload.subjective" class="p-2 rounded bg-body-secondary bg-opacity-50">
                <div class="clinic-text-xs fw-semibold text-body-secondary mb-1">Subjetivo (S)</div>
                <RichTextContent :content="event.payload.subjective" />
            </div>
            <div v-if="event.payload.objective" class="p-2 rounded bg-body-secondary bg-opacity-50">
                <div class="clinic-text-xs fw-semibold text-body-secondary mb-1">Objetivo (O)</div>
                <RichTextContent :content="event.payload.objective" />
            </div>
            <div v-if="event.payload.assessment" class="p-2 rounded bg-primary-subtle bg-opacity-50">
                <div class="clinic-text-xs fw-semibold text-primary-emphasis mb-1">Evaluación / Diagnóstico (A)</div>
                <RichTextContent :content="event.payload.assessment" />
            </div>
            <div v-if="event.payload.plan" class="p-2 rounded bg-success-subtle bg-opacity-50">
                <div class="clinic-text-xs fw-semibold text-success-emphasis mb-1">Plan / Conducta (P)</div>
                <RichTextContent :content="event.payload.plan" />
            </div>
        </template>
        <p v-else class="mb-0 clinic-text-sm text-body-secondary text-truncate">
            {{
                richTextToPlainText(
                    event.payload.assessment ||
                        event.payload.plan ||
                        event.payload.subjective ||
                        '',
                ) || 'Sin resumen registrado.'
            }}
        </p>
    </div>
</template>
