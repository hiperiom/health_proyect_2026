<script setup lang="ts">
import type { TimelineEventItem } from '@/types/clinical_timeline';
import { RichTextContent } from '@/components/ui/rich-text';
import { AlertCircle, CheckCircle2, Download, Paperclip } from '@lucide/vue';

defineProps<{
    event: TimelineEventItem;
    expanded?: boolean;
}>();

function flagBadgeClass(flag: string | null): string {
    if (flag === 'critical') {
        return 'bg-danger-subtle text-danger-emphasis border border-danger-subtle';
    }
    if (flag === 'abnormal') {
        return 'bg-warning-subtle text-warning-emphasis border border-warning-subtle';
    }
    return 'bg-success-subtle text-success-emphasis border border-success-subtle';
}

function flagLabel(flag: string | null): string {
    if (flag === 'critical') {
        return 'Crítico';
    }
    if (flag === 'abnormal') {
        return 'Alterado';
    }
    return 'Normal';
}
</script>

<template>
    <div class="d-flex flex-column gap-2">
        <div class="d-flex flex-wrap align-items-center gap-2">
            <span class="badge bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle">
                {{ event.payload.order_status_label }}
            </span>

            <span
                v-if="event.payload.abnormal_flag"
                class="badge"
                :class="flagBadgeClass(event.payload.abnormal_flag)"
            >
                {{ flagLabel(event.payload.abnormal_flag) }}
            </span>

            <span
                v-if="event.payload.source === 'patient_contributed'"
                class="badge d-inline-flex align-items-center gap-1"
                :class="
                    event.payload.validation_status === 'validated'
                        ? 'bg-success-subtle text-success-emphasis border border-success-subtle'
                        : event.payload.validation_status === 'rejected'
                          ? 'bg-danger-subtle text-danger-emphasis border border-danger-subtle'
                          : 'bg-warning-subtle text-warning-emphasis border border-warning-subtle'
                "
            >
                <CheckCircle2 v-if="event.payload.validation_status === 'validated'" :size="12" aria-hidden="true" />
                <AlertCircle v-else :size="12" aria-hidden="true" />
                Aportado por paciente · {{ event.payload.validation_status_label }}
            </span>

            <span
                v-if="event.payload.order_status === 'final' && !event.payload.released_to_patient_at"
                class="badge bg-danger-subtle text-danger-emphasis border border-danger-subtle"
            >
                Retenido (pendiente de liberación médica)
            </span>
        </div>

        <div v-if="event.payload.result_summary" class="clinic-text-sm text-body">
            <RichTextContent v-if="expanded" :content="event.payload.result_summary" />
            <span v-else class="text-body-secondary">{{ event.payload.result_summary }}</span>
        </div>

        <div v-if="expanded && event.payload.reference_range" class="clinic-text-xs text-body-secondary">
            <strong>Valores de referencia:</strong> {{ event.payload.reference_range }}
        </div>

        <div v-if="expanded && event.payload.clinical_interpretation" class="p-2 rounded bg-primary-subtle bg-opacity-50 clinic-text-sm">
            <div class="clinic-text-xs fw-semibold text-primary-emphasis mb-1">Interpretación Clínica</div>
            <RichTextContent :content="event.payload.clinical_interpretation" />
        </div>

        <div v-if="event.payload.attachment" class="pt-1">
            <a
                :href="event.payload.attachment.download_url"
                class="btn btn-outline-secondary btn-sm ct-touch-btn"
                @click.stop
            >
                <Paperclip :size="14" aria-hidden="true" />
                <span>{{ event.payload.attachment.original_name }}</span>
                <Download :size="14" aria-hidden="true" />
            </a>
        </div>
    </div>
</template>
