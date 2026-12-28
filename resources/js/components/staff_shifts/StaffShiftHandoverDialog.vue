<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { AlertTriangle, ArrowRightLeft, Loader2 } from '@lucide/vue';
import { ref, watch } from 'vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { RichTextEditor } from '@/components/ui/rich-text';
import { richTextToPlainText } from '@/lib/richText';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { handover as handoverShiftRoute } from '@/routes/staff-shifts';
import type {
    StaffShiftHandoverTarget,
    StaffShiftItem,
} from '@/types/staff_shifts';

const props = defineProps<{
    open: boolean;
    shift: StaffShiftItem | null;
    handoverTargets: StaffShiftHandoverTarget[];
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
}>();

const submitting = ref(false);
const targetShiftId = ref<string>('none');
const handoverNotes = ref('');
const transferOpenRounds = ref(true);

watch(
    () => [props.open, props.shift] as const,
    ([isOpen, shift]) => {
        if (!isOpen || !shift) {
            return;
        }
        targetShiftId.value = shift.handed_over_to_shift_id
            ? String(shift.handed_over_to_shift_id)
            : 'none';
        handoverNotes.value = shift.handover_notes || '';
        transferOpenRounds.value = shift.nursing_summary.rounds_count > 0;
    },
);

function submitHandover(): void {
    if (!props.shift || richTextToPlainText(handoverNotes.value).length < 5) {
        return;
    }

    submitting.value = true;
    router.post(
        handoverShiftRoute.url({ staffShift: props.shift.id }),
        {
            handed_over_to_shift_id:
                targetShiftId.value !== 'none'
                    ? Number(targetShiftId.value)
                    : null,
            handover_notes: handoverNotes.value.trim(),
            transfer_open_rounds: transferOpenRounds.value,
        },
        {
            preserveScroll: true,
            onSuccess: () => emit('update:open', false),
            onFinish: () => {
                submitting.value = false;
            },
        },
    );
}
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="sm:max-w-[560px]">
            <DialogHeader>
                <DialogTitle class="flex items-center gap-2 text-base">
                    <ArrowRightLeft class="size-4 text-primary" />
                    Relevo de Guardia SBAR · {{ shift?.code }}
                </DialogTitle>
                <DialogDescription class="text-xs">
                    Entrega clínica del turno saliente sincronizada con el
                    Control de Enfermería.
                </DialogDescription>
            </DialogHeader>

            <form
                v-if="shift"
                class="space-y-4"
                @submit.prevent="submitHandover"
            >
                <!-- Resumen vivo concatenado desde Control de Enfermería -->
                <div
                    class="space-y-2 rounded-xl border border-border bg-muted/35 p-3.5 text-xs"
                >
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="font-bold text-foreground">
                            {{ shift.staff_name }} · {{ shift.service_area }}
                        </span>
                        <Badge variant="outline" class="text-[11px] tabular-nums">
                            {{ shift.nursing_summary.rounds_count }} rondas ·
                            {{ shift.nursing_summary.open_alerts_count }}
                            alertas abiertas
                        </Badge>
                    </div>

                    <div
                        v-if="shift.nursing_summary.open_alerts_preview.length > 0"
                        class="space-y-1 border-t border-border/60 pt-2"
                    >
                        <p class="text-[11px] font-semibold text-muted-foreground">
                            Pendientes activos de Control de Enfermería:
                        </p>
                        <div
                            v-for="alert in shift.nursing_summary
                                .open_alerts_preview"
                            :key="alert.id"
                            class="flex items-center gap-1.5 text-[11px]"
                        >
                            <AlertTriangle
                                class="size-3 shrink-0"
                                :class="
                                    alert.severity === 'alert'
                                        ? 'text-destructive'
                                        : 'text-amber-500'
                                "
                            />
                            <span class="font-semibold text-foreground"
                                >{{ alert.bed_or_scope }}:</span
                            >
                            <span class="text-muted-foreground">{{
                                alert.title
                            }}</span>
                        </div>
                    </div>
                </div>

                <div class="space-y-1">
                    <Label for="ss-handover-target" class="text-xs">
                        Guardia entrante (relevo)
                    </Label>
                    <Select v-model="targetShiftId">
                        <SelectTrigger id="ss-handover-target" class="w-full">
                            <SelectValue placeholder="Seleccionar relevo" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="none">
                                Mantener en estado "En relevo"
                            </SelectItem>
                            <SelectItem
                                v-for="target in handoverTargets.filter(
                                    (t) => t.id !== shift?.id,
                                )"
                                :key="target.id"
                                :value="String(target.id)"
                            >
                                {{ target.code }} · {{ target.staff_name }} ({{
                                    target.service_area
                                }}
                                · {{ target.schedule }})
                            </SelectItem>
                        </SelectContent>
                    </Select>
                </div>

                <div class="space-y-1">
                    <Label for="ss-handover-notes" class="text-xs">
                        Resumen SBAR (Situación, Antecedentes, Evaluación,
                        Recomendación) *
                    </Label>
                    <RichTextEditor
                        id="ss-handover-notes"
                        name="handover_notes"
                        v-model="handoverNotes"
                        compact
                        min-height="96px"
                        required
                        placeholder="Describe novedades críticas por cama, vías IV, glucemias, medicación pendiente y seguimiento..."
                    />
                </div>

                <label
                    v-if="shift.nursing_summary.rounds_count > 0"
                    class="flex cursor-pointer items-center gap-2 rounded-lg border border-border bg-muted/30 px-3 py-2.5 text-xs"
                >
                    <Checkbox
                        id="ss-handover-transfer"
                        :model-value="transferOpenRounds"
                        @update:model-value="
                            (v) => (transferOpenRounds = Boolean(v))
                        "
                    />
                    <span class="text-foreground">
                        Transferir las rondas activas y alertas abiertas de
                        Control de Enfermería a la guardia entrante
                    </span>
                </label>

                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        @click="emit('update:open', false)"
                    >
                        Cancelar
                    </Button>
                    <Button type="submit" size="sm" :disabled="submitting">
                        <Loader2
                            v-if="submitting"
                            class="mr-1.5 size-3.5 animate-spin"
                        />
                        Confirmar relevo SBAR
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
