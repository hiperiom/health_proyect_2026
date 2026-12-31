<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import {
    Activity,
    Brain,
    CheckCircle2,
    ClipboardList,
    Footprints,
    Hand,
    HeartPulse,
    Minus,
    MousePointerClick,
    Plus,
    RotateCcw,
    Scan,
    Stethoscope,
    Trash2,
    User,
    UserRound,
} from '@lucide/vue';
import type { Component } from 'vue';
import { computed, onBeforeUnmount, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import FemaleAnatomySvg from '@/components/interactive_anatomy/FemaleAnatomySvg.vue';
import MaleAnatomySvg from '@/components/interactive_anatomy/MaleAnatomySvg.vue';
import ObservationDialog from '@/components/interactive_anatomy/ObservationDialog.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { RichTextContent } from '@/components/ui/rich-text';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import {
    ANATOMY_CATEGORIES,
    ANATOMY_REGIONS,
} from '@/data/anatomyCatalog';
import { dashboard } from '@/routes';
import { index as interactiveAnatomyIndexRoute } from '@/routes/interactive-anatomy';
import type {
    AnatomyGender,
    AnatomyIconKey,
    AnatomyObservation,
    AnatomyPartId,
    AnatomyRegionMeta,
    ObservationSeverity,
} from '@/types/interactive_anatomy';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: dashboard().url },
            {
                title: 'Anatomía Interactiva',
                href: interactiveAnatomyIndexRoute().url,
            },
        ],
    }),
});

const ICON_MAP: Record<AnatomyIconKey, Component> = {
    brain: Brain,
    neck: User,
    chest: HeartPulse,
    abdomen: Activity,
    pelvis: ClipboardList,
    arm: Hand,
    leg: Footprints,
};

const gender = ref<AnatomyGender>('male');
const zoom = ref<number>(100);
const hoveredPart = ref<AnatomyPartId | null>(null);
const focusedPart = ref<AnatomyPartId | null>(null);
const selectedParts = ref<Set<AnatomyPartId>>(new Set());

const observations = ref<AnatomyObservation[]>([]);
const observationScope = ref<'current' | 'all'>('current');

const dialogOpen = ref(false);
const dialogPartId = ref<AnatomyPartId | null>(null);
const regionsSheetOpen = ref(false);
const observationsSheetOpen = ref(false);

const stageRef = ref<HTMLElement | null>(null);
const tooltipVisible = ref(false);
const tooltipX = ref(0);
const tooltipY = ref(0);

const toastMessage = ref('');
const toastVisible = ref(false);
let toastTimer: ReturnType<typeof setTimeout> | null = null;

onBeforeUnmount(() => {
    if (toastTimer) {
        clearTimeout(toastTimer);
    }
});

function showToast(message: string): void {
    toastMessage.value = message;
    toastVisible.value = true;
    if (toastTimer) {
        clearTimeout(toastTimer);
    }
    toastTimer = setTimeout(() => {
        toastVisible.value = false;
    }, 3000);
}

const activePartId = computed<AnatomyPartId | null>(
    () => hoveredPart.value ?? focusedPart.value,
);

const activeRegion = computed<AnatomyRegionMeta | null>(() =>
    activePartId.value ? ANATOMY_REGIONS[activePartId.value] : null,
);

const dialogRegion = computed<AnatomyRegionMeta | null>(() =>
    dialogPartId.value ? ANATOMY_REGIONS[dialogPartId.value] : null,
);

const observedPartsForGender = computed<Set<AnatomyPartId>>(() => {
    const set = new Set<AnatomyPartId>();
    for (const obs of observations.value) {
        if (obs.gender === gender.value) {
            set.add(obs.partId);
        }
    }
    return set;
});

const observationCountByPart = computed<Record<string, number>>(() => {
    const counts: Record<string, number> = {};
    for (const obs of observations.value) {
        if (obs.gender === gender.value) {
            counts[obs.partId] = (counts[obs.partId] ?? 0) + 1;
        }
    }
    return counts;
});

const visibleObservations = computed<AnatomyObservation[]>(() => {
    if (observationScope.value === 'all') {
        return observations.value;
    }
    return observations.value.filter((obs) => obs.gender === gender.value);
});

const tooltipLabel = computed<string>(() => {
    if (!hoveredPart.value) {
        return '';
    }
    return ANATOMY_REGIONS[hoveredPart.value].name;
});

function setGender(next: AnatomyGender): void {
    if (gender.value === next) {
        return;
    }
    gender.value = next;
    hoveredPart.value = null;
    tooltipVisible.value = false;
    showToast(
        next === 'male'
            ? 'Modelo anatómico cambiado a Hombre'
            : 'Modelo anatómico cambiado a Mujer',
    );
}

function zoomIn(): void {
    zoom.value = Math.min(140, zoom.value + 10);
}

function zoomOut(): void {
    zoom.value = Math.max(70, zoom.value - 10);
}

function resetZoom(): void {
    zoom.value = 100;
}

function clearSelection(): void {
    selectedParts.value = new Set();
    focusedPart.value = null;
    showToast('Selecciones anatómicas limpiadas');
}

function handleSvgHover(part: AnatomyPartId | null): void {
    hoveredPart.value = part;
    if (!part) {
        tooltipVisible.value = false;
    }
}

function handleSvgMove(event: MouseEvent): void {
    if (!stageRef.value || !hoveredPart.value) {
        return;
    }
    const rect = stageRef.value.getBoundingClientRect();
    tooltipX.value = event.clientX - rect.left;
    tooltipY.value = event.clientY - rect.top;
    tooltipVisible.value = true;
}

function handlePartSelect(partId: AnatomyPartId): void {
    const next = new Set(selectedParts.value);
    const region = ANATOMY_REGIONS[partId];

    if (next.has(partId)) {
        next.delete(partId);
        selectedParts.value = next;
        if (focusedPart.value === partId) {
            const remaining = Array.from(next);
            focusedPart.value = remaining.length > 0 ? remaining[remaining.length - 1] : null;
        }
        showToast(`Selección removida: ${region.name}`);
        return;
    }

    next.add(partId);
    selectedParts.value = next;
    focusedPart.value = partId;
    openObservationDialog(partId);
}

function openObservationDialog(partId?: AnatomyPartId | null): void {
    const target = partId ?? activePartId.value;
    if (!target) {
        return;
    }
    if (!selectedParts.value.has(target)) {
        const next = new Set(selectedParts.value);
        next.add(target);
        selectedParts.value = next;
    }
    focusedPart.value = target;
    dialogPartId.value = target;
    dialogOpen.value = true;
}

function handleObservationSaved(
    payload: Omit<AnatomyObservation, 'id' | 'createdAt'>,
): void {
    const record: AnatomyObservation = {
        ...payload,
        id: `obs-${Date.now()}-${Math.random().toString(36).slice(2, 7)}`,
        createdAt: new Date().toLocaleTimeString('es-VE', {
            hour: '2-digit',
            minute: '2-digit',
        }),
    };

    observations.value = [record, ...observations.value];
    showToast(`Observación guardada en ${record.partName}`);
}

function removeObservation(id: string): void {
    observations.value = observations.value.filter((obs) => obs.id !== id);
    showToast('Observación eliminada');
}

function focusObservation(obs: AnatomyObservation): void {
    if (gender.value !== obs.gender) {
        gender.value = obs.gender;
    }
    const next = new Set(selectedParts.value);
    next.add(obs.partId);
    selectedParts.value = next;
    focusedPart.value = obs.partId;
}

function handleMobileRegionSelect(partId: AnatomyPartId): void {
    regionsSheetOpen.value = false;
    handlePartSelect(partId);
}

function handleMobileObservationFocus(obs: AnatomyObservation): void {
    observationsSheetOpen.value = false;
    focusObservation(obs);
}

function severityBadgeClass(severity: ObservationSeverity): string {
    switch (severity) {
        case 'leve':
            return 'border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300';
        case 'moderado':
            return 'border-amber-500/30 bg-amber-500/10 text-amber-700 dark:text-amber-300';
        case 'severo':
            return 'border-rose-500/30 bg-rose-500/10 text-rose-700 dark:text-rose-300';
        default:
            return 'border-border bg-muted text-muted-foreground';
    }
}

function severityLabel(severity: ObservationSeverity): string {
    switch (severity) {
        case 'leve':
            return 'Leve';
        case 'moderado':
            return 'Moderado';
        case 'severo':
            return 'Severo';
        default:
            return '';
    }
}
</script>

<template>
    <div class="crud-page">
        <Head title="Anatomía Interactiva" />

        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <Heading
                variant="page"
                title="Anatomía Interactiva"
                description="Atlas anatómico interactivo masculino y femenino para inspección corporal y registro de observaciones clínicas."
            />

            <div class="flex flex-wrap items-center gap-3 text-xs text-muted-foreground tabular-nums">
                <span class="inline-flex items-center gap-1.5">
                    <Scan class="h-3.5 w-3.5 text-primary" />
                    <strong class="font-medium text-foreground">
                        {{ gender === 'male' ? 'Modelo Masculino' : 'Modelo Femenino' }}
                    </strong>
                </span>
                <span aria-hidden="true">·</span>
                <span class="inline-flex items-center gap-1.5">
                    <Stethoscope class="h-3.5 w-3.5 text-primary" />
                    {{ observations.length }}
                    {{ observations.length === 1 ? 'observación' : 'observaciones' }}
                </span>
            </div>
        </div>

        <!-- Barra rápida móvil (< 1280px) para abrir Regiones y Observaciones en Bottom Sheet -->
        <div
            class="clinic-anatomy-mobile-bar d-flex d-xl-none flex-wrap align-items-center gap-2"
        >
            <Button
                type="button"
                variant="outline"
                class="clinic-anatomy-touch-btn flex-1 gap-2"
                @click="regionsSheetOpen = true"
            >
                <Scan class="h-4 w-4 text-primary" />
                <span>Regiones</span>
                <Badge
                    v-if="selectedParts.size > 0"
                    variant="secondary"
                    class="px-1.5 py-0 text-[11px] tabular-nums"
                >
                    {{ selectedParts.size }}
                </Badge>
            </Button>

            <Button
                type="button"
                variant="outline"
                class="clinic-anatomy-touch-btn flex-1 gap-2"
                @click="observationsSheetOpen = true"
            >
                <ClipboardList class="h-4 w-4 text-primary" />
                <span>Observaciones</span>
                <Badge
                    variant="secondary"
                    class="px-1.5 py-0 text-[11px] tabular-nums"
                >
                    {{ visibleObservations.length }}
                </Badge>
            </Button>
        </div>

        <div
            class="grid grid-cols-1 items-start gap-6 pb-6 xl:grid-cols-[276px_minmax(0,1fr)_316px]"
        >
            <!-- PANEL IZQUIERDO: Regiones anatómicas (desktop xl+) -->
            <aside
                class="app-surface-card hidden p-5 xl:sticky xl:top-20 xl:block"
            >
                <div
                    class="mb-4 flex items-center justify-between gap-3 border-b border-border pb-4"
                >
                    <div class="flex items-center gap-3">
                        <div
                            class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary"
                        >
                            <Scan class="h-4 w-4" />
                        </div>
                        <div>
                            <h2 class="text-sm font-semibold text-foreground">
                                Regiones Anatómicas
                            </h2>
                            <p class="text-xs text-muted-foreground">
                                Atlas interactivo sincronizado
                            </p>
                        </div>
                    </div>
                </div>

                <div class="space-y-4">
                    <section
                        v-for="group in ANATOMY_CATEGORIES"
                        :key="group.key"
                        class="space-y-1.5"
                    >
                        <div
                            class="flex items-center gap-1.5 text-[11px] font-bold tracking-wider text-primary uppercase"
                        >
                            <component
                                :is="ICON_MAP[group.icon]"
                                class="h-3.5 w-3.5"
                            />
                            <span>{{ group.label }}</span>
                        </div>

                        <div class="flex flex-col gap-1">
                            <button
                                v-for="region in group.regions"
                                :key="region.id"
                                type="button"
                                class="group flex w-full items-center justify-between gap-2 rounded-lg border px-3 py-2 text-left text-xs font-medium transition-colors"
                                :class="[
                                    selectedParts.has(region.id)
                                        ? 'border-primary bg-primary text-primary-foreground shadow-xs'
                                        : hoveredPart === region.id
                                          ? 'border-primary/40 bg-primary/10 text-primary'
                                          : 'border-transparent text-muted-foreground hover:border-primary/30 hover:bg-primary/5 hover:text-foreground',
                                ]"
                                @mouseenter="hoveredPart = region.id"
                                @mouseleave="hoveredPart = null"
                                @click="handlePartSelect(region.id)"
                            >
                                <span class="flex min-w-0 items-center gap-2">
                                    <span
                                        class="h-2 w-2 shrink-0 rounded-full transition-colors"
                                        :class="[
                                            selectedParts.has(region.id)
                                                ? 'bg-primary-foreground'
                                                : observedPartsForGender.has(region.id)
                                                  ? 'bg-primary ring-2 ring-primary/30'
                                                  : 'bg-primary/40 group-hover:bg-primary',
                                        ]"
                                    />
                                    <span class="truncate">{{ region.shortName }}</span>
                                </span>

                                <span
                                    v-if="observationCountByPart[region.id]"
                                    class="inline-flex h-5 min-w-5 shrink-0 items-center justify-center rounded-full px-1.5 text-[10px] font-bold"
                                    :class="
                                        selectedParts.has(region.id)
                                            ? 'bg-primary-foreground/20 text-primary-foreground'
                                            : 'bg-primary/15 text-primary'
                                    "
                                >
                                    {{ observationCountByPart[region.id] }}
                                </span>
                            </button>
                        </div>
                    </section>
                </div>
            </aside>

            <!-- PANEL CENTRAL: Visualización SVG Hombre / Mujer -->
            <main
                class="app-surface-card flex flex-col"
            >
                <div
                    class="flex flex-wrap items-center justify-between gap-3 border-b border-border px-5 py-3.5"
                >
                    <div class="flex items-center gap-2">
                        <User class="h-4 w-4 text-primary" />
                        <h2 class="text-sm font-semibold text-foreground">
                            Visualización Anatómica
                        </h2>
                    </div>

                    <div class="flex flex-wrap items-center justify-end gap-2">
                        <!-- Selector Hombre / Mujer -->
                        <div
                            role="tablist"
                            aria-label="Seleccionar modelo anatómico"
                            class="inline-flex items-center rounded-lg border border-border bg-muted/60 p-0.5"
                        >
                            <button
                                type="button"
                                role="tab"
                                :aria-selected="gender === 'male'"
                                class="clinic-anatomy-touch-btn inline-flex min-h-8 items-center gap-1.5 rounded-md px-3 py-1 text-xs font-semibold transition-colors"
                                :class="
                                    gender === 'male'
                                        ? 'bg-primary text-primary-foreground shadow-2xs'
                                        : 'text-muted-foreground hover:text-foreground'
                                "
                                @click="setGender('male')"
                            >
                                <User class="h-3.5 w-3.5" />
                                Hombre
                            </button>
                            <button
                                type="button"
                                role="tab"
                                :aria-selected="gender === 'female'"
                                class="clinic-anatomy-touch-btn inline-flex min-h-8 items-center gap-1.5 rounded-md px-3 py-1 text-xs font-semibold transition-colors"
                                :class="
                                    gender === 'female'
                                        ? 'bg-primary text-primary-foreground shadow-2xs'
                                        : 'text-muted-foreground hover:text-foreground'
                                "
                                @click="setGender('female')"
                            >
                                <UserRound class="h-3.5 w-3.5" />
                                Mujer
                            </button>
                        </div>

                        <!-- Controles de Zoom -->
                        <div
                            class="inline-flex items-center rounded-lg border border-border bg-background p-0.5"
                        >
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                class="clinic-anatomy-touch-btn size-8"
                                title="Alejar"
                                aria-label="Alejar modelo anatómico"
                                :disabled="zoom <= 70"
                                @click="zoomOut"
                            >
                                <Minus class="h-3.5 w-3.5" />
                            </Button>
                            <button
                                type="button"
                                class="clinic-anatomy-touch-btn min-w-[46px] px-1.5 text-center text-xs font-semibold text-muted-foreground tabular-nums hover:text-foreground"
                                title="Restablecer zoom"
                                aria-label="Restablecer zoom al cien por ciento"
                                @click="resetZoom"
                            >
                                {{ zoom }}%
                            </button>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                class="clinic-anatomy-touch-btn size-8"
                                title="Acercar"
                                aria-label="Acercar modelo anatómico"
                                :disabled="zoom >= 140"
                                @click="zoomIn"
                            >
                                <Plus class="h-3.5 w-3.5" />
                            </Button>
                        </div>

                        <Button
                            v-if="selectedParts.size > 0"
                            type="button"
                            variant="outline"
                            size="icon"
                            class="clinic-anatomy-touch-btn size-8"
                            title="Limpiar selección"
                            aria-label="Limpiar selección anatómica"
                            @click="clearSelection"
                        >
                            <RotateCcw class="h-3.5 w-3.5" />
                        </Button>
                    </div>
                </div>

                <!-- Escenario SVG -->
                <div
                    ref="stageRef"
                    class="anatomy-stage clinic-anatomy-stage relative flex items-center justify-center overflow-auto px-4 py-5 sm:px-8"
                >
                    <!-- Tooltip flotante -->
                    <div
                        v-show="tooltipVisible && hoveredPart"
                        class="pointer-events-none absolute z-30 -translate-x-1/2 -translate-y-full rounded-lg bg-foreground px-3 py-1.5 text-xs font-semibold whitespace-nowrap text-background shadow-md"
                        :style="{
                            left: `${tooltipX}px`,
                            top: `${Math.max(36, tooltipY - 10)}px`,
                        }"
                    >
                        <span>{{ tooltipLabel }}</span>
                        <span
                            v-if="hoveredPart && observationCountByPart[hoveredPart]"
                            class="ml-1.5 rounded bg-primary px-1.5 py-0.5 text-[10px] text-primary-foreground"
                        >
                            {{ observationCountByPart[hoveredPart] }}
                        </span>
                    </div>

                    <div
                        class="anatomy-zoom-wrapper flex w-full max-w-[410px] items-center justify-center"
                        :style="{
                            transform: `scale(${zoom / 100})`,
                        }"
                    >
                        <Transition name="anatomy-fade" mode="out-in">
                            <MaleAnatomySvg
                                v-if="gender === 'male'"
                                key="male-svg"
                                :hovered-part="hoveredPart"
                                :selected-parts="selectedParts"
                                :observed-parts="observedPartsForGender"
                                @hover="handleSvgHover"
                                @move="handleSvgMove"
                                @select="handlePartSelect"
                            />
                            <FemaleAnatomySvg
                                v-else
                                key="female-svg"
                                :hovered-part="hoveredPart"
                                :selected-parts="selectedParts"
                                :observed-parts="observedPartsForGender"
                                @hover="handleSvgHover"
                                @move="handleSvgMove"
                                @select="handlePartSelect"
                            />
                        </Transition>
                    </div>
                </div>

                <!-- Leyenda -->
                <div
                    class="flex flex-wrap items-center justify-center gap-x-5 gap-y-2 rounded-b-xl border-t border-border bg-muted/40 px-5 py-3 text-xs text-muted-foreground"
                >
                    <div class="flex items-center gap-1.5">
                        <span
                            class="h-3.5 w-3.5 rounded border border-border"
                            style="background-color: var(--anatomy-fill)"
                        />
                        <span>Normal</span>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <span
                            class="h-3.5 w-3.5 rounded border border-primary/50 bg-primary/25"
                        />
                        <span>Al pasar el cursor</span>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <span
                            class="h-3.5 w-3.5 rounded border border-primary bg-primary"
                        />
                        <span>Seleccionado</span>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <span
                            class="h-3.5 w-3.5 rounded border border-dashed border-primary bg-primary/15"
                        />
                        <span>Con observación</span>
                    </div>
                    <div class="flex items-center gap-1.5 font-medium text-foreground">
                        <MousePointerClick class="h-3.5 w-3.5 text-primary" />
                        <span>Clic para observar</span>
                    </div>
                </div>

                <!-- Tira compacta de región activa en móvil (< 1280px) -->
                <div
                    v-if="activeRegion"
                    class="d-flex d-xl-none align-items-center justify-content-between gap-2 border-t border-border px-3 py-3"
                >
                    <div class="min-w-0">
                        <p class="truncate text-sm font-semibold text-foreground">
                            {{ activeRegion.name }}
                        </p>
                        <p class="truncate text-xs text-muted-foreground">
                            {{ activeRegion.categoryLabel }}
                        </p>
                    </div>
                    <Button
                        type="button"
                        class="clinic-anatomy-touch-btn shrink-0 gap-1.5"
                        @click="openObservationDialog(activeRegion.id)"
                    >
                        <Stethoscope class="h-4 w-4" />
                        Observar
                    </Button>
                </div>
            </main>

            <!-- PANEL DERECHO: Detalle y Observaciones (desktop xl+) -->
            <aside class="hidden space-y-5 xl:sticky xl:top-20 xl:block">
                <!-- Detalle de región -->
                <section
                    class="app-surface-card p-5"
                >
                    <div
                        class="mb-4 flex items-center gap-3 border-b border-border pb-4"
                    >
                        <div
                            class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary"
                        >
                            <component
                                :is="
                                    activeRegion
                                        ? ICON_MAP[activeRegion.icon]
                                        : User
                                "
                                class="h-4 w-4"
                            />
                        </div>
                        <div class="min-w-0">
                            <h2 class="truncate text-sm font-semibold text-foreground">
                                {{ activeRegion?.name ?? 'Selecciona una región' }}
                            </h2>
                            <p class="truncate text-xs text-muted-foreground">
                                {{
                                    activeRegion?.categoryLabel ??
                                    'Pasa el cursor sobre el cuerpo'
                                }}
                            </p>
                        </div>
                    </div>

                    <div
                        v-if="!activeRegion"
                        class="flex flex-col items-center justify-center px-3 py-7 text-center text-muted-foreground"
                    >
                        <MousePointerClick class="mb-3 h-9 w-9 opacity-25" />
                        <p class="text-xs leading-relaxed">
                            Pasa el cursor o haz clic en cualquier región corporal
                            del modelo {{ gender === 'male' ? 'masculino' : 'femenino' }}
                            para consultar su detalle anatómico y registrar hallazgos.
                        </p>
                    </div>

                    <div v-else class="space-y-3.5">
                        <div>
                            <div
                                class="mb-1 text-[10px] font-bold tracking-wider text-muted-foreground uppercase"
                            >
                                Descripción
                            </div>
                            <p class="text-xs leading-relaxed text-foreground">
                                {{ activeRegion.description }}
                            </p>
                        </div>

                        <div>
                            <div
                                class="mb-1 text-[10px] font-bold tracking-wider text-muted-foreground uppercase"
                            >
                                Estructuras musculares
                            </div>
                            <p class="text-xs leading-relaxed text-foreground">
                                {{ activeRegion.muscles }}
                            </p>
                        </div>

                        <div>
                            <div
                                class="mb-1 text-[10px] font-bold tracking-wider text-muted-foreground uppercase"
                            >
                                Categoría
                            </div>
                            <Badge variant="secondary" class="text-xs">
                                {{ activeRegion.categoryLabel }}
                            </Badge>
                        </div>

                        <Button
                            type="button"
                            class="mt-2 w-full gap-2"
                            @click="openObservationDialog(activeRegion.id)"
                        >
                            <Stethoscope class="h-4 w-4" />
                            Agregar observación clínica
                        </Button>
                    </div>
                </section>

                <!-- Observaciones registradas -->
                <section
                    class="app-surface-card p-5"
                >
                    <div
                        class="mb-3 flex items-center justify-between gap-2 border-b border-border pb-3"
                    >
                        <div class="flex items-center gap-2">
                            <ClipboardList class="h-4 w-4 text-primary" />
                            <h3 class="text-sm font-semibold text-foreground">
                                Observaciones
                            </h3>
                            <Badge variant="secondary" class="px-1.5 py-0 text-[11px] tabular-nums">
                                {{ visibleObservations.length }}
                            </Badge>
                        </div>

                        <div
                            class="inline-flex rounded-md border border-border bg-muted/60 p-0.5 text-[11px]"
                        >
                            <button
                                type="button"
                                class="rounded px-2 py-0.5 font-medium transition-colors"
                                :class="
                                    observationScope === 'current'
                                        ? 'bg-card text-foreground shadow-xs'
                                        : 'text-muted-foreground hover:text-foreground'
                                "
                                @click="observationScope = 'current'"
                            >
                                {{ gender === 'male' ? 'Hombre' : 'Mujer' }}
                            </button>
                            <button
                                type="button"
                                class="rounded px-2 py-0.5 font-medium transition-colors"
                                :class="
                                    observationScope === 'all'
                                        ? 'bg-card text-foreground shadow-xs'
                                        : 'text-muted-foreground hover:text-foreground'
                                "
                                @click="observationScope = 'all'"
                            >
                                Todas
                            </button>
                        </div>
                    </div>

                    <div
                        v-if="visibleObservations.length === 0"
                        class="rounded-xl border border-dashed border-border bg-muted/20 px-4 py-6 text-center"
                    >
                        <Stethoscope
                            class="mx-auto mb-2 h-6 w-6 text-muted-foreground/40"
                        />
                        <p class="text-xs text-muted-foreground">
                            Aún no hay observaciones registradas para
                            {{
                                observationScope === 'all'
                                    ? 'ningún modelo'
                                    : gender === 'male'
                                      ? 'el modelo masculino'
                                      : 'el modelo femenino'
                            }}.
                        </p>
                    </div>

                    <div
                        v-else
                        class="max-h-[380px] space-y-2.5 overflow-y-auto pr-1"
                    >
                        <article
                            v-for="obs in visibleObservations"
                            :key="obs.id"
                            class="group cursor-pointer rounded-xl border border-border bg-background/70 p-3 transition-colors hover:border-primary/40 hover:bg-primary/5"
                            @click="focusObservation(obs)"
                        >
                            <div
                                class="flex items-start justify-between gap-2"
                            >
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span
                                            class="truncate text-xs font-bold text-foreground"
                                        >
                                            {{ obs.partName }}
                                        </span>
                                        <span
                                            class="rounded bg-muted px-1.5 py-0.5 text-[10px] font-semibold text-muted-foreground"
                                        >
                                            {{
                                                obs.gender === 'male'
                                                    ? 'Hombre'
                                                    : 'Mujer'
                                            }}
                                        </span>
                                    </div>
                                    <div
                                        class="mt-1 flex flex-wrap items-center gap-1.5"
                                    >
                                        <span
                                            class="rounded-md bg-primary/10 px-1.5 py-0.5 text-[10px] font-semibold text-primary"
                                        >
                                            {{ obs.typeLabel }}
                                        </span>
                                        <span
                                            v-if="obs.severity"
                                            class="rounded-md border px-1.5 py-0.5 text-[10px] font-semibold"
                                            :class="severityBadgeClass(obs.severity)"
                                        >
                                            {{ severityLabel(obs.severity) }}
                                        </span>
                                        <span
                                            class="text-[10px] text-muted-foreground"
                                        >
                                            {{ obs.date }}
                                        </span>
                                    </div>
                                </div>

                                <button
                                    type="button"
                                    class="rounded-md p-1.5 text-muted-foreground opacity-75 transition-colors hover:bg-destructive/10 hover:text-destructive hover:opacity-100"
                                    title="Eliminar observación"
                                    aria-label="Eliminar observación clínica"
                                    @click.stop="removeObservation(obs.id)"
                                >
                                    <Trash2 class="h-3.5 w-3.5" />
                                </button>
                            </div>

                            <div
                                class="mt-2 text-xs leading-relaxed text-foreground/90"
                            >
                                <RichTextContent
                                    :content="obs.description"
                                    compact
                                />
                            </div>

                            <div
                                v-if="obs.recommendations"
                                class="mt-1.5 border-t border-border/70 pt-1.5 text-[11px] text-muted-foreground"
                            >
                                <strong
                                    class="mb-0.5 block font-semibold text-foreground/80"
                                >
                                    Recomendación:
                                </strong>
                                <RichTextContent
                                    :content="obs.recommendations"
                                    compact
                                />
                            </div>
                        </article>
                    </div>
                </section>
            </aside>
        </div>

        <!-- Bottom Sheet de Regiones Anatómicas en móvil (< 1280px) -->
        <Sheet v-model:open="regionsSheetOpen">
            <SheetContent
                side="right"
                class="d-flex flex-column p-0 overflow-hidden"
            >
                <SheetHeader class="px-3 pt-2 pb-2 border-bottom">
                    <SheetTitle>Regiones anatómicas</SheetTitle>
                    <SheetDescription>
                        Selecciona una región corporal para inspeccionar o registrar un hallazgo.
                    </SheetDescription>
                </SheetHeader>
                <div class="clinic-mobile-filter-sheet-body flex-grow-1 px-3 py-3 space-y-4">
                    <section
                        v-for="group in ANATOMY_CATEGORIES"
                        :key="`mobile-${group.key}`"
                        class="space-y-1.5"
                    >
                        <div
                            class="flex items-center gap-1.5 text-[11px] font-bold tracking-wider text-primary uppercase"
                        >
                            <component
                                :is="ICON_MAP[group.icon]"
                                class="h-3.5 w-3.5"
                            />
                            <span>{{ group.label }}</span>
                        </div>

                        <div class="flex flex-col gap-1.5">
                            <button
                                v-for="region in group.regions"
                                :key="`mobile-${region.id}`"
                                type="button"
                                class="flex min-h-11 w-full items-center justify-between gap-2 rounded-lg border px-3 py-2 text-left text-sm font-medium transition-colors"
                                :class="
                                    selectedParts.has(region.id)
                                        ? 'border-primary bg-primary text-primary-foreground'
                                        : 'border-border bg-card text-foreground'
                                "
                                @click="handleMobileRegionSelect(region.id)"
                            >
                                <span class="truncate">{{ region.name }}</span>
                                <span
                                    v-if="observationCountByPart[region.id]"
                                    class="inline-flex h-5 min-w-5 shrink-0 items-center justify-center rounded-full px-1.5 text-[11px] font-bold"
                                    :class="
                                        selectedParts.has(region.id)
                                            ? 'bg-primary-foreground/20 text-primary-foreground'
                                            : 'bg-primary/15 text-primary'
                                    "
                                >
                                    {{ observationCountByPart[region.id] }}
                                </span>
                            </button>
                        </div>
                    </section>
                </div>
            </SheetContent>
        </Sheet>

        <!-- Bottom Sheet de Observaciones y Detalle en móvil (< 1280px) -->
        <Sheet v-model:open="observationsSheetOpen">
            <SheetContent
                side="right"
                class="d-flex flex-column p-0 overflow-hidden"
            >
                <SheetHeader class="px-3 pt-2 pb-2 border-bottom">
                    <SheetTitle>
                        Observaciones ({{ visibleObservations.length }})
                    </SheetTitle>
                    <SheetDescription>
                        Detalle de la región seleccionada y hallazgos registrados.
                    </SheetDescription>
                </SheetHeader>
                <div class="clinic-mobile-filter-sheet-body flex-grow-1 px-3 py-3 space-y-4">
                    <section
                        v-if="activeRegion"
                        class="rounded-xl border border-border bg-muted/25 p-3 space-y-2.5"
                    >
                        <div>
                            <h3 class="text-sm font-semibold text-foreground">
                                {{ activeRegion.name }}
                            </h3>
                            <p class="text-xs text-muted-foreground">
                                {{ activeRegion.categoryLabel }}
                            </p>
                        </div>
                        <p class="text-xs leading-relaxed text-foreground">
                            {{ activeRegion.description }}
                        </p>
                        <Button
                            type="button"
                            class="clinic-anatomy-touch-btn w-full gap-2"
                            @click="
                                observationsSheetOpen = false;
                                openObservationDialog(activeRegion.id);
                            "
                        >
                            <Stethoscope class="h-4 w-4" />
                            Agregar observación clínica
                        </Button>
                    </section>

                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-semibold text-muted-foreground">
                            Mostrar hallazgos
                        </span>
                        <div class="inline-flex rounded-md border border-border bg-muted/60 p-0.5 text-xs">
                            <button
                                type="button"
                                class="min-h-9 rounded px-3 py-1 font-medium transition-colors"
                                :class="
                                    observationScope === 'current'
                                        ? 'bg-card text-foreground shadow-xs'
                                        : 'text-muted-foreground'
                                "
                                @click="observationScope = 'current'"
                            >
                                {{ gender === 'male' ? 'Hombre' : 'Mujer' }}
                            </button>
                            <button
                                type="button"
                                class="min-h-9 rounded px-3 py-1 font-medium transition-colors"
                                :class="
                                    observationScope === 'all'
                                        ? 'bg-card text-foreground shadow-xs'
                                        : 'text-muted-foreground'
                                "
                                @click="observationScope = 'all'"
                            >
                                Todas
                            </button>
                        </div>
                    </div>

                    <div
                        v-if="visibleObservations.length === 0"
                        class="rounded-xl border border-dashed border-border bg-muted/20 px-4 py-6 text-center text-xs text-muted-foreground"
                    >
                        Aún no hay observaciones registradas para
                        {{
                            observationScope === 'all'
                                ? 'ningún modelo'
                                : gender === 'male'
                                  ? 'el modelo masculino'
                                  : 'el modelo femenino'
                        }}.
                    </div>

                    <div v-else class="space-y-2.5">
                        <article
                            v-for="obs in visibleObservations"
                            :key="`mobile-${obs.id}`"
                            class="rounded-xl border border-border bg-card p-3"
                            @click="handleMobileObservationFocus(obs)"
                        >
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span class="truncate text-sm font-bold text-foreground">
                                            {{ obs.partName }}
                                        </span>
                                        <span class="rounded bg-muted px-1.5 py-0.5 text-[10px] font-semibold text-muted-foreground">
                                            {{ obs.gender === 'male' ? 'Hombre' : 'Mujer' }}
                                        </span>
                                    </div>
                                    <div class="mt-1 flex flex-wrap items-center gap-1.5">
                                        <span class="rounded-md bg-primary/10 px-1.5 py-0.5 text-[11px] font-semibold text-primary">
                                            {{ obs.typeLabel }}
                                        </span>
                                        <span
                                            v-if="obs.severity"
                                            class="rounded-md border px-1.5 py-0.5 text-[11px] font-semibold"
                                            :class="severityBadgeClass(obs.severity)"
                                        >
                                            {{ severityLabel(obs.severity) }}
                                        </span>
                                    </div>
                                </div>

                                <button
                                    type="button"
                                    class="clinic-anatomy-touch-btn inline-flex items-center justify-center rounded-md text-muted-foreground hover:bg-destructive/10 hover:text-destructive"
                                    title="Eliminar observación"
                                    aria-label="Eliminar observación clínica"
                                    @click.stop="removeObservation(obs.id)"
                                >
                                    <Trash2 class="h-4 w-4" />
                                </button>
                            </div>

                            <div class="mt-2 text-xs leading-relaxed text-foreground/90">
                                <RichTextContent :content="obs.description" compact />
                            </div>
                        </article>
                    </div>
                </div>
            </SheetContent>
        </Sheet>

        <!-- Modal de observación clínica -->
        <ObservationDialog
            v-model:open="dialogOpen"
            :region="dialogRegion"
            :gender="gender"
            @saved="handleObservationSaved"
        />

        <!-- Toast flotante -->
        <Transition name="toast-slide">
            <div
                v-if="toastVisible"
                role="status"
                aria-live="polite"
                class="clinic-anatomy-toast fixed right-6 bottom-6 z-50 flex items-center gap-2 rounded-xl bg-foreground px-4 py-2.5 text-xs font-semibold text-background shadow-lg"
            >
                <CheckCircle2 class="h-4 w-4 text-primary" />
                <span>{{ toastMessage }}</span>
            </div>
        </Transition>
    </div>
</template>

<style scoped>
.anatomy-stage {
    background: linear-gradient(
        180deg,
        var(--card) 0%,
        color-mix(in oklab, var(--primary) 5%, var(--card)) 100%
    );
}

.anatomy-zoom-wrapper {
    transform-origin: center top;
    transition: transform 180ms cubic-bezier(0.23, 1, 0.32, 1);
}

:deep(.anatomy-svg) {
    width: 100%;
    height: auto;
    display: block;
    user-select: none;
}

:deep(.anatomy-svg .body-outline) {
    fill: var(--anatomy-outline);
}

:deep(.anatomy-svg .body-part) {
    cursor: pointer;
    outline: none;
}

:deep(.anatomy-svg .body-part .part-fill:not(.not-apply-style)) {
    fill: var(--anatomy-fill);
    stroke: var(--anatomy-stroke);
    stroke-width: 1.2;
    stroke-linejoin: round;
    transition:
        fill 180ms ease-out,
        stroke 180ms ease-out,
        stroke-width 180ms ease-out,
        filter 180ms ease-out;
}

/* Regiones con observación registrada (sin estar seleccionadas) */
:deep(.anatomy-svg .body-part.observed .part-fill:not(.not-apply-style)) {
    fill: color-mix(in oklab, var(--primary) 20%, var(--card));
    stroke: var(--primary);
    stroke-width: 1.6;
}

/* Hover sincronizado desde SVG o lista lateral */
:deep(.anatomy-svg .body-part:hover .part-fill:not(.not-apply-style)),
:deep(.anatomy-svg .body-part.hovered .part-fill:not(.not-apply-style)),
:deep(.anatomy-svg .body-part:focus-visible .part-fill:not(.not-apply-style)) {
    fill: color-mix(in oklab, var(--primary) 32%, var(--card));
    stroke: var(--primary);
    stroke-width: 1.8;
    filter: drop-shadow(0 2px 6px color-mix(in oklab, var(--primary) 28%, transparent));
}

/* Región seleccionada */
:deep(.anatomy-svg .body-part.selected .part-fill:not(.not-apply-style)) {
    fill: var(--primary);
    stroke: color-mix(in oklab, var(--primary) 72%, var(--foreground));
    stroke-width: 2;
    filter: drop-shadow(0 4px 10px color-mix(in oklab, var(--primary) 32%, transparent));
}

:deep(.anatomy-svg .body-part.selected:hover .part-fill:not(.not-apply-style)),
:deep(.anatomy-svg .body-part.selected.hovered .part-fill:not(.not-apply-style)) {
    fill: color-mix(in oklab, var(--primary) 85%, var(--card));
}

.anatomy-fade-enter-active,
.anatomy-fade-leave-active {
    transition:
        opacity 180ms ease-out,
        transform 180ms ease-out;
}

.anatomy-fade-enter-from,
.anatomy-fade-leave-to {
    opacity: 0;
    transform: scale(0.98);
}

.toast-slide-enter-active,
.toast-slide-leave-active {
    transition:
        opacity 180ms ease-out,
        transform 180ms ease-out;
}

.toast-slide-enter-from,
.toast-slide-leave-to {
    opacity: 0;
    transform: translateY(14px);
}

@media (prefers-reduced-motion: reduce) {
    .anatomy-zoom-wrapper,
    .anatomy-fade-enter-active,
    .anatomy-fade-leave-active,
    .toast-slide-enter-active,
    .toast-slide-leave-active {
        transition: none;
    }
}
</style>
