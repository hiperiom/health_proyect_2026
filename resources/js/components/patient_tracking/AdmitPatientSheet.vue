<script setup lang="ts">
import { reactive, watch } from 'vue';
import { Button } from '@/components/ui/button';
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
    PatientGender,
    RiskLevel,
    TrackedPatient,
} from '@/types/patient_tracking';

const props = defineProps<{
    open: boolean;
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
    admit: [patient: Omit<TrackedPatient, 'id'>];
}>();

const form = reactive<{
    lastName: string;
    firstName: string;
    documentId: string;
    age: string;
    gender: PatientGender;
    locationCode: string;
    serviceArea: string;
    riskLevel: RiskLevel;
    isVip: boolean;
    phone: string;
    insurer: string;
    chiefComplaint: string;
}>({
    lastName: '',
    firstName: '',
    documentId: '',
    age: '',
    gender: 'M',
    locationCode: 'EA | CUB. 7',
    serviceArea: 'Emergencia Adultos',
    riskLevel: 'low',
    isVip: false,
    phone: '',
    insurer: 'Particular',
    chiefComplaint: '',
});

watch(
    () => props.open,
    (isOpen) => {
        if (isOpen) {
            form.lastName = '';
            form.firstName = '';
            form.documentId = '';
            form.age = '';
            form.gender = 'M';
            form.locationCode = 'EA | CUB. 7';
            form.serviceArea = 'Emergencia Adultos';
            form.riskLevel = 'low';
            form.isVip = false;
            form.phone = '';
            form.insurer = 'Particular';
            form.chiefComplaint = '';
        }
    },
);

function submit(): void {
    const last = form.lastName.trim();
    const first = form.firstName.trim();
    if (!last || !first || !form.documentId.trim()) {
        return;
    }

    const parsedAge = Math.max(0, Math.min(120, Number(form.age) || 30));

    emit('admit', {
        fullName: `${last}, ${first}`,
        documentId: form.documentId.trim().toUpperCase(),
        age: parsedAge,
        gender: form.gender,
        locationCode: form.locationCode.trim().toUpperCase() || 'EA | CUB. 1',
        serviceArea: form.serviceArea.trim() || 'Emergencia Adultos',
        elapsedLabel: '0 H, 05 M',
        elapsedMinutes: 5,
        riskLevel: form.riskLevel,
        isVip: form.isVip,
        status: 'admitted',
        hasWhatsapp: form.phone.trim() !== '',
        phone: form.phone.trim() || null,
        insurer: form.insurer.trim() || 'Particular',
        admissionType: 'Ingreso directo',
        attendingDoctor: 'Médico de guardia',
        admissionDate: 'Hace un momento',
        chiefComplaint: isRichTextEmpty(form.chiefComplaint)
            ? 'Evaluación médica inicial.'
            : form.chiefComplaint.trim(),
        diagnosis: 'En evaluación diagnóstica',
        vitals: {
            bp: '120/80 mmHg',
            hr: '76 lpm',
            temp: '36.6 °C',
            spo2: '98%',
        },
        indicators: {
            info: 'done',
            history: 'empty',
            studies: 'empty',
            tasks: 'pending',
        },
        pastEpisodes: [],
        pendingTasks: ['Completar evaluación clínica inicial'],
        studiesList: [],
        notes: 'Ingreso registrado desde tablero de seguimiento.',
    });

    emit('update:open', false);
}
</script>

<template>
    <Sheet :open="open" @update:open="(val) => emit('update:open', val)">
        <SheetContent class="overflow-y-auto sm:max-w-lg">
            <SheetHeader>
                <SheetTitle>Ingresar paciente</SheetTitle>
                <SheetDescription>
                    Registra un nuevo ingreso en el tablero de seguimiento en
                    tiempo real (vista previa frontend).
                </SheetDescription>
            </SheetHeader>

            <form class="space-y-4 px-4 pt-4" @submit.prevent="submit">
                <div class="grid gap-3 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="admit-last-name">
                            Apellidos <span class="text-destructive">*</span>
                        </Label>
                        <Input
                            id="admit-last-name"
                            name="last_name"
                            v-model="form.lastName"
                            placeholder="Ej. Morales"
                            required
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="admit-first-name">
                            Nombres <span class="text-destructive">*</span>
                        </Label>
                        <Input
                            id="admit-first-name"
                            name="first_name"
                            v-model="form.firstName"
                            placeholder="Ej. Valentina"
                            required
                        />
                    </div>
                </div>

                <div class="grid gap-3 sm:grid-cols-3">
                    <div class="grid gap-2">
                        <Label for="admit-dni">
                            Documento <span class="text-destructive">*</span>
                        </Label>
                        <Input
                            id="admit-dni"
                            name="document_id"
                            v-model="form.documentId"
                            placeholder="V-20.123.456"
                            required
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="admit-age">Edad</Label>
                        <Input
                            id="admit-age"
                            name="age"
                            type="number"
                            min="0"
                            max="120"
                            v-model="form.age"
                            placeholder="32"
                            required
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="admit-gender">Género</Label>
                        <Select v-model="form.gender">
                            <SelectTrigger id="admit-gender" class="w-full">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="M">Masculino (M)</SelectItem>
                                <SelectItem value="F">Femenino (F)</SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                </div>

                <div class="grid gap-3 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="admit-location">Ubicación / Cama</Label>
                        <Input
                            id="admit-location"
                            name="location_code"
                            v-model="form.locationCode"
                            placeholder="EA | CUB. 7"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="admit-area">Área de servicio</Label>
                        <Select v-model="form.serviceArea">
                            <SelectTrigger id="admit-area" class="w-full">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="Emergencia Adultos">
                                    Emergencia Adultos
                                </SelectItem>
                                <SelectItem value="Emergencia Pediátrica">
                                    Emergencia Pediátrica
                                </SelectItem>
                                <SelectItem value="Hospitalización Piso 2">
                                    Hospitalización Piso 2
                                </SelectItem>
                                <SelectItem value="Hospitalización Piso 3">
                                    Hospitalización Piso 3
                                </SelectItem>
                                <SelectItem value="Unidad de Cuidados Intensivos">
                                    Unidad de Cuidados Intensivos
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                </div>

                <div class="grid gap-3 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="admit-risk">Nivel de riesgo</Label>
                        <Select v-model="form.riskLevel">
                            <SelectTrigger id="admit-risk" class="w-full">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="low">Bajo</SelectItem>
                                <SelectItem value="medium">Medio</SelectItem>
                                <SelectItem value="high">Alto</SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                    <div class="grid gap-2">
                        <Label for="admit-phone">WhatsApp / Teléfono</Label>
                        <Input
                            id="admit-phone"
                            name="phone"
                            v-model="form.phone"
                            placeholder="+58 414-0000000"
                        />
                    </div>
                </div>

                <div
                    class="flex items-center justify-between rounded-lg border border-border bg-muted/25 px-3.5 py-2.5"
                >
                    <div>
                        <Label for="admit-vip">Paciente VIP</Label>
                        <p class="text-xs text-muted-foreground">
                            Destaca al paciente con insignia VIP y lo contabiliza
                            en la tarjeta superior.
                        </p>
                    </div>
                    <button
                        id="admit-vip"
                        type="button"
                        role="switch"
                        :aria-checked="form.isVip"
                        aria-label="Marcar paciente como VIP"
                        class="status-switch"
                        :class="
                            form.isVip
                                ? 'bg-primary'
                                : 'bg-muted-foreground/30'
                        "
                        @click="form.isVip = !form.isVip"
                    >
                        <span
                            class="status-switch-thumb"
                            :class="
                                form.isVip
                                    ? 'translate-x-4'
                                    : 'translate-x-0.5'
                            "
                        />
                    </button>
                </div>

                <div class="grid gap-2">
                    <Label for="admit-complaint">Motivo de ingreso</Label>
                    <RichTextEditor
                        id="admit-complaint"
                        name="chief_complaint"
                        v-model="form.chiefComplaint"
                        compact
                        min-height="76px"
                        placeholder="Describe brevemente el motivo de ingreso..."
                    />
                </div>

                <SheetFooter class="crud-sheet-footer">
                    <SheetClose as-child>
                        <Button type="button" variant="outline">
                            Cancelar
                        </Button>
                    </SheetClose>
                    <Button type="submit">Ingresar paciente</Button>
                </SheetFooter>
            </form>
        </SheetContent>
    </Sheet>
</template>
