<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import {
    AlertTriangle,
    CheckCircle2,
    Plus,
    Search,
    ShieldCheck,
    UserPlus,
    X,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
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
import type { PatientLookupResponse } from '@/types/medical_records';

const props = defineProps<{
    open: boolean;
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
}>();

const BLOOD_TYPES = [
    'O+',
    'O-',
    'A+',
    'A-',
    'B+',
    'B-',
    'AB+',
    'AB-',
    'Desconocido',
] as const;

const lookupQuery = ref('');
const lookupLoading = ref(false);
const lookupChecked = ref(false);
const lookupResult = ref<PatientLookupResponse | null>(null);

const allergyDraft = ref('');
const medicationDraft = ref('');

const form = useForm({
    patient_mode: 'existing' as 'existing' | 'new',
    patient_user_id: null as number | null,
    first_name: '',
    last_name: '',
    email: '',
    nacionality: 'V',
    dni: '',
    birth_date: '',
    gender: 'F',
    phone_mobile: '',
    blood_type: 'O+',
    allergies: [] as string[],
    chronic_medications: [] as string[],
    medical_history: '',
    surgical_history: '',
    family_history: '',
    emergency_contact_name: '',
    emergency_contact_phone: '',
    emergency_contact_relationship: '',
});

watch(
    () => props.open,
    (isOpen) => {
        if (isOpen) {
            form.reset();
            form.clearErrors();
            lookupQuery.value = '';
            lookupResult.value = null;
            lookupChecked.value = false;
            allergyDraft.value = '';
            medicationDraft.value = '';
        }
    },
);

const currentYear = computed(() => new Date().getFullYear());

async function searchPatient(): Promise<void> {
    const q = lookupQuery.value.trim();
    if (!q) {
        return;
    }

    lookupLoading.value = true;
    lookupChecked.value = false;

    try {
        const response = await fetch(
            `/medical-records/lookup-patient?query=${encodeURIComponent(q)}`,
            {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            },
        );
        if (response.ok) {
            const data = (await response.json()) as PatientLookupResponse;
            lookupResult.value = data;
            lookupChecked.value = true;
            if (data.found && data.patient && !data.existingRecord) {
                form.patient_user_id = data.patient.id;
            } else {
                form.patient_user_id = null;
            }
        }
    } finally {
        lookupLoading.value = false;
    }
}

function addAllergy(): void {
    const val = allergyDraft.value.trim();
    if (val && !form.allergies.includes(val)) {
        form.allergies.push(val);
    }
    allergyDraft.value = '';
}

function removeAllergy(index: number): void {
    form.allergies.splice(index, 1);
}

function addMedication(): void {
    const val = medicationDraft.value.trim();
    if (val && !form.chronic_medications.includes(val)) {
        form.chronic_medications.push(val);
    }
    medicationDraft.value = '';
}

function removeMedication(index: number): void {
    form.chronic_medications.splice(index, 1);
}

function submit(): void {
    form.post('/medical-records', {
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
                    Abrir Nueva Historia Médica Electrónica
                </SheetTitle>
                <SheetDescription class="text-xs text-muted-foreground">
                    Se asignará automáticamente un identificador único MRN
                    verificado con dígito Luhn y UUID HL7 FHIR.
                </SheetDescription>
            </SheetHeader>

            <form
                id="new-medical-record-form"
                class="flex-1 space-y-5 overflow-y-auto px-1 py-4"
                @submit.prevent="submit"
            >
                <!-- Vista previa de estándar MRN -->
                <div
                    class="flex items-center justify-between gap-3 rounded-xl border border-primary/25 bg-primary/5 px-3.5 py-2.5"
                >
                    <div class="flex items-center gap-2.5">
                        <ShieldCheck class="size-4 shrink-0 text-primary" />
                        <div class="text-xs">
                            <p class="font-semibold text-foreground">
                                Identificador Único Internacional (ISO/TS 22220)
                            </p>
                            <p class="text-[11px] text-muted-foreground">
                                Formato autogenerado:
                                <span
                                    class="font-mono font-semibold text-primary tabular-nums"
                                >
                                    HCE-{{ currentYear }}-XXXXXX-C
                                </span>
                                · Dígito Luhn + UUID FHIR
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Selector de modo de vinculación -->
                <div class="space-y-2">
                    <p
                        class="text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                    >
                        1. Identificación del Paciente
                    </p>
                    <div
                        class="grid grid-cols-2 gap-2 rounded-lg border border-border bg-muted/40 p-1"
                    >
                        <button
                            type="button"
                            class="flex items-center justify-center gap-1.5 rounded-md px-3 py-2 text-xs font-medium transition-colors"
                            :class="
                                form.patient_mode === 'existing'
                                    ? 'bg-card text-foreground shadow-2xs'
                                    : 'text-muted-foreground hover:text-foreground'
                            "
                            @click="form.patient_mode = 'existing'"
                        >
                            <Search class="size-3.5" />
                            Paciente existente
                        </button>
                        <button
                            type="button"
                            class="flex items-center justify-center gap-1.5 rounded-md px-3 py-2 text-xs font-medium transition-colors"
                            :class="
                                form.patient_mode === 'new'
                                    ? 'bg-card text-foreground shadow-2xs'
                                    : 'text-muted-foreground hover:text-foreground'
                            "
                            @click="form.patient_mode = 'new'"
                        >
                            <UserPlus class="size-3.5" />
                            Registro rápido nuevo
                        </button>
                    </div>

                    <!-- Modo: Buscar paciente existente -->
                    <div
                        v-if="form.patient_mode === 'existing'"
                        class="space-y-2.5 pt-1"
                    >
                        <Label for="ehr_patient_lookup">
                            Buscar por correo electrónico o número de cédula
                        </Label>
                        <div class="flex gap-2">
                            <Input
                                id="ehr_patient_lookup"
                                v-model="lookupQuery"
                                name="ehr_patient_lookup"
                                type="text"
                                placeholder="Ej. 14700188 o paciente@correo.com"
                                @keydown.enter.prevent="searchPatient"
                            />
                            <Button
                                type="button"
                                variant="outline"
                                :disabled="lookupLoading || !lookupQuery.trim()"
                                @click="searchPatient"
                            >
                                {{ lookupLoading ? 'Buscando...' : 'Buscar' }}
                            </Button>
                        </div>

                        <div
                            v-if="
                                lookupChecked &&
                                lookupResult?.found &&
                                lookupResult.patient
                            "
                            class="rounded-xl border p-3 text-xs"
                            :class="
                                lookupResult.existingRecord
                                    ? 'border-amber-500/35 bg-amber-500/10'
                                    : 'border-primary/35 bg-primary/5'
                            "
                        >
                            <div
                                v-if="lookupResult.existingRecord"
                                class="space-y-2"
                            >
                                <p
                                    class="flex items-center gap-1.5 font-semibold text-amber-800 dark:text-amber-200"
                                >
                                    <AlertTriangle class="size-4 shrink-0" />
                                    Este paciente ya posee Historia Médica ({{
                                        lookupResult.existingRecord.mrn
                                    }})
                                </p>
                                <p class="text-muted-foreground">
                                    {{ lookupResult.patient.name }} ·
                                    {{ lookupResult.patient.email }}
                                </p>
                                <Button as-child size="sm" variant="outline">
                                    <Link
                                        :href="`/medical-records/${lookupResult.existingRecord.id}`"
                                    >
                                        Abrir historia existente
                                    </Link>
                                </Button>
                            </div>
                            <div v-else class="space-y-1">
                                <p
                                    class="flex items-center gap-1.5 font-semibold text-primary"
                                >
                                    <CheckCircle2 class="size-4 shrink-0" />
                                    Paciente encontrado y listo para apertura
                                </p>
                                <p class="font-medium text-foreground">
                                    {{ lookupResult.patient.name }}
                                    <span
                                        v-if="lookupResult.patient.dni"
                                        class="text-muted-foreground"
                                    >
                                        · {{ lookupResult.patient.dni }}
                                    </span>
                                </p>
                                <p class="text-muted-foreground">
                                    {{ lookupResult.patient.email }}
                                    <span v-if="lookupResult.patient.phone">
                                        · {{ lookupResult.patient.phone }}
                                    </span>
                                </p>
                            </div>
                        </div>

                        <div
                            v-else-if="lookupChecked && !lookupResult?.found"
                            class="rounded-xl border border-dashed border-border bg-muted/25 p-3 text-xs text-muted-foreground"
                        >
                            No se encontró ningún paciente con ese correo o
                            cédula. Puedes cambiar a
                            <button
                                type="button"
                                class="font-semibold text-primary hover:underline"
                                @click="form.patient_mode = 'new'"
                            >
                                Registro rápido nuevo
                            </button>
                            para crear su cuenta y abrir la historia en un solo
                            paso.
                        </div>

                        <InputError :message="form.errors.patient_user_id" />
                    </div>

                    <!-- Modo: Registro rápido de paciente nuevo -->
                    <div
                        v-else
                        class="grid grid-cols-1 gap-3 rounded-xl border border-border bg-muted/20 p-3.5 sm:grid-cols-2"
                    >
                        <div class="space-y-1.5">
                            <Label for="ehr_first_name">Nombres *</Label>
                            <Input
                                id="ehr_first_name"
                                v-model="form.first_name"
                                name="first_name"
                                placeholder="Ej. María Fernanda"
                            />
                            <InputError :message="form.errors.first_name" />
                        </div>
                        <div class="space-y-1.5">
                            <Label for="ehr_last_name">Apellidos *</Label>
                            <Input
                                id="ehr_last_name"
                                v-model="form.last_name"
                                name="last_name"
                                placeholder="Ej. Gómez Torres"
                            />
                            <InputError :message="form.errors.last_name" />
                        </div>
                        <div class="space-y-1.5">
                            <Label for="ehr_nacionality">Documento *</Label>
                            <div class="flex gap-2">
                                <Select
                                    v-model="form.nacionality"
                                    name="nacionality"
                                >
                                    <SelectTrigger
                                        id="ehr_nacionality"
                                        class="w-20"
                                        aria-label="Nacionalidad"
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="V">V</SelectItem>
                                        <SelectItem value="E">E</SelectItem>
                                    </SelectContent>
                                </Select>
                                <Input
                                    id="ehr_dni"
                                    v-model="form.dni"
                                    name="dni"
                                    placeholder="18542910"
                                    class="flex-1 tabular-nums"
                                />
                            </div>
                            <InputError :message="form.errors.dni" />
                        </div>
                        <div class="space-y-1.5">
                            <Label for="ehr_email">Correo electrónico *</Label>
                            <Input
                                id="ehr_email"
                                v-model="form.email"
                                name="email"
                                type="email"
                                placeholder="paciente@correo.com"
                            />
                            <InputError :message="form.errors.email" />
                        </div>
                        <div class="space-y-1.5">
                            <Label for="ehr_birth_date">
                                Fecha de nacimiento
                            </Label>
                            <Input
                                id="ehr_birth_date"
                                v-model="form.birth_date"
                                name="birth_date"
                                type="date"
                            />
                            <InputError :message="form.errors.birth_date" />
                        </div>
                        <div class="space-y-1.5">
                            <Label for="ehr_gender">Sexo biológico</Label>
                            <Select v-model="form.gender" name="gender">
                                <SelectTrigger
                                    id="ehr_gender"
                                    class="w-full"
                                    aria-label="Sexo biológico"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="F">Femenino</SelectItem>
                                    <SelectItem value="M">Masculino</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                        <div class="space-y-1.5 sm:col-span-2">
                            <Label for="ehr_phone_mobile">Teléfono móvil</Label>
                            <Input
                                id="ehr_phone_mobile"
                                v-model="form.phone_mobile"
                                name="phone_mobile"
                                placeholder="+58 414-0000000"
                            />
                        </div>
                    </div>
                </div>

                <!-- 2. Resumen Internacional del Paciente (IPS) -->
                <div class="space-y-3 border-t border-border pt-4">
                    <p
                        class="text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                    >
                        2. Resumen Clínico Inicial (IPS — ISO 27269)
                    </p>

                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div class="space-y-1.5">
                            <Label for="ehr_blood_type">Grupo Sanguíneo</Label>
                            <Select v-model="form.blood_type" name="blood_type">
                                <SelectTrigger
                                    id="ehr_blood_type"
                                    class="w-full"
                                    aria-label="Grupo sanguíneo"
                                >
                                    <SelectValue placeholder="Seleccionar" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem
                                        v-for="bt in BLOOD_TYPES"
                                        :key="bt"
                                        :value="bt"
                                    >
                                        {{ bt }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>

                        <div class="space-y-1.5">
                            <Label for="ehr_emergency_contact_name">
                                Contacto de emergencia
                            </Label>
                            <Input
                                id="ehr_emergency_contact_name"
                                v-model="form.emergency_contact_name"
                                name="emergency_contact_name"
                                placeholder="Nombre del familiar"
                            />
                        </div>

                        <div class="space-y-1.5">
                            <Label for="ehr_emergency_contact_phone">
                                Teléfono de emergencia
                            </Label>
                            <Input
                                id="ehr_emergency_contact_phone"
                                v-model="form.emergency_contact_phone"
                                name="emergency_contact_phone"
                                placeholder="+58 412-0000000"
                            />
                        </div>

                        <div class="space-y-1.5">
                            <Label for="ehr_emergency_contact_relationship">
                                Parentesco
                            </Label>
                            <Input
                                id="ehr_emergency_contact_relationship"
                                v-model="form.emergency_contact_relationship"
                                name="emergency_contact_relationship"
                                placeholder="Ej. Madre / Cónyuge"
                            />
                        </div>
                    </div>

                    <!-- Alergias -->
                    <div class="space-y-1.5">
                        <Label for="ehr_allergy_draft">
                            Alergias conocidas
                        </Label>
                        <div class="flex gap-2">
                            <Input
                                id="ehr_allergy_draft"
                                v-model="allergyDraft"
                                name="ehr_allergy_draft"
                                placeholder="Ej. Penicilina, AINEs, Látex..."
                                @keydown.enter.prevent="addAllergy"
                            />
                            <Button
                                type="button"
                                variant="outline"
                                size="icon"
                                aria-label="Agregar alergia"
                                @click="addAllergy"
                            >
                                <Plus class="size-4" />
                            </Button>
                        </div>
                        <div
                            v-if="form.allergies.length > 0"
                            class="flex flex-wrap gap-1.5 pt-1"
                        >
                            <span
                                v-for="(item, idx) in form.allergies"
                                :key="idx"
                                class="inline-flex items-center gap-1 rounded-full border border-destructive/30 bg-destructive/10 px-2.5 py-0.5 text-xs font-medium text-destructive"
                            >
                                {{ item }}
                                <button
                                    type="button"
                                    aria-label="Eliminar alergia"
                                    @click="removeAllergy(idx)"
                                >
                                    <X class="size-3" />
                                </button>
                            </span>
                        </div>
                    </div>

                    <!-- Medicación crónica -->
                    <div class="space-y-1.5">
                        <Label for="ehr_medication_draft">
                            Medicación crónica habitual
                        </Label>
                        <div class="flex gap-2">
                            <Input
                                id="ehr_medication_draft"
                                v-model="medicationDraft"
                                name="ehr_medication_draft"
                                placeholder="Ej. Losartán 50 mg cada 24h"
                                @keydown.enter.prevent="addMedication"
                            />
                            <Button
                                type="button"
                                variant="outline"
                                size="icon"
                                aria-label="Agregar medicación crónica"
                                @click="addMedication"
                            >
                                <Plus class="size-4" />
                            </Button>
                        </div>
                        <div
                            v-if="form.chronic_medications.length > 0"
                            class="flex flex-wrap gap-1.5 pt-1"
                        >
                            <span
                                v-for="(item, idx) in form.chronic_medications"
                                :key="idx"
                                class="inline-flex items-center gap-1 rounded-full border border-primary/25 bg-primary/10 px-2.5 py-0.5 text-xs font-medium text-primary"
                            >
                                {{ item }}
                                <button
                                    type="button"
                                    aria-label="Eliminar medicación"
                                    @click="removeMedication(idx)"
                                >
                                    <X class="size-3" />
                                </button>
                            </span>
                        </div>
                    </div>

                    <div class="space-y-1.5">
                        <Label for="ehr_medical_history">
                            Antecedentes personales patológicos
                        </Label>
                        <RichTextEditor
                            id="ehr_medical_history"
                            name="medical_history"
                            v-model="form.medical_history"
                            compact
                            min-height="80px"
                            placeholder="Hipertensión, diabetes, asma, patologías crónicas..."
                        />
                    </div>

                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div class="space-y-1.5">
                            <Label for="ehr_surgical_history">
                                Antecedentes quirúrgicos
                            </Label>
                            <RichTextEditor
                                id="ehr_surgical_history"
                                name="surgical_history"
                                v-model="form.surgical_history"
                                compact
                                min-height="80px"
                                placeholder="Cirugías previas y año..."
                            />
                        </div>
                        <div class="space-y-1.5">
                            <Label for="ehr_family_history">
                                Antecedentes familiares
                            </Label>
                            <RichTextEditor
                                id="ehr_family_history"
                                name="family_history"
                                v-model="form.family_history"
                                compact
                                min-height="80px"
                                placeholder="Cardiopatías, cáncer, diabetes familiar..."
                            />
                        </div>
                    </div>
                </div>
            </form>

            <SheetFooter class="crud-sheet-footer">
                <SheetClose as-child>
                    <Button type="button" variant="outline">Cancelar</Button>
                </SheetClose>
                <Button
                    type="submit"
                    form="new-medical-record-form"
                    :disabled="
                        form.processing ||
                        (form.patient_mode === 'existing' &&
                            !form.patient_user_id)
                    "
                >
                    {{
                        form.processing
                            ? 'Generando MRN...'
                            : 'Crear Historia Médica'
                    }}
                </Button>
            </SheetFooter>
        </SheetContent>
    </Sheet>
</template>
