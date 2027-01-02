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
import type { TimelineEventItem } from '@/types/clinical_timeline';
import { useForm } from '@inertiajs/vue3';

const props = defineProps<{
    open: boolean;
    recordId: number;
    event: TimelineEventItem | null;
}>();

const { moduleUrl } = useRoleRouting();

const emit = defineEmits<{
    'update:open': [value: boolean];
}>();

const form = useForm({
    entity_type: '',
    entity_id: 0,
    reason_type: 'clarification',
    content: '',
});

function submit(): void {
    if (!props.event) {
        return;
    }
    form.entity_type = props.event.entity_type;
    form.entity_id = props.event.entity_id;

    form.post(moduleUrl(`/clinical-timeline/${props.recordId}/addenda`), {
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
        <SheetContent side="right" class="clinic-glass-overlay p-4 overflow-auto" style="max-width: 500px; width: 100%">
            <SheetHeader class="mb-3">
                <SheetTitle>Registrar Adenda / Enmienda</SheetTitle>
                <SheetDescription>
                    El registro original <strong>{{ event?.code }}</strong> permanecerá intacto y auditable. La adenda se firmará de forma inmutable.
                </SheetDescription>
            </SheetHeader>

            <form class="d-flex flex-column gap-3" @submit.prevent="submit">
                <div>
                    <label class="form-label clinic-text-xs fw-semibold" for="add-reason">Motivo de la adenda</label>
                    <select id="add-reason" v-model="form.reason_type" class="form-select form-select-sm">
                        <option value="clarification">Aclaratoria</option>
                        <option value="correction">Corrección</option>
                        <option value="late_entry">Nota tardía</option>
                        <option value="retraction">Anulación / Retractación por error</option>
                    </select>
                </div>

                <div>
                    <label class="form-label clinic-text-xs fw-semibold" for="add-content">Contenido de la adenda *</label>
                    <textarea
                        id="add-content"
                        v-model="form.content"
                        rows="5"
                        class="form-control form-control-sm"
                        placeholder="Describe la corrección, aclaratoria o nota complementaria…"
                        required
                    ></textarea>
                    <div v-if="form.errors.content" class="text-danger clinic-text-xs mt-1">{{ form.errors.content }}</div>
                </div>

                <SheetFooter class="d-flex justify-content-end gap-2 pt-3 border-top">
                    <button type="button" class="btn btn-outline-secondary btn-sm ct-touch-btn" @click="emit('update:open', false)">Cancelar</button>
                    <button type="submit" class="btn btn-warning btn-sm ct-touch-btn" :disabled="form.processing || form.content.trim().length < 5">
                        Firmar Adenda
                    </button>
                </SheetFooter>
            </form>
        </SheetContent>
    </Sheet>
</template>
