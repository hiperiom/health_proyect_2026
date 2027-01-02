<script setup lang="ts">
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { useRoleRouting } from '@/composables/useRoleRouting';
import type { TimelineEpisodeSummary } from '@/types/clinical_timeline';
import { useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps<{
    open: boolean;
    recordId: number;
    episodes: TimelineEpisodeSummary[];
}>();

const { moduleUrl } = useRoleRouting();

const emit = defineEmits<{
    'update:open': [value: boolean];
}>();

const form = useForm({
    clinical_episode_id: '' as string | number,
    weight_kg: '',
    height_cm: '',
    systolic_bp: '',
    diastolic_bp: '',
    heart_rate: '',
    respiratory_rate: '',
    temperature_c: '',
    spo2: '',
    glucose_mg_dl: '',
    pain_scale: '',
    triage_level: '',
    notes: '',
});

const computedBmi = computed(() => {
    const w = Number(form.weight_kg);
    const h = Number(form.height_cm);
    if (!w || !h || h <= 0) {
        return null;
    }
    const m = h / 100;
    return (w / (m * m)).toFixed(2);
});

function submit(): void {
    form.post(moduleUrl(`/clinical-timeline/${props.recordId}/vitals`), {
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
            emit('update:open', false);
        },
    });
}
</script>

<template>
    <Sheet :open="open" @update:open="emit('update:open', $event)">
        <SheetContent side="right" class="clinic-glass-overlay p-4 overflow-auto" style="max-width: 520px; width: 100%">
            <SheetHeader class="mb-3">
                <SheetTitle>Registrar Triaje y Signos Vitales</SheetTitle>
                <SheetDescription>
                    El IMC se calcula automáticamente. Al guardar queda firmado en la historia longitudinal.
                </SheetDescription>
            </SheetHeader>

            <form class="d-flex flex-column gap-3" @submit.prevent="submit">
                <div class="row g-2">
                    <div class="col-12 col-sm-7">
                        <label class="form-label clinic-text-xs fw-semibold" for="vs-ep">Encuentro / Episodio</label>
                        <select id="vs-ep" v-model="form.clinical_episode_id" class="form-select form-select-sm">
                            <option value="">General</option>
                            <option v-for="ep in episodes" :key="ep.id" :value="ep.id">
                                {{ ep.episode_code }} · {{ ep.episode_type_label }}
                            </option>
                        </select>
                    </div>
                    <div class="col-12 col-sm-5">
                        <label class="form-label clinic-text-xs fw-semibold" for="vs-triage">Triaje</label>
                        <select id="vs-triage" v-model="form.triage_level" class="form-select form-select-sm">
                            <option value="">No aplica</option>
                            <option value="I">I — Resucitación</option>
                            <option value="II">II — Emergencia</option>
                            <option value="III">III — Urgencia</option>
                            <option value="IV">IV — Menor</option>
                            <option value="V">V — No urgente</option>
                        </select>
                    </div>
                </div>

                <div class="row g-2">
                    <div class="col-4">
                        <label class="form-label clinic-text-xs" for="vs-weight">Peso (kg)</label>
                        <input id="vs-weight" v-model="form.weight_kg" type="number" step="0.1" class="form-control form-control-sm" />
                    </div>
                    <div class="col-4">
                        <label class="form-label clinic-text-xs" for="vs-height">Talla (cm)</label>
                        <input id="vs-height" v-model="form.height_cm" type="number" step="0.1" class="form-control form-control-sm" />
                    </div>
                    <div class="col-4">
                        <label class="form-label clinic-text-xs">IMC calculado</label>
                        <div class="form-control form-control-sm bg-body-secondary fw-bold">
                            {{ computedBmi ? `${computedBmi} kg/m²` : '—' }}
                        </div>
                    </div>
                </div>

                <div class="row g-2">
                    <div class="col-6">
                        <label class="form-label clinic-text-xs" for="vs-sys">PA Sistólica (mmHg)</label>
                        <input id="vs-sys" v-model="form.systolic_bp" type="number" class="form-control form-control-sm" placeholder="120" />
                    </div>
                    <div class="col-6">
                        <label class="form-label clinic-text-xs" for="vs-dia">PA Diastólica (mmHg)</label>
                        <input id="vs-dia" v-model="form.diastolic_bp" type="number" class="form-control form-control-sm" placeholder="80" />
                    </div>
                </div>

                <div class="row g-2">
                    <div class="col-4">
                        <label class="form-label clinic-text-xs" for="vs-hr">FC (lpm)</label>
                        <input id="vs-hr" v-model="form.heart_rate" type="number" class="form-control form-control-sm" />
                    </div>
                    <div class="col-4">
                        <label class="form-label clinic-text-xs" for="vs-rr">FR (rpm)</label>
                        <input id="vs-rr" v-model="form.respiratory_rate" type="number" class="form-control form-control-sm" />
                    </div>
                    <div class="col-4">
                        <label class="form-label clinic-text-xs" for="vs-temp">Temp (°C)</label>
                        <input id="vs-temp" v-model="form.temperature_c" type="number" step="0.1" class="form-control form-control-sm" />
                    </div>
                </div>

                <div class="row g-2">
                    <div class="col-4">
                        <label class="form-label clinic-text-xs" for="vs-spo2">SpO₂ (%)</label>
                        <input id="vs-spo2" v-model="form.spo2" type="number" class="form-control form-control-sm" />
                    </div>
                    <div class="col-4">
                        <label class="form-label clinic-text-xs" for="vs-glu">Glucemia</label>
                        <input id="vs-glu" v-model="form.glucose_mg_dl" type="number" step="0.1" class="form-control form-control-sm" />
                    </div>
                    <div class="col-4">
                        <label class="form-label clinic-text-xs" for="vs-pain">Dolor (0-10)</label>
                        <input id="vs-pain" v-model="form.pain_scale" type="number" min="0" max="10" class="form-control form-control-sm" />
                    </div>
                </div>

                <div>
                    <label class="form-label clinic-text-xs" for="vs-notes">Observaciones</label>
                    <textarea id="vs-notes" v-model="form.notes" rows="2" class="form-control form-control-sm"></textarea>
                </div>

                <SheetFooter class="d-flex justify-content-end gap-2 pt-3 border-top">
                    <button type="button" class="btn btn-outline-secondary btn-sm ct-touch-btn" @click="emit('update:open', false)">
                        Cancelar
                    </button>
                    <button type="submit" class="btn btn-primary btn-sm ct-touch-btn" :disabled="form.processing">
                        Guardar y Firmar
                    </button>
                </SheetFooter>
            </form>
        </SheetContent>
    </Sheet>
</template>
