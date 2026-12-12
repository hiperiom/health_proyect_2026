<script setup lang="ts">
import {
    Clock,
    FileText,
    Lock,
    ShieldCheck,
    TriangleAlert,
    Video,
    Wifi,
} from '@lucide/vue';
import type { Component } from 'vue';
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

interface VideoGuidelineRule {
    id: string;
    title: string;
    description: string;
    icon: Component;
}

const VIDEO_GUIDELINES: VideoGuidelineRule[] = [
    {
        id: 'connection',
        title: 'Conexión y equipo listos',
        description:
            'Asegura una conexión a internet estable (Wi-Fi o datos móviles), prueba cámara y micrófono con anticipación y verifica suficiente batería.',
        icon: Wifi,
    },
    {
        id: 'environment',
        title: 'Espacio privado y bien iluminado',
        description:
            'Ubícate en un ambiente silencioso, sin interrupciones y con iluminación frontal para que el especialista pueda evaluarte con claridad.',
        icon: ShieldCheck,
    },
    {
        id: 'punctuality',
        title: 'Puntualidad según tu turno por orden de llegada',
        description:
            'Conéctate con unos minutos de anticipación dentro de la jornada asignada y mantente atento al llamado de tu número de turno.',
        icon: Clock,
    },
    {
        id: 'documents',
        title: 'Antecedentes y documentos a la mano',
        description:
            'Ten cerca tu documento de identidad, resultados de laboratorio o estudios previos y la lista de medicamentos que tomas actualmente.',
        icon: FileText,
    },
    {
        id: 'privacy',
        title: 'Privacidad y confidencialidad médica',
        description:
            'La videoconsulta es confidencial; evita grabar o difundir la sesión sin autorización expresa del profesional de salud.',
        icon: Lock,
    },
];

function handleAcknowledge(): void {
    emit('acknowledge');
    emit('update:open', false);
}
</script>

<template>
    <Dialog :open="props.open" @update:open="emit('update:open', $event)">
        <DialogContent
            class="d-flex flex-column gap-0 p-0 overflow-hidden video-guidelines-dialog"
        >
            <!-- Cabecera informativa -->
            <DialogHeader
                class="p-4 border-bottom border-secondary-subtle bg-info-subtle"
            >
                <div class="d-flex align-items-start gap-3 pe-4">
                    <div
                        class="video-guidelines-header-icon d-inline-flex align-items-center justify-content-center rounded-3 border border-info-subtle bg-body text-info-emphasis flex-shrink-0"
                    >
                        <Video :size="20" aria-hidden="true" />
                    </div>
                    <div class="min-w-0">
                        <DialogTitle
                            class="clinic-text-title fw-semibold text-info-emphasis mb-1"
                        >
                            Normas generales para tu videoconsulta
                        </DialogTitle>
                        <DialogDescription
                            class="clinic-text-xs text-info-emphasis opacity-75 mb-0"
                        >
                            Ten en cuenta estas recomendaciones antes de
                            solicitar y conectarte al servicio de telemedicina.
                        </DialogDescription>
                    </div>
                </div>
            </DialogHeader>

            <!-- Cuerpo desplazable con reglas generales -->
            <div class="p-4 overflow-y-auto video-guidelines-body">
                <ul class="list-group list-group-flush">
                    <li
                        v-for="(rule, idx) in VIDEO_GUIDELINES"
                        :key="rule.id"
                        class="list-group-item bg-transparent px-0 py-3 border-secondary-subtle"
                        :class="{ 'pt-0': idx === 0 }"
                    >
                        <div class="d-flex align-items-start gap-3">
                            <span
                                class="video-guidelines-rule-icon d-inline-flex align-items-center justify-content-center rounded-circle bg-primary-subtle text-primary-emphasis flex-shrink-0 mt-1"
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

                <!-- Regla 6 destacada: no aplica para emergencias -->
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
                            Si presentas síntomas graves como dolor torácico
                            intenso, dificultad respiratoria aguda o pérdida de
                            conciencia, acude de inmediato a un servicio de
                            urgencias presencial.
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
.video-guidelines-dialog {
    max-width: 36rem;
}

.video-guidelines-header-icon {
    width: 2.75rem;
    height: 2.75rem;
}

.video-guidelines-rule-icon {
    width: 2rem;
    height: 2rem;
}

.video-guidelines-body {
    max-height: 62vh;
}
</style>
