<script setup lang="ts">
import {
    Check,
    Eraser,
    ImagePlus,
    PenTool,
    Sparkles,
    Trash,
    Undo2,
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
        initialSignatureUrl?: string | null;
        error?: string;
        outputWidth?: number;
        outputHeight?: number;
    }>(),
    {
        initialSignatureUrl: null,
        error: undefined,
        outputWidth: 600,
        outputHeight: 200,
    },
);

const emit = defineEmits<{
    'update:file': [file: File | null];
    'update:removed': [removed: boolean];
}>();

type StrokePoint = { x: number; y: number };

const mode = ref<'draw' | 'upload'>('draw');
const canvasRef = ref<HTMLCanvasElement | null>(null);
const fileInput = ref<HTMLInputElement | null>(null);
const cropImage = ref<HTMLImageElement | null>(null);
const cropper = ref<{
    destroy?: () => void;
    getCroppedCanvas?: (opts: Record<string, unknown>) => HTMLCanvasElement | null;
} | null>(null);

const strokes = ref<StrokePoint[][]>([]);
const currentStroke = ref<StrokePoint[]>([]);
const isDrawing = ref(false);
const hasUnsavedDrawing = ref(false);

const signaturePreviewUrl = ref<string | null>(null);
const removed = ref(false);
const localError = ref<string | null>(null);

const cropDialogOpen = ref(false);
const rawUploadSrc = ref<string | null>(null);
const cleanLightBackground = ref(true);

const ACCEPT = 'image/png,image/jpeg,image/webp';
const MAX_BYTES = 5 * 1024 * 1024;

const displaySignatureUrl = computed<string | null>(() => {
    if (signaturePreviewUrl.value) {
        return signaturePreviewUrl.value;
    }

    if (removed.value) {
        return null;
    }

    return props.initialSignatureUrl ?? null;
});

watch(
    () => props.initialSignatureUrl,
    () => {
        revokePreview();
        removed.value = false;
        localError.value = null;
        strokes.value = [];
        hasUnsavedDrawing.value = false;
        redrawCanvas();
    },
);

function revokePreview(): void {
    if (signaturePreviewUrl.value) {
        URL.revokeObjectURL(signaturePreviewUrl.value);
        signaturePreviewUrl.value = null;
    }
}

function getCanvasPoint(event: PointerEvent): StrokePoint {
    const canvas = canvasRef.value;
    if (!canvas) {
        return { x: 0, y: 0 };
    }

    const rect = canvas.getBoundingClientRect();

    return {
        x: ((event.clientX - rect.left) / rect.width) * props.outputWidth,
        y: ((event.clientY - rect.top) / rect.height) * props.outputHeight,
    };
}

function redrawCanvas(): void {
    const canvas = canvasRef.value;
    if (!canvas) {
        return;
    }

    const ctx = canvas.getContext('2d');
    if (!ctx) {
        return;
    }

    ctx.clearRect(0, 0, canvas.width, canvas.height);
    ctx.strokeStyle = '#0f172a';
    ctx.lineWidth = 3;
    ctx.lineCap = 'round';
    ctx.lineJoin = 'round';

    const allStrokes =
        currentStroke.value.length > 0
            ? [...strokes.value, currentStroke.value]
            : strokes.value;

    for (const stroke of allStrokes) {
        if (stroke.length === 0) {
            continue;
        }

        ctx.beginPath();
        ctx.moveTo(stroke[0].x, stroke[0].y);

        if (stroke.length === 1) {
            ctx.lineTo(stroke[0].x + 0.5, stroke[0].y + 0.5);
        } else {
            for (let i = 1; i < stroke.length; i++) {
                const prev = stroke[i - 1];
                const curr = stroke[i];
                const midX = (prev.x + curr.x) / 2;
                const midY = (prev.y + curr.y) / 2;
                ctx.quadraticCurveTo(prev.x, prev.y, midX, midY);
            }
            const last = stroke[stroke.length - 1];
            ctx.lineTo(last.x, last.y);
        }

        ctx.stroke();
    }
}

function onPointerDown(event: PointerEvent): void {
    const canvas = canvasRef.value;
    if (!canvas) {
        return;
    }

    canvas.setPointerCapture(event.pointerId);
    isDrawing.value = true;
    localError.value = null;
    currentStroke.value = [getCanvasPoint(event)];
    redrawCanvas();
}

function onPointerMove(event: PointerEvent): void {
    if (!isDrawing.value) {
        return;
    }

    currentStroke.value.push(getCanvasPoint(event));
    redrawCanvas();
}

function onPointerUp(event: PointerEvent): void {
    if (!isDrawing.value) {
        return;
    }

    const canvas = canvasRef.value;
    if (canvas && canvas.hasPointerCapture(event.pointerId)) {
        canvas.releasePointerCapture(event.pointerId);
    }

    isDrawing.value = false;
    if (currentStroke.value.length > 0) {
        strokes.value = [...strokes.value, currentStroke.value];
        currentStroke.value = [];
        hasUnsavedDrawing.value = true;
        redrawCanvas();
    }
}

function undoStroke(): void {
    if (strokes.value.length === 0) {
        return;
    }

    strokes.value = strokes.value.slice(0, -1);
    hasUnsavedDrawing.value = strokes.value.length > 0;
    redrawCanvas();
}

function clearCanvas(): void {
    strokes.value = [];
    currentStroke.value = [];
    hasUnsavedDrawing.value = false;
    redrawCanvas();
}

async function applyDrawnSignature(): Promise<void> {
    const canvas = canvasRef.value;
    if (!canvas || strokes.value.length === 0) {
        localError.value = 'Dibuja tu firma antes de aplicarla.';

        return;
    }

    localError.value = null;

    const blob = await new Promise<Blob | null>((resolve) =>
        canvas.toBlob(resolve, 'image/png'),
    );

    if (!blob) {
        localError.value = 'No se pudo generar la imagen de la firma.';

        return;
    }

    const file = new File([blob], 'doctor-signature.png', {
        type: 'image/png',
        lastModified: Date.now(),
    });

    revokePreview();
    signaturePreviewUrl.value = URL.createObjectURL(file);
    removed.value = false;
    hasUnsavedDrawing.value = false;

    emit('update:file', file);
    emit('update:removed', false);
}

function openUploadPicker(): void {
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
        localError.value = 'La imagen de la firma no puede superar los 5 MB.';

        return;
    }

    if (!['image/png', 'image/jpeg', 'image/webp'].includes(file.type)) {
        localError.value = 'Solo se permiten imágenes PNG, JPG o WebP.';

        return;
    }

    const reader = new FileReader();
    reader.onload = (e) => {
        rawUploadSrc.value = (e.target?.result as string) ?? null;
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
            minContainerHeight: 220,
        }) as typeof cropper.value;
    });
}

watch(cropDialogOpen, async (isOpen) => {
    if (isOpen) {
        await nextTick();
        initCropper();
    } else {
        destroyCropper();
        rawUploadSrc.value = null;
    }
});

/**
 * Strip light paper background from photographed signatures so the final PNG
 * sits cleanly on clinical prescriptions and reports.
 */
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

async function applyUploadedSignature(): Promise<void> {
    if (!cropper.value?.getCroppedCanvas) {
        return;
    }

    localError.value = null;

    const canvas = cropper.value.getCroppedCanvas({
        width: props.outputWidth,
        height: props.outputHeight,
        imageSmoothingEnabled: true,
        imageSmoothingQuality: 'high',
    });

    if (!canvas) {
        localError.value = 'No se pudo recortar la fotografía de la firma.';

        return;
    }

    if (cleanLightBackground.value) {
        stripLightBackground(canvas);
    }

    const blob = await new Promise<Blob | null>((resolve) =>
        canvas.toBlob(resolve, 'image/png'),
    );

    if (!blob) {
        localError.value = 'No se pudo exportar la firma como PNG.';

        return;
    }

    const file = new File([blob], 'doctor-signature.png', {
        type: 'image/png',
        lastModified: Date.now(),
    });

    revokePreview();
    signaturePreviewUrl.value = URL.createObjectURL(file);
    removed.value = false;
    hasUnsavedDrawing.value = false;

    emit('update:file', file);
    emit('update:removed', false);
    cropDialogOpen.value = false;
}

function removeSignature(): void {
    revokePreview();
    clearCanvas();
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
        <!-- Modo selector -->
        <div
            class="inline-flex rounded-lg border border-border bg-muted/40 p-1"
            role="tablist"
            aria-label="Método de captura de firma"
        >
            <button
                type="button"
                role="tab"
                :aria-selected="mode === 'draw'"
                class="inline-flex items-center gap-1.5 rounded-md px-3 py-1.5 text-xs font-medium transition-colors"
                :class="
                    mode === 'draw'
                        ? 'bg-card text-foreground shadow-2xs'
                        : 'text-muted-foreground hover:text-foreground'
                "
                @click="mode = 'draw'"
            >
                <PenTool class="size-3.5" />
                Escribir a mano
            </button>
            <button
                type="button"
                role="tab"
                :aria-selected="mode === 'upload'"
                class="inline-flex items-center gap-1.5 rounded-md px-3 py-1.5 text-xs font-medium transition-colors"
                :class="
                    mode === 'upload'
                        ? 'bg-card text-foreground shadow-2xs'
                        : 'text-muted-foreground hover:text-foreground'
                "
                @click="mode = 'upload'"
            >
                <ImagePlus class="size-3.5" />
                Subir fotografía
            </button>
        </div>

        <!-- Modo: Dibujar a mano -->
        <div v-if="mode === 'draw'" class="space-y-2">
            <div
                class="relative overflow-hidden rounded-lg border border-dashed border-border bg-card"
            >
                <canvas
                    ref="canvasRef"
                    :width="outputWidth"
                    :height="outputHeight"
                    class="block h-36 w-full cursor-crosshair touch-none bg-card"
                    @pointerdown="onPointerDown"
                    @pointermove="onPointerMove"
                    @pointerup="onPointerUp"
                    @pointercancel="onPointerUp"
                />
                <div
                    class="pointer-events-none absolute right-6 bottom-6 left-6 border-b border-dashed border-border/80"
                />
                <span
                    v-if="strokes.length === 0"
                    class="pointer-events-none absolute inset-0 flex items-center justify-center text-xs text-muted-foreground"
                >
                    Firma aquí con el mouse, trackpad o pantalla táctil
                </span>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-1.5">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        class="bg-card"
                        :disabled="strokes.length === 0"
                        @click="undoStroke"
                    >
                        <Undo2 class="size-3.5" />
                        Deshacer
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        class="bg-card"
                        :disabled="strokes.length === 0"
                        @click="clearCanvas"
                    >
                        <Eraser class="size-3.5" />
                        Limpiar
                    </Button>
                </div>

                <Button
                    type="button"
                    size="sm"
                    :disabled="strokes.length === 0"
                    @click="applyDrawnSignature"
                >
                    <Check class="size-3.5" />
                    {{
                        hasUnsavedDrawing
                            ? 'Aplicar firma dibujada'
                            : 'Firma aplicada'
                    }}
                </Button>
            </div>
        </div>

        <!-- Modo: Subir fotografía -->
        <div
            v-else
            class="flex flex-col items-center justify-center gap-2 rounded-lg border border-dashed border-border bg-muted/25 p-5 text-center"
        >
            <Button
                type="button"
                variant="outline"
                size="sm"
                class="bg-card"
                @click="openUploadPicker"
            >
                <ImagePlus class="size-4" />
                Seleccionar fotografía de la firma
            </Button>
            <p class="text-xs text-muted-foreground tabular-nums">
                PNG, JPG o WebP. Se recorta a {{ outputWidth }}×{{
                    outputHeight
                }}
                px con opción de fondo transparente.
            </p>
        </div>

        <!-- Vista previa de la firma lista para guardar -->
        <div
            v-if="displaySignatureUrl"
            class="flex items-center justify-between gap-3 rounded-lg border border-border bg-muted/20 p-3"
        >
            <div class="min-w-0 flex-1 space-y-1">
                <p class="text-xs font-medium text-foreground">
                    Firma registrada (PNG {{ outputWidth }}×{{
                        outputHeight
                    }}
                    px)
                </p>
                <div
                    class="flex h-16 items-center justify-center overflow-hidden rounded-md border border-border bg-card px-3"
                >
                    <img
                        :src="displaySignatureUrl"
                        alt="Vista previa de firma del doctor"
                        class="max-h-14 max-w-full object-contain"
                    />
                </div>
            </div>
            <Button
                type="button"
                variant="ghost"
                size="sm"
                class="shrink-0 text-destructive hover:text-destructive"
                @click="removeSignature"
            >
                <Trash class="size-4" />
                Quitar
            </Button>
        </div>

        <p
            v-if="hasUnsavedDrawing"
            class="text-xs font-medium text-amber-600 dark:text-amber-400"
        >
            Pulsa «Aplicar firma dibujada» para adjuntar el trazo antes de
            guardar el doctor.
        </p>

        <InputError :message="localError ?? error" />

        <input
            ref="fileInput"
            type="file"
            :accept="ACCEPT"
            class="sr-only"
            @change="onFileChange"
        />

        <!-- Diálogo de recorte de foto de firma -->
        <Dialog v-model:open="cropDialogOpen" :modal="false">
            <DialogContent class="z-[60] sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>Recortar fotografía de firma</DialogTitle>
                    <DialogDescription class="tabular-nums">
                        Encuadra la firma para exportarla como PNG de
                        {{ outputWidth }}×{{ outputHeight }} px.
                    </DialogDescription>
                </DialogHeader>

                <div
                    class="flex items-center justify-center overflow-hidden rounded-lg border border-border bg-muted/40"
                    style="min-height: 240px; max-height: 45vh"
                >
                    <img
                        v-if="rawUploadSrc"
                        ref="cropImage"
                        :src="rawUploadSrc"
                        alt="Fotografía de firma a recortar"
                        class="max-h-[45vh] max-w-full"
                    />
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
                        Limpiar fondo claro (convertir papel blanco en fondo
                        transparente)
                    </span>
                </label>

                <DialogFooter class="gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        @click="cropDialogOpen = false"
                    >
                        Cancelar
                    </Button>
                    <Button type="button" @click="applyUploadedSignature">
                        <Check class="size-4" />
                        Aplicar firma
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
