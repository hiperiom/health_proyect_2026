<script setup lang="ts">
import {
    AlertTriangle,
    Calculator,
    CheckCircle2,
    FileText,
    HeartPulse,
    Phone,
    Scan,
    ShieldAlert,
} from '@lucide/vue';
import { computed } from 'vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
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
    DentalAppointmentItem,
    DentalSpecialtyKey,
} from '@/types/dental_dashboard';

const props = defineProps<{
    open: boolean;
    patient: DentalAppointmentItem | null;
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
    openCalculator: [patient: DentalAppointmentItem];
}>();

function specialtyLabel(key: DentalSpecialtyKey): string {
    const map: Record<DentalSpecialtyKey, string> = {
        operatoria: 'Operatoria',
        endodoncia: 'Endodoncia',
        ortodoncia: 'Ortodoncia',
        cirugia: 'Cirugía Oral',
        periodoncia: 'Periodoncia',
        rehabilitacion: 'Rehabilitación',
    };
    return map[key];
}

const activeFindings = computed(() => {
    if (!props.patient) {
        return [];
    }
    return Object.values(props.patient.odontogram)
        .filter((f) => f.condition !== 'sano')
        .sort((a, b) => a.fdi - b.fdi);
});
</script>

<template>
    <Sheet :open="open" @update:open="emit('update:open', $event)">
        <SheetContent class="flex w-full flex-col sm:max-w-lg">
            <SheetHeader class="border-b border-border pb-4">
                <div class="flex flex-wrap items-center gap-2">
                    <SheetTitle class="text-base font-semibold text-foreground">
                        Ficha Clínica Odontológica
                    </SheetTitle>
                    <Badge variant="secondary" class="text-[11px]">
                        Solo lectura
                    </Badge>
                </div>
                <SheetDescription class="text-xs text-muted-foreground">
                    Antecedentes sistémicos, clasificación ASA, hallazgos FDI y
                    plan operatorio de la cita.
                </SheetDescription>
            </SheetHeader>

            <div
                v-if="patient"
                class="flex-1 space-y-5 overflow-y-auto px-1 py-4"
            >
                <!-- Identidad del paciente -->
                <div
                    class="flex items-start justify-between gap-3 rounded-xl border border-border bg-muted/25 p-3.5"
                >
                    <div class="min-w-0">
                        <h3 class="text-base font-semibold text-foreground">
                            {{ patient.patientName }}
                        </h3>
                        <p
                            class="mt-0.5 text-xs text-muted-foreground tabular-nums"
                        >
                            {{ patient.documentId }} · {{ patient.age }} años ·
                            {{ patient.weightKg }} kg
                        </p>
                        <p
                            class="mt-1 flex items-center gap-1.5 text-xs text-muted-foreground tabular-nums"
                        >
                            <Phone class="size-3 text-primary" />
                            {{ patient.phone }}
                        </p>
                    </div>
                    <div class="flex shrink-0 flex-col items-end gap-1.5">
                        <span
                            class="rounded-full border border-primary/25 bg-primary/10 px-2.5 py-0.5 text-[11px] font-semibold text-primary"
                        >
                            {{ specialtyLabel(patient.specialty) }}
                        </span>
                        <span
                            class="rounded border border-border bg-card px-2 py-0.5 text-[11px] font-semibold text-foreground"
                        >
                            {{ patient.asaClass }}
                        </span>
                    </div>
                </div>

                <!-- Alertas médicas odontológicas -->
                <div
                    v-if="patient.medicalAlerts.length > 0"
                    class="rounded-xl border border-amber-500/30 bg-amber-500/10 p-3"
                >
                    <p
                        class="flex items-center gap-1.5 text-xs font-semibold text-amber-800 dark:text-amber-200"
                    >
                        <AlertTriangle class="size-3.5 shrink-0" />
                        Alertas médicas y precauciones anestésicas
                    </p>
                    <ul
                        class="mt-1.5 list-disc space-y-0.5 pl-4 text-xs text-amber-900 dark:text-amber-100"
                    >
                        <li
                            v-for="(alert, idx) in patient.medicalAlerts"
                            :key="idx"
                        >
                            {{ alert }}
                        </li>
                    </ul>
                </div>

                <!-- Parámetros clínicos -->
                <div class="grid grid-cols-2 gap-2.5 text-xs">
                    <div class="rounded-lg border border-border bg-card p-3">
                        <p
                            class="flex items-center gap-1 text-[11px] text-muted-foreground"
                        >
                            <HeartPulse class="size-3 text-primary" />
                            Tensión arterial
                        </p>
                        <p
                            class="mt-1 text-sm font-semibold text-foreground tabular-nums"
                        >
                            {{ patient.bloodPressure }}
                        </p>
                    </div>
                    <div class="rounded-lg border border-border bg-card p-3">
                        <p
                            class="flex items-center gap-1 text-[11px] text-muted-foreground"
                        >
                            <FileText class="size-3 text-primary" />
                            Consentimiento
                        </p>
                        <p
                            class="mt-1 flex items-center gap-1 text-sm font-semibold"
                            :class="
                                patient.consentSigned
                                    ? 'text-primary'
                                    : 'text-destructive'
                            "
                        >
                            <CheckCircle2
                                v-if="patient.consentSigned"
                                class="size-3.5"
                            />
                            <ShieldAlert v-else class="size-3.5" />
                            {{
                                patient.consentSigned
                                    ? 'Firmado'
                                    : 'Pendiente firma'
                            }}
                        </p>
                    </div>
                </div>

                <!-- Procedimiento de hoy -->
                <div class="space-y-1.5">
                    <h4
                        class="text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                    >
                        Procedimiento programado
                    </h4>
                    <div
                        class="space-y-1.5 rounded-lg border border-border bg-muted/25 p-3 text-xs"
                    >
                        <p class="text-sm leading-relaxed text-foreground">
                            {{ patient.procedure }}
                        </p>
                        <div
                            class="flex flex-wrap items-center gap-2 pt-1 text-muted-foreground"
                        >
                            <span>{{ patient.chairLabel }}</span>
                            <span>·</span>
                            <span class="tabular-nums">
                                Piezas FDI:
                                <strong class="text-foreground">{{
                                    patient.teethInvolved.join(', ')
                                }}</strong>
                            </span>
                            <template v-if="patient.vitaShade">
                                <span>·</span>
                                <span>
                                    Color Vita:
                                    <strong class="text-foreground">{{
                                        patient.vitaShade
                                    }}</strong>
                                </span>
                            </template>
                        </div>
                    </div>
                </div>

                <!-- Estado periodontal e imagen -->
                <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                    <div class="rounded-lg border border-border bg-card p-3">
                        <p class="text-[11px] text-muted-foreground">
                            Evaluación periodontal
                        </p>
                        <p class="mt-0.5 text-xs font-medium text-foreground">
                            {{ patient.periodontalIndex }}
                        </p>
                    </div>
                    <div class="rounded-lg border border-border bg-card p-3">
                        <p
                            class="flex items-center gap-1 text-[11px] text-muted-foreground"
                        >
                            <Scan class="size-3 text-primary" />
                            Última imagenología
                        </p>
                        <p class="mt-0.5 text-xs font-medium text-foreground">
                            {{ patient.lastRadiograph }}
                        </p>
                    </div>
                </div>

                <!-- Resumen de hallazgos del odontograma -->
                <div class="space-y-2">
                    <h4
                        class="text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                    >
                        Hallazgos registrados en odontograma ({{
                            activeFindings.length
                        }})
                    </h4>
                    <div
                        v-if="activeFindings.length === 0"
                        class="rounded-lg border border-dashed border-border p-3 text-xs text-muted-foreground"
                    >
                        Sin hallazgos registrados fuera de lo normal.
                    </div>
                    <ul v-else class="space-y-1.5">
                        <li
                            v-for="finding in activeFindings"
                            :key="finding.fdi"
                            class="rounded-lg border border-border bg-muted/20 px-3 py-2 text-xs"
                        >
                            <div class="flex items-center justify-between gap-2">
                                <span
                                    class="font-semibold text-foreground tabular-nums"
                                >
                                    Pieza {{ finding.fdi }}
                                    <span
                                        v-if="finding.surfaces"
                                        class="font-normal text-muted-foreground"
                                    >
                                        ({{ finding.surfaces }})
                                    </span>
                                </span>
                                <span
                                    class="rounded bg-card px-1.5 py-0.5 text-[10px] font-medium text-muted-foreground uppercase ring-1 ring-border"
                                >
                                    {{ finding.condition }}
                                </span>
                            </div>
                            <p
                                v-if="finding.note"
                                class="mt-0.5 text-[11px] text-muted-foreground"
                            >
                                {{ finding.note }}
                            </p>
                        </li>
                    </ul>
                </div>
            </div>

            <SheetFooter class="crud-sheet-footer">
                <SheetClose as-child>
                    <Button type="button" variant="outline">Cerrar</Button>
                </SheetClose>
                <Button
                    v-if="patient"
                    type="button"
                    class="gap-1.5"
                    @click="emit('openCalculator', patient)"
                >
                    <Calculator class="size-4" />
                    Calcular carpules ({{ patient.weightKg }} kg)
                </Button>
            </SheetFooter>
        </SheetContent>
    </Sheet>
</template>
