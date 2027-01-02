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
import { ref } from 'vue';

const props = defineProps<{
    open: boolean;
    recordId: number;
    episodes: TimelineEpisodeSummary[];
}>();

const { moduleUrl } = useRoleRouting();

const emit = defineEmits<{
    'update:open': [value: boolean];
}>();

const mode = ref<'admission' | 'procedure'>('admission');

const admForm = useForm({
    clinical_episode_id: '' as string | number,
    ward_or_room: '',
    admission_type: 'inpatient',
    admission_diagnosis_code: '',
    admission_diagnosis_name: '',
    discharge_diagnosis_name: '',
    epicrisis: '',
    discharge_instructions: '',
    discharged_at: '',
    sign_now: false,
});

const procForm = useForm({
    clinical_episode_id: '' as string | number,
    procedure_name: '',
    procedure_code_std: '',
    anesthesia_type: '',
    operative_note: '',
    findings: '',
    complications: '',
    post_op_instructions: '',
    sign_now: true,
});

function submitAdmission(): void {
    admForm.post(moduleUrl(`/clinical-timeline/${props.recordId}/admissions`), {
        preserveScroll: true,
        onSuccess: () => {
            admForm.reset();
            emit('update:open', false);
        },
    });
}

function submitProcedure(): void {
    procForm.post(moduleUrl(`/clinical-timeline/${props.recordId}/procedures`), {
        preserveScroll: true,
        onSuccess: () => {
            procForm.reset();
            emit('update:open', false);
        },
    });
}
</script>

<template>
    <Sheet :open="open" @update:open="emit('update:open', $event)">
        <SheetContent side="right" class="clinic-glass-overlay p-4 overflow-auto" style="max-width: 560px; width: 100%">
            <SheetHeader class="mb-3">
                <SheetTitle>Hospitalización / Cirugía</SheetTitle>
                <SheetDescription>
                    Registra ingresos, intervenciones quirúrgicas, epicrisis y notas de alta.
                </SheetDescription>
            </SheetHeader>

            <div class="btn-group w-100 mb-3" role="group">
                <button
                    type="button"
                    class="btn btn-sm"
                    :class="mode === 'admission' ? 'btn-primary' : 'btn-outline-secondary'"
                    @click="mode = 'admission'"
                >
                    Ingreso / Epicrisis
                </button>
                <button
                    type="button"
                    class="btn btn-sm"
                    :class="mode === 'procedure' ? 'btn-primary' : 'btn-outline-secondary'"
                    @click="mode = 'procedure'"
                >
                    Cirugía / Procedimiento
                </button>
            </div>

            <form v-if="mode === 'admission'" class="d-flex flex-column gap-3" @submit.prevent="submitAdmission">
                <div class="row g-2">
                    <div class="col-6">
                        <label class="form-label clinic-text-xs fw-semibold" for="adm-type">Tipo</label>
                        <select id="adm-type" v-model="admForm.admission_type" class="form-select form-select-sm">
                            <option value="inpatient">Hospitalización</option>
                            <option value="observation">Observación</option>
                            <option value="icu">UCI</option>
                            <option value="day_hospital">Hospital de Día</option>
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="form-label clinic-text-xs" for="adm-ward">Sala / Cama</label>
                        <input id="adm-ward" v-model="admForm.ward_or_room" type="text" class="form-control form-control-sm" />
                    </div>
                </div>
                <div>
                    <label class="form-label clinic-text-xs fw-semibold" for="adm-dx">Diagnóstico de ingreso *</label>
                    <input id="adm-dx" v-model="admForm.admission_diagnosis_name" type="text" class="form-control form-control-sm" required />
                </div>
                <div>
                    <label class="form-label clinic-text-xs" for="adm-ddx">Diagnóstico de egreso</label>
                    <input id="adm-ddx" v-model="admForm.discharge_diagnosis_name" type="text" class="form-control form-control-sm" />
                </div>
                <div>
                    <label class="form-label clinic-text-xs" for="adm-epi">Epicrisis / Resumen de alta</label>
                    <textarea id="adm-epi" v-model="admForm.epicrisis" rows="3" class="form-control form-control-sm"></textarea>
                </div>
                <div>
                    <label class="form-label clinic-text-xs" for="adm-inst">Indicaciones al alta</label>
                    <textarea id="adm-inst" v-model="admForm.discharge_instructions" rows="2" class="form-control form-control-sm"></textarea>
                </div>
                <div class="form-check">
                    <input id="adm-sign" v-model="admForm.sign_now" type="checkbox" class="form-check-input" />
                    <label class="form-check-label clinic-text-xs" for="adm-sign">Firmar y cerrar ahora</label>
                </div>
                <SheetFooter class="d-flex justify-content-end gap-2 pt-3 border-top">
                    <button type="button" class="btn btn-outline-secondary btn-sm ct-touch-btn" @click="emit('update:open', false)">Cancelar</button>
                    <button type="submit" class="btn btn-primary btn-sm ct-touch-btn" :disabled="admForm.processing">Guardar Ingreso</button>
                </SheetFooter>
            </form>

            <form v-else class="d-flex flex-column gap-3" @submit.prevent="submitProcedure">
                <div>
                    <label class="form-label clinic-text-xs fw-semibold" for="pr-name">Nombre de cirugía / procedimiento *</label>
                    <input id="pr-name" v-model="procForm.procedure_name" type="text" class="form-control form-control-sm" required />
                </div>
                <div class="row g-2">
                    <div class="col-6">
                        <label class="form-label clinic-text-xs" for="pr-anest">Tipo de anestesia</label>
                        <input id="pr-anest" v-model="procForm.anesthesia_type" type="text" class="form-control form-control-sm" />
                    </div>
                    <div class="col-6">
                        <label class="form-label clinic-text-xs" for="pr-code">Código estándar</label>
                        <input id="pr-code" v-model="procForm.procedure_code_std" type="text" class="form-control form-control-sm font-monospace" />
                    </div>
                </div>
                <div>
                    <label class="form-label clinic-text-xs" for="pr-note">Nota operatoria</label>
                    <textarea id="pr-note" v-model="procForm.operative_note" rows="3" class="form-control form-control-sm"></textarea>
                </div>
                <div>
                    <label class="form-label clinic-text-xs" for="pr-find">Hallazgos</label>
                    <textarea id="pr-find" v-model="procForm.findings" rows="2" class="form-control form-control-sm"></textarea>
                </div>
                <div>
                    <label class="form-label clinic-text-xs" for="pr-comp">Complicaciones</label>
                    <input id="pr-comp" v-model="procForm.complications" type="text" class="form-control form-control-sm" />
                </div>
                <SheetFooter class="d-flex justify-content-end gap-2 pt-3 border-top">
                    <button type="button" class="btn btn-outline-secondary btn-sm ct-touch-btn" @click="emit('update:open', false)">Cancelar</button>
                    <button type="submit" class="btn btn-primary btn-sm ct-touch-btn" :disabled="procForm.processing">Guardar y Firmar</button>
                </SheetFooter>
            </form>
        </SheetContent>
    </Sheet>
</template>
