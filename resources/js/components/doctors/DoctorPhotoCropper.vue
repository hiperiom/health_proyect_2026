<script setup lang="ts">
import {
    Camera,
    Check,
    RotateCcw,
    RotateCw,
    Trash,
    User as UserIcon,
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
import 'cropperjs/dist/cropper.css';

const props = withDefaults(
    defineProps<{
        initialPhotoUrl?: string | null;
        error?: string;
        outputWidth?: number;
        outputHeight?: number;
    }>(),
    {
        initialPhotoUrl: null,
        error: undefined,
        outputWidth: 512,
        outputHeight: 512,
    },
);

const emit = defineEmits<{
    'update:file': [file: File | null];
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
const rawPreviewSrc = ref<string | null>(null);
const croppedPreviewUrl = ref<string | null>(null);
const removed = ref(false);
const localError = ref<string | null>(null);
const pendingFilename = ref<string>('doctor-photo.jpg');

const ACCEPT = 'image/png,image/jpeg,image/webp';
const MAX_BYTES = 5 * 1024 * 1024;

const displayPhotoUrl = computed<string | null>(() => {
    if (croppedPreviewUrl.value) {
        return croppedPreviewUrl.value;
    }

    if (removed.value) {
        return null;
    }

    return props.initialPhotoUrl ?? null;
});

watch(
    () => props.initialPhotoUrl,
    () => {
        revokeCroppedPreview();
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

    const baseName = file.name.replace(/\.[^/.]+$/, '') || 'doctor-photo';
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
    removed.value = false;

    emit('update:file', file);
    emit('update:removed', false);
    cropDialogOpen.value = false;
}

function removePhoto(): void {
    revokeCroppedPreview();
    removed.value = true;
    localError.value = null;
    emit('update:file', null);
    emit('update:removed', true);
}

onBeforeUnmount(() => {
    destroyCropper();
    revokeCroppedPreview();
});
</script>

<template>
    <div class="space-y-2">
        <div
            class="flex items-center gap-4 rounded-lg border border-border bg-muted/25 p-3"
        >
            <div
                class="flex size-20 shrink-0 items-center justify-center overflow-hidden rounded-full border border-border bg-card text-muted-foreground"
            >
                <img
                    v-if="displayPhotoUrl"
                    :src="displayPhotoUrl"
                    alt="Fotografía del doctor"
                    class="size-full object-cover"
                />
                <UserIcon v-else class="size-7" />
            </div>

            <div class="flex min-w-0 flex-1 flex-col gap-2">
                <div class="flex flex-wrap items-center gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        class="bg-card"
                        @click="openFilePicker"
                    >
                        <Camera class="size-4" />
                        {{
                            displayPhotoUrl
                                ? 'Cambiar y recortar'
                                : 'Seleccionar fotografía'
                        }}
                    </Button>
                    <Button
                        v-if="displayPhotoUrl"
                        type="button"
                        variant="ghost"
                        size="sm"
                        class="text-destructive hover:text-destructive"
                        @click="removePhoto"
                    >
                        <Trash class="size-4" />
                        Quitar
                    </Button>
                </div>
                <p class="text-xs text-muted-foreground tabular-nums">
                    PNG, JPG o WebP (máx. 5 MB). Se estandariza a
                    {{ outputWidth }}×{{ outputHeight }} px.
                </p>
            </div>
        </div>

        <InputError :message="localError ?? error" />

        <input
            ref="fileInput"
            type="file"
            :accept="ACCEPT"
            class="sr-only"
            @change="onFileChange"
        />

        <Dialog v-model:open="cropDialogOpen" :modal="false">
            <DialogContent class="z-[60] sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>Editar y recortar fotografía</DialogTitle>
                    <DialogDescription class="tabular-nums">
                        Ajusta el encuadre, zoom o rotación. La imagen se
                        guardará con dimensiones exactas de
                        {{ outputWidth }}×{{ outputHeight }} px.
                    </DialogDescription>
                </DialogHeader>

                <div
                    class="flex items-center justify-center overflow-hidden rounded-lg border border-border bg-muted/40"
                    style="min-height: 320px; max-height: 48vh"
                >
                    <img
                        v-if="rawPreviewSrc"
                        ref="cropImage"
                        :src="rawPreviewSrc"
                        alt="Fotografía a recortar"
                        class="max-h-[48vh] max-w-full"
                    />
                </div>

                <div class="flex flex-wrap items-center justify-center gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        aria-label="Acercar"
                        @click="cropper?.zoom?.(0.15)"
                    >
                        <ZoomIn class="size-4" />
                        Acercar
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        aria-label="Alejar"
                        @click="cropper?.zoom?.(-0.15)"
                    >
                        <ZoomOut class="size-4" />
                        Alejar
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        aria-label="Rotar 90 grados"
                        @click="cropper?.rotate?.(90)"
                    >
                        <RotateCw class="size-4" />
                        Rotar
                    </Button>
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        aria-label="Restablecer encuadre"
                        @click="cropper?.reset?.()"
                    >
                        <RotateCcw class="size-4" />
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
                        <Check class="size-4" />
                        Aplicar recorte
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
