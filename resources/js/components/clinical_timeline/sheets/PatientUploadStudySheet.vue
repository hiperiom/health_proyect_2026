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
import { useForm } from '@inertiajs/vue3';

const props = defineProps<{
    open: boolean;
    recordId: number;
}>();

const { moduleUrl } = useRoleRouting();

const emit = defineEmits<{
    'update:open': [value: boolean];
}>();

const form = useForm({
    test_name: '',
    order_type: 'laboratory',
    study_date: '',
    notes: '',
    file: null as File | null,
});

function onFileChange(event: Event): void {
    const input = event.target as HTMLInputElement;
    form.file = input.files?.[0] ?? null;
}

function submit(): void {
    form.post(moduleUrl(`/clinical-timeline/${props.recordId}/patient-studies`), {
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
        <SheetContent side="right" class="clinic-glass-overlay p-4 overflow-auto" style="max-width: 480px; width: 100%">
            <SheetHeader class="mb-3">
                <SheetTitle>Aportar Estudio Externo</SheetTitle>
                <SheetDescription>
                    El archivo quedará etiquetado como <strong>“Aportado por el paciente”</strong> y pendiente de validación por tu médico tratante.
                </SheetDescription>
            </SheetHeader>

            <form class="d-flex flex-column gap-3" @submit.prevent="submit">
                <div>
                    <label class="form-label clinic-text-xs fw-semibold" for="ps-name">Nombre del estudio *</label>
                    <input id="ps-name" v-model="form.test_name" type="text" class="form-control form-control-sm" placeholder="Ej. Hematología completa externa" required />
                    <div v-if="form.errors.test_name" class="text-danger clinic-text-xs mt-1">{{ form.errors.test_name }}</div>
                </div>
                <div class="row g-2">
                    <div class="col-6">
                        <label class="form-label clinic-text-xs" for="ps-type">Tipo</label>
                        <select id="ps-type" v-model="form.order_type" class="form-select form-select-sm">
                            <option value="laboratory">Laboratorio</option>
                            <option value="imaging">Imagenología</option>
                            <option value="pathology">Patología</option>
                            <option value="procedure_study">Otro estudio</option>
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="form-label clinic-text-xs" for="ps-date">Fecha del estudio</label>
                        <input id="ps-date" v-model="form.study_date" type="date" class="form-control form-control-sm" />
                    </div>
                </div>
                <div>
                    <label class="form-label clinic-text-xs fw-semibold" for="ps-file">Archivo (PDF, JPG, PNG máx 10 MB) *</label>
                    <input id="ps-file" type="file" class="form-control form-control-sm" accept=".pdf,.jpg,.jpeg,.png,.webp" required @change="onFileChange" />
                    <div v-if="form.errors.file" class="text-danger clinic-text-xs mt-1">{{ form.errors.file }}</div>
                </div>
                <div>
                    <label class="form-label clinic-text-xs" for="ps-notes">Comentario adicional</label>
                    <textarea id="ps-notes" v-model="form.notes" rows="2" class="form-control form-control-sm"></textarea>
                </div>

                <SheetFooter class="d-flex justify-content-end gap-2 pt-3 border-top">
                    <button type="button" class="btn btn-outline-secondary btn-sm ct-touch-btn" @click="emit('update:open', false)">Cancelar</button>
                    <button type="submit" class="btn btn-primary btn-sm ct-touch-btn" :disabled="form.processing || !form.file">
                        Subir Estudio
                    </button>
                </SheetFooter>
            </form>
        </SheetContent>
    </Sheet>
</template>
