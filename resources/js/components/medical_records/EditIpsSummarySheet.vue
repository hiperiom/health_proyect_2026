<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Plus, X } from '@lucide/vue';
import { ref, watch } from 'vue';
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
    MedicalRecordDetail,
    MedicalRecordListItem,
} from '@/types/medical_records';

const props = defineProps<{
    open: boolean;
    record: MedicalRecordListItem | MedicalRecordDetail | null;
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

const allergyDraft = ref('');
const medicationDraft = ref('');

const form = useForm({
    blood_type: 'O+',
    allergies: [] as string[],
    chronic_medications: [] as string[],
    medical_history: '',
    surgical_history: '',
    family_history: '',
    emergency_contact_name: '',
    emergency_contact_phone: '',
    emergency_contact_relationship: '',
    status: 'active' as 'active' | 'archived',
});

watch(
    () => [props.open, props.record] as const,
    ([isOpen, rec]) => {
        if (isOpen && rec) {
            form.blood_type = rec.blood_type || 'Desconocido';
            form.allergies = [...(rec.allergies ?? [])];
            form.chronic_medications = [...(rec.chronic_medications ?? [])];
            form.medical_history = rec.medical_history ?? '';
            form.surgical_history = rec.surgical_history ?? '';
            form.family_history = rec.family_history ?? '';
            form.emergency_contact_name = rec.emergency_contact_name ?? '';
            form.emergency_contact_phone = rec.emergency_contact_phone ?? '';
            form.emergency_contact_relationship =
                rec.emergency_contact_relationship ?? '';
            form.status = rec.status;
            allergyDraft.value = '';
            medicationDraft.value = '';
        }
    },
    { immediate: true },
);

function addAllergy(): void {
    const val = allergyDraft.value.trim();
    if (val && !form.allergies.includes(val)) {
        form.allergies.push(val);
    }
    allergyDraft.value = '';
}

function addMedication(): void {
    const val = medicationDraft.value.trim();
    if (val && !form.chronic_medications.includes(val)) {
        form.chronic_medications.push(val);
    }
    medicationDraft.value = '';
}

function submit(): void {
    if (!props.record) {
        return;
    }

    form.patch(`/medical-records/${props.record.id}`, {
        preserveScroll: true,
        onSuccess: () => {
            emit('update:open', false);
        },
    });
}
</script>

<template>
    <Sheet :open="open" @update:open="emit('update:open', $event)">
        <SheetContent class="flex w-full flex-col sm:max-w-lg">
            <SheetHeader class="border-b border-border pb-4">
                <SheetTitle class="text-base font-semibold text-foreground">
                    Editar Resumen IPS
                </SheetTitle>
                <SheetDescription class="text-xs text-muted-foreground">
                    <template v-if="record">
                        {{ record.patient.name }} ·
                        <span class="font-mono font-semibold text-primary">
                            {{ record.mrn }}
                        </span>
                    </template>
                </SheetDescription>
            </SheetHeader>

            <form
                id="edit-ips-form"
                class="flex-1 space-y-4 overflow-y-auto px-1 py-4"
                @submit.prevent="submit"
            >
                <div class="grid grid-cols-2 gap-3">
                    <div class="space-y-1.5">
                        <Label for="edit_ips_blood">Grupo sanguíneo</Label>
                        <Select v-model="form.blood_type" name="blood_type">
                            <SelectTrigger id="edit_ips_blood" class="w-full">
                                <SelectValue />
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
                        <Label for="edit_ips_status">Estado de Historia</Label>
                        <Select v-model="form.status" name="status">
                            <SelectTrigger id="edit_ips_status" class="w-full">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="active">Activa</SelectItem>
                                <SelectItem value="archived">
                                    Archivada
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                </div>

                <!-- Alergias -->
                <div class="space-y-1.5">
                    <Label for="edit_ips_allergy">Alergias</Label>
                    <div class="flex gap-2">
                        <Input
                            id="edit_ips_allergy"
                            v-model="allergyDraft"
                            name="edit_ips_allergy"
                            placeholder="Añadir alergia..."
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
                                aria-label="Quitar alergia"
                                @click="form.allergies.splice(idx, 1)"
                            >
                                <X class="size-3" />
                            </button>
                        </span>
                    </div>
                </div>

                <!-- Medicación crónica -->
                <div class="space-y-1.5">
                    <Label for="edit_ips_med">Medicación crónica</Label>
                    <div class="flex gap-2">
                        <Input
                            id="edit_ips_med"
                            v-model="medicationDraft"
                            name="edit_ips_med"
                            placeholder="Añadir medicamento crónico..."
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
                                aria-label="Quitar medicación"
                                @click="form.chronic_medications.splice(idx, 1)"
                            >
                                <X class="size-3" />
                            </button>
                        </span>
                    </div>
                </div>

                <div class="space-y-1.5">
                    <Label for="edit_ips_med_hist">
                        Antecedentes personales
                    </Label>
                    <RichTextEditor
                        id="edit_ips_med_hist"
                        name="medical_history"
                        v-model="form.medical_history"
                        compact
                        min-height="80px"
                        placeholder="Antecedentes médicos relevantes..."
                    />
                </div>
                <div class="space-y-1.5">
                    <Label for="edit_ips_surg_hist">
                        Antecedentes quirúrgicos
                    </Label>
                    <RichTextEditor
                        id="edit_ips_surg_hist"
                        name="surgical_history"
                        v-model="form.surgical_history"
                        compact
                        min-height="80px"
                        placeholder="Cirugías previas y año..."
                    />
                </div>
                <div class="space-y-1.5">
                    <Label for="edit_ips_fam_hist">
                        Antecedentes familiares
                    </Label>
                    <RichTextEditor
                        id="edit_ips_fam_hist"
                        name="family_history"
                        v-model="form.family_history"
                        compact
                        min-height="80px"
                        placeholder="Antecedentes familiares hereditarios..."
                    />
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <div class="space-y-1.5">
                        <Label for="edit_ips_ec_name">Contacto emerg.</Label>
                        <Input
                            id="edit_ips_ec_name"
                            v-model="form.emergency_contact_name"
                            name="emergency_contact_name"
                        />
                    </div>
                    <div class="space-y-1.5">
                        <Label for="edit_ips_ec_phone">Teléfono</Label>
                        <Input
                            id="edit_ips_ec_phone"
                            v-model="form.emergency_contact_phone"
                            name="emergency_contact_phone"
                        />
                    </div>
                    <div class="space-y-1.5">
                        <Label for="edit_ips_ec_rel">Parentesco</Label>
                        <Input
                            id="edit_ips_ec_rel"
                            v-model="form.emergency_contact_relationship"
                            name="emergency_contact_relationship"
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
                    form="edit-ips-form"
                    :disabled="form.processing"
                >
                    {{ form.processing ? 'Guardando...' : 'Guardar cambios' }}
                </Button>
            </SheetFooter>
        </SheetContent>
    </Sheet>
</template>
