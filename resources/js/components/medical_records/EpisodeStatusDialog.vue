<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { watch } from 'vue';
import Icd11Combobox from '@/components/icd11/Icd11Combobox.vue';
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
    ClinicalEpisodeStatusValue,
} from '@/types/medical_records';

const props = defineProps<{
    open: boolean;
    recordId: number;
    episode: ClinicalEpisodeItem | null;
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
}>();

const form = useForm({
    status: 'in_followup' as ClinicalEpisodeStatusValue,
    primary_diagnosis_code: '',
    primary_diagnosis_name: '',
    discharge_summary: '',
});

watch(
    () => [props.open, props.episode] as const,
    ([isOpen, ep]) => {
        if (isOpen && ep) {
            form.status = ep.status;
            form.primary_diagnosis_code = ep.primary_diagnosis_code ?? '';
            form.primary_diagnosis_name = ep.primary_diagnosis_name ?? '';
            form.discharge_summary = ep.discharge_summary ?? '';
        }
    },
);

function submit(): void {
    if (!props.episode) {
        return;
    }

    form.patch(
        `/medical-records/${props.recordId}/episodes/${props.episode.id}/status`,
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
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle class="text-base font-semibold text-foreground">
                    Actualizar Estado / Egreso de Episodio
                </DialogTitle>
                <DialogDescription class="text-xs text-muted-foreground">
                    <template v-if="episode">
                        {{ episode.episode_code }} ·
                        {{ episode.episode_type_label }}
                    </template>
                </DialogDescription>
            </DialogHeader>

            <form
                id="episode-status-form"
                class="space-y-3.5 py-1"
                @submit.prevent="submit"
            >
                <div class="space-y-1.5">
                    <Label for="ep_st_status">Estado clínico</Label>
                    <Select v-model="form.status" name="status">
                        <SelectTrigger id="ep_st_status" class="w-full">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="open">Abierto</SelectItem>
                            <SelectItem value="in_followup">
                                En seguimiento
                            </SelectItem>
                            <SelectItem value="referred">
                                Referido a especialista
                            </SelectItem>
                            <SelectItem value="resolved">
                                Resuelto / Alta médica
                            </SelectItem>
                        </SelectContent>
                    </Select>
                </div>

                <Icd11Combobox
                    v-model:code="form.primary_diagnosis_code"
                    v-model:name="form.primary_diagnosis_name"
                    code-input-id="ep_st_dx_code"
                    name-input-id="ep_st_dx_name"
                    code-input-name="primary_diagnosis_code"
                    name-input-name="primary_diagnosis_name"
                    code-label="CIE-11"
                    name-label="Diagnóstico final"
                />

                <div class="space-y-1.5">
                    <Label for="ep_st_summary">
                        Epicrisis / Resumen de evolución o alta
                    </Label>
                    <RichTextEditor
                        id="ep_st_summary"
                        name="discharge_summary"
                        v-model="form.discharge_summary"
                        min-height="110px"
                        placeholder="Resumen clínico de cierre, recomendaciones y signos de alarma..."
                    />
                </div>
            </form>

            <DialogFooter>
                <DialogClose as-child>
                    <Button type="button" variant="outline">Cancelar</Button>
                </DialogClose>
                <Button
                    type="submit"
                    form="episode-status-form"
                    :disabled="form.processing"
                >
                    {{ form.processing ? 'Guardando...' : 'Actualizar Estado' }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
