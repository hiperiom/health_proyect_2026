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
    note_type: 'nursing_note',
    clinical_episode_id: '' as string | number,
    title: '',
    objective: '',
    plan: '',
    visibility: 'patient_visible',
    sign_now: true,
});

function submit(): void {
    form.post(moduleUrl(`/clinical-timeline/${props.recordId}/notes`), {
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
                <SheetTitle>Registro de Enfermería / MAR / Preconsulta</SheetTitle>
                <SheetDescription>
                    Registra notas de enfermería, administración de tratamiento (MAR) o verificación previa a consulta.
                </SheetDescription>
            </SheetHeader>

            <form class="d-flex flex-column gap-3" @submit.prevent="submit">
                <div>
                    <label class="form-label clinic-text-xs fw-semibold" for="nr-type">Tipo de registro</label>
                    <select id="nr-type" v-model="form.note_type" class="form-select form-select-sm">
                        <option value="nursing_note">Nota de Enfermería</option>
                        <option value="medication_administration">Administración de Tratamiento (MAR)</option>
                        <option value="preconsultation_check">Verificación Preconsulta</option>
                    </select>
                </div>

                <div>
                    <label class="form-label clinic-text-xs fw-semibold" for="nr-ep">Encuentro / Episodio</label>
                    <select id="nr-ep" v-model="form.clinical_episode_id" class="form-select form-select-sm">
                        <option value="">General</option>
                        <option v-for="ep in episodes" :key="ep.id" :value="ep.id">
                            {{ ep.episode_code }} · {{ ep.episode_type_label }}
                        </option>
                    </select>
                </div>

                <div>
                    <label class="form-label clinic-text-xs fw-semibold" for="nr-title">Título *</label>
                    <input id="nr-title" v-model="form.title" type="text" class="form-control form-control-sm" required />
                </div>

                <div>
                    <label class="form-label clinic-text-xs fw-semibold" for="nr-obj">Observación / Procedimiento / Medicamento administrado</label>
                    <textarea id="nr-obj" v-model="form.objective" rows="4" class="form-control form-control-sm"></textarea>
                </div>

                <div>
                    <label class="form-label clinic-text-xs" for="nr-plan">Indicaciones / Seguimiento de turno</label>
                    <textarea id="nr-plan" v-model="form.plan" rows="2" class="form-control form-control-sm"></textarea>
                </div>

                <SheetFooter class="d-flex justify-content-end gap-2 pt-3 border-top">
                    <button type="button" class="btn btn-outline-secondary btn-sm ct-touch-btn" @click="emit('update:open', false)">
                        Cancelar
                    </button>
                    <button type="submit" class="btn btn-primary btn-sm ct-touch-btn" :disabled="form.processing || !form.title">
                        Guardar y Firmar
                    </button>
                </SheetFooter>
            </form>
        </SheetContent>
    </Sheet>
</template>
