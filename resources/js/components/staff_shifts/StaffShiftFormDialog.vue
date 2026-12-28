<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { CalendarClock, Loader2 } from '@lucide/vue';
import { ref, watch } from 'vue';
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
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { RichTextEditor } from '@/components/ui/rich-text';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    store as storeShiftRoute,
    update as updateShiftRoute,
} from '@/routes/staff-shifts';
import type { StaffShiftItem } from '@/types/staff_shifts';

const props = defineProps<{
    open: boolean;
    editingShift: StaffShiftItem | null;
    serviceAreas: string[];
    today: string;
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
}>();

const submitting = ref(false);
const shiftDate = ref(props.today);
const shiftType = ref<'morning' | 'afternoon' | 'night' | '24h'>('morning');
const startTime = ref('07:00');
const endTime = ref('15:00');
const serviceArea = ref('Hospitalización Piso 2');
const staffName = ref('');
const staffCategory = ref<'doctor' | 'nurse' | 'assistance'>('nurse');
const roleLabel = ref('');
const assignedBedsText = ref('Cama 202, Cama 203');
const status = ref<'scheduled' | 'active' | 'handover' | 'completed' | 'absent'>(
    'scheduled',
);
const isOnCall = ref(false);
const handoverNotes = ref('');

watch(
    () => [props.open, props.editingShift] as const,
    ([isOpen, shift]) => {
        if (!isOpen) {
            return;
        }
        if (shift) {
            shiftDate.value = shift.shift_date ?? props.today;
            shiftType.value = shift.shift_type;
            startTime.value = shift.start_time;
            endTime.value = shift.end_time;
            serviceArea.value = shift.service_area;
            staffName.value = shift.staff_name;
            staffCategory.value = shift.staff_category;
            roleLabel.value = shift.role_label;
            assignedBedsText.value = shift.assigned_beds.join(', ');
            status.value = shift.status;
            isOnCall.value = shift.is_on_call;
            handoverNotes.value = shift.handover_notes;
        } else {
            shiftDate.value = props.today;
            shiftType.value = 'morning';
            startTime.value = '07:00';
            endTime.value = '15:00';
            serviceArea.value = props.serviceAreas[0] ?? 'Hospitalización Piso 2';
            staffName.value = '';
            staffCategory.value = 'nurse';
            roleLabel.value = '';
            assignedBedsText.value = 'Cama 202, Cama 203, Cama 205';
            status.value = 'scheduled';
            isOnCall.value = false;
            handoverNotes.value = '';
        }
    },
);

function handleShiftTypeChange(
    nextType: 'morning' | 'afternoon' | 'night' | '24h',
): void {
    shiftType.value = nextType;
    if (nextType === 'morning') {
        startTime.value = '07:00';
        endTime.value = '15:00';
    } else if (nextType === 'afternoon') {
        startTime.value = '15:00';
        endTime.value = '23:00';
    } else if (nextType === 'night') {
        startTime.value = '23:00';
        endTime.value = '07:00';
    } else {
        startTime.value = '08:00';
        endTime.value = '08:00';
    }
}

function submitForm(): void {
    if (!staffName.value.trim()) {
        return;
    }

    const payload = {
        shift_date: shiftDate.value,
        shift_type: shiftType.value,
        start_time: startTime.value,
        end_time: endTime.value,
        service_area: serviceArea.value,
        staff_name: staffName.value.trim(),
        staff_category: staffCategory.value,
        role_label: roleLabel.value.trim(),
        assigned_beds: assignedBedsText.value,
        status: status.value,
        is_on_call: isOnCall.value,
        handover_notes: handoverNotes.value.trim(),
    };

    submitting.value = true;

    if (props.editingShift) {
        router.patch(updateShiftRoute.url({ staffShift: props.editingShift.id }), payload, {
            preserveScroll: true,
            onSuccess: () => emit('update:open', false),
            onFinish: () => {
                submitting.value = false;
            },
        });
        return;
    }

    router.post(storeShiftRoute.url(), payload, {
        preserveScroll: true,
        onSuccess: () => emit('update:open', false),
        onFinish: () => {
            submitting.value = false;
        },
    });
}
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-[560px]">
            <DialogHeader>
                <DialogTitle class="flex items-center gap-2 text-base">
                    <CalendarClock class="size-4 text-primary" />
                    {{
                        editingShift
                            ? `Editar Guardia ${editingShift.code}`
                            : 'Programar Nueva Guardia'
                    }}
                </DialogTitle>
                <DialogDescription class="text-xs">
                    Asigna personal médico, de enfermería o asistencial a un
                    turno y servicio clínico. Las guardias de enfermería se
                    vinculan directamente con Control de Enfermería.
                </DialogDescription>
            </DialogHeader>

            <form class="space-y-3.5" @submit.prevent="submitForm">
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div class="space-y-1">
                        <Label for="ss-staff-name" class="text-xs">
                            Profesional asignado *
                        </Label>
                        <Input
                            id="ss-staff-name"
                            name="staff_name"
                            v-model="staffName"
                            placeholder="Ej. Enf. Gabriela Torres"
                            required
                        />
                    </div>
                    <div class="space-y-1">
                        <Label for="ss-staff-category" class="text-xs">
                            Categoría del personal *
                        </Label>
                        <Select v-model="staffCategory">
                            <SelectTrigger id="ss-staff-category" class="w-full">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="nurse">Enfermería</SelectItem>
                                <SelectItem value="doctor">Médico</SelectItem>
                                <SelectItem value="assistance">
                                    Personal Asistencial
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div class="space-y-1">
                        <Label for="ss-role-label" class="text-xs">
                            Función / Cargo en guardia
                        </Label>
                        <Input
                            id="ss-role-label"
                            name="role_label"
                            v-model="roleLabel"
                            placeholder="Ej. Enfermera de Cuidados / Internista"
                        />
                    </div>
                    <div class="space-y-1">
                        <Label for="ss-service-area" class="text-xs">
                            Servicio / Área clínica *
                        </Label>
                        <Select v-model="serviceArea">
                            <SelectTrigger id="ss-service-area" class="w-full">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="area in serviceAreas"
                                    :key="area"
                                    :value="area"
                                >
                                    {{ area }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    <div class="col-span-2 space-y-1">
                        <Label for="ss-date" class="text-xs">Fecha *</Label>
                        <Input
                            id="ss-date"
                            name="shift_date"
                            v-model="shiftDate"
                            type="date"
                            required
                        />
                    </div>
                    <div class="col-span-2 space-y-1">
                        <Label for="ss-type" class="text-xs">Turno *</Label>
                        <Select
                            :model-value="shiftType"
                            @update:model-value="
                                (v) =>
                                    handleShiftTypeChange(
                                        v as
                                            | 'morning'
                                            | 'afternoon'
                                            | 'night'
                                            | '24h',
                                    )
                            "
                        >
                            <SelectTrigger id="ss-type" class="w-full">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="morning">
                                    Mañana (07:00-15:00)
                                </SelectItem>
                                <SelectItem value="afternoon">
                                    Tarde (15:00-23:00)
                                </SelectItem>
                                <SelectItem value="night">
                                    Noche (23:00-07:00)
                                </SelectItem>
                                <SelectItem value="24h">
                                    Guardia 24h (08:00-08:00)
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                    <div class="space-y-1">
                        <Label for="ss-start" class="text-xs">Inicio</Label>
                        <Input
                            id="ss-start"
                            name="start_time"
                            v-model="startTime"
                            type="time"
                            required
                        />
                    </div>
                    <div class="space-y-1">
                        <Label for="ss-end" class="text-xs">Fin</Label>
                        <Input
                            id="ss-end"
                            name="end_time"
                            v-model="endTime"
                            type="time"
                            required
                        />
                    </div>
                    <div class="col-span-2 space-y-1 sm:col-span-1">
                        <Label for="ss-status" class="text-xs">Estado</Label>
                        <Select v-model="status">
                            <SelectTrigger id="ss-status" class="w-full">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="scheduled">
                                    Programada
                                </SelectItem>
                                <SelectItem value="active">
                                    En guardia
                                </SelectItem>
                                <SelectItem value="handover">
                                    En relevo
                                </SelectItem>
                                <SelectItem value="completed">
                                    Finalizada
                                </SelectItem>
                                <SelectItem value="absent">Ausencia</SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                </div>

                <div class="space-y-1">
                    <Label for="ss-beds" class="text-xs">
                        Camas / Estaciones asignadas (separadas por coma)
                    </Label>
                    <Input
                        id="ss-beds"
                        name="assigned_beds"
                        v-model="assignedBedsText"
                        placeholder="Cama 202, Cama 203, Cama 205"
                    />
                </div>

                <label
                    class="flex cursor-pointer items-center gap-2 rounded-lg border border-border bg-muted/30 px-3 py-2 text-xs"
                >
                    <Checkbox
                        id="ss-on-call"
                        :model-value="isOnCall"
                        @update:model-value="(v) => (isOnCall = Boolean(v))"
                    />
                    <span class="text-foreground">
                        Personal de retén / disponibilidad para interconsultas
                    </span>
                </label>

                <div class="space-y-1">
                    <Label for="ss-notes" class="text-xs">
                        Observaciones iniciales / Consignas
                    </Label>
                    <RichTextEditor
                        id="ss-notes"
                        name="handover_notes"
                        v-model="handoverNotes"
                        compact
                        min-height="78px"
                        placeholder="Indicaciones de cobertura, contingencias o notas de turno..."
                    />
                </div>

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
                        {{ editingShift ? 'Guardar cambios' : 'Crear guardia' }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
