<script lang="ts">
import {
    CalendarDays,
    Clock,
    FileText,
    FlaskConical,
    ShieldCheck,
    TriangleAlert,
} from '@lucide/vue';
import type { Component } from 'vue';

export interface LaboratoryGuidelineRule {
    id: string;
    title: string;
    description: string;
    icon: Component;
}

export const LABORATORY_GUIDELINES: LaboratoryGuidelineRule[] = [
    {
        id: 'fasting',
        title: 'Ayuno y preparación según el estudio',
        description:
            'Para perfil lipídico, glicemia o química sanguínea se recomienda un ayuno de 8 a 12 horas (solo agua simple). Evita alcohol y ejercicio intenso las 24 horas previas.',
        icon: Clock,
    },
    {
        id: 'order',
        title: 'Orden médica y documento de identidad',
        description:
            'Presenta tu cédula o documento de identidad vigente junto con la orden médica (física o digital) donde se especifiquen los exámenes solicitados.',
        icon: FileText,
    },
    {
        id: 'medication',
        title: 'Informa tu medicación y condiciones previas',
        description:
            'No suspendas tus medicamentos habituales sin indicación médica; notifica al personal de laboratorio si tomas anticoagulantes, suplementos o si estás embarazada.',
        icon: ShieldCheck,
    },
    {
        id: 'samples',
        title: 'Recolección y traslado adecuado de muestras',
        description:
            'Si traes muestras de orina o heces desde casa, utiliza envases estériles debidamente rotulados con tu nombre completo y entrégalos dentro de las primeras 2 horas.',
        icon: FlaskConical,
    },
    {
        id: 'punctuality',
        title: 'Turno por orden de llegada y retiro de resultados',
        description:
            'Asiste con puntualidad dentro de la jornada asignada para la toma de muestras. Los resultados estarán disponibles en tu panel de paciente o para retiro presencial con tu comprobante.',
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
            class="d-flex flex-column gap-0 p-0 overflow-hidden lab-guidelines-dialog"
        >
            <!-- Cabecera informativa -->
            <DialogHeader
                class="p-4 border-bottom border-secondary-subtle bg-warning-subtle"
            >
                <div class="d-flex align-items-start gap-3 pe-4">
                    <div
                        class="lab-guidelines-header-icon d-inline-flex align-items-center justify-content-center rounded-3 border border-warning-subtle bg-body text-warning-emphasis flex-shrink-0"
                    >
                        <FlaskConical :size="20" aria-hidden="true" />
                    </div>
                    <div class="min-w-0">
                        <DialogTitle
                            class="clinic-text-title fw-semibold text-warning-emphasis mb-1"
                        >
                            Normas generales para tu solicitud de laboratorio
                        </DialogTitle>
                        <DialogDescription
                            class="clinic-text-xs text-warning-emphasis opacity-75 mb-0"
                        >
                            Ten en cuenta estas recomendaciones antes de
                            solicitar y asistir al servicio de laboratorio
                            clínico.
                        </DialogDescription>
                    </div>
                </div>
            </DialogHeader>

            <!-- Cuerpo desplazable con reglas generales -->
            <div class="p-4 overflow-y-auto lab-guidelines-body">
                <ul class="list-group list-group-flush">
                    <li
                        v-for="(rule, idx) in LABORATORY_GUIDELINES"
                        :key="rule.id"
                        class="list-group-item bg-transparent px-0 py-3 border-secondary-subtle"
                        :class="{ 'pt-0': idx === 0 }"
                    >
                        <div class="d-flex align-items-start gap-3">
                            <span
                                class="lab-guidelines-rule-icon d-inline-flex align-items-center justify-content-center rounded-circle bg-warning-subtle text-warning-emphasis flex-shrink-0 mt-1"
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

                <!-- Regla 6 destacada: no aplica para urgencias -->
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
                            No aplica para urgencias ni pruebas de emergencia
                        </strong>
                        <span>
                            Esta solicitud corresponde a estudios ambulatorios
                            programados. Ante síntomas agudos o emergencias que
                            requieran analítica inmediata, acude directamente al
                            servicio de urgencias.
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
.lab-guidelines-dialog {
    max-width: 36rem;
}

.lab-guidelines-header-icon {
    width: 2.75rem;
    height: 2.75rem;
}

.lab-guidelines-rule-icon {
    width: 2rem;
    height: 2rem;
}

.lab-guidelines-body {
    max-height: 62vh;
}
</style>
