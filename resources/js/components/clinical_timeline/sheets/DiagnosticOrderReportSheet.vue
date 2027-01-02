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
    order_type: 'laboratory',
    test_name: '',
    order_status: 'ordered',
    result_summary: '',
    reference_range: '',
    abnormal_flag: '',
    clinical_interpretation: '',
    release_to_patient: true,
    attachment: null as File | null,
});

function onFileChange(event: Event): void {
    const input = event.target as HTMLInputElement;
    form.attachment = input.files?.[0] ?? null;
}

function submit(): void {
    form.post(moduleUrl(`/clinical-timeline/${props.recordId}/diagnostics`), {
        forceFormData: true,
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
        <SheetContent side="right" class="clinic-glass-overlay p-4 overflow-auto" style="max-width: 540px; width: 100%">
            <SheetHeader class="mb-3">
                <SheetTitle>Orden / Informe de Estudio o Laboratorio</SheetTitle>
                <SheetDescription>
                    Los resultados críticos quedan retenidos hasta liberación explícita al paciente.
                </SheetDescription>
            </SheetHeader>

            <form class="d-flex flex-column gap-3" @submit.prevent="submit">
                <div class="row g-2">
                    <div class="col-6">
                        <label class="form-label clinic-text-xs fw-semibold" for="dg-type">Tipo</label>
                        <select id="dg-type" v-model="form.order_type" class="form-select form-select-sm">
                            <option value="laboratory">Laboratorio</option>
                            <option value="imaging">Imagenología</option>
                            <option value="pathology">Anatomía Patológica</option>
                            <option value="procedure_study">Estudio Especial</option>
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="form-label clinic-text-xs fw-semibold" for="dg-status">Estado</label>
                        <select id="dg-status" v-model="form.order_status" class="form-select form-select-sm">
                            <option value="ordered">Orden Emitida</option>
                            <option value="sample_collected">Muestra Tomada</option>
                            <option value="preliminary">Preliminar</option>
                            <option value="final">Resultado Final</option>
                        </select>
                    </div>
                </div>

                <div>
                    <label class="form-label clinic-text-xs fw-semibold" for="dg-name">Estudio / Prueba *</label>
                    <input id="dg-name" v-model="form.test_name" type="text" class="form-control form-control-sm" required />
                </div>

                <div>
                    <label class="form-label clinic-text-xs" for="dg-res">Resultado</label>
                    <textarea id="dg-res" v-model="form.result_summary" rows="3" class="form-control form-control-sm"></textarea>
                </div>

                <div class="row g-2">
                    <div class="col-6">
                        <label class="form-label clinic-text-xs" for="dg-ref">Rango de referencia</label>
                        <input id="dg-ref" v-model="form.reference_range" type="text" class="form-control form-control-sm" />
                    </div>
                    <div class="col-6">
                        <label class="form-label clinic-text-xs" for="dg-flag">Interpretación / Bandera</label>
                        <select id="dg-flag" v-model="form.abnormal_flag" class="form-select form-select-sm">
                            <option value="">Sin clasificar</option>
                            <option value="normal">Normal</option>
                            <option value="abnormal">Alterado</option>
                            <option value="critical">Crítico (retener)</option>
                        </select>
                    </div>
                </div>

                <div>
                    <label class="form-label clinic-text-xs" for="dg-interp">Interpretación clínica</label>
                    <textarea id="dg-interp" v-model="form.clinical_interpretation" rows="2" class="form-control form-control-sm"></textarea>
                </div>

                <div>
                    <label class="form-label clinic-text-xs" for="dg-file">Adjunto (PDF, JPG, PNG máx 10 MB)</label>
                    <input id="dg-file" type="file" class="form-control form-control-sm" accept=".pdf,.jpg,.jpeg,.png,.webp" @change="onFileChange" />
                </div>

                <div class="form-check">
                    <input id="dg-rel" v-model="form.release_to_patient" class="form-check-input" type="checkbox" />
                    <label class="form-check-label clinic-text-xs" for="dg-rel">
                        Liberar al paciente si es resultado final no crítico
                    </label>
                </div>

                <SheetFooter class="d-flex justify-content-end gap-2 pt-3 border-top">
                    <button type="button" class="btn btn-outline-secondary btn-sm ct-touch-btn" @click="emit('update:open', false)">
                        Cancelar
                    </button>
                    <button type="submit" class="btn btn-primary btn-sm ct-touch-btn" :disabled="form.processing || !form.test_name">
                        Guardar Estudio
                    </button>
                </SheetFooter>
            </form>
        </SheetContent>
    </Sheet>
</template>
