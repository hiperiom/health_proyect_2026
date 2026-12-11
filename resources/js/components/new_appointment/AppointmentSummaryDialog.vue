<script setup lang="ts">
import { CalendarDays, Check, Loader2 } from '@lucide/vue';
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
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent
            class="flex max-h-[90vh] flex-col gap-0 overflow-hidden p-0 sm:max-w-[560px]"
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
                        <DialogDescription
                            class="mt-0.5 text-xs text-muted-foreground"
                        >
                            Verifica todos los datos registrados antes de
                            confirmar definitivamente
                        </DialogDescription>
                    </div>
                </div>
            </DialogHeader>

            <!-- Cuerpo desplazable -->
            <div class="flex-1 overflow-y-auto px-6 py-5">
                <dl class="divide-y divide-border/60 text-xs">
                    <div
                        class="flex flex-col justify-between gap-1 py-2.5 sm:flex-row sm:items-start sm:gap-4"
                    >
                        <dt class="font-medium text-muted-foreground">
                            Centro de Salud
                        </dt>
                        <dd class="font-semibold text-foreground sm:text-right">
                            {{ summary.healthCenter?.name ?? '--' }}
                            <span
                                v-if="summary.healthCenter?.subtitle"
                                class="font-normal text-muted-foreground"
                            >
                                · {{ summary.healthCenter.subtitle }}
                            </span>
                        </dd>
                    </div>

                    <div
                        class="flex flex-col justify-between gap-1 py-2.5 sm:flex-row sm:items-start sm:gap-4"
                    >
                        <dt class="font-medium text-muted-foreground">
                            Sucursal
                        </dt>
                        <dd class="font-semibold text-foreground sm:text-right">
                            {{ summary.branch?.name ?? '--' }}
                        </dd>
                    </div>

                    <div
                        class="flex flex-col justify-between gap-1 py-2.5 sm:flex-row sm:items-start sm:gap-4"
                    >
                        <dt class="font-medium text-muted-foreground">
                            Especialidad
                        </dt>
                        <dd class="font-semibold text-foreground sm:text-right">
                            {{ summary.specialty?.name ?? '--' }}
                        </dd>
                    </div>

                    <div
                        class="flex flex-col justify-between gap-1 py-2.5 sm:flex-row sm:items-start sm:gap-4"
                    >
                        <dt class="font-medium text-muted-foreground">
                            Médico
                        </dt>
                        <dd class="font-semibold text-foreground sm:text-right">
                            {{ summary.doctor?.name ?? '--' }}
                            <span
                                v-if="summary.doctor?.license_number"
                                class="block font-normal text-muted-foreground tabular-nums"
                            >
                                {{ summary.doctor.license_number }}
                            </span>
                        </dd>
                    </div>

                    <div
                        class="flex flex-col justify-between gap-1 py-2.5 sm:flex-row sm:items-start sm:gap-4"
                    >
                        <dt class="font-medium text-muted-foreground">Fecha</dt>
                        <dd class="font-semibold text-primary sm:text-right">
                            {{ formattedDate }}
                        </dd>
                    </div>

                    <div
                        class="flex flex-col justify-between gap-1 py-2.5 sm:flex-row sm:items-start sm:gap-4"
                    >
                        <dt class="font-medium text-muted-foreground">Hora</dt>
                        <dd
                            class="font-semibold text-primary tabular-nums sm:text-right"
                        >
                            {{ summary.slot?.label ?? '--' }}
                            <span
                                v-if="summary.slot?.consulting_room"
                                class="block text-[11px] font-normal text-muted-foreground"
                            >
                                {{ summary.slot.consulting_room }}
                            </span>
                        </dd>
                    </div>

                    <div
                        class="flex flex-col justify-between gap-1 py-2.5 sm:flex-row sm:items-start sm:gap-4"
                    >
                        <dt class="font-medium text-muted-foreground">
                            Motivo de consulta
                        </dt>
                        <dd
                            class="max-w-xs font-semibold text-foreground sm:text-right"
                        >
                            {{ summary.consultationReason || '--' }}
                        </dd>
                    </div>
                </dl>
            </div>

            <!-- Pie de acciones -->
            <DialogFooter
                class="flex flex-col gap-3 border-t border-border bg-muted/30 px-6 py-4 sm:flex-row sm:items-center sm:justify-end"
            >
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    class="w-full sm:w-auto"
                    :disabled="submitting"
                    @click="emit('update:open', false)"
                >
                    Volver a editar
                </Button>
                <Button
                    type="button"
                    size="sm"
                    class="w-full gap-1.5 sm:w-auto"
                    :disabled="submitting || !canCreate"
                    @click="emit('confirm')"
                >
                    <Loader2 v-if="submitting" class="size-4 animate-spin" />
                    <Check v-else class="size-4" />
                    <span>
                        {{
                            submitting
                                ? 'Agendando...'
                                : 'Confirmar definitivamente'
                        }}
                    </span>
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
