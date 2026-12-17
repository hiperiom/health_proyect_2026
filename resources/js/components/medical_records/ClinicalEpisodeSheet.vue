<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { AlertTriangle, Stethoscope } from '@lucide/vue';
import { watch } from 'vue';
import Icd11Combobox from '@/components/icd11/Icd11Combobox.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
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
    Sheet,
    SheetClose,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import type {
    ClinicalEpisodeTypeValue,
    MedicalRecordCatalogs,
} from '@/types/medical_records';

const props = defineProps<{
    open: boolean;
    recordId: number;
    catalogs: MedicalRecordCatalogs;
    initialType?: ClinicalEpisodeTypeValue;
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
}>();

const TRIAGE_LEVELS = [
    { value: 'I', label: 'Nivel I · Resucitación (Inmediato)' },
    { value: 'II', label: 'Nivel II · Emergencia (≤ 10 min)' },
    { value: 'III', label: 'Nivel III · Urgencia (≤ 30 min)' },
    { value: 'IV', label: 'Nivel IV · Menor urgencia (≤ 60 min)' },
    { value: 'V', label: 'Nivel V · No urgente (≤ 120 min)' },
] as const;

const form = useForm({
    episode_type: 'emergency' as ClinicalEpisodeTypeValue,
    triage_level: 'III',
    ambulatory_id: 'none',
    medical_specialty_id: 'none',
    attending_doctor_id: 'none',
    chief_complaint: '',
    primary_diagnosis_code: '',
    primary_diagnosis_name: '',
    subjective: '',
    objective: '',
    assessment: '',
    plan: '',
    vitals: {
        blood_pressure: '',
        heart_rate: '',
        resp_rate: '',
        temperature: '',
        spo2: '',
        weight_kg: '',
    },
});

watch(
    () => [props.open, props.initialType] as const,
    ([isOpen, type]) => {
        if (isOpen) {
            form.reset();
            form.clearErrors();
            form.episode_type = type ?? 'emergency';
            form.triage_level = 'III';
        }
    },
);

function submit(): void {
    form.transform((data) => ({
        ...data,
        triage_level:
            data.episode_type === 'emergency' ? data.triage_level : null,
        ambulatory_id:
            data.ambulatory_id !== 'none' ? Number(data.ambulatory_id) : null,
        medical_specialty_id:
            data.medical_specialty_id !== 'none'
                ? Number(data.medical_specialty_id)
                : null,
        attending_doctor_id:
            data.attending_doctor_id !== 'none'
                ? Number(data.attending_doctor_id)
                : null,
    })).post(`/medical-records/${props.recordId}/episodes`, {
        preserveScroll: true,
        onSuccess: () => {
            emit('update:open', false);
        },
    });
}
</script>

<template>
    <Sheet :open="open" @update:open="emit('update:open', $event)">
        <SheetContent class="flex w-full flex-col sm:max-w-xl">
            <SheetHeader class="border-b border-border pb-4">
                <SheetTitle class="text-base font-semibold text-foreground">
                    Abrir Nuevo Episodio Clínico
                </SheetTitle>
                <SheetDescription class="text-xs text-muted-foreground">
                    Registra un episodio de emergencia (con triaje) o un
                    episodio de consulta médica para seguimiento longitudinal.
                </SheetDescription>
            </SheetHeader>

            <form
                id="new-episode-form"
                class="flex-1 space-y-4 overflow-y-auto px-1 py-4"
                @submit.prevent="submit"
            >
                <!-- Tipo de episodio -->
                <div
                    class="grid grid-cols-2 gap-2 rounded-lg border border-border bg-muted/40 p-1"
                >
                    <button
                        type="button"
                        class="flex items-center justify-center gap-1.5 rounded-md px-3 py-2 text-xs font-medium transition-colors"
                        :class="
                            form.episode_type === 'emergency'
                                ? 'bg-destructive/15 text-destructive shadow-2xs'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                        @click="form.episode_type = 'emergency'"
                    >
                        <AlertTriangle class="size-3.5" />
                        Emergencia
                    </button>
                    <button
                        type="button"
                        class="flex items-center justify-center gap-1.5 rounded-md px-3 py-2 text-xs font-medium transition-colors"
                        :class="
                            form.episode_type === 'outpatient_consultation'
                                ? 'bg-card text-primary shadow-2xs'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                        @click="form.episode_type = 'outpatient_consultation'"
                    >
                        <Stethoscope class="size-3.5" />
                        Consulta Médica
                    </button>
                </div>

                <!-- Triaje Manchester solo para Emergencia -->
                <div
                    v-if="form.episode_type === 'emergency'"
                    class="space-y-1.5"
                >
                    <Label for="ep_triage_level">
                        Nivel de Triaje (Manchester / ESI) *
                    </Label>
                    <Select v-model="form.triage_level" name="triage_level">
                        <SelectTrigger id="ep_triage_level" class="w-full">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem
                                v-for="t in TRIAGE_LEVELS"
                                :key="t.value"
                                :value="t.value"
                            >
                                {{ t.label }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                    <InputError :message="form.errors.triage_level" />
                </div>

                <div class="space-y-1.5">
                    <Label for="ep_chief_complaint">
                        Motivo principal / Cuadro de ingreso *
                    </Label>
                    <Input
                        id="ep_chief_complaint"
                        v-model="form.chief_complaint"
                        name="chief_complaint"
                        placeholder="Ej. Dolor abdominal en fosa ilíaca derecha o control hipertensivo"
                    />
                    <InputError :message="form.errors.chief_complaint" />
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <div class="space-y-1.5">
                        <Label for="ep_ambulatory">Sucursal / Sede</Label>
                        <Select
                            v-model="form.ambulatory_id"
                            name="ambulatory_id"
                        >
                            <SelectTrigger id="ep_ambulatory" class="w-full">
                                <SelectValue placeholder="Sede" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="none">Sin sede</SelectItem>
                                <SelectItem
                                    v-for="amb in catalogs.ambulatories"
                                    :key="amb.id"
                                    :value="String(amb.id)"
                                >
                                    {{ amb.name }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>

                    <div class="space-y-1.5">
                        <Label for="ep_specialty">Especialidad</Label>
                        <Select
                            v-model="form.medical_specialty_id"
                            name="medical_specialty_id"
                        >
                            <SelectTrigger id="ep_specialty" class="w-full">
                                <SelectValue placeholder="Especialidad" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="none">General</SelectItem>
                                <SelectItem
                                    v-for="spec in catalogs.specialties"
                                    :key="spec.id"
                                    :value="String(spec.id)"
                                >
                                    {{ spec.name }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>

                    <div class="space-y-1.5">
                        <Label for="ep_doctor">Médico tratante</Label>
                        <Select
                            v-model="form.attending_doctor_id"
                            name="attending_doctor_id"
                        >
                            <SelectTrigger id="ep_doctor" class="w-full">
                                <SelectValue placeholder="Médico" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="none">Por asignar</SelectItem>
                                <SelectItem
                                    v-for="doc in catalogs.doctors"
                                    :key="doc.id"
                                    :value="String(doc.id)"
                                >
                                    {{ doc.name }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                </div>

                <!-- CIE-11 -->
                <Icd11Combobox
                    v-model:code="form.primary_diagnosis_code"
                    v-model:name="form.primary_diagnosis_name"
                    code-input-id="ep_dx_code"
                    name-input-id="ep_dx_name"
                    code-input-name="primary_diagnosis_code"
                    name-input-name="primary_diagnosis_name"
                    code-label="Código CIE-11"
                    name-label="Diagnóstico presuntivo"
                />

                <!-- Signos vitales de ingreso -->
                <div class="space-y-2 rounded-xl border border-border bg-muted/20 p-3">
                    <p
                        class="text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                    >
                        Signos vitales de apertura
                    </p>
                    <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-3">
                        <div class="space-y-1">
                            <Label for="ep_v_bp" class="text-[11px]">PA (mmHg)</Label>
                            <Input
                                id="ep_v_bp"
                                v-model="form.vitals.blood_pressure"
                                name="vitals_blood_pressure"
                                placeholder="120/80"
                                class="h-8 text-xs tabular-nums"
                            />
                        </div>
                        <div class="space-y-1">
                            <Label for="ep_v_hr" class="text-[11px]">FC (lpm)</Label>
                            <Input
                                id="ep_v_hr"
                                v-model="form.vitals.heart_rate"
                                name="vitals_heart_rate"
                                type="number"
                                placeholder="78"
                                class="h-8 text-xs tabular-nums"
                            />
                        </div>
                        <div class="space-y-1">
                            <Label for="ep_v_rr" class="text-[11px]">FR (rpm)</Label>
                            <Input
                                id="ep_v_rr"
                                v-model="form.vitals.resp_rate"
                                name="vitals_resp_rate"
                                type="number"
                                placeholder="16"
                                class="h-8 text-xs tabular-nums"
                            />
                        </div>
                        <div class="space-y-1">
                            <Label for="ep_v_temp" class="text-[11px]">Temp (°C)</Label>
                            <Input
                                id="ep_v_temp"
                                v-model="form.vitals.temperature"
                                name="vitals_temperature"
                                type="number"
                                step="0.1"
                                placeholder="36.8"
                                class="h-8 text-xs tabular-nums"
                            />
                        </div>
                        <div class="space-y-1">
                            <Label for="ep_v_spo2" class="text-[11px]">SpO2 (%)</Label>
                            <Input
                                id="ep_v_spo2"
                                v-model="form.vitals.spo2"
                                name="vitals_spo2"
                                type="number"
                                placeholder="98"
                                class="h-8 text-xs tabular-nums"
                            />
                        </div>
                        <div class="space-y-1">
                            <Label for="ep_v_wt" class="text-[11px]">Peso (kg)</Label>
                            <Input
                                id="ep_v_wt"
                                v-model="form.vitals.weight_kg"
                                name="vitals_weight_kg"
                                type="number"
                                step="0.1"
                                placeholder="70"
                                class="h-8 text-xs tabular-nums"
                            />
                        </div>
                    </div>
                </div>

                <!-- Nota SOAP inicial -->
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div class="space-y-1.5">
                        <Label for="ep_subjective">Subjetivo (S)</Label>
                        <RichTextEditor
                            id="ep_subjective"
                            name="subjective"
                            v-model="form.subjective"
                            compact
                            min-height="76px"
                            placeholder="Síntomas referidos..."
                        />
                    </div>
                    <div class="space-y-1.5">
                        <Label for="ep_objective">Objetivo (O)</Label>
                        <RichTextEditor
                            id="ep_objective"
                            name="objective"
                            v-model="form.objective"
                            compact
                            min-height="76px"
                            placeholder="Examen físico inicial..."
                        />
                    </div>
                    <div class="space-y-1.5">
                        <Label for="ep_assessment">Evaluación (A)</Label>
                        <RichTextEditor
                            id="ep_assessment"
                            name="assessment"
                            v-model="form.assessment"
                            compact
                            min-height="76px"
                            placeholder="Impresión diagnóstica..."
                        />
                    </div>
                    <div class="space-y-1.5">
                        <Label for="ep_plan">Plan / Conducta (P)</Label>
                        <RichTextEditor
                            id="ep_plan"
                            name="plan"
                            v-model="form.plan"
                            compact
                            min-height="76px"
                            placeholder="Tratamiento, estudios, interconsultas..."
                        />
                    </div>
                </div>
            </form>

            <SheetFooter class="crud-sheet-footer">
                <SheetClose as-child>
                    <Button type="button" variant="outline">Cancelar</Button>
                </SheetClose>
                <Button
                    type="submit"
                    form="new-episode-form"
                    :disabled="form.processing"
                >
                    {{ form.processing ? 'Guardando...' : 'Abrir Episodio' }}
                </Button>
            </SheetFooter>
        </SheetContent>
    </Sheet>
</template>
