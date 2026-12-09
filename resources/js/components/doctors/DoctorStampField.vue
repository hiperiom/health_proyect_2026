<script setup lang="ts">
import {
    AlertCircle,
    Check,
    CheckCircle2,
    Sparkles,
    Stamp,
    Trash,
} from '@lucide/vue';
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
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
        initialStampUrl?: string | null;
        error?: string;
    }>(),
    {
        initialStampUrl: null,
        error: undefined,
    },
);

const emit = defineEmits<{
    'update:file': [file: File | null];
    'update:removed': [removed: boolean];
}>();

type StampShape = 'rect' | 'square';

const SHAPE_CONFIG: Record<
    StampShape,
    { label: string; width: number; height: number }
> = {
    rect: { label: 'Rectangular (500×250)', width: 500, height: 250 },
    square: { label: 'Cuadrado / Circular (400×400)', width: 400, height: 400 },
};

const fileInput = ref<HTMLInputElement | null>(null);
const cropImage = ref<HTMLImageElement | null>(null);
const cropper = ref<{
    destroy?: () => void;
    setAspectRatio?: (ratio: number) => void;
    getCroppedCanvas?: (opts: Record<string, unknown>) => HTMLCanvasElement | null;
} | null>(null);

const shape = ref<StampShape>('rect');
const cropDialogOpen = ref(false);
const rawUploadSrc = ref<string | null>(null);
const sourceHasTransparency = ref(false);
const cleanLightBackground = ref(false);

const stampPreviewUrl = ref<string | null>(null);
const removed = ref(false);
const localError = ref<string | null>(null);
const dialogError = ref<string | null>(null);

const ACCEPT = 'image/png';
const MAX_BYTES = 5 * 1024 * 1024;

const displayStampUrl = computed<string | null>(() => {
    if (stampPreviewUrl.value) {
        return stampPreviewUrl.value;
    }

    if (removed.value) {
        return null;
    }

    return props.initialStampUrl ?? null;
});

const currentDimensions = computed(() => SHAPE_CONFIG[shape.value]);

watch(
    () => props.initialStampUrl,
    () => {
        revokePreview();
        removed.value = false;
        localError.value = null;
    },
);

function revokePreview(): void {
    if (stampPreviewUrl.value) {
        URL.revokeObjectURL(stampPreviewUrl.value);
        stampPreviewUrl.value = null;
    }
}

function canvasHasTransparency(canvas: HTMLCanvasElement): boolean {
    const ctx = canvas.getContext('2d');
    if (!ctx) {
        return false;
    }

    const { data, width, height } = ctx.getImageData(
        0,
        0,
        canvas.width,
        canvas.height,
    );

    const stepX = Math.max(1, Math.floor(width / 80));
    const stepY = Math.max(1, Math.floor(height / 80));

    for (let y = 0; y < height; y += stepY) {
        for (let x = 0; x < width; x += stepX) {
            const alpha = data[(y * width + x) * 4 + 3];
            if (alpha < 250) {
                return true;
            }
        }
    }

    return false;
}

function stripLightBackground(canvas: HTMLCanvasElement): void {
    const ctx = canvas.getContext('2d');
    if (!ctx) {
        return;
    }

    const imageData = ctx.getImageData(0, 0, canvas.width, canvas.height);
    const data = imageData.data;

    for (let i = 0; i < data.length; i += 4) {
        const r = data[i];
        const g = data[i + 1];
        const b = data[i + 2];
        const luminance = 0.299 * r + 0.587 * g + 0.114 * b;

        if (luminance > 215) {
            data[i + 3] = 0;
        } else if (luminance > 175) {
            data[i + 3] = Math.round(((215 - luminance) / 40) * data[i + 3]);
        }
    }

    ctx.putImageData(imageData, 0, 0);
}

function openFilePicker(): void {
    localError.value = null;
    fileInput.value?.click();
}

function detectSourceTransparency(dataUrl: string): Promise<boolean> {
    return new Promise((resolve) => {
        const img = new Image();
        img.onload = () => {
            const canvas = document.createElement('canvas');
            const scale = Math.min(1, 400 / Math.max(img.width, img.height, 1));
            canvas.width = Math.max(1, Math.round(img.width * scale));
            canvas.height = Math.max(1, Math.round(img.height * scale));
            const ctx = canvas.getContext('2d');
            if (!ctx) {
                resolve(false);

                return;
            }
            ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
            resolve(canvasHasTransparency(canvas));
        };
        img.onerror = () => resolve(false);
        img.src = dataUrl;
    });
}

function onFileChange(event: Event): void {
    const target = event.target as HTMLInputElement;
    const file = target.files?.[0];

    if (!file) {
        return;
    }

    target.value = '';

    if (file.type !== 'image/png') {
        localError.value =
            'El sello debe ser exclusivamente una imagen en formato PNG con fondo transparente.';

        return;
    }

    if (file.size > MAX_BYTES) {
        localError.value = 'La imagen del sello no puede superar los 5 MB.';

        return;
    }

    localError.value = null;
    dialogError.value = null;

    const reader = new FileReader();
    reader.onload = async (e) => {
        const src = (e.target?.result as string) ?? null;
        if (!src) {
            return;
        }

        const transparent = await detectSourceTransparency(src);
        sourceHasTransparency.value = transparent;
        cleanLightBackground.value = !transparent;
        rawUploadSrc.value = src;
        cropDialogOpen.value = true;
    };
    reader.readAsDataURL(file);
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

        const dims = SHAPE_CONFIG[shape.value];
        cropper.value = new Cropper(cropImage.value, {
            aspectRatio: dims.width / dims.height,
            viewMode: 1,
            autoCropArea: 0.9,
            background: true,
            movable: true,
            zoomable: true,
            rotatable: true,
            scalable: false,
            responsive: true,
            minContainerWidth: 320,
            minContainerHeight: 240,
        }) as typeof cropper.value;
    });
}

watch(shape, (nextShape) => {
    const dims = SHAPE_CONFIG[nextShape];
    cropper.value?.setAspectRatio?.(dims.width / dims.height);
});

watch(cropDialogOpen, async (isOpen) => {
    if (isOpen) {
        await nextTick();
        initCropper();
    } else {
        destroyCropper();
        rawUploadSrc.value = null;
        dialogError.value = null;
    }
});

async function applyStamp(): Promise<void> {
    if (!cropper.value?.getCroppedCanvas) {
        return;
    }

    dialogError.value = null;
    const dims = SHAPE_CONFIG[shape.value];

    const canvas = cropper.value.getCroppedCanvas({
        width: dims.width,
        height: dims.height,
        imageSmoothingEnabled: true,
        imageSmoothingQuality: 'high',
    });

    if (!canvas) {
        dialogError.value = 'No se pudo recortar la imagen del sello.';

        return;
    }

    if (cleanLightBackground.value) {
        stripLightBackground(canvas);
    }

    if (!canvasHasTransparency(canvas)) {
        dialogError.value =
            'El sello debe tener obligatoriamente fondo transparente. Activa «Limpiar fondo claro» o selecciona un PNG sin fondo.';

        return;
    }

    const blob = await new Promise<Blob | null>((resolve) =>
        canvas.toBlob(resolve, 'image/png'),
    );

    if (!blob) {
        dialogError.value = 'No se pudo exportar el sello como PNG.';

        return;
    }

    const file = new File([blob], 'doctor-stamp.png', {
        type: 'image/png',
        lastModified: Date.now(),
    });

    revokePreview();
    stampPreviewUrl.value = URL.createObjectURL(file);
    removed.value = false;
    localError.value = null;

    emit('update:file', file);
    emit('update:removed', false);
    cropDialogOpen.value = false;
}

function removeStamp(): void {
    revokePreview();
    removed.value = true;
    localError.value = null;
    emit('update:file', null);
    emit('update:removed', true);
}

onBeforeUnmount(() => {
    destroyCropper();
    revokePreview();
});
</script>

<template>
    <div class="space-y-3">
        <div
            class="flex flex-col items-center justify-center gap-2 rounded-lg border border-dashed border-border bg-muted/25 p-4 text-center"
        >
            <Button
                type="button"
                variant="outline"
                size="sm"
                class="bg-card"
                @click="openFilePicker"
            >
                <Stamp class="size-4" />
                {{
                    displayStampUrl
                        ? 'Cambiar sello PNG'
                        : 'Seleccionar sello (PNG transparente)'
                }}
            </Button>
            <p class="text-xs text-muted-foreground">
                Solo formato <strong>PNG con fondo transparente</strong> (máx. 5
                MB).
            </p>
        </div>

        <div
            v-if="displayStampUrl"
            class="flex items-center justify-between gap-3 rounded-lg border border-border bg-muted/20 p-3"
        >
            <div class="min-w-0 flex-1 space-y-1">
                <p
                    class="flex items-center gap-1.5 text-xs font-medium text-foreground"
                >
                    <CheckCircle2
                        class="size-3.5 text-emerald-600 dark:text-emerald-400"
                    />
                    Sello médico registrado (PNG transparente)
                </p>
                <div
                    class="flex h-20 items-center justify-center overflow-hidden rounded-md border border-border bg-[length:16px_16px] bg-[repeating-conic-gradient(var(--color-muted)_0%_25%,transparent_0%_50%)] px-3"
                >
                    <img
                        :src="displayStampUrl"
                        alt="Vista previa del sello del doctor"
                        class="max-h-16 max-w-full object-contain"
                    />
                </div>
            </div>
            <Button
                type="button"
                variant="ghost"
                size="sm"
                class="shrink-0 text-destructive hover:text-destructive"
                @click="removeStamp"
            >
                <Trash class="size-4" />
                Quitar
            </Button>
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
                    <DialogTitle>Recortar y validar sello PNG</DialogTitle>
                    <DialogDescription class="tabular-nums">
                        Ajusta el encuadre del sello ({{
                            currentDimensions.width
                        }}×{{ currentDimensions.height }} px). El fondo
                        transparente es obligatorio.
                    </DialogDescription>
                </DialogHeader>

                <div class="flex flex-wrap items-center gap-2">
                    <Button
                        type="button"
                        size="sm"
                        :variant="shape === 'rect' ? 'default' : 'outline'"
                        @click="shape = 'rect'"
                    >
                        Rectangular (500×250)
                    </Button>
                    <Button
                        type="button"
                        size="sm"
                        :variant="shape === 'square' ? 'default' : 'outline'"
                        @click="shape = 'square'"
                    >
                        Cuadrado / Circular (400×400)
                    </Button>
                </div>

                <div
                    class="flex items-center justify-center overflow-hidden rounded-lg border border-border bg-muted/40"
                    style="min-height: 240px; max-height: 44vh"
                >
                    <img
                        v-if="rawUploadSrc"
                        ref="cropImage"
                        :src="rawUploadSrc"
                        alt="Sello a recortar"
                        class="max-h-[44vh] max-w-full"
                    />
                </div>

                <div
                    v-if="sourceHasTransparency"
                    class="flex items-center gap-2 rounded-md border border-emerald-500/40 bg-emerald-50/70 px-3 py-2 text-xs text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300"
                >
                    <CheckCircle2 class="size-4 shrink-0" />
                    <span>
                        Fondo transparente detectado en el PNG seleccionado.
                    </span>
                </div>
                <div
                    v-else
                    class="flex items-start gap-2 rounded-md border border-amber-500/40 bg-amber-50/70 px-3 py-2 text-xs text-amber-800 dark:bg-amber-950/40 dark:text-amber-300"
                >
                    <AlertCircle class="mt-0.5 size-4 shrink-0" />
                    <span>
                        El PNG seleccionado tiene fondo sólido. Mantén activada
                        la limpieza de fondo claro para convertirlo en
                        transparente.
                    </span>
                </div>

                <label
                    class="flex cursor-pointer items-center gap-2 rounded-md border border-border bg-muted/30 px-3 py-2 text-xs text-foreground"
                >
                    <Checkbox
                        :model-value="cleanLightBackground"
                        @update:model-value="
                            (v) => (cleanLightBackground = Boolean(v))
                        "
                    />
                    <Sparkles class="size-3.5 text-primary" />
                    <span>
                        Limpiar fondo claro (convertir fondo blanco en
                        transparente)
                    </span>
                </label>

                <InputError :message="dialogError ?? undefined" />

                <DialogFooter class="gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        @click="cropDialogOpen = false"
                    >
                        Cancelar
                    </Button>
                    <Button type="button" @click="applyStamp">
                        <Check class="size-4" />
                        Aplicar sello
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
