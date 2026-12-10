<script setup lang="ts">
import {
    CalendarDays,
    Check,
    FileText,
    FlaskConical,
    Loader2,
} from '@lucide/vue';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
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

const filledExams = computed(() =>
    props.summary.exams.filter(
        (exam) =>
            exam.title.trim() !== '' ||
            exam.file !== null ||
            exam.observations.trim() !== '',
    ),
);

function formatExamDate(value: string): string {
    if (!value) {
        return 'Sin fecha';
    }
    const parsed = new Date(`${value}T00:00:00`);
    if (Number.isNaN(parsed.getTime())) {
        return value;
    }

    return parsed.toLocaleDateString('es-ES', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });
}
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent
            class="flex max-h-[90vh] flex-col gap-0 overflow-hidden p-0 sm:max-w-[580px]"
        >
            <!-- Cabecera del resumen -->
            <DialogHeader
                class="border-b border-border bg-primary/10 px-6 py-5 text-left"
            >
                <div class="flex items-center gap-3.5">
                    <div
                        class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-primary text-primary-foreground shadow-xs"
                    >
                        <CalendarDays class="size-5" />
                    </div>
                    <div class="min-w-0">
                        <DialogTitle class="text-base font-bold text-foreground">
                            Resumen de la Cita
                        </DialogTitle>
                        <DialogDescription class="mt-0.5 text-xs text-muted-foreground">
                            Verifica los datos antes de confirmar definitivamente
                        </DialogDescription>
                    </div>
                </div>
            </DialogHeader>

            <!-- Cuerpo desplazable -->
            <div class="flex-1 space-y-5 overflow-y-auto px-6 py-5">
                <!-- Grupo 1: Datos de la cita -->
                <div class="space-y-2.5">
                    <div
                        class="flex items-center gap-2 border-b border-primary/20 pb-2 text-xs font-bold tracking-wide text-primary uppercase"
                    >
                        <CalendarDays class="size-3.5" />
                        <span>Datos de la Cita</span>
                    </div>

                    <dl class="divide-y divide-border/60 text-xs">
                        <div
                            class="flex flex-col justify-between gap-1 py-2 sm:flex-row sm:items-start sm:gap-4"
                        >
                            <dt class="font-medium text-muted-foreground">
                                Ambulatorio
                            </dt>
                            <dd class="font-semibold text-foreground sm:text-right">
                                {{ summary.outpatientCenter?.name ?? '--' }}
                                <span
                                    v-if="summary.outpatientCenter?.subtitle"
                                    class="font-normal text-muted-foreground"
                                >
                                    · {{ summary.outpatientCenter.subtitle }}
                                </span>
                            </dd>
                        </div>

                        <div
                            class="flex flex-col justify-between gap-1 py-2 sm:flex-row sm:items-start sm:gap-4"
                        >
                            <dt class="font-medium text-muted-foreground">
                                Especialidad
                            </dt>
                            <dd class="font-semibold text-foreground sm:text-right">
                                {{ summary.specialty?.name ?? '--' }}
                            </dd>
                        </div>

                        <div
                            class="flex flex-col justify-between gap-1 py-2 sm:flex-row sm:items-start sm:gap-4"
                        >
                            <dt class="font-medium text-muted-foreground">
                                Médico
                            </dt>
                            <dd class="font-semibold text-foreground sm:text-right">
                                {{ summary.doctor?.name ?? '--' }}
                                <span
                                    v-if="summary.doctor?.subtitle"
                                    class="font-normal text-muted-foreground"
                                >
                                    ({{ summary.doctor.subtitle }})
                                </span>
                            </dd>
                        </div>

                        <div
                            class="flex flex-col justify-between gap-1 py-2 sm:flex-row sm:items-start sm:gap-4"
                        >
                            <dt class="font-medium text-muted-foreground">
                                Fecha
                            </dt>
                            <dd class="font-semibold text-primary sm:text-right">
                                {{ formattedDate }}
                            </dd>
                        </div>

                        <div
                            class="flex flex-col justify-between gap-1 py-2 sm:flex-row sm:items-start sm:gap-4"
                        >
                            <dt class="font-medium text-muted-foreground">
                                Hora
                            </dt>
                            <dd
                                class="font-semibold text-primary tabular-nums sm:text-right"
                            >
                                {{ summary.appointmentTimeLabel || '--' }}
                            </dd>
                        </div>

                        <div
                            class="flex flex-col justify-between gap-1 py-2 sm:flex-row sm:items-start sm:gap-4"
                        >
                            <dt class="font-medium text-muted-foreground">
                                Motivo
                            </dt>
                            <dd
                                class="max-w-xs font-semibold text-foreground sm:text-right"
                            >
                                {{ summary.consultationReason || '--' }}
                            </dd>
                        </div>
                    </dl>
                </div>

                <!-- Grupo 2: Exámenes adjuntos -->
                <div v-if="filledExams.length > 0" class="space-y-2.5">
                    <div
                        class="flex items-center gap-2 border-b border-primary/20 pb-2 text-xs font-bold tracking-wide text-primary uppercase"
                    >
                        <FlaskConical class="size-3.5" />
                        <span class="tabular-nums">
                            Exámenes Adjuntos ({{ filledExams.length }})
                        </span>
                    </div>

                    <div class="space-y-2">
                        <div
                            v-for="exam in filledExams"
                            :key="exam.uid"
                            class="rounded-lg border border-border bg-muted/40 p-3"
                        >
                            <p class="text-xs font-semibold text-foreground">
                                {{ exam.title.trim() || 'Sin título' }}
                            </p>
                            <div
                                class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-[11px] text-muted-foreground"
                            >
                                <span class="inline-flex items-center gap-1">
                                    <CalendarDays class="size-3" />
                                    {{ formatExamDate(exam.exam_date) }}
                                </span>
                                <span
                                    v-if="exam.file_name"
                                    class="inline-flex items-center gap-1 font-medium text-primary"
                                >
                                    <FileText class="size-3" />
                                    {{ exam.file_name }}
                                </span>
                            </div>
                            <p
                                v-if="exam.observations.trim() !== ''"
                                class="mt-1.5 text-[11px] text-muted-foreground italic"
                            >
                                "{{ exam.observations.trim() }}"
                            </p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Pie de acciones -->
            <DialogFooter
                class="flex flex-col gap-3 border-t border-border bg-muted/30 px-6 py-4 sm:flex-row sm:items-center sm:justify-between"
            >
                <span class="text-[11px] text-muted-foreground">
                    Campos con <span class="font-semibold text-destructive">*</span> son obligatorios
                </span>

                <div class="flex w-full items-center justify-end gap-2 sm:w-auto">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        class="flex-1 sm:flex-initial"
                        :disabled="submitting"
                        @click="emit('update:open', false)"
                    >
                        Volver a editar
                    </Button>
                    <Button
                        type="button"
                        size="sm"
                        class="flex-1 gap-1.5 sm:flex-initial"
                        :disabled="submitting || !canCreate"
                        @click="emit('confirm')"
                    >
                        <Loader2
                            v-if="submitting"
                            class="size-4 animate-spin"
                        />
                        <Check v-else class="size-4" />
                        <span>
                            {{
                                submitting
                                    ? 'Agendando...'
                                    : 'Confirmar definitivamente'
                            }}
                        </span>
                    </Button>
                </div>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
