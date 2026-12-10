<script setup lang="ts">
import { Calculator, Info } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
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
import { VETERINARY_DOSE_PRESETS } from '@/data/veterinaryDashboardMock';
import type { VeterinaryDosePreset } from '@/types/veterinary_dashboard';

const props = defineProps<{
    open: boolean;
    initialWeightKg?: number | null;
    initialPatientName?: string | null;
    initialSpecies?: 'canino' | 'felino' | 'exotico' | null;
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
}>();

const selectedPresetId = ref<string>(VETERINARY_DOSE_PRESETS[0].id);
const weightKg = ref<string>('12.0');
const doseMgKg = ref<string>(String(VETERINARY_DOSE_PRESETS[0].doseMgKg));
const concentrationMgMl = ref<string>(
    String(VETERINARY_DOSE_PRESETS[0].concentrationMgMl),
);

watch(
    () => [props.open, props.initialWeightKg, props.initialSpecies] as const,
    ([isOpen, newWeight, newSpecies]) => {
        if (!isOpen) {
            return;
        }
        if (typeof newWeight === 'number' && newWeight > 0) {
            weightKg.value = newWeight.toFixed(2);
        }
        if (newSpecies === 'felino') {
            const catPreset = VETERINARY_DOSE_PRESETS.find(
                (p) => p.id === 'meloxicam-cat',
            );
            if (catPreset) {
                applyPreset(catPreset);
            }
        } else if (newSpecies === 'canino') {
            const dogPreset = VETERINARY_DOSE_PRESETS.find(
                (p) => p.id === 'meloxicam-dog',
            );
            if (dogPreset) {
                applyPreset(dogPreset);
            }
        }
    },
    { immediate: true },
);

const activePreset = computed(
    () =>
        VETERINARY_DOSE_PRESETS.find((p) => p.id === selectedPresetId.value) ??
        null,
);

function applyPreset(preset: VeterinaryDosePreset): void {
    selectedPresetId.value = preset.id;
    doseMgKg.value = String(preset.doseMgKg);
    concentrationMgMl.value = String(preset.concentrationMgMl);
}

const totalDoseMg = computed(() => {
    const w = Number.parseFloat(weightKg.value);
    const d = Number.parseFloat(doseMgKg.value);
    if (!Number.isFinite(w) || !Number.isFinite(d) || w <= 0 || d <= 0) {
        return 0;
    }
    return w * d;
});

const volumeMl = computed(() => {
    const c = Number.parseFloat(concentrationMgMl.value);
    if (totalDoseMg.value <= 0 || !Number.isFinite(c) || c <= 0) {
        return 0;
    }
    return totalDoseMg.value / c;
});
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="sm:max-w-lg">
            <DialogHeader>
                <DialogTitle
                    class="flex items-center gap-2 text-base font-semibold text-foreground"
                >
                    <Calculator class="size-4 text-primary" />
                    Calculadora Rápida de Dosis Veterinaria (mg/kg)
                </DialogTitle>
                <DialogDescription class="text-xs text-muted-foreground">
                    <template v-if="initialPatientName">
                        Cálculo clínico pre-cargado para
                        <span class="font-semibold text-foreground">{{
                            initialPatientName
                        }}</span
                        >. Verifica siempre la especie y función renal/hepática.
                    </template>
                    <template v-else>
                        Calcula la dosis total en miligramos y el volumen a
                        administrar según el peso vivo y la concentración del
                        fármaco.
                    </template>
                </DialogDescription>
            </DialogHeader>

            <div class="space-y-4 py-1">
                <!-- Presets rápidos -->
                <div class="space-y-1.5">
                    <p
                        class="text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                    >
                        Fármacos frecuentes de clínica
                    </p>
                    <div class="flex flex-wrap gap-1.5">
                        <button
                            v-for="preset in VETERINARY_DOSE_PRESETS"
                            :key="preset.id"
                            type="button"
                            class="rounded-md border px-2.5 py-1 text-xs font-medium transition-colors"
                            :class="
                                selectedPresetId === preset.id
                                    ? 'border-primary bg-primary/10 text-primary'
                                    : 'border-border bg-card text-muted-foreground hover:bg-muted/40 hover:text-foreground'
                            "
                            @click="applyPreset(preset)"
                        >
                            {{ preset.name }}
                        </button>
                    </div>
                    <p
                        v-if="activePreset"
                        class="text-[11px] text-muted-foreground"
                    >
                        {{ activePreset.speciesNote }} · Vía:
                        {{ activePreset.route }}
                    </p>
                </div>

                <!-- Campos numéricos -->
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <div class="space-y-1.5">
                        <Label for="vet_calc_weight">Peso vivo (kg)</Label>
                        <Input
                            id="vet_calc_weight"
                            v-model="weightKg"
                            name="vet_calc_weight"
                            type="number"
                            step="0.05"
                            min="0.1"
                            class="tabular-nums"
                        />
                    </div>
                    <div class="space-y-1.5">
                        <Label for="vet_calc_dose">Dosis (mg/kg)</Label>
                        <Input
                            id="vet_calc_dose"
                            v-model="doseMgKg"
                            name="vet_calc_dose"
                            type="number"
                            step="0.01"
                            min="0.01"
                            class="tabular-nums"
                        />
                    </div>
                    <div class="space-y-1.5">
                        <Label for="vet_calc_conc">Conc. (mg/ml)</Label>
                        <Input
                            id="vet_calc_conc"
                            v-model="concentrationMgMl"
                            name="vet_calc_conc"
                            type="number"
                            step="0.1"
                            min="0.1"
                            class="tabular-nums"
                        />
                    </div>
                </div>

                <!-- Resultado -->
                <div
                    class="grid grid-cols-2 gap-3 rounded-xl border border-primary/25 bg-primary/5 p-4"
                >
                    <div>
                        <p class="text-xs font-medium text-muted-foreground">
                            Dosis total requerida
                        </p>
                        <p
                            class="mt-1 text-2xl font-semibold tracking-tight text-foreground tabular-nums"
                        >
                            {{ totalDoseMg.toFixed(2) }}
                            <span class="text-sm font-normal text-muted-foreground"
                                >mg</span
                            >
                        </p>
                    </div>
                    <div>
                        <p class="text-xs font-medium text-muted-foreground">
                            Volumen a administrar
                        </p>
                        <p
                            class="mt-1 text-2xl font-semibold tracking-tight text-primary tabular-nums"
                        >
                            {{ volumeMl.toFixed(2) }}
                            <span class="text-sm font-normal text-primary/80"
                                >ml</span
                            >
                        </p>
                    </div>
                </div>

                <p
                    class="flex items-start gap-2 rounded-lg border border-border bg-muted/30 p-2.5 text-[11px] leading-relaxed text-muted-foreground"
                >
                    <Info class="mt-0.5 size-3.5 shrink-0 text-primary" />
                    Herramienta de apoyo posológico. Confirma contraindicaciones
                    por especie (ej. sensibilidad felina a AINEs y paracetamol)
                    antes de administrar.
                </p>
            </div>

            <DialogFooter>
                <DialogClose as-child>
                    <Button type="button" variant="outline">Cerrar</Button>
                </DialogClose>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
