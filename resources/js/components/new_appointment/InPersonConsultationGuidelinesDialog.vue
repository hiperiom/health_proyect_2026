<script lang="ts">
import {
    CalendarDays,
    Clock,
    FileText,
    ShieldCheck,
    Stethoscope,
    TriangleAlert,
    Users,
} from '@lucide/vue';
import type { Component } from 'vue';

export interface InPersonGuidelineRule {
    id: string;
    title: string;
    description: string;
    icon: Component;
}

export const IN_PERSON_GUIDELINES: InPersonGuidelineRule[] = [
    {
        id: 'arrival',
        title: 'Puntualidad y orden de llegada',
        description:
            'Llega con al menos 15 minutos de anticipación dentro de la jornada asignada y regístrate en recepción para respetar tu número de turno por orden de llegada.',
        icon: Clock,
    },
    {
        id: 'documents',
        title: 'Documento de identidad y soporte clínico',
        description:
            'Presenta tu cédula o documento de identidad vigente, el código de tu cita y lleva tus informes médicos, resultados previos y lista de medicamentos actuales.',
        icon: FileText,
    },
    {
        id: 'companions',
        title: 'Acompañantes y convivencia en sala',
        description:
            'Para resguardar la tranquilidad y bioseguridad del centro, asiste preferiblemente con un máximo de un (1) acompañante si lo requieres (menores de edad, adultos mayores o pacientes con movilidad reducida).',
        icon: Users,
    },
    {
        id: 'conduct',
        title: 'Normas de bioseguridad y respeto en consulta',
        description:
            'Mantén tu teléfono en silencio en sala de espera y consultorio, sigue las indicaciones del personal asistencial y utiliza mascarilla si presentas síntomas respiratorios.',
        icon: ShieldCheck,
    },
    {
        id: 'changes',
        title: 'Cambios, cancelaciones y ausencias',
        description:
            'Si no puedes asistir a tu cita, reprograma o cancela con anticipación para liberar el cupo a otro paciente. Recuerda que los turnos son personales e intransferibles.',
        icon: CalendarDays,
    },
];
</script>

<script setup lang="ts">
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

const props = withDefaults(
    defineProps<{
        open: boolean;
        acknowledged?: boolean;
    }>(),
    {
        acknowledged: false,
    },
);

const emit = defineEmits<{
    'update:open': [value: boolean];
    acknowledge: [];
}>();

function handleAcknowledge(): void {
    emit('acknowledge');
    emit('update:open', false);
}
</script>

<template>
    <Dialog :open="props.open" @update:open="emit('update:open', $event)">
        <DialogContent
            class="d-flex flex-column gap-0 p-0 overflow-hidden in-person-guidelines-dialog"
        >
            <!-- Cabecera informativa -->
            <DialogHeader
                class="p-4 border-bottom border-secondary-subtle bg-primary-subtle"
            >
                <div class="d-flex align-items-start gap-3 pe-4">
                    <div
                        class="in-person-guidelines-header-icon d-inline-flex align-items-center justify-content-center rounded-3 border border-primary-subtle bg-body text-primary-emphasis flex-shrink-0"
                    >
                        <Stethoscope :size="20" aria-hidden="true" />
                    </div>
                    <div class="min-w-0">
                        <DialogTitle
                            class="clinic-text-title fw-semibold text-primary-emphasis mb-1"
                        >
                            Normas generales para tu consulta presencial
                        </DialogTitle>
                        <DialogDescription
                            class="clinic-text-xs text-primary-emphasis opacity-75 mb-0"
                        >
                            Ten en cuenta estas normas y recomendaciones antes de
                            solicitar y asistir a tu consulta médica presencial.
                        </DialogDescription>
                    </div>
                </div>
            </DialogHeader>

            <!-- Cuerpo desplazable con reglas generales -->
            <div class="p-4 overflow-y-auto in-person-guidelines-body">
                <ul class="list-group list-group-flush">
                    <li
                        v-for="(rule, idx) in IN_PERSON_GUIDELINES"
                        :key="rule.id"
                        class="list-group-item bg-transparent px-0 py-3 border-secondary-subtle"
                        :class="{ 'pt-0': idx === 0 }"
                    >
                        <div class="d-flex align-items-start gap-3">
                            <span
                                class="in-person-guidelines-rule-icon d-inline-flex align-items-center justify-content-center rounded-circle bg-primary-subtle text-primary-emphasis flex-shrink-0 mt-1"
                            >
                                <component
                                    :is="rule.icon"
                                    :size="15"
                                    aria-hidden="true"
                                />
                            </span>
                            <div class="min-w-0">
                                <h3
                                    class="clinic-text-sm fw-semibold text-body mb-1"
                                >
                                    {{ rule.title }}
                                </h3>
                                <p
                                    class="clinic-text-xs text-body-secondary mb-0"
                                >
                                    {{ rule.description }}
                                </p>
                            </div>
                        </div>
                    </li>
                </ul>

                <!-- Regla 6 destacada: no aplica para emergencias médicas -->
                <div
                    class="alert alert-warning bg-warning-subtle border-warning-subtle text-warning-emphasis d-flex align-items-start gap-2 mb-0 mt-3 clinic-text-xs"
                    role="note"
                >
                    <TriangleAlert
                        :size="16"
                        class="flex-shrink-0 mt-1"
                        aria-hidden="true"
                    />
                    <div>
                        <strong class="d-block mb-1">
                            No aplica para emergencias médicas
                        </strong>
                        <span>
                            Esta cita corresponde a una consulta médica
                            programada. Si presentas síntomas agudos o de
                            gravedad (dolor torácico intenso, dificultad
                            respiratoria, hemorragia o pérdida de conciencia),
                            acude inmediatamente al servicio de urgencias.
                        </span>
                    </div>
                </div>
            </div>

            <!-- Pie de acciones -->
            <DialogFooter
                class="p-3 px-4 border-top border-secondary-subtle bg-body-tertiary d-flex flex-wrap justify-content-end gap-2"
            >
                <button
                    type="button"
                    class="btn btn-sm btn-outline-secondary"
                    @click="emit('update:open', false)"
                >
                    Cerrar
                </button>
                <button
                    type="button"
                    class="btn btn-sm btn-primary"
                    @click="handleAcknowledge"
                >
                    {{
                        props.acknowledged
                            ? 'Normas confirmadas'
                            : 'Entendido, he leído las normas'
                    }}
                </button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>

<style scoped>
.in-person-guidelines-dialog {
    max-width: 36rem;
}

.in-person-guidelines-header-icon {
    width: 2.75rem;
    height: 2.75rem;
}

.in-person-guidelines-rule-icon {
    width: 2rem;
    height: 2rem;
}

.in-person-guidelines-body {
    max-height: 62vh;
}
</style>
