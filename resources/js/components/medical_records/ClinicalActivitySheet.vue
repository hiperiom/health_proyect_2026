<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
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
    ClinicalActivityTypeValue,
    ClinicalEpisodeItem,
    LabFlagValue,
    MedicalRecordCatalogs,
} from '@/types/medical_records';

const props = defineProps<{
    open: boolean;
    recordId: number;
    episodes: ClinicalEpisodeItem[];
    catalogs: MedicalRecordCatalogs;
    initialActivityType?: Exclude<
        ClinicalActivityTypeValue,
        'specialist_referral'
    >;
    initialEpisodeId?: number | null;
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
}>();

const form = useForm({
    activity_type: 'planned_consultation' as Exclude<
        ClinicalActivityTypeValue,
        'specialist_referral'
    >,
    clinical_episode_id: 'none',
    title: '',
    medical_specialty_id: 'none',
    doctor_id: 'none',
    ambulatory_id: 'none',
    subjective: '',
    objective: '',
    assessment: '',
    plan: '',
    diagnosis_code: '',
    diagnosis_name: '',
    lab_test_name: '',
    lab_result_summary: '',
    lab_reference_range: '',
    lab_flag: 'normal' as LabFlagValue,
    vitals: {
        blood_pressure: '',
        heart_rate: '',
        resp_rate: '',
        temperature: '',
        spo2: '',
    },
});

watch(
    () =>
        [
            props.open,
            props.initialActivityType,
            props.initialEpisodeId,
        ] as const,
    ([isOpen, type, epId]) => {
        if (isOpen) {
            form.reset();
            form.clearErrors();
            form.activity_type = type ?? 'planned_consultation';
            form.clinical_episode_id = epId ? String(epId) : 'none';
        }
    },
);

function submit(): void {
    form.transform((data) => ({
        ...data,
        clinical_episode_id:
            data.clinical_episode_id !== 'none'
                ? Number(data.clinical_episode_id)
                : null,
        medical_specialty_id:
            data.medical_specialty_id !== 'none'
                ? Number(data.medical_specialty_id)
                : null,
        doctor_id: data.doctor_id !== 'none' ? Number(data.doctor_id) : null,
        ambulatory_id:
            data.ambulatory_id !== 'none' ? Number(data.ambulatory_id) : null,
    })).post(`/medical-records/${props.recordId}/activities`, {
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
                    Registrar Actividad Clínica
                </SheetTitle>
                <SheetDescription class="text-xs text-muted-foreground">
                    Consulta planificada, seguimiento de episodio, atención de
                    emergencia o resultado de laboratorio.
                </SheetDescription>
            </SheetHeader>

            <form
                id="new-activity-form"
                class="flex-1 space-y-4 overflow-y-auto px-1 py-4"
                @submit.prevent="submit"
            >
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div class="space-y-1.5">
                        <Label for="act_type">Tipo de actividad *</Label>
                        <Select
                            v-model="form.activity_type"
                            name="activity_type"
                        >
                            <SelectTrigger id="act_type" class="w-full">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="planned_consultation">
                                    Consulta Médica Planificada
                                </SelectItem>
                                <SelectItem value="episode_followup">
                                    Seguimiento de Episodio
                                </SelectItem>
                                <SelectItem value="emergency_attention">
                                    Atención / Evolución de Emergencia
                                </SelectItem>
                                <SelectItem value="lab_exam">
                                    Examen de Laboratorio
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>

                    <div class="space-y-1.5">
                        <Label for="act_episode">Episodio vinculado</Label>
                        <Select
                            v-model="form.clinical_episode_id"
                            name="clinical_episode_id"
                        >
                            <SelectTrigger id="act_episode" class="w-full">
                                <SelectValue placeholder="Opcional" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="none">
                                    Actividad independiente
                                </SelectItem>
                                <SelectItem
                                    v-for="ep in episodes"
                                    :key="ep.id"
                                    :value="String(ep.id)"
                                >
                                    {{ ep.episode_code }} ·
                                    {{ ep.episode_type_label }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                </div>

                <div class="space-y-1.5">
                    <Label for="act_title">Título / Descripción breve *</Label>
                    <Input
                        id="act_title"
                        v-model="form.title"
                        name="title"
                        placeholder="Ej. Control evolutivo post-tratamiento o Hematología completa"
                    />
                    <InputError :message="form.errors.title" />
                </div>

                <!-- Campos específicos de Examen de Laboratorio -->
                <div
                    v-if="form.activity_type === 'lab_exam'"
                    class="space-y-3 rounded-xl border border-primary/25 bg-primary/5 p-3.5"
                >
                    <p
                        class="text-xs font-semibold tracking-wide text-primary uppercase"
                    >
                        Resultados de Laboratorio / Diagnóstico
                    </p>
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div class="space-y-1.5">
                            <Label for="act_lab_name">
                                Nombre del estudio *
                            </Label>
                            <Input
                                id="act_lab_name"
                                v-model="form.lab_test_name"
                                name="lab_test_name"
                                placeholder="Ej. Hematología completa / HbA1c"
                            />
                            <InputError :message="form.errors.lab_test_name" />
                        </div>
                        <div class="space-y-1.5">
                            <Label for="act_lab_flag">Bandera clínica</Label>
                            <Select v-model="form.lab_flag" name="lab_flag">
                                <SelectTrigger id="act_lab_flag" class="w-full">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="normal">
                                        Normal
                                    </SelectItem>
                                    <SelectItem value="abnormal">
                                        Alterado
                                    </SelectItem>
                                    <SelectItem value="critical">
                                        Crítico
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                    </div>
                    <div class="space-y-1.5">
                        <Label for="act_lab_result">
                            Resultado / Hallazgos *
                        </Label>
                        <RichTextEditor
                            id="act_lab_result"
                            name="lab_result_summary"
                            v-model="form.lab_result_summary"
                            compact
                            min-height="80px"
                            :invalid="Boolean(form.errors.lab_result_summary)"
                            placeholder="Ej. Hb 13.4 g/dL · Leucocitos 7.200/µL · Plaquetas 245.000/µL"
                        />
                        <InputError :message="form.errors.lab_result_summary" />
                    </div>
                    <div class="space-y-1.5">
                        <Label for="act_lab_ref">Valores de referencia</Label>
                        <Input
                            id="act_lab_ref"
                            v-model="form.lab_reference_range"
                            name="lab_reference_range"
                            placeholder="Ej. Hb 12.0–15.5 g/dL · Glucosa 70–100 mg/dL"
                        />
                    </div>
                </div>

                <!-- Campos clínicos SOAP + Vitales para consultas / seguimientos / emergencias -->
                <template v-else>
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                        <div class="space-y-1.5">
                            <Label for="act_spec">Especialidad</Label>
                            <Select
                                v-model="form.medical_specialty_id"
                                name="medical_specialty_id"
                            >
                                <SelectTrigger id="act_spec" class="w-full">
                                    <SelectValue placeholder="Especialidad" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="none">General</SelectItem>
                                    <SelectItem
                                        v-for="s in catalogs.specialties"
                                        :key="s.id"
                                        :value="String(s.id)"
                                    >
                                        {{ s.name }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                        <div class="space-y-1.5">
                            <Label for="act_doc">Médico</Label>
                            <Select v-model="form.doctor_id" name="doctor_id">
                                <SelectTrigger id="act_doc" class="w-full">
                                    <SelectValue placeholder="Médico" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="none">
                                        Sin asignar
                                    </SelectItem>
                                    <SelectItem
                                        v-for="d in catalogs.doctors"
                                        :key="d.id"
                                        :value="String(d.id)"
                                    >
                                        {{ d.name }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                        <div class="space-y-1.5">
                            <Label for="act_amb">Sucursal</Label>
                            <Select
                                v-model="form.ambulatory_id"
                                name="ambulatory_id"
                            >
                                <SelectTrigger id="act_amb" class="w-full">
                                    <SelectValue placeholder="Sede" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="none">Sin sede</SelectItem>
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
                    </div>

                    <div
                        class="grid grid-cols-2 gap-2.5 rounded-xl border border-border bg-muted/20 p-3 sm:grid-cols-5"
                    >
                        <div class="space-y-1">
                            <Label for="act_v_bp" class="text-[11px]">PA</Label>
                            <Input
                                id="act_v_bp"
                                v-model="form.vitals.blood_pressure"
                                name="act_v_bp"
                                placeholder="120/80"
                                class="h-8 text-xs tabular-nums"
                            />
                        </div>
                        <div class="space-y-1">
                            <Label for="act_v_hr" class="text-[11px]">FC</Label>
                            <Input
                                id="act_v_hr"
                                v-model="form.vitals.heart_rate"
                                name="act_v_hr"
                                type="number"
                                placeholder="76"
                                class="h-8 text-xs tabular-nums"
                            />
                        </div>
                        <div class="space-y-1">
                            <Label for="act_v_rr" class="text-[11px]">FR</Label>
                            <Input
                                id="act_v_rr"
                                v-model="form.vitals.resp_rate"
                                name="act_v_rr"
                                type="number"
                                placeholder="16"
                                class="h-8 text-xs tabular-nums"
                            />
                        </div>
                        <div class="space-y-1">
                            <Label for="act_v_temp" class="text-[11px]">T°</Label>
                            <Input
                                id="act_v_temp"
                                v-model="form.vitals.temperature"
                                name="act_v_temp"
                                type="number"
                                step="0.1"
                                placeholder="36.6"
                                class="h-8 text-xs tabular-nums"
                            />
                        </div>
                        <div class="space-y-1">
                            <Label for="act_v_spo2" class="text-[11px]">SpO2</Label>
                            <Input
                                id="act_v_spo2"
                                v-model="form.vitals.spo2"
                                name="act_v_spo2"
                                type="number"
                                placeholder="98"
                                class="h-8 text-xs tabular-nums"
                            />
                        </div>
                    </div>

                    <Icd11Combobox
                        v-model:code="form.diagnosis_code"
                        v-model:name="form.diagnosis_name"
                        code-input-id="act_dx_code"
                        name-input-id="act_dx_name"
                        code-input-name="diagnosis_code"
                        name-input-name="diagnosis_name"
                        code-label="CIE-11"
                        name-label="Diagnóstico"
                    />

                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div class="space-y-1.5">
                            <Label for="act_s">Subjetivo (S)</Label>
                            <RichTextEditor
                                id="act_s"
                                name="subjective"
                                v-model="form.subjective"
                                compact
                                min-height="76px"
                                placeholder="Síntomas referidos..."
                            />
                        </div>
                        <div class="space-y-1.5">
                            <Label for="act_o">Objetivo (O)</Label>
                            <RichTextEditor
                                id="act_o"
                                name="objective"
                                v-model="form.objective"
                                compact
                                min-height="76px"
                                placeholder="Hallazgos al examen físico..."
                            />
                        </div>
                        <div class="space-y-1.5">
                            <Label for="act_a">Evaluación (A)</Label>
                            <RichTextEditor
                                id="act_a"
                                name="assessment"
                                v-model="form.assessment"
                                compact
                                min-height="76px"
                                placeholder="Impresión o análisis clínico..."
                            />
                        </div>
                        <div class="space-y-1.5">
                            <Label for="act_p">Plan / Indicaciones (P)</Label>
                            <RichTextEditor
                                id="act_p"
                                name="plan"
                                v-model="form.plan"
                                compact
                                min-height="76px"
                                placeholder="Plan terapéutico e indicaciones..."
                            />
                        </div>
                    </div>
                </template>
            </form>

            <SheetFooter class="crud-sheet-footer">
                <SheetClose as-child>
                    <Button type="button" variant="outline">Cancelar</Button>
                </SheetClose>
                <Button
                    type="submit"
                    form="new-activity-form"
                    :disabled="form.processing"
                >
                    {{
                        form.processing
                            ? 'Registrando...'
                            : 'Registrar Actividad'
                    }}
                </Button>
            </SheetFooter>
        </SheetContent>
    </Sheet>
</template>
