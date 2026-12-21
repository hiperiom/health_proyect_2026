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
    <div class="d-flex flex-column gap-3">
        <!-- Selector de modo -->
        <div
            class="sig-tabs"
            role="tablist"
            aria-label="Método de captura de firma"
        >
            <button
                type="button"
                role="tab"
                :aria-selected="mode === 'draw'"
                class="sig-tab-btn"
                :class="{ 'is-active': mode === 'draw' }"
                @click="mode = 'draw'"
            >
                <PenTool :size="14" aria-hidden="true" />
                Escribir a mano
            </button>
            <button
                type="button"
                role="tab"
                :aria-selected="mode === 'upload'"
                class="sig-tab-btn"
                :class="{ 'is-active': mode === 'upload' }"
                @click="mode = 'upload'"
            >
                <ImagePlus :size="14" aria-hidden="true" />
                Subir fotografía
            </button>
        </div>

        <!-- Modo: Dibujar -->
        <div v-if="mode === 'draw'" class="d-flex flex-column gap-2">
            <div class="sig-canvas-wrap rounded-3">
                <canvas
                    ref="canvasRef"
                    :width="outputWidth"
                    :height="outputHeight"
                    class="sig-canvas"
                    @pointerdown="onPointerDown"
                    @pointermove="onPointerMove"
                    @pointerup="onPointerUp"
                    @pointercancel="onPointerUp"
                />
                <div class="sig-baseline" aria-hidden="true" />
                <span
                    v-if="strokes.length === 0"
                    class="sig-placeholder clinic-text-xs"
                >
                    Firma aquí con el mouse, trackpad o pantalla táctil
                </span>
            </div>

            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                <div class="d-flex align-items-center gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        class="sig-surface-btn"
                        :disabled="strokes.length === 0"
                        @click="undoStroke"
                    >
                        <Undo2 :size="14" aria-hidden="true" />
                        Deshacer
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        class="sig-surface-btn"
                        :disabled="strokes.length === 0"
                        @click="clearCanvas"
                    >
                        <Eraser :size="14" aria-hidden="true" />
                        Limpiar
                    </Button>
                </div>

                <Button
                    type="button"
                    size="sm"
                    :disabled="strokes.length === 0"
                    @click="applyDrawnSignature"
                >
                    <Check :size="14" aria-hidden="true" />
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
            class="sig-dropzone rounded-3 p-4 d-flex flex-column align-items-center justify-content-center gap-2 text-center"
        >
            <Button
                type="button"
                variant="outline"
                size="sm"
                class="sig-surface-btn"
                @click="openUploadPicker"
            >
                <ImagePlus :size="15" aria-hidden="true" />
                Seleccionar fotografía de la firma
            </Button>
            <p class="clinic-text-xs text-body-secondary clinic-tabular mb-0">
                PNG, JPG o WebP. Se recorta a {{ outputWidth }}×{{
                    outputHeight
                }}
                px con opción de fondo transparente.
            </p>
        </div>

        <!-- Vista previa -->
        <div
            v-if="displaySignatureUrl"
            class="sig-preview-card rounded-3 p-3 d-flex align-items-center justify-content-between gap-3"
        >
            <div class="min-w-0 flex-grow-1 d-flex flex-column gap-1">
                <p class="clinic-text-xs fw-medium text-body mb-0">
                    Firma registrada (PNG {{ outputWidth }}×{{
                        outputHeight
                    }}
                    px)
                </p>
                <div class="sig-preview-box rounded-2 px-3">
                    <img
                        :src="displaySignatureUrl"
                        alt="Vista previa de firma del doctor"
                        class="sig-preview-img"
                    />
                </div>
            </div>
            <Button
                type="button"
                variant="ghost"
                size="sm"
                class="sig-danger-btn flex-shrink-0"
                @click="removeSignature"
            >
                <Trash :size="15" aria-hidden="true" />
                Quitar
            </Button>
        </div>

        <p
            v-if="hasUnsavedDrawing"
            class="clinic-text-xs fw-medium sig-warning-text mb-0"
        >
            Pulsa «Aplicar firma dibujada» para adjuntar el trazo antes de
            guardar el doctor.
        </p>

        <InputError :message="localError ?? error" />

        <input
            ref="fileInput"
            type="file"
            :accept="ACCEPT"
            class="visually-hidden"
            @change="onFileChange"
        />

        <!-- Diálogo de recorte -->
        <Dialog v-model:open="cropDialogOpen" :modal="false">
            <DialogContent class="sig-crop-dialog">
                <DialogHeader>
                    <DialogTitle>Recortar fotografía de firma</DialogTitle>
                    <DialogDescription class="clinic-tabular">
                        Encuadra la firma para exportarla como PNG de
                        {{ outputWidth }}×{{ outputHeight }} px.
                    </DialogDescription>
                </DialogHeader>

                <div class="sig-crop-stage rounded-3">
                    <img
                        v-if="rawUploadSrc"
                        ref="cropImage"
                        :src="rawUploadSrc"
                        alt="Fotografía de firma a recortar"
                        class="sig-crop-img"
                    />
                </div>

                <label class="sig-option-bar rounded-2 px-3 py-2 d-flex align-items-center gap-2 clinic-text-xs text-body mb-0">
                    <Checkbox
                        :model-value="cleanLightBackground"
                        @update:model-value="
                            (v) => (cleanLightBackground = Boolean(v))
                        "
                    />
                    <Sparkles :size="14" class="text-primary" aria-hidden="true" />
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
                        <Check :size="15" aria-hidden="true" />
                        Aplicar firma
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>

<style scoped>
.sig-tabs {
    display: inline-flex;
    align-self: flex-start;
    gap: 0.25rem;
    padding: 0.25rem;
    border-radius: var(--bs-border-radius);
    border: 1px solid var(--bs-border-color);
    background-color: var(--bs-tertiary-bg);
}

.sig-tab-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    padding: 0.35rem 0.75rem;
    border: 1px solid transparent;
    border-radius: calc(var(--bs-border-radius) - 0.15rem);
    background-color: transparent;
    color: var(--bs-secondary-color);
    font-size: var(--clinic-text-xs);
    font-weight: 500;
    cursor: pointer;
    transition:
        background-color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out);
}

.sig-tab-btn:hover {
    color: var(--bs-body-color);
}

.sig-tab-btn:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.sig-tab-btn.is-active {
    background-color: var(--clinic-surface, var(--bs-body-bg));
    border-color: var(--bs-border-color);
    color: var(--bs-body-color);
    font-weight: 600;
}

.sig-canvas-wrap {
    position: relative;
    overflow: hidden;
    border: 1px dashed var(--bs-border-color);
    background-color: #ffffff;
}

.sig-canvas {
    display: block;
    width: 100%;
    height: 9rem;
    cursor: crosshair;
    touch-action: none;
    background-color: #ffffff;
}

.sig-baseline {
    position: absolute;
    right: 1.5rem;
    bottom: 1.5rem;
    left: 1.5rem;
    border-bottom: 1px dashed #cbd5e1;
    pointer-events: none;
}

.sig-placeholder {
    position: absolute;
    inset: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #64748b;
    pointer-events: none;
}

.sig-surface-btn {
    background-color: var(--clinic-surface, var(--bs-body-bg));
}

.sig-dropzone {
    border: 1px dashed var(--bs-border-color);
    background-color: var(--bs-tertiary-bg);
}

.sig-preview-card {
    border: 1px solid var(--bs-border-color);
    background-color: var(--bs-tertiary-bg);
}

.sig-preview-box {
    height: 4rem;
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
    border: 1px solid var(--bs-border-color);
    background-color: #ffffff;
}

.sig-preview-img {
    max-width: 100%;
    max-height: 3.5rem;
    object-fit: contain;
}

.sig-danger-btn {
    color: var(--bs-danger-text-emphasis);
}

.sig-danger-btn:hover {
    background-color: var(--bs-danger-bg-subtle);
}

.sig-warning-text {
    color: var(--bs-warning-text-emphasis);
}

:deep(.sig-crop-dialog) {
    z-index: 1060;
    max-width: 36rem;
}

.sig-crop-stage {
    display: flex;
    align-items: center;
    justify-content: center;
    min-height: 15rem;
    max-height: 45vh;
    overflow: hidden;
    border: 1px solid var(--bs-border-color);
    background-color: var(--bs-tertiary-bg);
}

.sig-crop-img {
    max-width: 100%;
    max-height: 45vh;
}

.sig-option-bar {
    cursor: pointer;
    border: 1px solid var(--bs-border-color);
    background-color: var(--bs-tertiary-bg);
}

@media (prefers-reduced-motion: reduce) {
    .sig-tab-btn {
        transition: none;
    }
}
</style>
