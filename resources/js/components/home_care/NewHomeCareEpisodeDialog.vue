<script setup lang="ts">
import { Plus } from '@lucide/vue';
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
import { RichTextEditor } from '@/components/ui/rich-text';
import { isRichTextEmpty } from '@/lib/richText';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { HOME_CARE_STAGES } from '@/data/homeCareMock';
import type { HomeCareStage } from '@/types/home_care';

const props = defineProps<{
    open: boolean;
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
    create: [
        payload: {
            stage: HomeCareStage;
            patientName: string;
            documentId: string;
            age: number;
            gender: 'Masculino' | 'Femenino';
            address: string;
            parish: string;
            caregiverName: string;
            caregiverPhone: string;
            chiefComplaint: string;
            allergiesText: string;
            systolicBp: number;
            diastolicBp: number;
            heartRate: number;
            respiratoryRate: number;
            spo2: number;
            temperature: number;
        },
    ];
}>();

const form = reactive({
    stage: 'intake' as HomeCareStage,
    patientName: '',
    documentId: '',
    age: 54,
    gender: 'Femenino' as 'Masculino' | 'Femenino',
    address: '',
    parish: 'Chacao, Miranda',
    caregiverName: '',
    caregiverPhone: '',
    chiefComplaint: '',
    allergiesText: '',
    systolicBp: 126,
    diastolicBp: 80,
    heartRate: 82,
    respiratoryRate: 18,
    spo2: 97,
    temperature: 36.8,
});

watch(
    () => props.open,
    (isOpen) => {
        if (isOpen) {
            form.stage = 'intake';
            form.patientName = '';
            form.documentId = '';
            form.age = 54;
            form.gender = 'Femenino';
            form.address = '';
            form.parish = 'Chacao, Miranda';
            form.caregiverName = '';
            form.caregiverPhone = '';
            form.chiefComplaint = '';
            form.allergiesText = '';
            form.systolicBp = 126;
            form.diastolicBp = 80;
            form.heartRate = 82;
            form.respiratoryRate = 18;
            form.spo2 = 97;
            form.temperature = 36.8;
        }
    },
);

function handleSubmit(): void {
    if (!form.patientName.trim() || isRichTextEmpty(form.chiefComplaint)) {
        return;
    }

    emit('create', {
        stage: form.stage,
        patientName: form.patientName.trim(),
        documentId: form.documentId.trim() || 'V-00.000.000',
        age: Number(form.age) || 40,
        gender: form.gender,
        address: form.address.trim() || 'Dirección por confirmar',
        parish: form.parish.trim() || 'Chacao, Miranda',
        caregiverName: form.caregiverName.trim() || 'Paciente autónomo',
        caregiverPhone: form.caregiverPhone.trim() || '+58 412-000-0000',
        chiefComplaint: form.chiefComplaint.trim(),
        allergiesText: form.allergiesText.trim(),
        systolicBp: Number(form.systolicBp) || 120,
        diastolicBp: Number(form.diastolicBp) || 80,
        heartRate: Number(form.heartRate) || 78,
        respiratoryRate: Number(form.respiratoryRate) || 16,
        spo2: Number(form.spo2) || 98,
        temperature: Number(form.temperature) || 36.6,
    });
    emit('update:open', false);
}
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-[580px]">
            <DialogHeader class="border-b border-border pb-4">
                <DialogTitle class="text-base font-semibold text-foreground">
                    Nuevo episodio domiciliario
                </DialogTitle>
                <DialogDescription class="text-xs text-muted-foreground">
                    Registra el ingreso a seguimiento domiciliario vía chat; el
                    score NEWS2 se calcula automáticamente.
                </DialogDescription>
            </DialogHeader>

            <form class="space-y-4 py-1" @submit.prevent="handleSubmit">
                <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                    <div class="space-y-1.5">
                        <Label for="hc-new-name">Nombre del paciente *</Label>
                        <Input
                            id="hc-new-name"
                            name="patient_name"
                            v-model="form.patientName"
                            required
                            placeholder="Ej. Luis Fernando Rojas"
                        />
                    </div>

                    <div class="space-y-1.5">
                        <Label for="hc-new-dni">Cédula / Documento</Label>
                        <Input
                            id="hc-new-dni"
                            name="document_id"
                            v-model="form.documentId"
                            placeholder="Ej. V-12.345.678"
                        />
                    </div>

                    <div class="space-y-1.5">
                        <Label for="hc-new-age">Edad (años)</Label>
                        <Input
                            id="hc-new-age"
                            name="age"
                            v-model.number="form.age"
                            type="number"
                            min="0"
                            max="120"
                        />
                    </div>

                    <div class="space-y-1.5">
                        <Label for="hc-new-stage">Columna inicial</Label>
                        <Select v-model="form.stage">
                            <SelectTrigger id="hc-new-stage" class="w-full">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="stage in HOME_CARE_STAGES"
                                    :key="stage.key"
                                    :value="stage.key"
                                >
                                    {{ stage.title }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                    <div class="space-y-1.5">
                        <Label for="hc-new-address">Dirección domiciliaria</Label>
                        <Input
                            id="hc-new-address"
                            name="address"
                            v-model="form.address"
                            placeholder="Av., edificio y apartamento"
                        />
                    </div>

                    <div class="space-y-1.5">
                        <Label for="hc-new-parish">Parroquia / Municipio</Label>
                        <Input
                            id="hc-new-parish"
                            name="parish"
                            v-model="form.parish"
                            placeholder="Ej. Chacao, Miranda"
                        />
                    </div>

                    <div class="space-y-1.5">
                        <Label for="hc-new-caregiver">Cuidador / Contacto</Label>
                        <Input
                            id="hc-new-caregiver"
                            name="caregiver_name"
                            v-model="form.caregiverName"
                            placeholder="Ej. Marta Rojas (Hija)"
                        />
                    </div>

                    <div class="space-y-1.5">
                        <Label for="hc-new-phone">Teléfono de contacto</Label>
                        <Input
                            id="hc-new-phone"
                            name="caregiver_phone"
                            v-model="form.caregiverPhone"
                            placeholder="+58 414-000-0000"
                        />
                    </div>
                </div>

                <div class="space-y-1.5">
                    <Label for="hc-new-complaint">
                        Motivo de atención domiciliaria *
                    </Label>
                    <RichTextEditor
                        id="hc-new-complaint"
                        name="chief_complaint"
                        v-model="form.chiefComplaint"
                        compact
                        min-height="74px"
                        required
                        placeholder="Describe los síntomas reportados o el objetivo del seguimiento en casa..."
                    />
                </div>

                <div class="space-y-1.5">
                    <Label for="hc-new-allergies">
                        Alergias conocidas (separadas por coma)
                    </Label>
                    <Input
                        id="hc-new-allergies"
                        name="allergies"
                        v-model="form.allergiesText"
                        placeholder="Ej. Penicilina, AINEs (dejar vacío si no refiere)"
                    />
                </div>

                <!-- Signos vitales iniciales para cálculo NEWS2 -->
                <div class="space-y-2 rounded-lg border border-border bg-muted/30 p-3.5">
                    <p class="text-xs font-semibold text-foreground">
                        Signos vitales iniciales (cálculo NEWS2)
                    </p>
                    <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-3">
                        <div class="space-y-1">
                            <Label for="hc-new-spo2" class="text-[11px]">
                                SpO2 (%)
                            </Label>
                            <Input
                                id="hc-new-spo2"
                                name="spo2"
                                v-model.number="form.spo2"
                                type="number"
                                class="h-8 bg-background text-xs tabular-nums"
                            />
                        </div>
                        <div class="space-y-1">
                            <Label for="hc-new-sbp" class="text-[11px]">
                                TA Sistólica
                            </Label>
                            <Input
                                id="hc-new-sbp"
                                name="systolic_bp"
                                v-model.number="form.systolicBp"
                                type="number"
                                class="h-8 bg-background text-xs tabular-nums"
                            />
                        </div>
                        <div class="space-y-1">
                            <Label for="hc-new-dbp" class="text-[11px]">
                                TA Diastólica
                            </Label>
                            <Input
                                id="hc-new-dbp"
                                name="diastolic_bp"
                                v-model.number="form.diastolicBp"
                                type="number"
                                class="h-8 bg-background text-xs tabular-nums"
                            />
                        </div>
                        <div class="space-y-1">
                            <Label for="hc-new-hr" class="text-[11px]">
                                FC (lpm)
                            </Label>
                            <Input
                                id="hc-new-hr"
                                name="heart_rate"
                                v-model.number="form.heartRate"
                                type="number"
                                class="h-8 bg-background text-xs tabular-nums"
                            />
                        </div>
                        <div class="space-y-1">
                            <Label for="hc-new-rr" class="text-[11px]">
                                FR (rpm)
                            </Label>
                            <Input
                                id="hc-new-rr"
                                name="respiratory_rate"
                                v-model.number="form.respiratoryRate"
                                type="number"
                                class="h-8 bg-background text-xs tabular-nums"
                            />
                        </div>
                        <div class="space-y-1">
                            <Label for="hc-new-temp" class="text-[11px]">
                                Temp (°C)
                            </Label>
                            <Input
                                id="hc-new-temp"
                                name="temperature"
                                v-model.number="form.temperature"
                                type="number"
                                step="0.1"
                                class="h-8 bg-background text-xs tabular-nums"
                            />
                        </div>
                    </div>
                </div>

                <DialogFooter class="border-t border-border pt-4">
                    <DialogClose as-child>
                        <Button type="button" variant="outline">
                            Cancelar
                        </Button>
                    </DialogClose>
                    <Button type="submit" class="gap-1.5">
                        <Plus class="size-4" />
                        Crear episodio
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
