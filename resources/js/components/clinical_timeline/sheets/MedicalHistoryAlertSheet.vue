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
import type { TimelineCapabilities } from '@/types/clinical_timeline';
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps<{
    open: boolean;
    recordId: number;
    capabilities: TimelineCapabilities;
}>();

const { moduleUrl } = useRoleRouting();

const emit = defineEmits<{
    'update:open': [value: boolean];
}>();

const tab = ref<'allergy' | 'condition' | 'history'>(
    props.capabilities.canManageHistory ? 'history' : 'allergy',
);

const allergyForm = useForm({
    substance: '',
    category: 'medication',
    criticality: 'high',
    reaction: '',
});

const conditionForm = useForm({
    display_name: '',
    category: 'chronic',
    code: '',
    severity: 'moderate',
    is_pinned_alert: false,
    notes: '',
});

const historyForm = useForm({
    category: 'personal',
    title: '',
    description: '',
    relative_relationship: '',
    event_date: '',
});

function submitAllergy(): void {
    allergyForm.post(moduleUrl(`/clinical-timeline/${props.recordId}/allergies`), {
        preserveScroll: true,
        onSuccess: () => {
            allergyForm.reset();
            emit('update:open', false);
        },
    });
}

function submitCondition(): void {
    conditionForm.post(moduleUrl(`/clinical-timeline/${props.recordId}/conditions`), {
        preserveScroll: true,
        onSuccess: () => {
            conditionForm.reset();
            emit('update:open', false);
        },
    });
}

function submitHistory(): void {
    historyForm.post(moduleUrl(`/clinical-timeline/${props.recordId}/histories`), {
        preserveScroll: true,
        onSuccess: () => {
            historyForm.reset();
            emit('update:open', false);
        },
    });
}
</script>

<template>
    <Sheet :open="open" @update:open="emit('update:open', $event)">
        <SheetContent side="right" class="clinic-glass-overlay p-4 overflow-auto" style="max-width: 520px; width: 100%">
            <SheetHeader class="mb-3">
                <SheetTitle>Antecedentes, Alergias y Alertas</SheetTitle>
                <SheetDescription>
                    Las alergias y alertas fijadas aparecen de inmediato en la cabecera superior de la historia clínica.
                </SheetDescription>
            </SheetHeader>

            <div class="btn-group w-100 mb-3" role="group">
                <button
                    type="button"
                    class="btn btn-sm"
                    :class="tab === 'allergy' ? 'btn-danger' : 'btn-outline-secondary'"
                    @click="tab = 'allergy'"
                >
                    Alergia
                </button>
                <button
                    type="button"
                    class="btn btn-sm"
                    :class="tab === 'condition' ? 'btn-warning' : 'btn-outline-secondary'"
                    @click="tab = 'condition'"
                >
                    Condición / Alerta
                </button>
                <button
                    v-if="capabilities.canManageHistory"
                    type="button"
                    class="btn btn-sm"
                    :class="tab === 'history' ? 'btn-primary' : 'btn-outline-secondary'"
                    @click="tab = 'history'"
                >
                    Antecedente
                </button>
            </div>

            <form v-if="tab === 'allergy'" class="d-flex flex-column gap-3" @submit.prevent="submitAllergy">
                <div>
                    <label class="form-label clinic-text-xs fw-semibold" for="alg-sub">Sustancia / Alérgeno *</label>
                    <input id="alg-sub" v-model="allergyForm.substance" type="text" class="form-control form-control-sm" required />
                </div>
                <div class="row g-2">
                    <div class="col-6">
                        <label class="form-label clinic-text-xs" for="alg-cat">Categoría</label>
                        <select id="alg-cat" v-model="allergyForm.category" class="form-select form-select-sm">
                            <option value="medication">Medicamento</option>
                            <option value="food">Alimento</option>
                            <option value="environment">Ambiental</option>
                            <option value="biologic">Biológico</option>
                            <option value="other">Otro</option>
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="form-label clinic-text-xs" for="alg-crit">Criticidad</label>
                        <select id="alg-crit" v-model="allergyForm.criticality" class="form-select form-select-sm">
                            <option value="high">Alta</option>
                            <option value="low">Baja</option>
                            <option value="unable_to_assess">No evaluable</option>
                        </select>
                    </div>
                </div>
                <div>
                    <label class="form-label clinic-text-xs" for="alg-reac">Reacción adversa</label>
                    <input id="alg-reac" v-model="allergyForm.reaction" type="text" class="form-control form-control-sm" placeholder="Ej. Urticaria, anafilaxia…" />
                </div>
                <SheetFooter class="d-flex justify-content-end gap-2 pt-3 border-top">
                    <button type="button" class="btn btn-outline-secondary btn-sm ct-touch-btn" @click="emit('update:open', false)">Cancelar</button>
                    <button type="submit" class="btn btn-danger btn-sm ct-touch-btn" :disabled="allergyForm.processing">Registrar Alergia</button>
                </SheetFooter>
            </form>

            <form v-else-if="tab === 'condition'" class="d-flex flex-column gap-3" @submit.prevent="submitCondition">
                <div>
                    <label class="form-label clinic-text-xs fw-semibold" for="cnd-name">Condición / Alerta *</label>
                    <input id="cnd-name" v-model="conditionForm.display_name" type="text" class="form-control form-control-sm" required />
                </div>
                <div class="row g-2">
                    <div class="col-6">
                        <label class="form-label clinic-text-xs" for="cnd-cat">Tipo</label>
                        <select id="cnd-cat" v-model="conditionForm.category" class="form-select form-select-sm">
                            <option value="chronic">Crónica</option>
                            <option value="alert">Alerta médica</option>
                            <option value="problem">Problema activo</option>
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="form-label clinic-text-xs" for="cnd-code">Código CIE</label>
                        <input id="cnd-code" v-model="conditionForm.code" type="text" class="form-control form-control-sm font-monospace" />
                    </div>
                </div>
                <div class="form-check">
                    <input id="cnd-pin" v-model="conditionForm.is_pinned_alert" type="checkbox" class="form-check-input" />
                    <label class="form-check-label clinic-text-xs" for="cnd-pin">Fijar como alerta crítica en la cabecera</label>
                </div>
                <div>
                    <label class="form-label clinic-text-xs" for="cnd-notes">Notas</label>
                    <textarea id="cnd-notes" v-model="conditionForm.notes" rows="2" class="form-control form-control-sm"></textarea>
                </div>
                <SheetFooter class="d-flex justify-content-end gap-2 pt-3 border-top">
                    <button type="button" class="btn btn-outline-secondary btn-sm ct-touch-btn" @click="emit('update:open', false)">Cancelar</button>
                    <button type="submit" class="btn btn-warning btn-sm ct-touch-btn" :disabled="conditionForm.processing">Registrar Condición</button>
                </SheetFooter>
            </form>

            <form v-else class="d-flex flex-column gap-3" @submit.prevent="submitHistory">
                <div>
                    <label class="form-label clinic-text-xs fw-semibold" for="hs-cat">Categoría</label>
                    <select id="hs-cat" v-model="historyForm.category" class="form-select form-select-sm">
                        <option value="personal">Personal</option>
                        <option value="family">Familiar</option>
                        <option value="pathological">Patológico</option>
                        <option value="surgical">Quirúrgico</option>
                        <option value="pharmacological">Farmacológico</option>
                        <option value="immunization">Vacunación</option>
                    </select>
                </div>
                <div>
                    <label class="form-label clinic-text-xs fw-semibold" for="hs-title">Título *</label>
                    <input id="hs-title" v-model="historyForm.title" type="text" class="form-control form-control-sm" required />
                </div>
                <div v-if="historyForm.category === 'family'">
                    <label class="form-label clinic-text-xs" for="hs-rel">Parentesco</label>
                    <input id="hs-rel" v-model="historyForm.relative_relationship" type="text" class="form-control form-control-sm" placeholder="Ej. Madre, Padre, Hermano" />
                </div>
                <div>
                    <label class="form-label clinic-text-xs" for="hs-date">Fecha aproximada</label>
                    <input id="hs-date" v-model="historyForm.event_date" type="date" class="form-control form-control-sm" />
                </div>
                <div>
                    <label class="form-label clinic-text-xs" for="hs-desc">Detalle</label>
                    <textarea id="hs-desc" v-model="historyForm.description" rows="3" class="form-control form-control-sm"></textarea>
                </div>
                <SheetFooter class="d-flex justify-content-end gap-2 pt-3 border-top">
                    <button type="button" class="btn btn-outline-secondary btn-sm ct-touch-btn" @click="emit('update:open', false)">Cancelar</button>
                    <button type="submit" class="btn btn-primary btn-sm ct-touch-btn" :disabled="historyForm.processing">Registrar Antecedente</button>
                </SheetFooter>
            </form>
        </SheetContent>
    </Sheet>
</template>
