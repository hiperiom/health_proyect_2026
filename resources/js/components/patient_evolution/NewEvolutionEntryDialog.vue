<script setup lang="ts">
import {
    ClipboardList,
    FilePlus2,
    FileText,
    FlaskConical,
    Pill,
    Radio,
    Upload,
    X,
} from '@lucide/vue';
import type { Component } from 'vue';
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
import { RichTextEditor } from '@/components/ui/rich-text';
import { isRichTextEmpty } from '@/lib/richText';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type {
    EvolutionAttachment,
    EvolutionAuthorRole,
    EvolutionEntry,
    EvolutionEntryType,
} from '@/types/patient_evolution';

const props = defineProps<{
    open: boolean;
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
    created: [entry: Omit<EvolutionEntry, 'id' | 'date' | 'time'>];
}>();

const ENTRY_TYPES: Array<{
    type: EvolutionEntryType;
    label: string;
    icon: Component;
    badgeLabel: string;
}> = [
    {
        type: 'historia_inicial',
        label: 'Historia Inicial',
        badgeLabel: 'Historia Médica Inicial',
        icon: ClipboardList,
    },
    {
        type: 'evolucion',
        label: 'Evolución',
        badgeLabel: 'Evolución Médica',
        icon: FileText,
    },
    {
        type: 'laboratorio',
        label: 'Laboratorio',
        badgeLabel: 'Laboratorio',
        icon: FlaskConical,
    },
    {
        type: 'imagenes',
        label: 'Imágenes',
        badgeLabel: 'Imágenes',
        icon: Radio,
    },
    {
        type: 'plan',
        label: 'Plan',
        badgeLabel: 'Plan de Tratamiento',
        icon: FilePlus2,
    },
    {
        type: 'receta',
        label: 'Récipe',
        badgeLabel: 'Récipe',
        icon: Pill,
    },
];

const selectedType = ref<EvolutionEntryType | null>(null);
const fileInputRef = ref<HTMLInputElement | null>(null);
const attachments = ref<EvolutionAttachment[]>([]);

const form = reactive({
    role: 'doctor' as EvolutionAuthorRole,
    ta: '',
    fc: '',
    temp: '',
    spo2: '',
    peso: '',
    talla: '',
    motivoConsulta: '',
    antecedentes: '',
    enfermedadActual: '',
    examenFisico: '',
    text: '',
    summary: '',
});

watch(
    () => props.open,
    (isOpen) => {
        if (isOpen) {
            selectedType.value = null;
            attachments.value = [];
            form.role = 'doctor';
            form.ta = '';
            form.fc = '';
            form.temp = '';
            form.spo2 = '';
            form.peso = '';
            form.talla = '';
            form.motivoConsulta = '';
            form.antecedentes = '';
            form.enfermedadActual = '';
            form.examenFisico = '';
            form.text = '';
            form.summary = '';
        }
    },
);

function triggerFilePicker(): void {
    fileInputRef.value?.click();
}

function handleFilesSelected(event: Event): void {
    const target = event.target as HTMLInputElement;
    const files = target.files;
    if (!files) {
        return;
    }

    for (const file of Array.from(files)) {
        const sizeKb = Math.max(1, Math.round(file.size / 1024));
        const sizeLabel =
            sizeKb >= 1024
                ? `${(sizeKb / 1024).toFixed(1)} MB`
                : `${sizeKb} KB`;
        attachments.value.push({ name: file.name, size: sizeLabel });
    }
    target.value = '';
}

function removeAttachment(idx: number): void {
    attachments.value.splice(idx, 1);
}

function save(): void {
    if (!selectedType.value) {
        return;
    }

    const typeMeta = ENTRY_TYPES.find((t) => t.type === selectedType.value);
    const hasVitals = [
        form.ta,
        form.fc,
        form.temp,
        form.spo2,
        form.peso,
        form.talla,
    ].some((v) => v.trim() !== '');

    const content: EvolutionEntry['content'] = {};

    if (
        hasVitals &&
        (selectedType.value === 'historia_inicial' ||
            selectedType.value === 'evolucion')
    ) {
        content.signosVitales = {
            ta: form.ta.trim() || '—',
            fc: form.fc.trim() ? `${form.fc.trim()} lpm` : '—',
            temp: form.temp.trim() ? `${form.temp.trim()} °C` : '—',
            spo2: form.spo2.trim() ? `${form.spo2.trim()}%` : '—',
            peso: form.peso.trim() ? `${form.peso.trim()} kg` : '—',
            talla: form.talla.trim() ? `${form.talla.trim()} m` : '—',
        };
    }

    if (selectedType.value === 'historia_inicial') {
        if (!isRichTextEmpty(form.motivoConsulta)) {
            content.motivoConsulta = form.motivoConsulta.trim();
        }
        if (!isRichTextEmpty(form.antecedentes)) {
            content.antecedentes = form.antecedentes.trim();
        }
        if (!isRichTextEmpty(form.enfermedadActual)) {
            content.enfermedadActual = form.enfermedadActual.trim();
        }
        if (!isRichTextEmpty(form.examenFisico)) {
            content.examenFisico = form.examenFisico.trim();
        }
    } else if (
        selectedType.value === 'evolucion' ||
        selectedType.value === 'plan'
    ) {
        content.text = isRichTextEmpty(form.text)
            ? 'Registro clínico agregado desde la evolución del paciente.'
            : form.text.trim();
    } else {
        content.summary = isRichTextEmpty(form.summary)
            ? 'Resultados e indicaciones registradas en el episodio activo.'
            : form.summary.trim();
        if (attachments.value.length > 0) {
            content.attachments = [...attachments.value];
        }
    }

    const isNurse = form.role === 'enfermeria';
    const typeLabel =
        selectedType.value === 'evolucion' && isNurse
            ? 'Evolución Enfermería'
            : (typeMeta?.badgeLabel ?? 'Registro Clínico');

    emit('created', {
        type: selectedType.value,
        typeLabel,
        author: isNurse ? 'Lic. Pedro Gómez' : 'Dr. Carlos Ramírez',
        role: form.role,
        roleLabel: isNurse ? 'Enfermería' : 'Médico Tratante',
        content,
    });

    emit('update:open', false);
}
</script>

<template>
    <Dialog :open="open" @update:open="(val) => emit('update:open', val)">
        <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
            <DialogHeader>
                <DialogTitle>Nueva Entrada Clínica</DialogTitle>
                <DialogDescription>
                    Seleccione el tipo de registro y complete los campos para
                    incorporarlo al episodio abierto.
                </DialogDescription>
            </DialogHeader>

            <div class="space-y-5 py-2">
                <!-- 6-Card Entry Type Selector -->
                <div class="space-y-2.5">
                    <div
                        class="flex items-center justify-between border-b border-border pb-1.5"
                    >
                        <Label class="text-xs font-semibold uppercase">
                            Tipo de Entrada
                        </Label>
                        <div class="flex items-center gap-2">
                            <span class="text-xs text-muted-foreground">
                                Personal:
                            </span>
                            <Select v-model="form.role">
                                <SelectTrigger class="h-7 w-[130px] text-xs">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="doctor">
                                        Médico
                                    </SelectItem>
                                    <SelectItem value="enfermeria">
                                        Enfermería
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-3">
                        <button
                            v-for="item in ENTRY_TYPES"
                            :key="item.type"
                            type="button"
                            class="flex flex-col items-center gap-2 rounded-xl border p-3.5 text-center transition-colors"
                            :class="
                                selectedType === item.type
                                    ? 'border-primary bg-primary/10 text-primary ring-2 ring-primary/20'
                                    : 'border-border bg-card text-foreground hover:border-primary/45 hover:bg-muted/30'
                            "
                            @click="selectedType = item.type"
                        >
                            <component
                                :is="item.icon"
                                class="size-5 stroke-[1.75]"
                            />
                            <span class="text-xs font-semibold">
                                {{ item.label }}
                            </span>
                        </button>
                    </div>
                </div>

                <!-- Dynamic Fields per Entry Type -->
                <div v-if="selectedType" class="space-y-4">
                    <!-- Signos Vitales (Historia Inicial / Evolución) -->
                    <div
                        v-if="
                            selectedType === 'historia_inicial' ||
                            selectedType === 'evolucion'
                        "
                        class="space-y-2.5"
                    >
                        <h4
                            class="border-b border-border pb-1 text-xs font-semibold text-foreground uppercase"
                        >
                            Signos Vitales
                        </h4>
                        <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-3">
                            <div class="grid gap-1">
                                <Label for="ev-ta" class="text-xs">
                                    Tensión Arterial (mmHg)
                                </Label>
                                <Input
                                    id="ev-ta"
                                    v-model="form.ta"
                                    placeholder="120/80"
                                    class="h-9 text-xs tabular-nums"
                                />
                            </div>
                            <div class="grid gap-1">
                                <Label for="ev-fc" class="text-xs">
                                    Frecuencia Cardíaca (lpm)
                                </Label>
                                <Input
                                    id="ev-fc"
                                    v-model="form.fc"
                                    type="number"
                                    placeholder="78"
                                    class="h-9 text-xs tabular-nums"
                                />
                            </div>
                            <div class="grid gap-1">
                                <Label for="ev-temp" class="text-xs">
                                    Temperatura (°C)
                                </Label>
                                <Input
                                    id="ev-temp"
                                    v-model="form.temp"
                                    type="number"
                                    step="0.1"
                                    placeholder="36.6"
                                    class="h-9 text-xs tabular-nums"
                                />
                            </div>
                            <div class="grid gap-1">
                                <Label for="ev-spo2" class="text-xs">
                                    Saturación O2 (%)
                                </Label>
                                <Input
                                    id="ev-spo2"
                                    v-model="form.spo2"
                                    type="number"
                                    placeholder="98"
                                    class="h-9 text-xs tabular-nums"
                                />
                            </div>
                            <template
                                v-if="selectedType === 'historia_inicial'"
                            >
                                <div class="grid gap-1">
                                    <Label for="ev-peso" class="text-xs">
                                        Peso (kg)
                                    </Label>
                                    <Input
                                        id="ev-peso"
                                        v-model="form.peso"
                                        type="number"
                                        step="0.1"
                                        placeholder="72"
                                        class="h-9 text-xs tabular-nums"
                                    />
                                </div>
                                <div class="grid gap-1">
                                    <Label for="ev-talla" class="text-xs">
                                        Talla (m)
                                    </Label>
                                    <Input
                                        id="ev-talla"
                                        v-model="form.talla"
                                        type="number"
                                        step="0.01"
                                        placeholder="1.65"
                                        class="h-9 text-xs tabular-nums"
                                    />
                                </div>
                            </template>
                        </div>
                    </div>

                    <!-- Historia Inicial Fields -->
                    <template v-if="selectedType === 'historia_inicial'">
                        <div class="grid gap-3">
                            <div class="grid gap-1.5">
                                <Label for="ev-motivo" class="text-xs">
                                    Motivo de Consulta
                                </Label>
                                <RichTextEditor
                                    id="ev-motivo"
                                    v-model="form.motivoConsulta"
                                    compact
                                    min-height="72px"
                                    placeholder="Describa el motivo principal..."
                                />
                            </div>
                            <div class="grid gap-1.5">
                                <Label for="ev-antecedentes" class="text-xs">
                                    Antecedentes Personales y Familiares
                                </Label>
                                <RichTextEditor
                                    id="ev-antecedentes"
                                    v-model="form.antecedentes"
                                    compact
                                    min-height="72px"
                                    placeholder="Enfermedades previas, cirugías, antecedentes hereditarios..."
                                />
                            </div>
                            <div class="grid gap-1.5">
                                <Label for="ev-actual" class="text-xs">
                                    Enfermedad Actual
                                </Label>
                                <RichTextEditor
                                    id="ev-actual"
                                    v-model="form.enfermedadActual"
                                    compact
                                    min-height="72px"
                                    placeholder="Describa la sintomatología y evolución actual..."
                                />
                            </div>
                            <div class="grid gap-1.5">
                                <Label for="ev-fisico" class="text-xs">
                                    Examen Físico
                                </Label>
                                <RichTextEditor
                                    id="ev-fisico"
                                    v-model="form.examenFisico"
                                    compact
                                    min-height="72px"
                                    placeholder="Hallazgos positivos y negativos del examen físico..."
                                />
                            </div>
                        </div>
                    </template>

                    <!-- Evolución / Plan Fields -->
                    <template
                        v-else-if="
                            selectedType === 'evolucion' ||
                            selectedType === 'plan'
                        "
                    >
                        <div class="grid gap-1.5">
                            <Label for="ev-note" class="text-xs">
                                {{
                                    selectedType === 'plan'
                                        ? 'Plan de Tratamiento e Indicaciones'
                                        : 'Nota de Evolución del Paciente'
                                }}
                            </Label>
                            <RichTextEditor
                                id="ev-note"
                                v-model="form.text"
                                compact
                                min-height="110px"
                                :placeholder="
                                    selectedType === 'plan'
                                        ? 'Detalle el plan de tratamiento, indicaciones y seguimientos...'
                                        : 'Describa la evolución, cambios en el estado y respuesta al tratamiento...'
                                "
                            />
                        </div>
                    </template>

                    <!-- Laboratorio / Imágenes / Récipe Fields -->
                    <template v-else>
                        <div class="grid gap-3">
                            <div class="grid gap-1.5">
                                <Label for="ev-summary" class="text-xs">
                                    {{
                                        selectedType === 'receta'
                                            ? 'Indicaciones y Medicamentos'
                                            : selectedType === 'imagenes'
                                              ? 'Informe de Imagen'
                                              : 'Resumen de Resultados'
                                    }}
                                </Label>
                                <RichTextEditor
                                    id="ev-summary"
                                    v-model="form.summary"
                                    compact
                                    min-height="96px"
                                    placeholder="Describa hallazgos, dosis o resultados relevantes..."
                                />
                            </div>

                            <div class="grid gap-2">
                                <Label class="text-xs">Archivos adjuntos</Label>
                                <button
                                    type="button"
                                    class="flex w-full items-center justify-center gap-2 rounded-lg border-2 border-dashed border-border bg-muted/20 px-4 py-3 text-xs font-medium text-muted-foreground transition-colors hover:border-primary/50 hover:bg-primary/5 hover:text-primary"
                                    @click="triggerFilePicker"
                                >
                                    <Upload class="size-4" />
                                    Seleccionar archivos (PDF / JPG / PNG)
                                </button>
                                <input
                                    ref="fileInputRef"
                                    type="file"
                                    multiple
                                    accept=".pdf,.jpg,.jpeg,.png"
                                    class="hidden"
                                    @change="handleFilesSelected"
                                />

                                <div
                                    v-if="attachments.length > 0"
                                    class="flex flex-wrap gap-1.5"
                                >
                                    <span
                                        v-for="(att, idx) in attachments"
                                        :key="idx"
                                        class="inline-flex items-center gap-1.5 rounded-md border border-border bg-card px-2.5 py-1 text-xs text-foreground"
                                    >
                                        <FileText
                                            class="size-3.5 text-primary"
                                        />
                                        {{ att.name }} ({{ att.size }})
                                        <button
                                            type="button"
                                            aria-label="Quitar archivo"
                                            class="text-muted-foreground hover:text-destructive"
                                            @click="removeAttachment(idx)"
                                        >
                                            <X class="size-3" />
                                        </button>
                                    </span>
                                </div>
                            </div>
                        </div>
                    </template>
                </div>
            </div>

            <DialogFooter>
                <DialogClose as-child>
                    <Button type="button" variant="outline">Cancelar</Button>
                </DialogClose>
                <Button
                    type="button"
                    :disabled="!selectedType"
                    @click="save"
                >
                    Guardar Entrada
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
