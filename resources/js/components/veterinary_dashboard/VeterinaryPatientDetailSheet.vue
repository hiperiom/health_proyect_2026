<script setup lang="ts">
import {
    AlertTriangle,
    Calculator,
    Cat,
    Dog,
    HeartPulse,
    PawPrint,
    Phone,
    ShieldCheck,
    Thermometer,
    Wind,
} from '@lucide/vue';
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
    VeterinaryAppointmentItem,
    VeterinarySpecies,
} from '@/types/veterinary_dashboard';

defineProps<{
    open: boolean;
    patient: VeterinaryAppointmentItem | null;
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
    openCalculator: [patient: VeterinaryAppointmentItem];
}>();

function speciesLabel(species: VeterinarySpecies): string {
    if (species === 'canino') {
        return 'Canino';
    }
    if (species === 'felino') {
        return 'Felino';
    }
    return 'Exótico';
}

function acuityBadgeClass(acuity: VeterinaryAppointmentItem['acuity']): string {
    if (acuity === 'critico') {
        return 'border-destructive/30 bg-destructive/10 text-destructive';
    }
    if (acuity === 'prioritario') {
        return 'border-amber-500/30 bg-amber-500/10 text-amber-700 dark:text-amber-300';
    }
    if (acuity === 'observacion') {
        return 'border-sky-500/30 bg-sky-500/10 text-sky-700 dark:text-sky-300';
    }
    return 'border-primary/25 bg-primary/10 text-primary';
}

function acuityLabel(acuity: VeterinaryAppointmentItem['acuity']): string {
    if (acuity === 'critico') {
        return 'Crítico';
    }
    if (acuity === 'prioritario') {
        return 'Prioritario';
    }
    if (acuity === 'observacion') {
        return 'Observación';
    }
    return 'Estable';
}
</script>

<template>
    <Sheet :open="open" @update:open="emit('update:open', $event)">
        <SheetContent class="flex w-full flex-col sm:max-w-lg">
            <SheetHeader class="border-b border-border pb-4">
                <div class="flex flex-wrap items-center gap-2">
                    <SheetTitle class="text-base font-semibold text-foreground">
                        Ficha Clínica Veterinaria
                    </SheetTitle>
                    <Badge variant="secondary" class="text-[11px]">
                        Solo lectura
                    </Badge>
                </div>
                <SheetDescription class="text-xs text-muted-foreground">
                    Reseña del paciente, constantes fisiológicas por especie,
                    alertas clínicas y datos del tutor responsable.
                </SheetDescription>
            </SheetHeader>

            <div
                v-if="patient"
                class="flex-1 space-y-5 overflow-y-auto px-1 py-4"
            >
                <!-- Identidad de la mascota -->
                <div
                    class="flex items-start justify-between gap-3 rounded-xl border border-border bg-muted/25 p-3.5"
                >
                    <div class="flex min-w-0 items-center gap-3">
                        <div
                            class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary"
                        >
                            <Dog
                                v-if="patient.species === 'canino'"
                                class="size-5"
                            />
                            <Cat
                                v-else-if="patient.species === 'felino'"
                                class="size-5"
                            />
                            <PawPrint v-else class="size-5" />
                        </div>
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <h3
                                    class="truncate text-base font-semibold text-foreground"
                                >
                                    {{ patient.petName }}
                                </h3>
                                <span
                                    class="rounded-md border border-border bg-card px-1.5 py-0.5 text-[11px] font-medium text-muted-foreground"
                                >
                                    {{ speciesLabel(patient.species) }}
                                </span>
                            </div>
                            <p class="mt-0.5 text-xs text-muted-foreground">
                                {{ patient.breed }} ·
                                {{ patient.sexReproductive }}
                            </p>
                            <p
                                class="mt-0.5 font-mono text-[11px] text-muted-foreground tabular-nums"
                            >
                                {{ patient.recordCode }} · Microchip:
                                {{ patient.microchip }}
                            </p>
                        </div>
                    </div>

                    <span
                        class="inline-flex shrink-0 items-center rounded-full border px-2.5 py-0.5 text-[11px] font-semibold"
                        :class="acuityBadgeClass(patient.acuity)"
                    >
                        {{ acuityLabel(patient.acuity) }}
                    </span>
                </div>

                <!-- Datos biométricos y tutor -->
                <div class="grid grid-cols-2 gap-2.5">
                    <div
                        class="rounded-lg border border-border bg-card p-3"
                    >
                        <p class="text-[11px] font-medium text-muted-foreground">
                            Peso registrado
                        </p>
                        <p
                            class="mt-0.5 text-lg font-semibold text-foreground tabular-nums"
                        >
                            {{ patient.weightKg.toFixed(2) }} kg
                        </p>
                        <p class="text-[11px] text-muted-foreground">
                            Edad: {{ patient.ageLabel }}
                        </p>
                    </div>
                    <div
                        class="rounded-lg border border-border bg-card p-3"
                    >
                        <p class="text-[11px] font-medium text-muted-foreground">
                            Tutor responsable
                        </p>
                        <p
                            class="mt-0.5 truncate text-sm font-semibold text-foreground"
                        >
                            {{ patient.tutorName }}
                        </p>
                        <p
                            class="mt-0.5 flex items-center gap-1 text-[11px] text-muted-foreground tabular-nums"
                        >
                            <Phone class="size-3 shrink-0 text-primary" />
                            {{ patient.tutorPhone }}
                        </p>
                    </div>
                </div>

                <!-- Alertas clínicas -->
                <div
                    v-if="patient.clinicalAlerts.length > 0"
                    class="rounded-xl border border-amber-500/30 bg-amber-500/10 p-3"
                >
                    <p
                        class="flex items-center gap-1.5 text-xs font-semibold text-amber-800 dark:text-amber-200"
                    >
                        <AlertTriangle class="size-3.5 shrink-0" />
                        Alertas de manejo y seguridad clínica
                    </p>
                    <ul
                        class="mt-1.5 list-disc space-y-0.5 pl-4 text-xs text-amber-900 dark:text-amber-100"
                    >
                        <li
                            v-for="(alert, index) in patient.clinicalAlerts"
                            :key="index"
                        >
                            {{ alert }}
                        </li>
                    </ul>
                </div>

                <!-- Motivo de consulta -->
                <div class="space-y-1.5">
                    <h4
                        class="text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                    >
                        Motivo de consulta y ubicación
                    </h4>
                    <div
                        class="rounded-lg border border-border bg-muted/25 p-3 text-sm leading-relaxed text-foreground"
                    >
                        <p>{{ patient.chiefComplaint }}</p>
                        <p class="mt-1.5 text-xs text-muted-foreground">
                            Consultorio asignado:
                            <span class="font-medium text-foreground">{{
                                patient.boxLabel
                            }}</span>
                        </p>
                    </div>
                </div>

                <!-- Constantes fisiológicas veterinarias -->
                <div class="space-y-2">
                    <h4
                        class="text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                    >
                        Constantes fisiológicas de triaje
                    </h4>
                    <div class="grid grid-cols-3 gap-2">
                        <div
                            class="rounded-lg border border-border bg-card p-2.5"
                        >
                            <div
                                class="flex items-center gap-1 text-[11px] text-muted-foreground"
                            >
                                <Thermometer class="size-3 text-primary" />
                                Temp. rectal
                            </div>
                            <p
                                class="mt-1 text-sm font-semibold text-foreground tabular-nums"
                            >
                                {{ patient.vitals.tempC.toFixed(1) }} °C
                            </p>
                        </div>
                        <div
                            class="rounded-lg border border-border bg-card p-2.5"
                        >
                            <div
                                class="flex items-center gap-1 text-[11px] text-muted-foreground"
                            >
                                <HeartPulse class="size-3 text-primary" />
                                Frec. cardíaca
                            </div>
                            <p
                                class="mt-1 text-sm font-semibold text-foreground tabular-nums"
                            >
                                {{ patient.vitals.heartRateBpm }} lpm
                            </p>
                        </div>
                        <div
                            class="rounded-lg border border-border bg-card p-2.5"
                        >
                            <div
                                class="flex items-center gap-1 text-[11px] text-muted-foreground"
                            >
                                <Wind class="size-3 text-primary" />
                                Frec. resp.
                            </div>
                            <p
                                class="mt-1 text-sm font-semibold text-foreground tabular-nums"
                            >
                                {{ patient.vitals.respRateRpm }} rpm
                            </p>
                        </div>
                    </div>

                    <div
                        class="grid grid-cols-3 gap-2 rounded-lg border border-border bg-muted/20 p-2.5 text-xs"
                    >
                        <div>
                            <p class="text-[11px] text-muted-foreground">TRC</p>
                            <p class="font-medium text-foreground tabular-nums">
                                {{ patient.vitals.crtSeconds }}
                            </p>
                        </div>
                        <div>
                            <p class="text-[11px] text-muted-foreground">
                                Mucosas
                            </p>
                            <p class="font-medium text-foreground">
                                {{ patient.vitals.mucousMembranes }}
                            </p>
                        </div>
                        <div>
                            <p class="text-[11px] text-muted-foreground">
                                Hidratación
                            </p>
                            <p class="font-medium text-foreground">
                                {{ patient.vitals.hydrationStatus }}
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Medicina preventiva -->
                <div
                    class="flex items-center justify-between gap-3 rounded-lg border border-border bg-card px-3.5 py-2.5 text-xs"
                >
                    <div class="flex items-center gap-2">
                        <ShieldCheck
                            class="size-4 shrink-0"
                            :class="
                                patient.vaccinesUpToDate
                                    ? 'text-primary'
                                    : 'text-amber-600 dark:text-amber-400'
                            "
                        />
                        <div>
                            <p class="font-medium text-foreground">
                                Plan sanitario:
                                {{
                                    patient.vaccinesUpToDate
                                        ? 'Vacunas al día'
                                        : 'Requiere actualización'
                                }}
                            </p>
                            <p class="text-[11px] text-muted-foreground">
                                Última desparasitación:
                                {{ patient.lastDeworming }}
                            </p>
                        </div>
                    </div>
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
                    Calcular dosis ({{ patient.weightKg.toFixed(1) }} kg)
                </Button>
            </SheetFooter>
        </SheetContent>
    </Sheet>
</template>
