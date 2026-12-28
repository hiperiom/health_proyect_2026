<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import {
    Activity,
    ArrowRightLeft,
    ClipboardList,
    Loader2,
    PackagePlus,
    Pill,
    Plus,
    Thermometer,
} from '@lucide/vue';
import { ref, watch } from 'vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { RichTextContent, RichTextEditor } from '@/components/ui/rich-text';
import { richTextToPlainText } from '@/lib/richText';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    evolution as evolutionRoute,
    medications as medicationsRoute,
    store as storeCareRoute,
    vitals as vitalsRoute,
} from '@/routes/nursing-care';
import { restock as restockRoute } from '@/routes/nursing-care/inventory';
import { handover as handoverShiftRoute } from '@/routes/staff-shifts';
import type {
    NursingCareRecordItem,
    NursingInventoryItemDto,
    ShiftHeaderSummary,
} from '@/types/nursing_care';

export type ActiveNursingModal =
    | null
    | 'new-round'
    | 'vitals'
    | 'medication'
    | 'evolution'
    | 'restock'
    | 'handover';

const props = defineProps<{
    activeModal: ActiveNursingModal;
    activeShift: ShiftHeaderSummary | null;
    nursingShifts: ShiftHeaderSummary[];
    careRecords: NursingCareRecordItem[];
    selectedRecord: NursingCareRecordItem | null;
    inventoryItems: NursingInventoryItemDto[];
}>();

const emit = defineEmits<{
    close: [];
}>();

const submitting = ref(false);

// 1. New Care Round form
const newRoundTime = ref('12:00');
const newPatientName = ref('');
const newBedCode = ref('');
const newAcuity = ref<'stable' | 'observation' | 'critical'>('stable');
const newTasksText = ref('Constantes vitales\nAdministrar Medicación\nControl Glucemia');

// 2. Vitals form
const targetRecordId = ref<string>('');
const vitalsBp = ref('120/80');
const vitalsHr = ref(78);
const vitalsTemp = ref(36.7);
const vitalsSpo2 = ref(98);
const vitalsGlucose = ref<string>('110');
const vitalsKetones = ref('Neg');
const vitalsInsulin = ref('No aplica');

// 3. Medication form
const medDrug = ref('');
const medDose = ref('');
const medRoute = ref('IV');
const medNotes = ref('');
const medInventoryItemId = ref<string>('none');

// 4. Evolution form
const evolutionNote = ref('');

// 5. Restock form
const restockItemId = ref<string>('new');
const restockCart = ref('Carro A');
const restockItemName = ref('');
const restockUnit = ref('unidades');

// 6. Handover SBAR form
const handoverTargetShiftId = ref<string>('none');
const handoverNotes = ref('');
const transferOpenRounds = ref(true);

function syncTargetRecord(record: NursingCareRecordItem | null): void {
    const resolved = record ?? props.careRecords[0] ?? null;
    if (!resolved) {
        targetRecordId.value = '';
        return;
    }

    targetRecordId.value = String(resolved.id);
    vitalsBp.value = resolved.vitals.bp ?? '120/80';
    vitalsHr.value = Number(resolved.vitals.hr ?? 78);
    vitalsTemp.value = Number(resolved.vitals.temp ?? 36.7);
    vitalsSpo2.value = Number(resolved.vitals.spo2 ?? 98);
    vitalsGlucose.value =
        resolved.vitals.glucose !== null && resolved.vitals.glucose !== undefined
            ? String(resolved.vitals.glucose)
            : '';
    vitalsKetones.value = resolved.vitals.ketones ?? 'Neg';
    vitalsInsulin.value = resolved.vitals.insulin ?? 'No aplica';
}

watch(
    () => [props.activeModal, props.selectedRecord] as const,
    ([modal, record]) => {
        if (modal === 'vitals' || modal === 'medication' || modal === 'evolution') {
            syncTargetRecord(record);
        }
        if (modal === 'handover' && props.activeShift) {
            handoverNotes.value =
                props.activeShift.handover_notes ||
                'Paciente Cama 203 requiere seguimiento de vía IV; Cama 205 con glucemia 180 mg/dL informada a medicina interna.';
            handoverTargetShiftId.value = props.activeShift.next_shift
                ? String(props.activeShift.next_shift.id)
                : 'none';
            transferOpenRounds.value = true;
        }
    },
);

watch(targetRecordId, (idStr) => {
    const found = props.careRecords.find((r) => String(r.id) === idStr) ?? null;
    if (found && props.activeModal === 'vitals') {
        vitalsBp.value = found.vitals.bp ?? '120/80';
        vitalsHr.value = Number(found.vitals.hr ?? 78);
        vitalsTemp.value = Number(found.vitals.temp ?? 36.7);
        vitalsSpo2.value = Number(found.vitals.spo2 ?? 98);
        vitalsGlucose.value =
            found.vitals.glucose !== null && found.vitals.glucose !== undefined
                ? String(found.vitals.glucose)
                : '';
        vitalsKetones.value = found.vitals.ketones ?? 'Neg';
        vitalsInsulin.value = found.vitals.insulin ?? 'No aplica';
    }
});

function currentSelectedRecord(): NursingCareRecordItem | null {
    return (
        props.careRecords.find((r) => String(r.id) === targetRecordId.value) ??
        props.selectedRecord ??
        props.careRecords[0] ??
        null
    );
}

function submitNewRound(): void {
    if (!props.activeShift || !newPatientName.value.trim() || !newBedCode.value.trim()) {
        return;
    }

    const tasks = newTasksText.value
        .split('\n')
        .map((line) => line.trim())
        .filter(Boolean);

    submitting.value = true;
    router.post(
        storeCareRoute.url(),
        {
            staff_shift_id: props.activeShift.id,
            round_time: newRoundTime.value,
            patient_name: newPatientName.value.trim(),
            bed_code: newBedCode.value.trim(),
            acuity_level: newAcuity.value,
            care_tasks: tasks.length > 0 ? tasks : ['Constantes vitales'],
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                newPatientName.value = '';
                newBedCode.value = '';
                emit('close');
            },
            onFinish: () => {
                submitting.value = false;
            },
        },
    );
}

function submitVitals(): void {
    const rec = currentSelectedRecord();
    if (!rec) {
        return;
    }

    submitting.value = true;
    router.patch(
        vitalsRoute.url({ nursingCareRecord: rec.id }),
        {
            bp: vitalsBp.value.trim(),
            hr: Number(vitalsHr.value),
            temp: Number(vitalsTemp.value),
            spo2: Number(vitalsSpo2.value),
            glucose: vitalsGlucose.value.trim() !== '' ? Number(vitalsGlucose.value) : null,
            ketones: vitalsKetones.value.trim(),
            insulin: vitalsInsulin.value.trim(),
        },
        {
            preserveScroll: true,
            onSuccess: () => emit('close'),
            onFinish: () => {
                submitting.value = false;
            },
        },
    );
}

function submitMedication(): void {
    const rec = currentSelectedRecord();
    if (!rec || !medDrug.value.trim() || !medDose.value.trim()) {
        return;
    }

    submitting.value = true;
    router.post(
        medicationsRoute.url({ nursingCareRecord: rec.id }),
        {
            drug: medDrug.value.trim(),
            dose: medDose.value.trim(),
            route: medRoute.value,
            notes: medNotes.value.trim(),
            inventory_item_id:
                medInventoryItemId.value !== 'none'
                    ? Number(medInventoryItemId.value)
                    : null,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                medDrug.value = '';
                medDose.value = '';
                medNotes.value = '';
                medInventoryItemId.value = 'none';
                emit('close');
            },
            onFinish: () => {
                submitting.value = false;
            },
        },
    );
}

function submitEvolution(): void {
    const rec = currentSelectedRecord();
    if (!rec || richTextToPlainText(evolutionNote.value).length < 5) {
        return;
    }

    submitting.value = true;
    router.post(
        evolutionRoute.url({ nursingCareRecord: rec.id }),
        {
            note: evolutionNote.value.trim(),
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                evolutionNote.value = '';
                emit('close');
            },
            onFinish: () => {
                submitting.value = false;
            },
        },
    );
}

function submitRestock(): void {
    if (restockItemId.value === 'new' && !restockItemName.value.trim()) {
        return;
    }

    submitting.value = true;
    router.post(
        restockRoute.url(),
        restockItemId.value !== 'new'
            ? { inventory_item_id: Number(restockItemId.value) }
            : {
                  cart_name: restockCart.value,
                  item_name: restockItemName.value.trim(),
                  unit: restockUnit.value.trim() || 'unidades',
                  quantity: 0,
              },
        {
            preserveScroll: true,
            onSuccess: () => {
                restockItemId.value = 'new';
                restockItemName.value = '';
                emit('close');
            },
            onFinish: () => {
                submitting.value = false;
            },
        },
    );
}

function submitHandover(): void {
    if (
        !props.activeShift ||
        richTextToPlainText(handoverNotes.value).length < 5
    ) {
        return;
    }

    submitting.value = true;
    router.post(
        handoverShiftRoute.url({ staffShift: props.activeShift.id }),
        {
            handed_over_to_shift_id:
                handoverTargetShiftId.value !== 'none'
                    ? Number(handoverTargetShiftId.value)
                    : null,
            handover_notes: handoverNotes.value.trim(),
            transfer_open_rounds: transferOpenRounds.value,
        },
        {
            preserveScroll: true,
            onSuccess: () => emit('close'),
            onFinish: () => {
                submitting.value = false;
            },
        },
    );
}
</script>

<template>
    <!-- 1. Nuevo Registro de Cuidados -->
    <Dialog
        :open="activeModal === 'new-round'"
        @update:open="(v) => !v && emit('close')"
    >
        <DialogContent class="sm:max-w-[500px]">
            <DialogHeader>
                <DialogTitle class="flex items-center gap-2 text-base">
                    <Plus class="size-4 text-primary" />
                    Nuevo Registro de Cuidados
                </DialogTitle>
                <DialogDescription class="text-xs">
                    Añade un paciente a la ronda del turno actual ({{
                        activeShift?.code
                    }}
                    · {{ activeShift?.shift_type_label }}).
                </DialogDescription>
            </DialogHeader>

            <form class="space-y-3.5" @submit.prevent="submitNewRound">
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div class="space-y-1">
                        <Label for="nc-new-patient" class="text-xs">
                            Paciente *
                        </Label>
                        <Input
                            id="nc-new-patient"
                            name="patient_name"
                            v-model="newPatientName"
                            placeholder="Ej. María González"
                            required
                        />
                    </div>
                    <div class="space-y-1">
                        <Label for="nc-new-bed" class="text-xs">
                            Cama / Habitación *
                        </Label>
                        <Input
                            id="nc-new-bed"
                            name="bed_code"
                            v-model="newBedCode"
                            placeholder="Ej. Cama 212"
                            required
                        />
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div class="space-y-1">
                        <Label for="nc-new-time" class="text-xs">
                            Hora de ronda *
                        </Label>
                        <Input
                            id="nc-new-time"
                            name="round_time"
                            v-model="newRoundTime"
                            type="time"
                            required
                        />
                    </div>
                    <div class="space-y-1">
                        <Label for="nc-new-acuity" class="text-xs">
                            Nivel de vigilancia
                        </Label>
                        <Select v-model="newAcuity">
                            <SelectTrigger id="nc-new-acuity" class="w-full">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="stable">Estable</SelectItem>
                                <SelectItem value="observation">
                                    Observación
                                </SelectItem>
                                <SelectItem value="critical">
                                    Cama Crítica
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                </div>

                <div class="space-y-1">
                    <Label for="nc-new-tasks" class="text-xs">
                        Cuidados planificados (uno por línea)
                    </Label>
                    <textarea
                        id="nc-new-tasks"
                        name="care_tasks"
                        v-model="newTasksText"
                        rows="3"
                        class="crud-textarea text-xs"
                    />
                </div>

                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        @click="emit('close')"
                    >
                        Cancelar
                    </Button>
                    <Button type="submit" size="sm" :disabled="submitting">
                        <Loader2
                            v-if="submitting"
                            class="mr-1.5 size-3.5 animate-spin"
                        />
                        Guardar ronda
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>

    <!-- 2. Registrar Constantes Vitales -->
    <Dialog
        :open="activeModal === 'vitals'"
        @update:open="(v) => !v && emit('close')"
    >
        <DialogContent class="sm:max-w-[520px]">
            <DialogHeader>
                <DialogTitle class="flex items-center gap-2 text-base">
                    <Thermometer class="size-4 text-primary" />
                    Registrar Constantes Vitales
                </DialogTitle>
                <DialogDescription class="text-xs">
                    Los valores fuera de rango activan monitoreo de cama crítica
                    y generan alertas automáticas.
                </DialogDescription>
            </DialogHeader>

            <form class="space-y-3.5" @submit.prevent="submitVitals">
                <div class="space-y-1">
                    <Label for="nc-vitals-record" class="text-xs">
                        Paciente / Cama
                    </Label>
                    <Select v-model="targetRecordId">
                        <SelectTrigger id="nc-vitals-record" class="w-full">
                            <SelectValue placeholder="Selecciona paciente" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem
                                v-for="rec in careRecords"
                                :key="rec.id"
                                :value="String(rec.id)"
                            >
                                {{ rec.bed_code }} · {{ rec.patient_name }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                </div>

                <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                    <div class="space-y-1">
                        <Label for="nc-vitals-bp" class="text-xs">
                            PA (mmHg)
                        </Label>
                        <Input
                            id="nc-vitals-bp"
                            name="bp"
                            v-model="vitalsBp"
                            placeholder="120/80"
                            class="tabular-nums"
                            required
                        />
                    </div>
                    <div class="space-y-1">
                        <Label for="nc-vitals-hr" class="text-xs">
                            FC (lpm)
                        </Label>
                        <Input
                            id="nc-vitals-hr"
                            name="hr"
                            v-model.number="vitalsHr"
                            type="number"
                            class="tabular-nums"
                            required
                        />
                    </div>
                    <div class="space-y-1">
                        <Label for="nc-vitals-temp" class="text-xs">
                            Temp (°C)
                        </Label>
                        <Input
                            id="nc-vitals-temp"
                            name="temp"
                            v-model.number="vitalsTemp"
                            type="number"
                            step="0.1"
                            class="tabular-nums"
                            required
                        />
                    </div>
                    <div class="space-y-1">
                        <Label for="nc-vitals-spo2" class="text-xs">
                            SpO₂ (%)
                        </Label>
                        <Input
                            id="nc-vitals-spo2"
                            name="spo2"
                            v-model.number="vitalsSpo2"
                            type="number"
                            class="tabular-nums"
                        />
                    </div>
                    <div class="space-y-1">
                        <Label for="nc-vitals-glu" class="text-xs">
                            Glucemia (mg/dL)
                        </Label>
                        <Input
                            id="nc-vitals-glu"
                            name="glucose"
                            v-model="vitalsGlucose"
                            type="number"
                            class="tabular-nums"
                        />
                    </div>
                    <div class="space-y-1">
                        <Label for="nc-vitals-ket" class="text-xs">
                            Cetonas / Insulina
                        </Label>
                        <Input
                            id="nc-vitals-ket"
                            name="ketones"
                            v-model="vitalsKetones"
                            placeholder="Neg"
                        />
                    </div>
                </div>

                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        @click="emit('close')"
                    >
                        Cancelar
                    </Button>
                    <Button type="submit" size="sm" :disabled="submitting">
                        <Loader2
                            v-if="submitting"
                            class="mr-1.5 size-3.5 animate-spin"
                        />
                        Guardar constantes
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>

    <!-- 3. Administrar Medicación -->
    <Dialog
        :open="activeModal === 'medication'"
        @update:open="(v) => !v && emit('close')"
    >
        <DialogContent class="sm:max-w-[520px]">
            <DialogHeader>
                <DialogTitle class="flex items-center gap-2 text-base">
                    <Pill class="size-4 text-primary" />
                    Administrar Medicación
                </DialogTitle>
                <DialogDescription class="text-xs">
                    Registra dosis administrada en la hoja del paciente y
                    descuenta automáticamente del carro si aplica.
                </DialogDescription>
            </DialogHeader>

            <form class="space-y-3.5" @submit.prevent="submitMedication">
                <div class="space-y-1">
                    <Label for="nc-med-record" class="text-xs">
                        Paciente / Cama
                    </Label>
                    <Select v-model="targetRecordId">
                        <SelectTrigger id="nc-med-record" class="w-full">
                            <SelectValue placeholder="Selecciona paciente" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem
                                v-for="rec in careRecords"
                                :key="rec.id"
                                :value="String(rec.id)"
                            >
                                {{ rec.bed_code }} · {{ rec.patient_name }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div class="space-y-1">
                        <Label for="nc-med-drug" class="text-xs">
                            Fármaco *
                        </Label>
                        <Input
                            id="nc-med-drug"
                            name="drug"
                            v-model="medDrug"
                            placeholder="Ej. Paracetamol 1 g"
                            required
                        />
                    </div>
                    <div class="space-y-1">
                        <Label for="nc-med-dose" class="text-xs">
                            Dosis *
                        </Label>
                        <Input
                            id="nc-med-dose"
                            name="dose"
                            v-model="medDose"
                            placeholder="Ej. 1 vial / 500 mL"
                            required
                        />
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div class="space-y-1">
                        <Label for="nc-med-route" class="text-xs">Vía</Label>
                        <Select v-model="medRoute">
                            <SelectTrigger id="nc-med-route" class="w-full">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="IV">Intravenosa (IV)</SelectItem>
                                <SelectItem value="VO">Vía Oral (VO)</SelectItem>
                                <SelectItem value="SC">Subcutánea (SC)</SelectItem>
                                <SelectItem value="IM">Intramuscular (IM)</SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                    <div class="space-y-1">
                        <Label for="nc-med-inv" class="text-xs">
                            Descontar de Carro (opcional)
                        </Label>
                        <Select v-model="medInventoryItemId">
                            <SelectTrigger id="nc-med-inv" class="w-full">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="none">Sin descuento</SelectItem>
                                <SelectItem
                                    v-for="item in inventoryItems"
                                    :key="item.id"
                                    :value="String(item.id)"
                                >
                                    {{ item.cart_name }} · {{ item.item_name }} ({{
                                        item.quantity
                                    }})
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                </div>

                <div class="space-y-1">
                    <Label for="nc-med-notes" class="text-xs">
                        Observación clínica
                    </Label>
                    <Input
                        id="nc-med-notes"
                        name="notes"
                        v-model="medNotes"
                        placeholder="Ej. Buena tolerancia, vía permeable"
                    />
                </div>

                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        @click="emit('close')"
                    >
                        Cancelar
                    </Button>
                    <Button type="submit" size="sm" :disabled="submitting">
                        <Loader2
                            v-if="submitting"
                            class="mr-1.5 size-3.5 animate-spin"
                        />
                        Confirmar administración
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>

    <!-- 4. Hoja de Evolución -->
    <Dialog
        :open="activeModal === 'evolution'"
        @update:open="(v) => !v && emit('close')"
    >
        <DialogContent class="sm:max-w-[540px]">
            <DialogHeader>
                <DialogTitle class="flex items-center gap-2 text-base">
                    <ClipboardList class="size-4 text-primary" />
                    Hoja de Evolución de Enfermería
                </DialogTitle>
                <DialogDescription class="text-xs">
                    Consulta el historial de notas y añade nuevas observaciones
                    clínicas de la guardia.
                </DialogDescription>
            </DialogHeader>

            <div class="space-y-4">
                <div class="space-y-1">
                    <Label for="nc-evo-record" class="text-xs">
                        Paciente / Cama
                    </Label>
                    <Select v-model="targetRecordId">
                        <SelectTrigger id="nc-evo-record" class="w-full">
                            <SelectValue placeholder="Selecciona paciente" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem
                                v-for="rec in careRecords"
                                :key="rec.id"
                                :value="String(rec.id)"
                            >
                                {{ rec.bed_code }} · {{ rec.patient_name }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                </div>

                <div
                    v-if="(currentSelectedRecord()?.evolution_notes.length ?? 0) > 0"
                    class="max-h-40 space-y-2 overflow-y-auto rounded-lg border border-border bg-muted/30 p-3"
                >
                    <div
                        v-for="entry in currentSelectedRecord()?.evolution_notes"
                        :key="entry.id"
                        class="space-y-0.5 border-b border-border/60 pb-2 last:border-b-0 last:pb-0"
                    >
                        <div class="flex items-center justify-between text-[11px] text-muted-foreground">
                            <span class="font-semibold text-foreground">{{
                                entry.author
                            }}</span>
                            <span class="tabular-nums">{{ entry.created_at }}</span>
                        </div>
                        <RichTextContent
                            :content="entry.note"
                            compact
                            class="text-xs text-foreground"
                        />
                    </div>
                </div>

                <form class="space-y-3" @submit.prevent="submitEvolution">
                    <div class="space-y-1">
                        <Label for="nc-evo-note" class="text-xs">
                            Nueva nota de evolución *
                        </Label>
                        <RichTextEditor
                            id="nc-evo-note"
                            name="note"
                            v-model="evolutionNote"
                            compact
                            min-height="84px"
                            required
                            placeholder="Describe estado general, respuesta a medicación, curación o balance hídrico..."
                        />
                    </div>

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            @click="emit('close')"
                        >
                            Cerrar
                        </Button>
                        <Button type="submit" size="sm" :disabled="submitting">
                            <Loader2
                                v-if="submitting"
                                class="mr-1.5 size-3.5 animate-spin"
                            />
                            Guardar nota
                        </Button>
                    </DialogFooter>
                </form>
            </div>
        </DialogContent>
    </Dialog>

    <!-- 5. Solicitud Almacén / Reposición de Carro -->
    <Dialog
        :open="activeModal === 'restock'"
        @update:open="(v) => !v && emit('close')"
    >
        <DialogContent class="sm:max-w-[480px]">
            <DialogHeader>
                <DialogTitle class="flex items-center gap-2 text-base">
                    <PackagePlus class="size-4 text-primary" />
                    Solicitud a Almacén / Farmacia
                </DialogTitle>
                <DialogDescription class="text-xs">
                    Solicita reposición de insumos para los carros de medicación
                    asignados al servicio.
                </DialogDescription>
            </DialogHeader>

            <form class="space-y-3.5" @submit.prevent="submitRestock">
                <div class="space-y-1">
                    <Label for="nc-restock-existing" class="text-xs">
                        Insumo del inventario
                    </Label>
                    <Select v-model="restockItemId">
                        <SelectTrigger id="nc-restock-existing" class="w-full">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="new">
                                + Solicitar insumo nuevo
                            </SelectItem>
                            <SelectItem
                                v-for="item in inventoryItems"
                                :key="item.id"
                                :value="String(item.id)"
                            >
                                {{ item.cart_name }} · {{ item.item_name }} (Stock:
                                {{ item.quantity }})
                            </SelectItem>
                        </SelectContent>
                    </Select>
                </div>

                <template v-if="restockItemId === 'new'">
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div class="space-y-1">
                            <Label for="nc-restock-cart" class="text-xs">
                                Carro
                            </Label>
                            <Select v-model="restockCart">
                                <SelectTrigger id="nc-restock-cart" class="w-full">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="Carro A">Carro A</SelectItem>
                                    <SelectItem value="Carro B">Carro B</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                        <div class="space-y-1">
                            <Label for="nc-restock-unit" class="text-xs">
                                Unidad
                            </Label>
                            <Input
                                id="nc-restock-unit"
                                name="unit"
                                v-model="restockUnit"
                                placeholder="viales / cajas"
                            />
                        </div>
                    </div>

                    <div class="space-y-1">
                        <Label for="nc-restock-name" class="text-xs">
                            Nombre del medicamento o insumo *
                        </Label>
                        <Input
                            id="nc-restock-name"
                            name="item_name"
                            v-model="restockItemName"
                            placeholder="Ej. Omeprazol 40 mg IV"
                            required
                        />
                    </div>
                </template>

                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        @click="emit('close')"
                    >
                        Cancelar
                    </Button>
                    <Button type="submit" size="sm" :disabled="submitting">
                        <Loader2
                            v-if="submitting"
                            class="mr-1.5 size-3.5 animate-spin"
                        />
                        Enviar solicitud
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>

    <!-- 6. Relevo / Transferencia de Turno (Concatenado a Guardias Asistenciales) -->
    <Dialog
        :open="activeModal === 'handover'"
        @update:open="(v) => !v && emit('close')"
    >
        <DialogContent class="sm:max-w-[540px]">
            <DialogHeader>
                <DialogTitle class="flex items-center gap-2 text-base">
                    <ArrowRightLeft class="size-4 text-primary" />
                    Preparar Transferencia / Relevo SBAR
                </DialogTitle>
                <DialogDescription class="text-xs">
                    Sincroniza la entrega de guardia con el módulo Guardias
                    Asistenciales y transfiere rondas/alertas pendientes al
                    turno entrante.
                </DialogDescription>
            </DialogHeader>

            <form class="space-y-3.5" @submit.prevent="submitHandover">
                <div
                    v-if="activeShift"
                    class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-border bg-muted/40 px-3 py-2 text-xs"
                >
                    <span class="font-semibold text-foreground">
                        Turno saliente: {{ activeShift.staff_name }} ({{
                            activeShift.code
                        }})
                    </span>
                    <Badge variant="outline" class="text-[11px] tabular-nums">
                        {{ activeShift.start_time }} - {{ activeShift.end_time }}
                    </Badge>
                </div>

                <div class="space-y-1">
                    <Label for="nc-handover-target" class="text-xs">
                        Guardia entrante receptora
                    </Label>
                    <Select v-model="handoverTargetShiftId">
                        <SelectTrigger id="nc-handover-target" class="w-full">
                            <SelectValue placeholder="Selecciona turno siguiente" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="none">
                                Dejar en estado "En relevo" (sin receptor aún)
                            </SelectItem>
                            <SelectItem
                                v-for="shift in nursingShifts.filter(
                                    (s) => s.id !== activeShift?.id,
                                )"
                                :key="shift.id"
                                :value="String(shift.id)"
                            >
                                {{ shift.code }} · {{ shift.staff_name }} ({{
                                    shift.shift_type_label
                                }}
                                {{ shift.start_time }}-{{ shift.end_time }})
                            </SelectItem>
                        </SelectContent>
                    </Select>
                </div>

                <div class="space-y-1">
                    <Label for="nc-handover-notes" class="text-xs">
                        Nota de entrega SBAR *
                    </Label>
                    <RichTextEditor
                        id="nc-handover-notes"
                        name="handover_notes"
                        v-model="handoverNotes"
                        compact
                        min-height="88px"
                        required
                        placeholder="Situación, antecedentes críticos, camas pendientes y recomendaciones para el turno siguiente..."
                    />
                </div>

                <label
                    class="flex cursor-pointer items-center gap-2 rounded-lg border border-border bg-muted/30 px-3 py-2.5 text-xs"
                >
                    <Checkbox
                        id="nc-handover-transfer"
                        :model-value="transferOpenRounds"
                        @update:model-value="
                            (v) => (transferOpenRounds = Boolean(v))
                        "
                    />
                    <span class="text-foreground">
                        Transferir rondas activas y alertas abiertas al turno
                        entrante automáticamente
                    </span>
                </label>

                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        @click="emit('close')"
                    >
                        Cancelar
                    </Button>
                    <Button type="submit" size="sm" :disabled="submitting">
                        <Activity
                            v-if="!submitting"
                            class="mr-1.5 size-3.5"
                        />
                        <Loader2
                            v-else
                            class="mr-1.5 size-3.5 animate-spin"
                        />
                        Confirmar transferencia
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
