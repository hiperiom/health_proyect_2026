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
import type { TimelineCatalogs, TimelineEpisodeSummary } from '@/types/clinical_timeline';
import { useForm } from '@inertiajs/vue3';
import { Plus, Trash2 } from '@lucide/vue';

const props = defineProps<{
    open: boolean;
    recordId: number;
    episodes: TimelineEpisodeSummary[];
    catalogs: TimelineCatalogs;
}>();

const { moduleUrl } = useRoleRouting();

const emit = defineEmits<{
    'update:open': [value: boolean];
}>();

const form = useForm({
    clinical_episode_id: '' as string | number,
    medical_specialty_id: '' as string | number,
    coding_system: 'ICD-11',
    diagnosis_code: '',
    diagnosis_name: '',
    general_instructions: '',
    valid_until: '',
    sign_now: true,
    items: [
        {
            medication_name: '',
            dosage: '',
            route: 'Oral',
            frequency: '',
            duration_days: '' as string | number,
            instructions: '',
            is_chronic: false,
        },
    ],
});

function addItem(): void {
    form.items.push({
        medication_name: '',
        dosage: '',
        route: 'Oral',
        frequency: '',
        duration_days: '',
        instructions: '',
        is_chronic: false,
    });
}

function removeItem(idx: number): void {
    if (form.items.length > 1) {
        form.items.splice(idx, 1);
    }
}

function submit(): void {
    form.post(moduleUrl(`/clinical-timeline/${props.recordId}/prescriptions`), {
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
        <SheetContent side="right" class="clinic-glass-overlay p-4 overflow-auto" style="max-width: 600px; width: 100%">
            <SheetHeader class="mb-3">
                <SheetTitle>Emitir Récipe e Indicaciones</SheetTitle>
                <SheetDescription>
                    Agrega los medicamentos, dosis, frecuencia y duración. Al firmar estará disponible para impresión/PDF.
                </SheetDescription>
            </SheetHeader>

            <form class="d-flex flex-column gap-3" @submit.prevent="submit">
                <div class="row g-2">
                    <div class="col-12 col-sm-6">
                        <label class="form-label clinic-text-xs fw-semibold" for="rx-ep">Episodio</label>
                        <select id="rx-ep" v-model="form.clinical_episode_id" class="form-select form-select-sm">
                            <option value="">General</option>
                            <option v-for="ep in episodes" :key="ep.id" :value="ep.id">
                                {{ ep.episode_code }}
                            </option>
                        </select>
                    </div>
                    <div class="col-12 col-sm-6">
                        <label class="form-label clinic-text-xs fw-semibold" for="rx-valid">Válido hasta</label>
                        <input id="rx-valid" v-model="form.valid_until" type="date" class="form-control form-control-sm" />
                    </div>
                </div>

                <div class="row g-2">
                    <div class="col-4">
                        <label class="form-label clinic-text-xs" for="rx-dx-code">Código Dx</label>
                        <input id="rx-dx-code" v-model="form.diagnosis_code" type="text" class="form-control form-control-sm font-monospace" />
                    </div>
                    <div class="col-8">
                        <label class="form-label clinic-text-xs" for="rx-dx-name">Diagnóstico</label>
                        <input id="rx-dx-name" v-model="form.diagnosis_name" type="text" class="form-control form-control-sm" />
                    </div>
                </div>

                <div class="d-flex flex-column gap-2">
                    <div class="d-flex align-items-center justify-content-between">
                        <span class="clinic-text-xs fw-bold text-uppercase text-body-secondary">Medicamentos</span>
                        <button type="button" class="btn btn-outline-primary btn-sm" @click="addItem">
                            <Plus :size="14" aria-hidden="true" /> Agregar otro
                        </button>
                    </div>

                    <div
                        v-for="(item, idx) in form.items"
                        :key="idx"
                        class="p-3 rounded border bg-body-secondary bg-opacity-25 d-flex flex-column gap-2"
                    >
                        <div class="d-flex align-items-center justify-content-between">
                            <span class="clinic-text-xs fw-semibold">Medicamento #{{ idx + 1 }}</span>
                            <button
                                v-if="form.items.length > 1"
                                type="button"
                                class="btn btn-outline-danger btn-sm py-0 px-2"
                                @click="removeItem(idx)"
                            >
                                <Trash2 :size="13" aria-hidden="true" />
                            </button>
                        </div>
                        <div class="row g-2">
                            <div class="col-12 col-sm-7">
                                <input v-model="item.medication_name" type="text" class="form-control form-control-sm" placeholder="Nombre y presentación *" required />
                            </div>
                            <div class="col-6 col-sm-5">
                                <input v-model="item.dosage" type="text" class="form-control form-control-sm" placeholder="Dosis (ej. 500 mg) *" required />
                            </div>
                            <div class="col-6 col-sm-4">
                                <input v-model="item.route" type="text" class="form-control form-control-sm" placeholder="Vía (Oral, IV…)" />
                            </div>
                            <div class="col-7 col-sm-5">
                                <input v-model="item.frequency" type="text" class="form-control form-control-sm" placeholder="Frecuencia (c/8h) *" required />
                            </div>
                            <div class="col-5 col-sm-3">
                                <input v-model="item.duration_days" type="number" class="form-control form-control-sm" placeholder="Días" />
                            </div>
                            <div class="col-12">
                                <input v-model="item.instructions" type="text" class="form-control form-control-sm" placeholder="Indicaciones específicas" />
                            </div>
                        </div>
                    </div>
                </div>

                <div>
                    <label class="form-label clinic-text-xs fw-semibold" for="rx-gen">Indicaciones generales</label>
                    <textarea id="rx-gen" v-model="form.general_instructions" rows="2" class="form-control form-control-sm"></textarea>
                </div>

                <SheetFooter class="d-flex justify-content-end gap-2 pt-3 border-top">
                    <button type="button" class="btn btn-outline-secondary btn-sm ct-touch-btn" @click="emit('update:open', false)">
                        Cancelar
                    </button>
                    <button type="submit" class="btn btn-primary btn-sm ct-touch-btn" :disabled="form.processing">
                        Emitir y Firmar Récipe
                    </button>
                </SheetFooter>
            </form>
        </SheetContent>
    </Sheet>
</template>
