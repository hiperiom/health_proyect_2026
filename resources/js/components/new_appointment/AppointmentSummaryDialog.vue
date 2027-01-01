<script setup lang="ts">
import { CalendarDays, Check, FileText, Loader2 } from '@lucide/vue';
import { computed } from 'vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import type { AppointmentSummaryPayload } from '@/types/new_appointment';

const props = defineProps<{
    open: boolean;
    summary: AppointmentSummaryPayload;
    submitting: boolean;
    canCreate: boolean;
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
    confirm: [];
}>();

const isInPerson = computed(
    () => props.summary.appointmentModality === 'in_person',
);

const formattedDate = computed(() => {
    if (!props.summary.appointmentDate) {
        return '--';
    }

    const parsed = new Date(`${props.summary.appointmentDate}T00:00:00`);

    if (Number.isNaN(parsed.getTime())) {
        return props.summary.appointmentDate;
    }

    const formatted = parsed.toLocaleDateString('es-ES', {
        weekday: 'long',
        year: 'numeric',
        month: 'long',
        day: 'numeric',
    });

    return formatted.charAt(0).toUpperCase() + formatted.slice(1);
});
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent
            class="d-flex flex-column gap-0 overflow-hidden p-0 summary-dialog-shell"
        >
            <!-- Cabecera del resumen -->
            <DialogHeader
                class="border-bottom border-secondary-subtle bg-primary-subtle p-4 text-start"
            >
                <div class="d-flex align-items-center gap-3 pe-4">
                    <div
                        class="summary-dialog-icon d-inline-flex align-items-center justify-content-center rounded-3 bg-primary text-white flex-shrink-0"
                    >
                        <CalendarDays :size="20" aria-hidden="true" />
                    </div>
                    <div class="min-w-0">
                        <DialogTitle
                            class="clinic-text-title fw-semibold text-primary-emphasis mb-1"
                        >
                            Resumen de la Cita
                        </DialogTitle>
                        <DialogDescription
                            class="clinic-text-sm text-primary-emphasis opacity-75 mb-0"
                        >
                            Verifica todos los datos registrados antes de
                            confirmar definitivamente
                        </DialogDescription>
                    </div>
                </div>
            </DialogHeader>

            <!-- Cuerpo desplazable -->
            <div class="flex-grow-1 overflow-y-auto p-4 summary-dialog-body">
                <dl class="mb-0 clinic-text-sm summary-list">
                    <div
                        class="summary-row d-flex flex-column flex-sm-row justify-content-between gap-1 py-2 border-bottom border-secondary-subtle"
                    >
                        <dt class="fw-medium text-body-secondary">
                            Tipo de Cita
                        </dt>
                        <dd class="fw-semibold text-primary text-sm-end mb-0">
                            {{ summary.appointmentModalityLabel }}
                        </dd>
                    </div>

                    <div
                        class="summary-row d-flex flex-column flex-sm-row justify-content-between gap-1 py-2 border-bottom border-secondary-subtle"
                    >
                        <dt class="fw-medium text-body-secondary">
                            Centro de Salud
                        </dt>
                        <dd class="fw-semibold text-body text-sm-end mb-0">
                            {{ summary.healthCenter?.name ?? '--' }}
                            <span
                                v-if="summary.healthCenter?.subtitle"
                                class="fw-normal text-body-secondary"
                            >
                                · {{ summary.healthCenter.subtitle }}
                            </span>
                        </dd>
                    </div>

                    <div
                        class="summary-row d-flex flex-column flex-sm-row justify-content-between gap-1 py-2 border-bottom border-secondary-subtle"
                    >
                        <dt class="fw-medium text-body-secondary">Sucursal</dt>
                        <dd class="fw-semibold text-body text-sm-end mb-0">
                            {{ summary.branch?.name ?? '--' }}
                        </dd>
                    </div>

                    <div
                        class="summary-row d-flex flex-column flex-sm-row justify-content-between gap-1 py-2 border-bottom border-secondary-subtle"
                    >
                        <dt class="fw-medium text-body-secondary">
                            Especialidad
                        </dt>
                        <dd class="fw-semibold text-body text-sm-end mb-0">
                            {{ summary.specialty?.name ?? '--' }}
                        </dd>
                    </div>

                    <div
                        class="summary-row d-flex flex-column flex-sm-row justify-content-between gap-1 py-2 border-bottom border-secondary-subtle"
                    >
                        <dt class="fw-medium text-body-secondary">Médico</dt>
                        <dd class="fw-semibold text-body text-sm-end mb-0">
                            {{ summary.doctor?.name ?? '--' }}
                            <span
                                v-if="summary.doctor?.license_number"
                                class="d-block clinic-text-xs fw-normal text-body-secondary clinic-tabular"
                            >
                                {{ summary.doctor.license_number }}
                            </span>
                        </dd>
                    </div>

                    <div
                        class="summary-row d-flex flex-column flex-sm-row justify-content-between gap-1 py-2 border-bottom border-secondary-subtle"
                    >
                        <dt class="fw-medium text-body-secondary">Fecha</dt>
                        <dd class="fw-semibold text-primary text-sm-end mb-0">
                            {{ formattedDate }}
                        </dd>
                    </div>

                    <div
                        class="summary-row d-flex flex-column flex-sm-row justify-content-between gap-1 py-2 border-bottom border-secondary-subtle"
                    >
                        <dt class="fw-medium text-body-secondary">
                            {{
                                isInPerson
                                    ? 'Jornada'
                                    : 'Turno (Orden de llegada)'
                            }}
                        </dt>
                        <dd
                            class="fw-semibold text-primary text-sm-end mb-0"
                            :class="{ 'clinic-tabular': !isInPerson }"
                        >
                            <template v-if="isInPerson">
                                {{
                                    summary.slot
                                        ? summary.slot.shift_label
                                        : '--'
                                }}
                                <span
                                    v-if="summary.slot"
                                    class="d-block clinic-text-xs fw-normal text-body-secondary"
                                >
                                    La atención es por orden de llegada el día
                                    de la cita.
                                </span>
                            </template>
                            <template v-else>
                                {{
                                    summary.slot
                                        ? `Turno #${summary.slot.queue_number} · ${summary.slot.shift_label}`
                                        : '--'
                                }}
                                <span
                                    v-if="summary.slot"
                                    class="d-block clinic-text-xs fw-normal text-body-secondary"
                                >
                                    Atención por orden de llegada
                                </span>
                            </template>
                            <span
                                v-if="summary.slot?.consulting_room"
                                class="d-block clinic-text-xs fw-normal text-body-secondary"
                            >
                                {{ summary.slot.consulting_room }}
                            </span>
                        </dd>
                    </div>

                    <div
                        class="summary-row d-flex flex-column flex-sm-row justify-content-between gap-1 pt-2"
                        :class="{
                            'pb-2 border-bottom border-secondary-subtle':
                                summary.documents &&
                                summary.documents.length > 0,
                        }"
                    >
                        <dt class="fw-medium text-body-secondary">
                            Motivo de consulta
                        </dt>
                        <dd
                            class="fw-semibold text-body text-sm-end mb-0 summary-reason-value"
                        >
                            {{ summary.consultationReason || '--' }}
                        </dd>
                    </div>

                    <div
                        v-if="summary.documents && summary.documents.length > 0"
                        class="summary-row d-flex flex-column flex-sm-row justify-content-between gap-2 pt-2"
                    >
                        <dt class="fw-medium text-body-secondary">
                            Informes PDF adjuntos
                        </dt>
                        <dd class="text-sm-end mb-0 summary-reason-value">
                            <ul
                                class="list-unstyled d-flex flex-column gap-1 mb-0"
                            >
                                <li
                                    v-for="doc in summary.documents"
                                    :key="doc.id"
                                    class="d-flex flex-column align-items-sm-end"
                                >
                                    <span
                                        class="fw-semibold text-body d-inline-flex align-items-center gap-1"
                                    >
                                        <FileText
                                            :size="13"
                                            class="text-danger flex-shrink-0"
                                            aria-hidden="true"
                                        />
                                        <span>{{ doc.description }}</span>
                                        <span
                                            v-if="doc.source === 'history'"
                                            class="badge rounded-pill bg-primary-subtle text-primary-emphasis border border-primary-subtle clinic-text-xs"
                                        >
                                            Historial
                                        </span>
                                    </span>
                                    <span
                                        class="clinic-text-xs text-body-secondary clinic-tabular"
                                    >
                                        {{ doc.documentDate }} ·
                                        {{ doc.fileName }}
                                    </span>
                                </li>
                            </ul>
                        </dd>
                    </div>
                </dl>
            </div>

            <!-- Pie de acciones -->
            <DialogFooter
                class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-end gap-2 border-top border-secondary-subtle bg-body-tertiary p-3 px-4"
            >
                <button
                    type="button"
                    class="btn btn-sm btn-outline-secondary"
                    :disabled="submitting"
                    @click="emit('update:open', false)"
                >
                    Volver a editar
                </button>
                <button
                    type="button"
                    class="btn btn-sm btn-primary d-inline-flex align-items-center justify-content-center gap-2"
                    :disabled="submitting || !canCreate"
                    @click="emit('confirm')"
                >
                    <Loader2
                        v-if="submitting"
                        :size="15"
                        class="spin-icon"
                        aria-hidden="true"
                    />
                    <Check v-else :size="15" aria-hidden="true" />
                    <span>
                        {{
                            submitting
                                ? 'Agendando...'
                                : 'Confirmar definitivamente'
                        }}
                    </span>
                </button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>

<style scoped>
.summary-dialog-shell {
    max-width: 35rem;
}

.summary-dialog-icon {
    width: 2.75rem;
    height: 2.75rem;
}

.summary-dialog-body {
    max-height: 62vh;
}

.summary-reason-value {
    max-width: 20rem;
}

.spin-icon {
    animation: clinic-spin 0.9s linear infinite;
}

@keyframes clinic-spin {
    to {
        transform: rotate(360deg);
    }
}

@media (prefers-reduced-motion: reduce) {
    .spin-icon {
        animation: none;
    }
}
</style>
