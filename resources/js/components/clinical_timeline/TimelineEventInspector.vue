<script setup lang="ts">
import type { TimelineEventItem } from '@/types/clinical_timeline';
import {
    CheckCircle2,
    FilePlus2,
    Lock,
    Send,
    ShieldCheck,
    XCircle,
} from '@lucide/vue';
import AddendumTimelineList from './AddendumTimelineList.vue';
import AdmissionProcedureEventBody from './cards/AdmissionProcedureEventBody.vue';
import AppointmentBookingEventBody from './cards/AppointmentBookingEventBody.vue';
import ClinicalNoteSoapBody from './cards/ClinicalNoteSoapBody.vue';
import DiagnosticReportEventBody from './cards/DiagnosticReportEventBody.vue';
import MedicalHistoryEventBody from './cards/MedicalHistoryEventBody.vue';
import PrescriptionEventBody from './cards/PrescriptionEventBody.vue';
import VitalSignsEventBody from './cards/VitalSignsEventBody.vue';

defineProps<{
    event: TimelineEventItem | null;
}>();

const emit = defineEmits<{
    sign: [event: TimelineEventItem];
    amend: [event: TimelineEventItem];
    validate: [event: TimelineEventItem, decision: 'validated' | 'rejected'];
    release: [event: TimelineEventItem];
    markSampleCollected: [event: TimelineEventItem];
}>();

function formatDateTime(iso: string | null): string {
    if (!iso) {
        return '—';
    }
    try {
        return new Date(iso).toLocaleString('es-VE', {
            day: '2-digit',
            month: 'short',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
        });
    } catch {
        return iso;
    }
}
</script>

<template>
    <aside class="ct-inspector-sticky clinic-glass-surface" aria-label="Inspector de evento clínico">
        <div v-if="!event" class="text-center py-5 text-body-secondary">
            <ShieldCheck :size="32" class="mb-2 opacity-75" aria-hidden="true" />
            <p class="mb-0 clinic-text-sm">
                Selecciona cualquier evento de la línea de tiempo para inspeccionar su detalle, firma e historial de adendas.
            </p>
        </div>

        <div v-else class="d-flex flex-column gap-3">
            <div class="d-flex flex-column gap-1 border-bottom pb-3">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <span class="badge bg-primary-subtle text-primary-emphasis border border-primary-subtle">
                        {{ event.category_label }}
                    </span>
                    <span class="clinic-text-xs font-monospace text-body-secondary">
                        {{ event.code }}
                    </span>
                </div>
                <h2 class="mb-0 clinic-text-section fw-bold text-body mt-1">
                    {{ event.title }}
                </h2>
                <div class="clinic-text-xs text-body-secondary">
                    {{ formatDateTime(event.occurred_at) }}
                    <template v-if="event.specialty_name"> · {{ event.specialty_name }}</template>
                    <template v-if="event.episode_code"> · Episodio {{ event.episode_code }}</template>
                </div>
            </div>

            <!-- Expanded typed body -->
            <AppointmentBookingEventBody v-if="event.category === 'appointment'" :event="event" expanded />
            <MedicalHistoryEventBody v-else-if="event.category === 'history'" :event="event" expanded />
            <VitalSignsEventBody v-else-if="event.category === 'vitals'" :event="event" expanded />
            <ClinicalNoteSoapBody v-else-if="event.category === 'consultation'" :event="event" expanded />
            <PrescriptionEventBody v-else-if="event.category === 'prescription'" :event="event" expanded />
            <DiagnosticReportEventBody v-else-if="event.category === 'diagnostic'" :event="event" expanded />
            <AdmissionProcedureEventBody v-else-if="event.category === 'admission_procedure'" :event="event" expanded />
            <p v-else class="mb-0 clinic-text-sm text-body">
                {{ event.payload.description || event.subtitle }}
            </p>

            <!-- Action buttons -->
            <div class="d-flex flex-wrap gap-2 pt-2 border-top">
                <button
                    v-if="event.can_sign"
                    type="button"
                    class="btn btn-primary btn-sm ct-touch-btn"
                    @click="emit('sign', event)"
                >
                    <Lock :size="15" aria-hidden="true" />
                    <span>Firmar y Cerrar</span>
                </button>

                <button
                    v-if="event.can_amend"
                    type="button"
                    class="btn btn-outline-warning btn-sm ct-touch-btn"
                    @click="emit('amend', event)"
                >
                    <FilePlus2 :size="15" aria-hidden="true" />
                    <span>Agregar Adenda</span>
                </button>

                <button
                    v-if="event.can_validate"
                    type="button"
                    class="btn btn-success btn-sm ct-touch-btn"
                    @click="emit('validate', event, 'validated')"
                >
                    <CheckCircle2 :size="15" aria-hidden="true" />
                    <span>Validar Estudio</span>
                </button>

                <button
                    v-if="event.can_validate"
                    type="button"
                    class="btn btn-outline-danger btn-sm ct-touch-btn"
                    @click="emit('validate', event, 'rejected')"
                >
                    <XCircle :size="15" aria-hidden="true" />
                    <span>Observar / Rechazar</span>
                </button>

                <button
                    v-if="event.can_release"
                    type="button"
                    class="btn btn-outline-info btn-sm ct-touch-btn"
                    @click="emit('release', event)"
                >
                    <Send :size="15" aria-hidden="true" />
                    <span>Liberar al Paciente</span>
                </button>
            </div>

            <!-- Integrity & signature metadata -->
            <div class="p-2 rounded bg-body-secondary bg-opacity-50 clinic-text-xs text-body-secondary d-flex flex-column gap-1">
                <div class="d-flex align-items-center gap-1 fw-semibold text-body">
                    <ShieldCheck :size="14" class="text-primary" aria-hidden="true" />
                    <span>Integridad y Trazabilidad</span>
                </div>
                <template v-if="event.entity_type === 'appointment_booking'">
                    <div>Profesional: <strong>{{ event.author_name || 'Por asignar' }}</strong></div>
                    <div class="text-info-emphasis fw-semibold">
                        Cita activa / encuentro programado — registro operativo (los actos clínicos firmados se registran aparte con firma médico-legal).
                    </div>
                </template>
                <template v-else>
                    <div>Autor: <strong>{{ event.author_name || 'Sistema' }}</strong> ({{ event.author_role || 'clínico' }})</div>
                    <div v-if="event.is_immutable">
                        Firmado por: <strong>{{ event.signed_by_name || event.author_name || 'N/D' }}</strong> el {{ formatDateTime(event.signed_at) }}
                    </div>
                    <div v-else class="text-warning-emphasis fw-semibold">
                        Borrador editable — aún sin firma médico-legal
                    </div>
                    <div v-if="event.signature_hash_short" class="font-monospace">
                        SHA-256: {{ event.signature_hash_short }}…
                    </div>
                </template>
            </div>

            <AddendumTimelineList :addenda="event.addenda" />
        </div>
    </aside>
</template>
