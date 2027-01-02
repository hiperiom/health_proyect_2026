<script setup lang="ts">
import type { TimelineEventItem } from '@/types/clinical_timeline';
import {
    Activity,
    Building2,
    CalendarCheck2,
    FileHeart,
    Flag,
    FlaskConical,
    HeartPulse,
    History,
    Lock,
    Pill,
    Stethoscope,
} from '@lucide/vue';
import { computed } from 'vue';
import AdmissionProcedureEventBody from './cards/AdmissionProcedureEventBody.vue';
import AppointmentBookingEventBody from './cards/AppointmentBookingEventBody.vue';
import ClinicalNoteSoapBody from './cards/ClinicalNoteSoapBody.vue';
import DiagnosticReportEventBody from './cards/DiagnosticReportEventBody.vue';
import MedicalHistoryEventBody from './cards/MedicalHistoryEventBody.vue';
import PrescriptionEventBody from './cards/PrescriptionEventBody.vue';
import VitalSignsEventBody from './cards/VitalSignsEventBody.vue';

const props = defineProps<{
    event: TimelineEventItem;
    selected: boolean;
}>();

const emit = defineEmits<{
    select: [event: TimelineEventItem];
}>();

const iconComponent = computed(() => {
    switch (props.event.category) {
        case 'appointment':
            return CalendarCheck2;
        case 'history':
            return FileHeart;
        case 'vitals':
            return HeartPulse;
        case 'consultation':
            return Stethoscope;
        case 'prescription':
            return Pill;
        case 'diagnostic':
            return FlaskConical;
        case 'admission_procedure':
            return Building2;
        default:
            return Flag;
    }
});

const statusBadgeClass = computed(() => {
    if (props.event.entity_type === 'appointment_booking') {
        switch (props.event.payload.status_tone) {
            case 'success':
                return 'bg-success-subtle text-success-emphasis border border-success-subtle';
            case 'warning':
                return 'bg-warning-subtle text-warning-emphasis border border-warning-subtle';
            case 'info':
                return 'bg-info-subtle text-info-emphasis border border-info-subtle';
            case 'danger':
                return 'bg-danger-subtle text-danger-emphasis border border-danger-subtle';
            case 'secondary':
                return 'bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle';
            default:
                return 'bg-primary-subtle text-primary-emphasis border border-primary-subtle';
        }
    }

    switch (props.event.status) {
        case 'draft':
            return 'bg-warning-subtle text-warning-emphasis border border-warning-subtle';
        case 'amended':
            return 'bg-info-subtle text-info-emphasis border border-info-subtle';
        case 'entered_in_error':
            return 'bg-danger-subtle text-danger-emphasis border border-danger-subtle';
        default:
            return 'bg-success-subtle text-success-emphasis border border-success-subtle';
    }
});
</script>

<template>
    <div class="ct-event-row">
        <span class="ct-event-node" :class="`is-${event.category}`" aria-hidden="true">
            <component :is="iconComponent" :size="13" />
        </span>

        <button
            type="button"
            class="ct-event-card clinic-glass-surface"
            :class="{
                'is-selected': selected,
                'is-draft': event.entity_type !== 'appointment_booking' && event.status === 'draft',
            }"
            @click="emit('select', event)"
        >
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-1">
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <span class="clinic-text-xs fw-semibold text-body-secondary">
                        {{ event.time_label }} · {{ event.category_label }}
                    </span>
                    <span class="clinic-text-xs font-monospace text-body-secondary">
                        {{ event.code }}
                    </span>
                </div>

                <div class="d-flex flex-wrap align-items-center gap-1">
                    <span
                        v-if="event.addenda.length > 0"
                        class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle d-inline-flex align-items-center gap-1"
                    >
                        <History :size="11" aria-hidden="true" />
                        {{ event.addenda.length }} adenda(s)
                    </span>

                    <span class="badge d-inline-flex align-items-center gap-1" :class="statusBadgeClass">
                        <Lock v-if="event.is_immutable" :size="11" aria-hidden="true" />
                        {{ event.status_label }}
                    </span>
                </div>
            </div>

            <div class="fw-bold clinic-text-title text-body mb-1">
                {{ event.title }}
            </div>

            <div v-if="event.subtitle" class="clinic-text-xs text-body-secondary mb-2">
                {{ event.subtitle }}
            </div>

            <AppointmentBookingEventBody v-if="event.category === 'appointment'" :event="event" />
            <MedicalHistoryEventBody v-else-if="event.category === 'history'" :event="event" />
            <VitalSignsEventBody v-else-if="event.category === 'vitals'" :event="event" />
            <ClinicalNoteSoapBody v-else-if="event.category === 'consultation'" :event="event" />
            <PrescriptionEventBody v-else-if="event.category === 'prescription'" :event="event" />
            <DiagnosticReportEventBody v-else-if="event.category === 'diagnostic'" :event="event" />
            <AdmissionProcedureEventBody v-else-if="event.category === 'admission_procedure'" :event="event" />
            <p v-else-if="event.payload.description" class="mb-0 clinic-text-sm text-body-secondary">
                {{ event.payload.description }}
            </p>
        </button>
    </div>
</template>
