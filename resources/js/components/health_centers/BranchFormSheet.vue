<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { ImagePlus, Layers, X } from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { RichTextEditor } from '@/components/ui/rich-text';
import {
    Sheet,
    SheetClose,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import type { BranchNode, HealthCenterNode } from '@/types/health_centers';

const props = defineProps<{
    open: boolean;
    center: HealthCenterNode | null;
    editing: BranchNode | null;
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
}>();

const fileInputRef = ref<HTMLInputElement | null>(null);
const localPreviewUrl = ref<string | null>(null);

const form = useForm<{
    name: string;
    code: string;
    description: string;
    google_maps_url: string;
    opening_time: string;
    closing_time: string;
    image: File | null;
    remove_image: boolean;
    is_active: boolean;
}>({
    name: '',
    code: '',
    description: '',
    google_maps_url: '',
    opening_time: '07:00',
    closing_time: '18:00',
    image: null,
    remove_image: false,
    is_active: true,
});

const previewUrl = computed<string | null>(() => {
    if (localPreviewUrl.value) {
        return localPreviewUrl.value;
    }
    if (form.remove_image) {
        return null;
    }
    return props.editing?.imageUrl ?? null;
});

function clearLocalPreview(): void {
    if (localPreviewUrl.value) {
        URL.revokeObjectURL(localPreviewUrl.value);
        localPreviewUrl.value = null;
    }
    if (fileInputRef.value) {
        fileInputRef.value.value = '';
    }
}

watch(
    () => props.open,
    (isOpen) => {
        if (!isOpen) {
            return;
        }
        clearLocalPreview();
        form.clearErrors();
        if (props.editing) {
            form.name = props.editing.name;
            form.code = props.editing.code ?? '';
            form.description = props.editing.description ?? '';
            form.google_maps_url = props.editing.google_maps_url ?? '';
            form.opening_time = props.editing.opening_time ?? '07:00';
            form.closing_time = props.editing.closing_time ?? '18:00';
            form.image = null;
            form.remove_image = false;
            form.is_active = Boolean(props.editing.is_active);
        } else {
            form.reset();
            form.opening_time = '07:00';
            form.closing_time = '18:00';
            form.is_active = true;
        }
    },
);

onBeforeUnmount(clearLocalPreview);

function onFileChange(event: Event): void {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0] ?? null;
    if (!file) {
        return;
    }
    clearLocalPreview();
    form.image = file;
    form.remove_image = false;
    localPreviewUrl.value = URL.createObjectURL(file);
}

function removeImage(): void {
    clearLocalPreview();
    form.image = null;
    form.remove_image = true;
}

function submit(): void {
    if (!props.center) {
        return;
    }

    const url = props.editing
        ? `/health-centers/${props.center.id}/branches/${props.editing.id}`
        : `/health-centers/${props.center.id}/branches`;

    form.transform((data) => ({
        ...(props.editing ? { _method: 'PATCH' } : {}),
        name: data.name,
        code: data.code || null,
        description: data.description || null,
        google_maps_url: data.google_maps_url,
        opening_time: data.opening_time,
        closing_time: data.closing_time,
        image: data.image,
        remove_image: data.remove_image ? '1' : '0',
        is_active: data.is_active ? '1' : '0',
    })).post(url, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            clearLocalPreview();
            emit('update:open', false);
        },
    });
}
</script>

<template>
    <Sheet :open="open" @update:open="emit('update:open', $event)">
        <SheetContent class="hc-sheet-content">
            <SheetHeader class="p-3 p-md-4 border-bottom border-secondary-subtle">
                <SheetTitle class="clinic-text-title fw-semibold mb-1">
                    {{ editing ? 'Editar sucursal' : 'Nueva sucursal' }}
                </SheetTitle>
                <SheetDescription class="clinic-text-sm text-body-secondary mb-0">
                    Centro padre:
                    <strong class="text-body">{{ center?.name }}</strong>
                </SheetDescription>
            </SheetHeader>

            <form
                id="hc-branch-form"
                class="hc-sheet-body"
                @submit.prevent="submit"
            >
                <div
                    v-if="!editing"
                    class="alert alert-info d-flex align-items-start gap-2 mb-0 clinic-text-sm"
                    role="status"
                >
                    <Layers :size="18" class="flex-shrink-0 mt-1" aria-hidden="true" />
                    <span>
                        Al crear esta sucursal se generará automáticamente el
                        nivel <strong>Planta Baja (PB · orden 0)</strong> dentro
                        de la misma transacción atómica y quedará registrado en
                        auditoría.
                    </span>
                </div>

                <div class="row g-3">
                    <div class="col-12 col-sm-8">
                        <label for="br-name" class="form-label fw-medium">
                            Nombre de la sucursal *
                        </label>
                        <input
                            id="br-name"
                            v-model="form.name"
                            type="text"
                            class="form-control"
                            required
                            placeholder="Ej. Sede Chacao"
                        />
                        <InputError :message="form.errors.name" />
                    </div>

                    <div class="col-12 col-sm-4">
                        <label for="br-code" class="form-label fw-medium">
                            Código
                        </label>
                        <input
                            id="br-code"
                            v-model="form.code"
                            type="text"
                            class="form-control font-monospace text-uppercase"
                            placeholder="SUC-01"
                        />
                        <InputError :message="form.errors.code" />
                    </div>

                    <div class="col-12 col-sm-6">
                        <label
                            for="br-opening-time"
                            class="form-label fw-medium"
                        >
                            Hora de apertura *
                        </label>
                        <input
                            id="br-opening-time"
                            v-model="form.opening_time"
                            type="time"
                            class="form-control clinic-tabular"
                            required
                        />
                        <InputError :message="form.errors.opening_time" />
                    </div>

                    <div class="col-12 col-sm-6">
                        <label
                            for="br-closing-time"
                            class="form-label fw-medium"
                        >
                            Hora de cierre *
                        </label>
                        <input
                            id="br-closing-time"
                            v-model="form.closing_time"
                            type="time"
                            class="form-control clinic-tabular"
                            required
                        />
                        <InputError :message="form.errors.closing_time" />
                    </div>

                    <div class="col-12">
                        <label for="br-maps" class="form-label fw-medium">
                            Enlace de Google Maps o coordenadas
                        </label>
                        <input
                            id="br-maps"
                            v-model="form.google_maps_url"
                            type="text"
                            class="form-control"
                            placeholder="10.4959, -66.8537 o URL de Google Maps"
                        />
                        <InputError :message="form.errors.google_maps_url" />
                    </div>

                    <div class="col-12">
                        <label class="form-label fw-medium">Descripción</label>
                        <RichTextEditor
                            v-model="form.description"
                            placeholder="Detalles de atención, horarios de referencia..."
                        />
                        <InputError :message="form.errors.description" />
                    </div>

                    <div class="col-12">
                        <label for="br-image" class="form-label fw-medium">
                            Fotografía referencial
                        </label>
                        <div class="d-flex flex-column gap-2">
                            <img
                                v-if="previewUrl"
                                :src="previewUrl"
                                alt="Vista previa de sucursal"
                                class="hc-image-preview"
                            />
                            <div class="d-flex flex-wrap gap-2">
                                <label
                                    for="br-image"
                                    class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1 mb-0"
                                >
                                    <ImagePlus :size="15" aria-hidden="true" />
                                    <span>{{
                                        previewUrl
                                            ? 'Cambiar imagen'
                                            : 'Subir imagen'
                                    }}</span>
                                </label>
                                <input
                                    id="br-image"
                                    ref="fileInputRef"
                                    type="file"
                                    accept="image/png,image/jpeg,image/webp"
                                    class="visually-hidden"
                                    @change="onFileChange"
                                />
                                <button
                                    v-if="previewUrl"
                                    type="button"
                                    class="btn btn-sm btn-outline-danger d-inline-flex align-items-center gap-1"
                                    @click="removeImage"
                                >
                                    <X :size="14" aria-hidden="true" />
                                    <span>Quitar</span>
                                </button>
                            </div>
                        </div>
                        <InputError :message="form.errors.image" />
                    </div>

                    <div class="col-12">
                        <div class="form-check form-switch">
                            <input
                                id="br-active"
                                v-model="form.is_active"
                                class="form-check-input"
                                type="checkbox"
                                role="switch"
                            />
                            <label class="form-check-label fw-medium" for="br-active">
                                Sucursal activa operativamente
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
                    form="hc-branch-form"
                    class="btn btn-primary"
                    :disabled="form.processing"
                >
                    {{
                        form.processing
                            ? 'Guardando...'
                            : editing
                              ? 'Guardar cambios'
                              : 'Crear sucursal + PB'
                    }}
                </button>
            </SheetFooter>
        </SheetContent>
    </Sheet>
</template>
