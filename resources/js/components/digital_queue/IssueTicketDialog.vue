<script setup lang="ts">
import { TicketPlus } from '@lucide/vue';
import { reactive, watch } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { QUEUE_SERVICE_MAP, QUEUE_SERVICES } from '@/data/digitalQueueMock';
import type { QueuePriority, QueueServiceKey } from '@/types/digital_queue';

const props = defineProps<{
    open: boolean;
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
    issue: [
        payload: {
            service: QueueServiceKey;
            patientName: string;
            priority: QueuePriority;
            moduleName: string;
        },
    ];
}>();

const form = reactive<{
    service: QueueServiceKey;
    patientName: string;
    priority: QueuePriority;
    moduleName: string;
}>({
    service: 'admission',
    patientName: '',
    priority: 'normal',
    moduleName: QUEUE_SERVICE_MAP.admission.defaultModule,
});

watch(
    () => form.service,
    (nextService) => {
        form.moduleName = QUEUE_SERVICE_MAP[nextService].defaultModule;
    },
);

watch(
    () => props.open,
    (isOpen) => {
        if (isOpen) {
            form.patientName = '';
            form.priority = 'normal';
            form.moduleName = QUEUE_SERVICE_MAP[form.service].defaultModule;
        }
    },
);

function handleSubmit(): void {
    emit('issue', {
        service: form.service,
        patientName: form.patientName.trim() || 'Paciente sin registro',
        priority: form.priority,
        moduleName:
            form.moduleName.trim() ||
            QUEUE_SERVICE_MAP[form.service].defaultModule,
    });
    emit('update:open', false);
}
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="sm:max-w-[460px]">
            <DialogHeader class="border-b border-border pb-4">
                <DialogTitle class="text-base font-semibold text-foreground">
                    Emitir nuevo turno
                </DialogTitle>
                <DialogDescription class="text-xs text-muted-foreground">
                    Asigna un turno correlativo al servicio clínico y define si
                    requiere atención preferencial.
                </DialogDescription>
            </DialogHeader>

            <form class="space-y-4 py-1" @submit.prevent="handleSubmit">
                <div class="space-y-1.5">
                    <Label for="issue-service">Servicio / Área clínica</Label>
                    <Select v-model="form.service">
                        <SelectTrigger id="issue-service" class="w-full">
                            <SelectValue placeholder="Seleccionar servicio" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem
                                v-for="svc in QUEUE_SERVICES"
                                :key="svc.key"
                                :value="svc.key"
                            >
                                {{ svc.label }} ({{ svc.prefix }})
                            </SelectItem>
                        </SelectContent>
                    </Select>
                </div>

                <div class="space-y-1.5">
                    <Label for="issue-patient-name">Nombre del paciente</Label>
                    <Input
                        id="issue-patient-name"
                        name="patient_name"
                        v-model="form.patientName"
                        type="text"
                        placeholder="Ej. María Elena Castillo"
                    />
                    <p class="text-[11px] text-muted-foreground">
                        En Pantalla TV se muestran únicamente sus iniciales para
                        proteger su privacidad.
                    </p>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div class="space-y-1.5">
                        <Label for="issue-priority">Prioridad</Label>
                        <Select v-model="form.priority">
                            <SelectTrigger id="issue-priority" class="w-full">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="normal">Normal</SelectItem>
                                <SelectItem value="priority">
                                    Preferencial
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>

                    <div class="space-y-1.5">
                        <Label for="issue-module">Consultorio / Taquilla</Label>
                        <Input
                            id="issue-module"
                            name="module_name"
                            v-model="form.moduleName"
                            type="text"
                            placeholder="Ej. Consultorio 04"
                        />
                    </div>
                </div>

                <DialogFooter class="border-t border-border pt-4">
                    <DialogClose as-child>
                        <Button type="button" variant="outline">
                            Cancelar
                        </Button>
                    </DialogClose>
                    <Button type="submit" class="gap-1.5">
                        <TicketPlus class="size-4" />
                        Emitir turno
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
