<script setup lang="ts">
import {
    Camera,
    Check,
    RotateCcw,
    RotateCw,
    Sparkles,
    Trash,
    User as UserIcon,
    X,
    ZoomIn,
    ZoomOut,
} from '@lucide/vue';
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import type { AvatarPresetOption } from '@/types/doctors';
import 'cropperjs/dist/cropper.css';

const props = withDefaults(
    defineProps<{
        initialPhotoUrl?: string | null;
        avatarPresets?: AvatarPresetOption[];
        error?: string;
        avatarError?: string;
        outputWidth?: number;
        outputHeight?: number;
    }>(),
    {
        initialPhotoUrl: null,
        avatarPresets: () => [],
        error: undefined,
        avatarError: undefined,
        outputWidth: 512,
        outputHeight: 512,
    },
);

const emit = defineEmits<{
    'update:file': [file: File | null];
    'update:avatarPreset': [path: string | null];
    'update:removed': [removed: boolean];
}>();

const fileInput = ref<HTMLInputElement | null>(null);
const cropImage = ref<HTMLImageElement | null>(null);
const cropper = ref<{
    destroy?: () => void;
    zoom?: (ratio: number) => void;
    rotate?: (degree: number) => void;
    reset?: () => void;
    getCroppedCanvas?: (opts: Record<string, unknown>) => HTMLCanvasElement | null;
} | null>(null);

const cropDialogOpen = ref(false);
const showAvatarPicker = ref(false);
const rawPreviewSrc = ref<string | null>(null);
const croppedPreviewUrl = ref<string | null>(null);
const selectedPresetPath = ref<string | null>(null);
const selectedPresetUrl = ref<string | null>(null);
const removed = ref(false);
const localError = ref<string | null>(null);
const pendingFilename = ref<string>('profile-photo.jpg');

const ACCEPT = 'image/png,image/jpeg,image/webp';
const MAX_BYTES = 5 * 1024 * 1024;

const displayPhotoUrl = computed<string | null>(() => {
    if (croppedPreviewUrl.value) {
        return croppedPreviewUrl.value;
    }

    if (selectedPresetUrl.value) {
        return selectedPresetUrl.value;
    }

    if (removed.value) {
        return null;
    }

    return props.initialPhotoUrl ?? null;
});

const activePresetPath = computed<string | null>(() => {
    if (croppedPreviewUrl.value || removed.value) {
        return null;
    }

    if (selectedPresetPath.value) {
        return selectedPresetPath.value;
    }

    if (!props.initialPhotoUrl) {
        return null;
    }

    const match = props.avatarPresets.find(
        (preset) =>
            preset.url === props.initialPhotoUrl ||
            props.initialPhotoUrl?.endsWith(`/${preset.path}`),
    );

    return match?.path ?? null;
});

watch(
    () => props.initialPhotoUrl,
    () => {
        revokeCroppedPreview();
        selectedPresetPath.value = null;
        selectedPresetUrl.value = null;
        showAvatarPicker.value = false;
        removed.value = false;
        localError.value = null;
    },
);

function revokeCroppedPreview(): void {
    if (croppedPreviewUrl.value) {
        URL.revokeObjectURL(croppedPreviewUrl.value);
        croppedPreviewUrl.value = null;
    }
}

function destroyCropper(): void {
    if (cropper.value && typeof cropper.value.destroy === 'function') {
        cropper.value.destroy();
    }

    cropper.value = null;
}

function initCropper(): void {
    if (!cropImage.value) {
        return;
    }

    destroyCropper();

    import('cropperjs').then(({ default: Cropper }) => {
        if (!cropImage.value) {
            return;
        }

        cropper.value = new Cropper(cropImage.value, {
            aspectRatio: props.outputWidth / props.outputHeight,
            viewMode: 1,
            autoCropArea: 0.9,
            background: false,
            movable: true,
            zoomable: true,
            rotatable: true,
            scalable: false,
            responsive: true,
            minContainerWidth: 320,
            minContainerHeight: 320,
        }) as typeof cropper.value;
    });
}

watch(cropDialogOpen, async (isOpen) => {
    if (isOpen) {
        await nextTick();
        initCropper();
    } else {
        destroyCropper();
        rawPreviewSrc.value = null;
    }
});

function openFilePicker(): void {
    localError.value = null;
    fileInput.value?.click();
}

function onFileChange(event: Event): void {
    const target = event.target as HTMLInputElement;
    const file = target.files?.[0];

    if (!file) {
        return;
    }

    target.value = '';

    if (file.size > MAX_BYTES) {
        localError.value = 'La fotografía no puede pesar más de 5 MB.';

        return;
    }

    if (!['image/png', 'image/jpeg', 'image/webp'].includes(file.type)) {
        localError.value = 'Solo se permiten imágenes PNG, JPG o WebP.';

        return;
    }

    const baseName = file.name.replace(/\.[^/.]+$/, '') || 'profile-photo';
    pendingFilename.value = `${baseName}.jpg`;

    const reader = new FileReader();
    reader.onload = (e) => {
        rawPreviewSrc.value = (e.target?.result as string) ?? null;
        cropDialogOpen.value = true;
    };
    reader.readAsDataURL(file);
}

async function applyCrop(): Promise<void> {
    if (!cropper.value?.getCroppedCanvas) {
        return;
    }

    localError.value = null;

    const canvas = cropper.value.getCroppedCanvas({
        width: props.outputWidth,
        height: props.outputHeight,
        imageSmoothingEnabled: true,
        imageSmoothingQuality: 'high',
        fillColor: '#ffffff',
    });

    if (!canvas) {
        localError.value = 'No se pudo recortar la fotografía.';

        return;
    }

    const blob = await new Promise<Blob | null>((resolve) =>
        canvas.toBlob(resolve, 'image/jpeg', 0.9),
    );

    if (!blob) {
        localError.value = 'No se pudo generar la fotografía recortada.';

        return;
    }

    const file = new File([blob], pendingFilename.value, {
        type: 'image/jpeg',
        lastModified: Date.now(),
    });

    revokeCroppedPreview();
    croppedPreviewUrl.value = URL.createObjectURL(file);
    selectedPresetPath.value = null;
    selectedPresetUrl.value = null;
    showAvatarPicker.value = false;
    removed.value = false;

    emit('update:file', file);
    emit('update:avatarPreset', null);
    emit('update:removed', false);
    cropDialogOpen.value = false;
}

function selectAvatarPreset(preset: AvatarPresetOption): void {
    revokeCroppedPreview();
    selectedPresetPath.value = preset.path;
    selectedPresetUrl.value = preset.url;
    removed.value = false;
    localError.value = null;

    emit('update:file', null);
    emit('update:avatarPreset', preset.path);
    emit('update:removed', false);
}

function removePhoto(): void {
    revokeCroppedPreview();
    selectedPresetPath.value = null;
    selectedPresetUrl.value = null;
    removed.value = true;
    localError.value = null;
    emit('update:file', null);
    emit('update:avatarPreset', null);
    emit('update:removed', true);
}

onBeforeUnmount(() => {
    destroyCropper();
    revokeCroppedPreview();
});
</script>

<template>
    <div class="d-flex flex-column gap-3">
        <div class="photo-card rounded-3 p-3 d-flex align-items-center gap-3">
            <div class="photo-preview-circle flex-shrink-0">
                <img
                    v-if="displayPhotoUrl"
                    :src="displayPhotoUrl"
                    alt="Fotografía o avatar del perfil"
                    class="photo-preview-img"
                />
                <UserIcon v-else :size="28" aria-hidden="true" />
            </div>

            <div class="d-flex flex-column gap-2 min-w-0 flex-grow-1">
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        class="photo-surface-btn"
                        @click="openFilePicker"
                    >
                        <Camera :size="15" aria-hidden="true" />
                        {{
                            displayPhotoUrl
                                ? 'Subir y recortar'
                                : 'Subir fotografía'
                        }}
                    </Button>
                    <Button
                        v-if="avatarPresets.length > 0"
                        type="button"
                        :variant="showAvatarPicker ? 'secondary' : 'outline'"
                        size="sm"
                        :class="{ 'photo-surface-btn': !showAvatarPicker }"
                        @click="showAvatarPicker = !showAvatarPicker"
                    >
                        <Sparkles :size="15" aria-hidden="true" />
                        Elegir avatar
                    </Button>
                    <Button
                        v-if="displayPhotoUrl"
                        type="button"
                        variant="ghost"
                        size="sm"
                        class="photo-danger-btn"
                        @click="removePhoto"
                    >
                        <Trash :size="15" aria-hidden="true" />
                        Quitar
                    </Button>
                </div>
                <p class="clinic-text-xs text-body-secondary clinic-tabular mb-0">
                    PNG, JPG o WebP (máx. 5 MB, {{ outputWidth }}×{{
                        outputHeight
                    }}
                    px)
                    <template v-if="avatarPresets.length > 0">
                        o elige uno de los {{ avatarPresets.length }} avatares
                        SVG disponibles.
                    </template>
                </p>
            </div>
        </div>

        <div
            v-if="showAvatarPicker && avatarPresets.length > 0"
            class="photo-picker-panel rounded-3 p-3 d-flex flex-column gap-3"
        >
            <div class="d-flex align-items-center justify-content-between gap-2">
                <div>
                    <p class="clinic-text-xs fw-semibold text-body mb-0">
                        Avatares SVG disponibles
                    </p>
                    <p class="clinic-text-xs text-body-secondary mb-0">
                        Selecciona un diseño si no deseas subir una fotografía.
                    </p>
                </div>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    class="photo-close-btn"
                    aria-label="Cerrar selector de avatares"
                    @click="showAvatarPicker = false"
                >
                    <X :size="15" aria-hidden="true" />
                </Button>
            </div>

            <div class="doctors-avatar-grid">
                <button
                    v-for="preset in avatarPresets"
                    :key="preset.path"
                    type="button"
                    :title="preset.label"
                    :aria-label="`Seleccionar avatar ${preset.label}`"
                    :aria-pressed="activePresetPath === preset.path"
                    class="doctors-avatar-option"
                    :class="{ 'is-selected': activePresetPath === preset.path }"
                    @click="selectAvatarPreset(preset)"
                >
                    <div class="doctors-avatar-thumb">
                        <img
                            :src="preset.url"
                            :alt="preset.label"
                            class="photo-preview-img"
                            loading="lazy"
                        />
                    </div>
                    <span class="doctors-avatar-label text-truncate">
                        {{ preset.label }}
                    </span>
                    <span
                        v-if="activePresetPath === preset.path"
                        class="doctors-avatar-check"
                        aria-hidden="true"
                    >
                        <Check :size="10" />
                    </span>
                </button>
            </div>
        </div>

        <InputError :message="localError ?? error ?? avatarError" />

        <input
            ref="fileInput"
            type="file"
            :accept="ACCEPT"
            class="visually-hidden"
            @change="onFileChange"
        />

        <Dialog v-model:open="cropDialogOpen" :modal="false">
            <DialogContent class="doctor-crop-dialog">
                <DialogHeader>
                    <DialogTitle>Editar y recortar fotografía</DialogTitle>
                    <DialogDescription class="clinic-tabular">
                        Ajusta el encuadre, zoom o rotación. La imagen se
                        guardará con dimensiones exactas de
                        {{ outputWidth }}×{{ outputHeight }} px.
                    </DialogDescription>
                </DialogHeader>

                <div class="doctor-crop-stage rounded-3">
                    <img
                        v-if="rawPreviewSrc"
                        ref="cropImage"
                        :src="rawPreviewSrc"
                        alt="Fotografía a recortar"
                        class="doctor-crop-img"
                    />
                </div>

                <div class="d-flex flex-wrap align-items-center justify-content-center gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        aria-label="Acercar"
                        @click="cropper?.zoom?.(0.15)"
                    >
                        <ZoomIn :size="15" aria-hidden="true" />
                        Acercar
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        aria-label="Alejar"
                        @click="cropper?.zoom?.(-0.15)"
                    >
                        <ZoomOut :size="15" aria-hidden="true" />
                        Alejar
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        aria-label="Rotar 90 grados"
                        @click="cropper?.rotate?.(90)"
                    >
                        <RotateCw :size="15" aria-hidden="true" />
                        Rotar
                    </Button>
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        aria-label="Restablecer encuadre"
                        @click="cropper?.reset?.()"
                    >
                        <RotateCcw :size="15" aria-hidden="true" />
                        Restablecer
                    </Button>
                </div>

                <DialogFooter class="gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        @click="cropDialogOpen = false"
                    >
                        Cancelar
                    </Button>
                    <Button type="button" @click="applyCrop">
                        <Check :size="15" aria-hidden="true" />
                        Aplicar recorte
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>

<style scoped>
.photo-card {
    border: 1px solid var(--bs-border-color);
    background-color: var(--bs-tertiary-bg);
}

.photo-preview-circle {
    width: 5rem;
    height: 5rem;
    border-radius: 9999px;
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-surface, var(--bs-body-bg));
    color: var(--bs-secondary-color);
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
}

.photo-preview-img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.photo-surface-btn {
    background-color: var(--clinic-surface, var(--bs-body-bg));
}

.photo-danger-btn {
    color: var(--bs-danger-text-emphasis);
}

.photo-danger-btn:hover {
    background-color: var(--bs-danger-bg-subtle);
}

.photo-picker-panel {
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-surface, var(--bs-body-bg));
}

.photo-close-btn {
    width: 1.75rem;
    height: 1.75rem;
}

.doctors-avatar-grid {
    display: grid;
    grid-template-columns: repeat(5, minmax(0, 1fr));
    gap: 0.5rem;
}

@media (max-width: 575.98px) {
    .doctors-avatar-grid {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }
}

.doctors-avatar-option {
    position: relative;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 0.3rem;
    padding: 0.4rem;
    border-radius: var(--bs-border-radius);
    border: 1px solid var(--bs-border-color);
    background-color: var(--bs-tertiary-bg);
    cursor: pointer;
    transition:
        border-color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        background-color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out);
}

.doctors-avatar-option:hover {
    border-color: var(--bs-primary-border-subtle);
    background-color: var(--bs-secondary-bg);
}

.doctors-avatar-option:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.doctors-avatar-option.is-selected {
    border-color: var(--bs-primary);
    background-color: var(--bs-primary-bg-subtle);
}

.doctors-avatar-thumb {
    width: 3rem;
    height: 3rem;
    border-radius: 9999px;
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-surface, var(--bs-body-bg));
    overflow: hidden;
}

.doctors-avatar-label {
    width: 100%;
    font-size: 0.65rem;
    font-weight: 500;
    color: var(--bs-secondary-color);
    text-align: center;
}

.doctors-avatar-option.is-selected .doctors-avatar-label {
    color: var(--bs-primary-text-emphasis);
    font-weight: 600;
}

.doctors-avatar-check {
    position: absolute;
    top: 0.25rem;
    right: 0.25rem;
    width: 1rem;
    height: 1rem;
    border-radius: 9999px;
    background-color: var(--bs-primary);
    color: var(--clinic-primary-fg, #fff);
    display: flex;
    align-items: center;
    justify-content: center;
}

:deep(.doctor-crop-dialog) {
    z-index: 1060;
    max-width: 36rem;
}

.doctor-crop-stage {
    display: flex;
    align-items: center;
    justify-content: center;
    min-height: 20rem;
    max-height: 48vh;
    overflow: hidden;
    border: 1px solid var(--bs-border-color);
    background-color: var(--bs-tertiary-bg);
}

.doctor-crop-img {
    max-width: 100%;
    max-height: 48vh;
}

@media (prefers-reduced-motion: reduce) {
    .doctors-avatar-option {
        transition: none;
    }
}
</style>
