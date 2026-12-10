<script setup lang="ts">
import { AlertTriangle, Calculator, Info } from '@lucide/vue';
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
import { DENTAL_ANESTHETIC_PRESETS } from '@/data/dentalDashboardMock';
import type { DentalAnestheticPreset } from '@/types/dental_dashboard';

const props = defineProps<{
    open: boolean;
    initialWeightKg?: number | null;
    initialPatientName?: string | null;
    initialAsaClass?: 'ASA I' | 'ASA II' | 'ASA III' | null;
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
}>();

const selectedPresetId = ref<string>(DENTAL_ANESTHETIC_PRESETS[0].id);
const weightKg = ref<string>('70');

watch(
    () => [props.open, props.initialWeightKg, props.initialAsaClass] as const,
    ([isOpen, newWeight, asa]) => {
        if (!isOpen) {
            return;
        }
        if (typeof newWeight === 'number' && newWeight > 0) {
            weightKg.value = String(newWeight);
        }
        if (asa === 'ASA III') {
            selectedPresetId.value = 'mepivacaine-3-plain';
        }
    },
    { immediate: true },
);

const activePreset = computed<DentalAnestheticPreset>(
    () =>
        DENTAL_ANESTHETIC_PRESETS.find(
            (p) => p.id === selectedPresetId.value,
        ) ?? DENTAL_ANESTHETIC_PRESETS[0],
);

const maxDoseMg = computed(() => {
    const w = Number.parseFloat(weightKg.value);
    if (!Number.isFinite(w) || w <= 0) {
        return 0;
    }
    return Math.min(w * activePreset.value.maxMgPerKg, activePreset.value.absoluteMaxMg);
});

const maxCarpules = computed(() => {
    if (maxDoseMg.value <= 0) {
        return 0;
    }
    return maxDoseMg.value / activePreset.value.mgPerCarpule;
});

const hasCardiovascularLimit = computed(
    () =>
        (props.initialAsaClass === 'ASA II' ||
            props.initialAsaClass === 'ASA III') &&
        activePreset.value.id !== 'mepivacaine-3-plain',
);
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="sm:max-w-lg">
            <DialogHeader>
                <DialogTitle
                    class="flex items-center gap-2 text-base font-semibold text-foreground"
                >
                    <Calculator class="size-4 text-primary" />
                    Calculadora de Anestésico Local (Carpules 1.8 ml)
                </DialogTitle>
                <DialogDescription class="text-xs text-muted-foreground">
                    <template v-if="initialPatientName">
                        Dosis máxima recomendada (guía Malamed) para
                        <span class="font-semibold text-foreground">{{
                            initialPatientName
                        }}</span>
                        <span v-if="initialAsaClass">
                            · {{ initialAsaClass }}</span
                        >.
                    </template>
                    <template v-else>
                        Calcula la dosis máxima segura en miligramos y número de
                        carpules de 1.8 ml según peso corporal y solución
                        anestésica.
                    </template>
                </DialogDescription>
            </DialogHeader>

            <div class="space-y-4 py-1">
                <!-- Selección de solución anestésica -->
                <div class="space-y-1.5">
                    <p
                        class="text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                    >
                        Solución anestésica (carpule 1.8 ml)
                    </p>
                    <div class="grid grid-cols-1 gap-1.5 sm:grid-cols-2">
                        <button
                            v-for="preset in DENTAL_ANESTHETIC_PRESETS"
                            :key="preset.id"
                            type="button"
                            class="rounded-lg border px-3 py-2 text-left text-xs transition-colors"
                            :class="
                                selectedPresetId === preset.id
                                    ? 'border-primary bg-primary/10 font-semibold text-primary'
                                    : 'border-border bg-card text-foreground hover:bg-muted/40'
                            "
                            @click="selectedPresetId = preset.id"
                        >
                            <p>{{ preset.name }}</p>
                            <p
                                class="mt-0.5 text-[11px] font-normal text-muted-foreground tabular-nums"
                            >
                                {{ preset.mgPerCarpule }} mg/carpule · Máx.
                                {{ preset.maxMgPerKg }} mg/kg
                            </p>
                        </button>
                    </div>
                </div>

                <!-- Peso corporal -->
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div class="space-y-1.5">
                        <Label for="dental_calc_weight">
                            Peso del paciente (kg)
                        </Label>
                        <Input
                            id="dental_calc_weight"
                            v-model="weightKg"
                            name="dental_calc_weight"
                            type="number"
                            step="1"
                            min="10"
                            max="200"
                            class="tabular-nums"
                        />
                    </div>
                    <div
                        class="flex flex-col justify-center rounded-lg border border-border bg-muted/25 px-3 py-2 text-xs"
                    >
                        <span class="text-[11px] text-muted-foreground">
                            Vasoconstrictor
                        </span>
                        <span class="mt-0.5 font-medium text-foreground">
                            {{ activePreset.vasoconstrictor }}
                        </span>
                    </div>
                </div>

                <!-- Alerta ASA II/III -->
                <div
                    v-if="hasCardiovascularLimit"
                    class="flex items-start gap-2 rounded-lg border border-amber-500/35 bg-amber-500/10 p-2.5 text-xs text-amber-900 dark:text-amber-100"
                >
                    <AlertTriangle class="mt-0.5 size-4 shrink-0 text-amber-600 dark:text-amber-400" />
                    <span>
                        Paciente <strong>{{ initialAsaClass }}</strong>: la
                        dosis máxima de <strong>epinefrina 1:100.000</strong> se
                        restringe a <strong>0.04 mg (~2 carpules)</strong> por
                        sesión. Considera Mepivacaína 3% sin vasoconstrictor si
                        se requiere refuerzo.
                    </span>
                </div>

                <!-- Resultado -->
                <div
                    class="grid grid-cols-2 gap-3 rounded-xl border border-primary/25 bg-primary/5 p-4"
                >
                    <div>
                        <p class="text-xs font-medium text-muted-foreground">
                            Dosis máxima de sal
                        </p>
                        <p
                            class="mt-1 text-2xl font-semibold tracking-tight text-foreground tabular-nums"
                        >
                            {{ maxDoseMg.toFixed(0) }}
                            <span
                                class="text-sm font-normal text-muted-foreground"
                                >mg</span
                            >
                        </p>
                        <p
                            class="mt-0.5 text-[11px] text-muted-foreground tabular-nums"
                        >
                            Tope absoluto: {{ activePreset.absoluteMaxMg }} mg
                        </p>
                    </div>
                    <div>
                        <p class="text-xs font-medium text-muted-foreground">
                            Máximo de carpules (1.8 ml)
                        </p>
                        <p
                            class="mt-1 text-2xl font-semibold tracking-tight text-primary tabular-nums"
                        >
                            {{ Math.floor(maxCarpules * 10) / 10 }}
                            <span class="text-sm font-normal text-primary/80"
                                >carpules</span
                            >
                        </p>
                        <p
                            class="mt-0.5 text-[11px] text-muted-foreground tabular-nums"
                        >
                            ({{ activePreset.mgPerCarpule }} mg por carpule)
                        </p>
                    </div>
                </div>

                <p
                    class="flex items-start gap-2 rounded-lg border border-border bg-muted/30 p-2.5 text-[11px] leading-relaxed text-muted-foreground"
                >
                    <Info class="mt-0.5 size-3.5 shrink-0 text-primary" />
                    {{ activePreset.clinicalNote }}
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
