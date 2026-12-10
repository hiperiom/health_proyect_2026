<script setup lang="ts">
import { Info, Save, Stethoscope } from '@lucide/vue';
import { reactive, ref, watch } from 'vue';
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
import {
    OBSERVATION_SEVERITY_OPTIONS,
    OBSERVATION_TYPE_OPTIONS,
    observationTypeLabel,
} from '@/data/anatomyCatalog';
import type {
    AnatomyGender,
    AnatomyObservation,
    AnatomyRegionMeta,
    ObservationSeverity,
    ObservationType,
} from '@/types/interactive_anatomy';

const props = defineProps<{
    open: boolean;
    region: AnatomyRegionMeta | null;
    gender: AnatomyGender;
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
    saved: [observation: Omit<AnatomyObservation, 'id' | 'createdAt'>];
}>();

function todayIso(): string {
    return new Date().toISOString().split('T')[0];
}

const form = reactive<{
    type: ObservationType | '';
    severity: ObservationSeverity;
    date: string;
    description: string;
    recommendations: string;
}>({
    type: '',
    severity: '',
    date: todayIso(),
    description: '',
    recommendations: '',
});

const errorMessage = ref('');

watch(
    () => props.open,
    (isOpen) => {
        if (isOpen) {
            form.type = '';
            form.severity = '';
            form.date = todayIso();
            form.description = '';
            form.recommendations = '';
            errorMessage.value = '';
        }
    },
);

function handleSubmit(): void {
    if (!props.region) {
        return;
    }

    if (!form.type) {
        errorMessage.value = 'Por favor selecciona el tipo de observación.';
        return;
    }

    if (!form.description.trim()) {
        errorMessage.value = 'Por favor ingresa una descripción clínica.';
        return;
    }

    errorMessage.value = '';

    emit('saved', {
        partId: props.region.id,
        partName: props.region.name,
        gender: props.gender,
        type: form.type,
        typeLabel: observationTypeLabel(form.type),
        severity: form.severity,
        date: form.date || todayIso(),
        description: form.description.trim(),
        recommendations: form.recommendations.trim(),
    });

    emit('update:open', false);
}
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="sm:max-w-[520px]">
            <DialogHeader class="border-b border-border pb-4">
                <div class="flex items-center gap-3">
                    <div
                        class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-primary text-primary-foreground shadow-sm"
                    >
                        <Stethoscope class="h-5 w-5" />
                    </div>
                    <div class="min-w-0">
                        <DialogTitle class="text-base font-bold text-foreground">
                            Observación Clínica
                        </DialogTitle>
                        <DialogDescription class="mt-0.5 text-xs text-muted-foreground">
                            {{ region?.name ?? 'Región anatómica' }} ·
                            {{ gender === 'male' ? 'Modelo Masculino' : 'Modelo Femenino' }}
                        </DialogDescription>
                    </div>
                </div>
            </DialogHeader>

            <form class="space-y-4 py-2" @submit.prevent="handleSubmit">
                <div
                    v-if="errorMessage"
                    role="alert"
                    class="rounded-lg border border-destructive/30 bg-destructive/10 px-3 py-2 text-xs font-medium text-destructive"
                >
                    {{ errorMessage }}
                </div>

                <div class="space-y-1.5">
                    <Label for="obs-type">
                        Tipo de observación
                        <span class="text-destructive">*</span>
                    </Label>
                    <Select v-model="form.type">
                        <SelectTrigger id="obs-type" class="w-full">
                            <SelectValue placeholder="Seleccionar tipo..." />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem
                                v-for="option in OBSERVATION_TYPE_OPTIONS"
                                :key="option.value"
                                :value="option.value"
                            >
                                {{ option.label }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div class="space-y-1.5">
                        <Label for="obs-severity">Severidad</Label>
                        <Select v-model="form.severity">
                            <SelectTrigger id="obs-severity" class="w-full">
                                <SelectValue placeholder="Seleccionar..." />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="option in OBSERVATION_SEVERITY_OPTIONS"
                                    :key="option.value"
                                    :value="option.value"
                                >
                                    {{ option.label }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>

                    <div class="space-y-1.5">
                        <Label for="obs-date">Fecha</Label>
                        <Input
                            id="obs-date"
                            v-model="form.date"
                            type="date"
                            class="w-full"
                        />
                    </div>
                </div>

                <div class="space-y-1.5">
                    <Label for="obs-description">
                        Descripción clínica
                        <span class="text-destructive">*</span>
                    </Label>
                    <textarea
                        id="obs-description"
                        v-model="form.description"
                        rows="3"
                        placeholder="Describe los hallazgos clínicos, síntomas o localización exacta..."
                        class="flex min-h-[88px] w-full resize-y rounded-md border border-input bg-background px-3 py-2 text-sm text-foreground shadow-xs placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                    />
                </div>

                <div class="space-y-1.5">
                    <Label for="obs-recommendations">Recomendaciones</Label>
                    <textarea
                        id="obs-recommendations"
                        v-model="form.recommendations"
                        rows="2"
                        placeholder="Indicaciones, estudios complementarios o tratamiento sugerido..."
                        class="flex min-h-[68px] w-full resize-y rounded-md border border-input bg-background px-3 py-2 text-sm text-foreground shadow-xs placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                    />
                </div>

                <DialogFooter
                    class="flex-col-reverse gap-2 border-t border-border pt-4 sm:flex-row sm:items-center sm:justify-between"
                >
                    <div
                        class="flex items-center gap-1.5 text-xs text-muted-foreground"
                    >
                        <Info class="h-3.5 w-3.5 text-primary" />
                        <span>Campos * obligatorios</span>
                    </div>

                    <div class="flex items-center justify-end gap-2">
                        <DialogClose as-child>
                            <Button type="button" variant="outline" size="sm">
                                Cancelar
                            </Button>
                        </DialogClose>
                        <Button type="submit" size="sm" class="gap-1.5">
                            <Save class="h-3.5 w-3.5" />
                            Guardar
                        </Button>
                    </div>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
