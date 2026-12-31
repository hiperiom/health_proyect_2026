<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import {
    FDI_LOWER_LEFT,
    FDI_LOWER_RIGHT,
    FDI_UPPER_LEFT,
    FDI_UPPER_RIGHT,
} from '@/data/dentalDashboardMock';
import type {
    DentalAppointmentItem,
    ToothCondition,
    ToothFinding,
} from '@/types/dental_dashboard';

const props = defineProps<{
    patient: DentalAppointmentItem;
}>();

const emit = defineEmits<{
    updateTooth: [
        payload: { patientId: string; fdi: number; condition: ToothCondition },
    ];
}>();

const selectedFdi = ref<number>(props.patient.teethInvolved[0] ?? 46);

watch(
    () => props.patient.id,
    () => {
        selectedFdi.value = props.patient.teethInvolved[0] ?? 11;
    },
);

const CONDITION_OPTIONS: Array<{
    value: ToothCondition;
    label: string;
    short: string;
    chipClass: string;
    dotClass: string;
}> = [
    {
        value: 'sano',
        label: 'Sano',
        short: 'OK',
        chipClass: 'border-border bg-card text-foreground',
        dotClass: 'bg-muted-foreground/35',
    },
    {
        value: 'caries',
        label: 'Caries',
        short: 'CAR',
        chipClass:
            'border-destructive/40 bg-destructive/12 text-destructive',
        dotClass: 'bg-destructive',
    },
    {
        value: 'restaurado',
        label: 'Restaurado',
        short: 'RES',
        chipClass:
            'border-sky-500/40 bg-sky-500/12 text-sky-700 dark:text-sky-300',
        dotClass: 'bg-sky-500',
    },
    {
        value: 'endodoncia',
        label: 'Endodoncia',
        short: 'END',
        chipClass:
            'border-amber-500/40 bg-amber-500/12 text-amber-700 dark:text-amber-300',
        dotClass: 'bg-amber-500',
    },
    {
        value: 'corona',
        label: 'Corona / Prótesis',
        short: 'COR',
        chipClass: 'border-primary/40 bg-primary/12 text-primary',
        dotClass: 'bg-primary',
    },
    {
        value: 'implante',
        label: 'Implante',
        short: 'IMP',
        chipClass:
            'border-violet-500/40 bg-violet-500/12 text-violet-700 dark:text-violet-300',
        dotClass: 'bg-violet-500',
    },
    {
        value: 'extraccion',
        label: 'Exodoncia',
        short: 'EXO',
        chipClass:
            'border-rose-500/40 bg-rose-500/12 text-rose-700 dark:text-rose-300',
        dotClass: 'bg-rose-500',
    },
    {
        value: 'ausente',
        label: 'Ausente',
        short: 'AUS',
        chipClass:
            'border-dashed border-border bg-muted/50 text-muted-foreground line-through',
        dotClass: 'bg-muted-foreground/50',
    },
];

function getToothFinding(fdi: number): ToothFinding {
    return (
        props.patient.odontogram[fdi] ?? {
            fdi,
            condition: 'sano',
        }
    );
}

function getConditionMeta(condition: ToothCondition) {
    return (
        CONDITION_OPTIONS.find((opt) => opt.value === condition) ??
        CONDITION_OPTIONS[0]
    );
}

function isInvolvedToday(fdi: number): boolean {
    return props.patient.teethInvolved.includes(fdi);
}

function quadrantLabel(fdi: number): string {
    const q = Math.floor(fdi / 10);
    if (q === 1) {
        return 'Cuadrante 1 (Superior Derecho)';
    }
    if (q === 2) {
        return 'Cuadrante 2 (Superior Izquierdo)';
    }
    if (q === 3) {
        return 'Cuadrante 3 (Inferior Izquierdo)';
    }
    return 'Cuadrante 4 (Inferior Derecho)';
}

const activeFinding = computed(() => getToothFinding(selectedFdi.value));
const activeMeta = computed(() =>
    getConditionMeta(activeFinding.value.condition),
);

function selectCondition(condition: ToothCondition): void {
    emit('updateTooth', {
        patientId: props.patient.id,
        fdi: selectedFdi.value,
        condition,
    });
}
</script>

<template>
    <section class="app-surface-card p-5">
        <div
            class="mb-4 flex flex-col gap-2 border-b border-border pb-3.5 sm:flex-row sm:items-center sm:justify-between"
        >
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <h2
                        class="text-base font-semibold tracking-tight text-foreground"
                    >
                        Odontograma Interactivo FDI
                    </h2>
                    <span
                        class="rounded-full border border-primary/25 bg-primary/10 px-2.5 py-0.5 text-[11px] font-medium text-primary"
                    >
                        {{ patient.patientName }}
                    </span>
                </div>
                <p class="mt-0.5 text-xs text-muted-foreground">
                    Notación internacional FDI (32 piezas permanentes). Pulsa
                    cualquier pieza para inspeccionar o actualizar su hallazgo.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-1.5 text-[11px]">
                <span
                    class="rounded-md border border-border bg-muted/40 px-2 py-0.5 text-muted-foreground tabular-nums"
                >
                    Piezas hoy:
                    <strong class="font-semibold text-foreground">
                        {{ patient.teethInvolved.join(', ') }}
                    </strong>
                </span>
            </div>
        </div>

        <!-- Grilla de 4 cuadrantes FDI -->
        <p class="d-md-none mb-2 text-xs text-muted-foreground">
            Desliza horizontalmente para ver las 32 piezas FDI
        </p>
        <div class="clinic-dashboard-scroll-strip overflow-x-auto pb-2">
            <div class="min-w-[620px] space-y-3">
                <!-- Arcada Superior -->
                <div class="space-y-1">
                    <div
                        class="flex items-center justify-between text-[11px] font-medium text-muted-foreground"
                    >
                        <span>Q1 · Superior Derecho (18–11)</span>
                        <span>Q2 · Superior Izquierdo (21–28)</span>
                    </div>
                    <div class="grid grid-cols-16 gap-1">
                        <button
                            v-for="fdi in [...FDI_UPPER_RIGHT, ...FDI_UPPER_LEFT]"
                            :key="fdi"
                            type="button"
                            :aria-label="`Pieza FDI ${fdi} - ${getConditionMeta(getToothFinding(fdi).condition).label}`"
                            class="relative flex flex-col items-center justify-between rounded-lg border px-1 py-2 text-center transition-[color,background-color,border-color,transform] duration-150 ease-out active:scale-[0.96] focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            :class="[
                                getConditionMeta(getToothFinding(fdi).condition)
                                    .chipClass,
                                selectedFdi === fdi
                                    ? 'ring-2 ring-primary ring-offset-1 ring-offset-background'
                                    : 'hover:border-primary/50',
                                fdi === 11 ? 'mr-1' : '',
                                fdi === 21 ? 'ml-1' : '',
                            ]"
                            @click="selectedFdi = fdi"
                        >
                            <span
                                v-if="isInvolvedToday(fdi)"
                                class="absolute -top-1 -right-1 size-2 rounded-full bg-primary ring-2 ring-card"
                                title="Pieza en plan de hoy"
                            />
                            <span
                                class="text-[11px] font-semibold tabular-nums"
                            >
                                {{ fdi }}
                            </span>
                            <span
                                class="mt-1 size-2 rounded-full"
                                :class="
                                    getConditionMeta(
                                        getToothFinding(fdi).condition,
                                    ).dotClass
                                "
                            />
                            <span class="mt-1 text-[9px] font-medium opacity-80">
                                {{
                                    getConditionMeta(
                                        getToothFinding(fdi).condition,
                                    ).short
                                }}
                            </span>
                        </button>
                    </div>
                </div>

                <!-- Línea media oclusal -->
                <div class="flex items-center gap-2">
                    <div class="h-px flex-1 bg-border" />
                    <span
                        class="text-[10px] font-medium tracking-wide text-muted-foreground uppercase"
                    >
                        Plano oclusal
                    </span>
                    <div class="h-px flex-1 bg-border" />
                </div>

                <!-- Arcada Inferior -->
                <div class="space-y-1">
                    <div class="grid grid-cols-16 gap-1">
                        <button
                            v-for="fdi in [...FDI_LOWER_RIGHT, ...FDI_LOWER_LEFT]"
                            :key="fdi"
                            type="button"
                            :aria-label="`Pieza FDI ${fdi} - ${getConditionMeta(getToothFinding(fdi).condition).label}`"
                            class="relative flex flex-col items-center justify-between rounded-lg border px-1 py-2 text-center transition-[color,background-color,border-color,transform] duration-150 ease-out active:scale-[0.96] focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            :class="[
                                getConditionMeta(getToothFinding(fdi).condition)
                                    .chipClass,
                                selectedFdi === fdi
                                    ? 'ring-2 ring-primary ring-offset-1 ring-offset-background'
                                    : 'hover:border-primary/50',
                                fdi === 41 ? 'mr-1' : '',
                                fdi === 31 ? 'ml-1' : '',
                            ]"
                            @click="selectedFdi = fdi"
                        >
                            <span
                                v-if="isInvolvedToday(fdi)"
                                class="absolute -top-1 -right-1 size-2 rounded-full bg-primary ring-2 ring-card"
                                title="Pieza en plan de hoy"
                            />
                            <span class="text-[9px] font-medium opacity-80">
                                {{
                                    getConditionMeta(
                                        getToothFinding(fdi).condition,
                                    ).short
                                }}
                            </span>
                            <span
                                class="mt-1 size-2 rounded-full"
                                :class="
                                    getConditionMeta(
                                        getToothFinding(fdi).condition,
                                    ).dotClass
                                "
                            />
                            <span
                                class="mt-1 text-[11px] font-semibold tabular-nums"
                            >
                                {{ fdi }}
                            </span>
                        </button>
                    </div>
                    <div
                        class="flex items-center justify-between text-[11px] font-medium text-muted-foreground"
                    >
                        <span>Q4 · Inferior Derecho (48–41)</span>
                        <span>Q3 · Inferior Izquierdo (31–38)</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Inspector rápido de la pieza seleccionada -->
        <div
            class="mt-4 rounded-xl bg-muted/35 p-3.5"
        >
            <div
                class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between"
            >
                <div class="space-y-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <span
                            class="text-sm font-semibold text-foreground tabular-nums"
                        >
                            Pieza {{ selectedFdi }}
                        </span>
                        <span class="text-xs text-muted-foreground">
                            · {{ quadrantLabel(selectedFdi) }}
                        </span>
                        <span
                            class="rounded-full border px-2 py-0.5 text-[11px] font-medium"
                            :class="activeMeta.chipClass"
                        >
                            {{ activeMeta.label }}
                        </span>
                        <span
                            v-if="activeFinding.surfaces"
                            class="rounded border border-border bg-card px-1.5 py-0.5 text-[11px] font-medium text-muted-foreground"
                        >
                            Caras: {{ activeFinding.surfaces }}
                        </span>
                    </div>
                    <p class="text-xs leading-relaxed text-muted-foreground">
                        {{
                            activeFinding.note ||
                            'Sin hallazgos patológicos registrados para esta pieza.'
                        }}
                    </p>
                </div>
            </div>

            <div class="mt-3 flex flex-wrap items-center gap-1.5 border-t border-border pt-3">
                <span class="mr-1 text-[11px] font-medium text-muted-foreground">
                    Marcar estado:
                </span>
                <button
                    v-for="opt in CONDITION_OPTIONS"
                    :key="opt.value"
                    type="button"
                    class="inline-flex min-h-10 sm:min-h-0 items-center gap-1.5 rounded-md border px-3 py-1.5 text-xs font-medium transition-[color,background-color,border-color,transform] duration-150 ease-out active:scale-[0.97] focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none sm:px-2 sm:py-1 sm:text-[11px]"
                    :class="
                        activeFinding.condition === opt.value
                            ? 'border-primary bg-primary/10 text-primary'
                            : 'border-border bg-card text-muted-foreground hover:bg-muted/40 hover:text-foreground'
                    "
                    @click="selectCondition(opt.value)"
                >
                    <span class="size-1.5 rounded-full" :class="opt.dotClass" />
                    {{ opt.label }}
                </button>
            </div>
        </div>
    </section>
</template>
