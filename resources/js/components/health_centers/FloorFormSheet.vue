<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { watch } from 'vue';
import InputError from '@/components/InputError.vue';
import {
    Sheet,
    SheetClose,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import type {
    BranchNode,
    FloorNode,
    HealthCenterNode,
} from '@/types/health_centers';

const props = defineProps<{
    open: boolean;
    center: HealthCenterNode | null;
    branch: BranchNode | null;
    editing: FloorNode | null;
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
}>();

const form = useForm<{
    code: string;
    name: string;
    floor_order: number;
    description: string;
    is_active: boolean;
}>({
    code: '',
    name: '',
    floor_order: 1,
    description: '',
    is_active: true,
});

watch(
    () => props.open,
    (isOpen) => {
        if (!isOpen) {
            return;
        }
        form.clearErrors();
        if (props.editing) {
            form.code = props.editing.code;
            form.name = props.editing.name;
            form.floor_order = props.editing.floor_order;
            form.description = props.editing.description ?? '';
            form.is_active = Boolean(props.editing.is_active);
        } else {
            const maxOrder = (props.branch?.floors ?? []).reduce(
                (max, f) => Math.max(max, f.floor_order),
                0,
            );
            const nextOrder = maxOrder + 1;
            form.code = `P${nextOrder}`;
            form.name = `Piso ${nextOrder}`;
            form.floor_order = nextOrder;
            form.description = '';
            form.is_active = true;
        }
    },
);

function submit(): void {
    if (!props.center || !props.branch) {
        return;
    }

    const url = props.editing
        ? `/health-centers/${props.center.id}/branches/${props.branch.id}/floors/${props.editing.id}`
        : `/health-centers/${props.center.id}/branches/${props.branch.id}/floors`;

    if (props.editing) {
        form.patch(url, {
            preserveScroll: true,
            onSuccess: () => emit('update:open', false),
        });
    } else {
        form.post(url, {
            preserveScroll: true,
            onSuccess: () => emit('update:open', false),
        });
    }
}
</script>

<template>
    <Sheet :open="open" @update:open="emit('update:open', $event)">
        <SheetContent class="hc-sheet-content" style="max-width: 30rem">
            <SheetHeader class="p-3 p-md-4 border-bottom border-secondary-subtle">
                <SheetTitle class="clinic-text-title fw-semibold mb-1">
                    {{ editing ? 'Editar piso' : 'Nuevo piso' }}
                </SheetTitle>
                <SheetDescription class="clinic-text-sm text-body-secondary mb-0">
                    Sucursal: <strong class="text-body">{{ branch?.name }}</strong>
                </SheetDescription>
            </SheetHeader>

            <form
                id="hc-floor-form"
                class="hc-sheet-body"
                @submit.prevent="submit"
            >
                <div class="row g-3">
                    <div class="col-6">
                        <label for="fl-code" class="form-label fw-medium">
                            Código *
                        </label>
                        <input
                            id="fl-code"
                            v-model="form.code"
                            type="text"
                            class="form-control font-monospace text-uppercase"
                            required
                            placeholder="P1, S1"
                        />
                        <InputError :message="form.errors.code" />
                    </div>

                    <div class="col-6">
                        <label for="fl-order" class="form-label fw-medium">
                            Orden *
                        </label>
                        <input
                            id="fl-order"
                            v-model.number="form.floor_order"
                            type="number"
                            class="form-control clinic-tabular"
                            :disabled="Boolean(editing?.is_ground_floor)"
                            min="-20"
                            max="100"
                            required
                        />
                        <InputError :message="form.errors.floor_order" />
                    </div>

                    <div class="col-12">
                        <label for="fl-name" class="form-label fw-medium">
                            Nombre del piso *
                        </label>
                        <input
                            id="fl-name"
                            v-model="form.name"
                            type="text"
                            class="form-control"
                            required
                            placeholder="Ej. Piso 1 — Consulta Externa"
                        />
                        <InputError :message="form.errors.name" />
                    </div>

                    <div class="col-12">
                        <label for="fl-desc" class="form-label fw-medium">
                            Descripción / ala
                        </label>
                        <textarea
                            id="fl-desc"
                            v-model="form.description"
                            class="form-control"
                            rows="3"
                            placeholder="Servicios principales ubicados en este nivel..."
                        />
                        <InputError :message="form.errors.description" />
                    </div>

                    <div class="col-12">
                        <div class="form-check form-switch">
                            <input
                                id="fl-active"
                                v-model="form.is_active"
                                class="form-check-input"
                                type="checkbox"
                                role="switch"
                            />
                            <label class="form-check-label fw-medium" for="fl-active">
                                Piso activo operativamente
                            </label>
                        </div>
                    </div>
                </div>
            </form>

            <SheetFooter class="hc-sheet-footer">
                <SheetClose as-child>
                    <button
                        type="button"
                        class="btn btn-outline-secondary"
                        :disabled="form.processing"
                    >
                        Cancelar
                    </button>
                </SheetClose>
                <button
                    type="submit"
                    form="hc-floor-form"
                    class="btn btn-primary"
                    :disabled="form.processing"
                >
                    {{
                        form.processing
                            ? 'Guardando...'
                            : editing
                              ? 'Guardar cambios'
                              : 'Crear piso'
                    }}
                </button>
            </SheetFooter>
        </SheetContent>
    </Sheet>
</template>
