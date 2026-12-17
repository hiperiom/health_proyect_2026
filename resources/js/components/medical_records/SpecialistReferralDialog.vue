<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { CalendarPlus } from '@lucide/vue';
import { computed, watch } from 'vue';
import InputError from '@/components/InputError.vue';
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
import { RichTextEditor } from '@/components/ui/rich-text';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type {
    ClinicalEpisodeItem,
    MedicalRecordCatalogs,
} from '@/types/medical_records';

const props = defineProps<{
    open: boolean;
    recordId: number;
    episode: ClinicalEpisodeItem | null;
    catalogs: MedicalRecordCatalogs;
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
}>();

const TIME_SLOTS = [
    '08:00',
    '08:30',
    '09:00',
    '09:30',
    '10:00',
    '10:30',
    '11:00',
    '11:30',
    '13:30',
    '14:00',
    '14:30',
    '15:00',
    '15:30',
    '16:00',
] as const;

const defaultTomorrow = (): string => {
    const d = new Date();
    d.setDate(d.getDate() + 1);
    return d.toISOString().slice(0, 10);
};

const form = useForm({
    medical_specialty_id: '',
    doctor_id: 'none',
    ambulatory_id: 'none',
    appointment_date: defaultTomorrow(),
    appointment_time: '09:30',
    consultation_reason: '',
    clinical_notes: '',
    mark_episode_referred: true,
});

watch(
    () => [props.open, props.episode] as const,
    ([isOpen, ep]) => {
        if (isOpen && ep) {
            form.reset();
            form.clearErrors();
            form.medical_specialty_id = ep.medical_specialty_id
                ? String(ep.medical_specialty_id)
                : props.catalogs.specialties[0]
                  ? String(props.catalogs.specialties[0].id)
                  : '';
            form.ambulatory_id = ep.ambulatory_id
                ? String(ep.ambulatory_id)
                : props.catalogs.ambulatories[0]
                  ? String(props.catalogs.ambulatories[0].id)
                  : 'none';
            form.appointment_date = defaultTomorrow();
            form.appointment_time = '09:30';
            form.consultation_reason = `Valoración especializada post-${ep.episode_type_label.toLowerCase()}: ${ep.chief_complaint}`;
            form.mark_episode_referred = true;
        }
    },
);

const filteredDoctors = computed(() => {
    const specId = Number(form.medical_specialty_id);
    if (!specId) {
        return props.catalogs.doctors;
    }
    const matching = props.catalogs.doctors.filter((d) =>
        d.specialty_ids.includes(specId),
    );
    return matching.length > 0 ? matching : props.catalogs.doctors;
});

function submit(): void {
    if (!props.episode) {
        return;
    }

    form.transform((data) => ({
        ...data,
        medical_specialty_id: Number(data.medical_specialty_id),
        doctor_id: data.doctor_id !== 'none' ? Number(data.doctor_id) : null,
        ambulatory_id:
            data.ambulatory_id !== 'none' ? Number(data.ambulatory_id) : null,
    })).post(
        `/medical-records/${props.recordId}/episodes/${props.episode.id}/specialist-referral`,
        {
            preserveScroll: true,
            onSuccess: () => {
                emit('update:open', false);
            },
        },
    );
}
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="sm:max-w-lg">
            <DialogHeader>
                <DialogTitle
                    class="flex items-center gap-2 text-base font-semibold text-foreground"
                >
                    <CalendarPlus class="size-4 text-primary" />
                    Agendar Cita a Especialista
                </DialogTitle>
                <DialogDescription class="text-xs text-muted-foreground">
                    <template v-if="episode">
                        Crea una cita real en agenda vinculada al episodio
                        <strong class="font-mono text-foreground">{{
                            episode.episode_code
                        }}</strong>
                        ({{ episode.episode_type_label }}).
                    </template>
                </DialogDescription>
            </DialogHeader>

            <form
                id="specialist-referral-form"
                class="space-y-3.5 py-1"
                @submit.prevent="submit"
            >
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div class="space-y-1.5">
                        <Label for="ref_specialty">
                            Especialidad destino *
                        </Label>
                        <Select
                            v-model="form.medical_specialty_id"
                            name="medical_specialty_id"
                        >
                            <SelectTrigger id="ref_specialty" class="w-full">
                                <SelectValue placeholder="Seleccionar" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="s in catalogs.specialties"
                                    :key="s.id"
                                    :value="String(s.id)"
                                >
                                    {{ s.name }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <InputError
                            :message="form.errors.medical_specialty_id"
                        />
                    </div>

                    <div class="space-y-1.5">
                        <Label for="ref_doctor">Especialista</Label>
                        <Select v-model="form.doctor_id" name="doctor_id">
                            <SelectTrigger id="ref_doctor" class="w-full">
                                <SelectValue placeholder="Por asignar" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="none">
                                    Especialista disponible
                                </SelectItem>
                                <SelectItem
                                    v-for="d in filteredDoctors"
                                    :key="d.id"
                                    :value="String(d.id)"
                                >
                                    {{ d.name }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <div class="space-y-1.5">
                        <Label for="ref_ambulatory">Sucursal</Label>
                        <Select
                            v-model="form.ambulatory_id"
                            name="ambulatory_id"
                        >
                            <SelectTrigger id="ref_ambulatory" class="w-full">
                                <SelectValue placeholder="Sede" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="none">
                                    Sede Central
                                </SelectItem>
                                <SelectItem
                                    v-for="a in catalogs.ambulatories"
                                    :key="a.id"
                                    :value="String(a.id)"
                                >
                                    {{ a.name }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>

                    <div class="space-y-1.5">
                        <Label for="ref_date">Fecha de cita *</Label>
                        <Input
                            id="ref_date"
                            v-model="form.appointment_date"
                            name="appointment_date"
                            type="date"
                        />
                        <InputError :message="form.errors.appointment_date" />
                    </div>

                    <div class="space-y-1.5">
                        <Label for="ref_time">Hora *</Label>
                        <Select
                            v-model="form.appointment_time"
                            name="appointment_time"
                        >
                            <SelectTrigger id="ref_time" class="w-full">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="slot in TIME_SLOTS"
                                    :key="slot"
                                    :value="slot"
                                >
                                    {{ slot }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <InputError :message="form.errors.appointment_time" />
                    </div>
                </div>

                <div class="space-y-1.5">
                    <Label for="ref_reason">
                        Motivo clínico de la interconsulta *
                    </Label>
                    <textarea
                        id="ref_reason"
                        v-model="form.consultation_reason"
                        name="consultation_reason"
                        rows="2"
                        class="crud-textarea"
                    />
                    <InputError :message="form.errors.consultation_reason" />
                </div>

                <div class="space-y-1.5">
                    <Label for="ref_notes">
                        Resumen / Indicaciones para el especialista
                    </Label>
                    <RichTextEditor
                        id="ref_notes"
                        name="clinical_notes"
                        v-model="form.clinical_notes"
                        compact
                        min-height="80px"
                        placeholder="Tratamiento administrado en emergencia, exámenes realizados..."
                    />
                </div>

                <label
                    class="flex items-center gap-2 rounded-lg border border-border bg-muted/25 px-3 py-2 text-xs text-foreground"
                >
                    <input
                        id="ref_mark_referred"
                        v-model="form.mark_episode_referred"
                        name="mark_episode_referred"
                        type="checkbox"
                        class="size-4 rounded border-border accent-primary"
                    />
                    Marcar el episodio como
                    <strong>Referido a especialista</strong> automáticamente
                </label>
            </form>

            <DialogFooter>
                <DialogClose as-child>
                    <Button type="button" variant="outline">Cancelar</Button>
                </DialogClose>
                <Button
                    type="submit"
                    form="specialist-referral-form"
                    :disabled="form.processing"
                >
                    {{
                        form.processing
                            ? 'Agendando...'
                            : 'Confirmar Cita Especialista'
                    }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
