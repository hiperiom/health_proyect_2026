<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { ImagePlus, X } from '@lucide/vue';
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
import type { HealthCenterNode } from '@/types/health_centers';

const props = defineProps<{
    open: boolean;
    editing: HealthCenterNode | null;
    centerTypes: Record<string, string>;
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
}>();

const fileInputRef = ref<HTMLInputElement | null>(null);
const localPreviewUrl = ref<string | null>(null);

const form = useForm<{
    name: string;
    center_type: string;
    tax_id: string;
    phone: string;
    email: string;
    description: string;
    google_maps_url: string;
    image: File | null;
    remove_image: boolean;
    is_active: boolean;
}>({
    name: '',
    center_type: 'clinica',
    tax_id: '',
    phone: '',
    email: '',
    description: '',
    google_maps_url: '',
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
            form.center_type = props.editing.center_type;
            form.tax_id = props.editing.tax_id ?? '';
            form.phone = props.editing.phone ?? '';
            form.email = props.editing.email ?? '';
            form.description = props.editing.description ?? '';
            form.google_maps_url = props.editing.google_maps_url ?? '';
            form.image = null;
            form.remove_image = false;
            form.is_active = Boolean(props.editing.is_active);
        } else {
            form.reset();
            form.center_type = 'clinica';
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
    const payloadTransform = (data: typeof form) => ({
        ...(props.editing ? { _method: 'PATCH' } : {}),
        name: data.name,
        center_type: data.center_type,
        tax_id: data.tax_id || null,
        phone: data.phone || null,
        email: data.email || null,
        description: data.description || null,
        google_maps_url: data.google_maps_url,
        image: data.image,
        remove_image: data.remove_image ? '1' : '0',
        is_active: data.is_active ? '1' : '0',
    });

    const url = props.editing
        ? `/health-centers/${props.editing.id}`
        : '/health-centers';

    form.transform(payloadTransform).post(url, {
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
                    {{
                        editing
                            ? 'Editar centro de salud'
                            : 'Nuevo centro de salud'
                    }}
                </SheetTitle>
                <SheetDescription class="clinic-text-sm text-body-secondary mb-0">
                    Nivel raíz de la jerarquía hospitalaria. Al desactivar un
                    centro, todas sus sucursales, pisos y espacios quedan
                    bloqueados operativamente.
                </SheetDescription>
            </SheetHeader>

            <form
                id="hc-center-form"
                class="hc-sheet-body"
                @submit.prevent="submit"
            >
                <div class="row g-3">
                    <div class="col-12">
                        <label for="hc-name" class="form-label fw-medium">
                            Nombre institucional *
                        </label>
                        <input
                            id="hc-name"
                            v-model="form.name"
                            type="text"
                            class="form-control"
                            required
                            placeholder="Ej. Centro Médico Metropolitano"
                        />
                        <InputError :message="form.errors.name" />
                    </div>

                    <div class="col-12 col-sm-6">
                        <label for="hc-type" class="form-label fw-medium">
                            Tipo de centro *
                        </label>
                        <select
                            id="hc-type"
                            v-model="form.center_type"
                            class="form-select"
                            required
                        >
                            <option
                                v-for="(label, key) in centerTypes"
                                :key="key"
                                :value="key"
                            >
                                {{ label }}
                            </option>
                        </select>
                        <InputError :message="form.errors.center_type" />
                    </div>

                    <div class="col-12 col-sm-6">
                        <label for="hc-tax-id" class="form-label fw-medium">
                            RIF / Identificación fiscal
                        </label>
                        <input
                            id="hc-tax-id"
                            v-model="form.tax_id"
                            type="text"
                            class="form-control font-monospace"
                            placeholder="J-12345678-9"
                        />
                        <InputError :message="form.errors.tax_id" />
                    </div>

                    <div class="col-12 col-sm-6">
                        <label for="hc-phone" class="form-label fw-medium">
                            Teléfono
                        </label>
                        <input
                            id="hc-phone"
                            v-model="form.phone"
                            type="tel"
                            class="form-control"
                            placeholder="+58 212-5550100"
                        />
                        <InputError :message="form.errors.phone" />
                    </div>

                    <div class="col-12 col-sm-6">
                        <label for="hc-email" class="form-label fw-medium">
                            Correo institucional
                        </label>
                        <input
                            id="hc-email"
                            v-model="form.email"
                            type="email"
                            class="form-control"
                            placeholder="contacto@centro.com"
                        />
                        <InputError :message="form.errors.email" />
                    </div>

                    <div class="col-12">
                        <label for="hc-maps" class="form-label fw-medium">
                            Enlace de Google Maps o coordenadas
                        </label>
                        <input
                            id="hc-maps"
                            v-model="form.google_maps_url"
                            type="text"
                            class="form-control"
                            placeholder="https://maps.google.com/... o 10.4959, -66.8537"
                        />
                        <InputError :message="form.errors.google_maps_url" />
                    </div>

                    <div class="col-12">
                        <label class="form-label fw-medium">Descripción</label>
                        <RichTextEditor
                            v-model="form.description"
                            placeholder="Servicios principales, alcance institucional..."
                        />
                        <InputError :message="form.errors.description" />
                    </div>

                    <div class="col-12">
                        <label for="hc-image" class="form-label fw-medium">
                            Fotografía referencial
                        </label>
                        <div class="d-flex flex-column gap-2">
                            <img
                                v-if="previewUrl"
                                :src="previewUrl"
                                alt="Vista previa del centro"
                                class="hc-image-preview"
                            />
                            <div class="d-flex flex-wrap gap-2">
                                <label
                                    for="hc-image"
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
                                    id="hc-image"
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
                                id="hc-active"
                                v-model="form.is_active"
                                class="form-check-input"
                                type="checkbox"
                                role="switch"
                            />
                            <label class="form-check-label fw-medium" for="hc-active">
                                Centro de salud activo operativamente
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
                    form="hc-center-form"
                    class="btn btn-primary"
                    :disabled="form.processing"
                >
                    {{
                        form.processing
                            ? 'Guardando...'
                            : editing
                              ? 'Guardar cambios'
                              : 'Crear centro'
                    }}
                </button>
            </SheetFooter>
        </SheetContent>
    </Sheet>
</template>
