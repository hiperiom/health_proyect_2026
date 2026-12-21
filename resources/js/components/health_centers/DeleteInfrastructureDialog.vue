<script setup lang="ts">
import { AlertTriangle } from '@lucide/vue';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import type { DeleteTarget } from '@/types/health_centers';

defineProps<{
    open: boolean;
    target: DeleteTarget | null;
    deleting: boolean;
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
    confirm: [];
}>();
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="hc-sheet-content" style="max-width: 28rem">
            <DialogHeader>
                <DialogTitle class="d-flex align-items-center gap-2 text-danger">
                    <AlertTriangle :size="20" aria-hidden="true" />
                    <span>Confirmar eliminación</span>
                </DialogTitle>
                <DialogDescription class="clinic-text-sm text-body-secondary">
                    <template v-if="target">
                        ¿Seguro que deseas eliminar
                        <strong class="text-body">{{ target.name }}</strong>?
                        {{ target.warning }}
                    </template>
                </DialogDescription>
            </DialogHeader>

            <DialogFooter class="d-flex justify-content-end gap-2 mt-3">
                <DialogClose as-child>
                    <button
                        type="button"
                        class="btn btn-outline-secondary"
                        :disabled="deleting"
                    >
                        Cancelar
                    </button>
                </DialogClose>
                <button
                    type="button"
                    class="btn btn-danger"
                    :disabled="deleting"
                    @click="emit('confirm')"
                >
                    {{ deleting ? 'Eliminando...' : 'Eliminar' }}
                </button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
