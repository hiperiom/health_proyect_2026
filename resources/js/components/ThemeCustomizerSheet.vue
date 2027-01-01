<script setup lang="ts">
import {
    AlertTriangle,
    Check,
    Palette,
    RotateCcw,
    Sparkles,
    Wand2,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { useClinicalTheme } from '@/composables/useClinicalTheme';
import {
    DEFAULT_CUSTOM_COLORS,
    evaluateCustomThemeContrast,
    isDarkColor,
    isValidHex,
    suggestAccessibleColors,
} from '@/lib/clinicalThemes';
import type {
    ClinicalThemePresetId,
    ClinicalThemeSettings,
    CustomThemeColors,
    PredefinedClinicalThemeId,
} from '@/lib/clinicalThemes';

const {
    themes,
    savedTheme,
    activeTheme,
    isSaving,
    isCustomizerOpen,
    isPreviewing,
    canCustomizeTheme,
    previewTheme,
    cancelPreview,
    closeCustomizer,
    saveTheme,
} = useClinicalTheme();

const draftPreset = ref<ClinicalThemePresetId>('default');
const draftCustom = ref<CustomThemeColors>({ ...DEFAULT_CUSTOM_COLORS });

function syncDraftFromSaved(): void {
    draftPreset.value = savedTheme.value.preset;

    if (savedTheme.value.preset === 'custom' && savedTheme.value.custom) {
        draftCustom.value = { ...savedTheme.value.custom };
    } else {
        const base =
            themes.find((item) => item.id === savedTheme.value.preset) ??
            themes[0];
        draftCustom.value = {
            primary: base.colors.primary,
            background: base.colors.background,
            surface: base.colors.surface,
            text: base.colors.text,
        };
    }
}

watch(
    isCustomizerOpen,
    (open) => {
        if (open) {
            syncDraftFromSaved();
        }
    },
    { immediate: true },
);

watch(
    canCustomizeTheme,
    (allowed) => {
        if (!allowed && isCustomizerOpen.value) {
            closeCustomizer();
        }
    },
    { immediate: true },
);

const draftSettings = computed<ClinicalThemeSettings>(() =>
    draftPreset.value === 'custom'
        ? {
              preset: 'custom',
              custom: { ...draftCustom.value },
          }
        : {
              preset: draftPreset.value,
              custom: null,
          },
);

const hasUnsavedChanges = computed<boolean>(
    () =>
        isPreviewing.value ||
        JSON.stringify(draftSettings.value) !==
            JSON.stringify(savedTheme.value),
);

const contrastEvaluation = computed(() =>
    evaluateCustomThemeContrast(draftCustom.value),
);

function selectPreset(presetId: PredefinedClinicalThemeId): void {
    draftPreset.value = presetId;
    previewTheme({
        preset: presetId,
        custom: null,
    });
}

function selectCustomMode(): void {
    draftPreset.value = 'custom';
    previewTheme({
        preset: 'custom',
        custom: { ...draftCustom.value },
    });
}

function updateCustomColor(
    field: keyof CustomThemeColors,
    rawValue: string,
): void {
    const normalized = rawValue.trim().startsWith('#')
        ? rawValue.trim()
        : `#${rawValue.trim()}`;

    if (!isValidHex(normalized)) {
        return;
    }

    const nextColors: CustomThemeColors = {
        ...draftCustom.value,
        [field]: normalized.toLowerCase(),
    };

    if (field === 'background' || field === 'surface') {
        const isDarkSurface = isDarkColor(nextColors.surface);
        const currentIsDarkText = !isDarkColor(nextColors.text);

        if (isDarkSurface && currentIsDarkText) {
            nextColors.text = '#f8fafc';
        } else if (!isDarkSurface && !currentIsDarkText) {
            nextColors.text = '#0f172a';
        }
    }

    draftCustom.value = nextColors;
    draftPreset.value = 'custom';
    previewTheme({
        preset: 'custom',
        custom: nextColors,
    });
}

function handleAutoTextColor(): void {
    const autoText = isDarkColor(draftCustom.value.surface)
        ? '#f8fafc'
        : '#0f172a';
    updateCustomColor('text', autoText);
}

function handleAutoFixContrast(): void {
    const fixed = suggestAccessibleColors(draftCustom.value);
    draftCustom.value = fixed;
    draftPreset.value = 'custom';
    previewTheme({
        preset: 'custom',
        custom: fixed,
    });
}

function handleResetPreview(): void {
    cancelPreview();
    syncDraftFromSaved();
}

function handleSave(): void {
    saveTheme(draftSettings.value);
}

function handleSheetOpenChange(open: boolean): void {
    if (!open) {
        closeCustomizer();
    }
}
</script>

<template>
    <Sheet :open="isCustomizerOpen" @update:open="handleSheetOpenChange">
        <SheetContent
            side="right"
            class="clinic-theme-sheet"
            aria-label="Personalización de tema clínico"
        >
            <SheetHeader class="clinic-theme-sheet-header">
                <div class="d-flex align-items-center gap-2">
                    <span class="clinic-icon-pill">
                        <Palette :size="16" aria-hidden="true" />
                    </span>
                    <SheetTitle class="clinic-text-title mb-0">
                        Tema clínico y apariencia
                    </SheetTitle>
                </div>
                <SheetDescription class="clinic-text-sm mt-1 mb-0">
                    Elige una paleta médica calibrada o crea tus propios colores
                    con vista previa instantánea.
                </SheetDescription>
            </SheetHeader>

            <div class="clinic-theme-sheet-body">
                <div
                    v-if="hasUnsavedChanges"
                    class="clinic-theme-preview-banner"
                    role="status"
                >
                    <div class="d-flex align-items-center gap-2">
                        <Sparkles :size="15" aria-hidden="true" />
                        <span class="fw-medium">
                            Vista previa activa sin guardar
                        </span>
                    </div>
                    <button
                        type="button"
                        class="btn btn-sm btn-outline-primary px-2 py-0"
                        :disabled="isSaving"
                        @click="handleResetPreview"
                    >
                        <RotateCcw :size="12" aria-hidden="true" />
                        <span class="ms-1">Revertir</span>
                    </button>
                </div>

                <section aria-labelledby="clinical-presets-heading">
                    <div
                        class="d-flex align-items-center justify-content-between mb-2"
                    >
                        <h3
                            id="clinical-presets-heading"
                            class="clinic-text-sm fw-semibold mb-0"
                        >
                            Plantillas clínicas predefinidas
                        </h3>
                        <span class="badge text-bg-secondary clinic-text-xs">
                            5 paletas
                        </span>
                    </div>

                    <div class="clinic-theme-grid">
                        <button
                            v-for="theme in themes"
                            :key="theme.id"
                            type="button"
                            class="clinic-theme-card"
                            :class="{
                                'is-selected': activeTheme.preset === theme.id,
                            }"
                            :aria-pressed="activeTheme.preset === theme.id"
                            @click="selectPreset(theme.id)"
                        >
                            <div
                                class="clinic-theme-mini-preview"
                                :style="{
                                    '--preview-primary': theme.colors.primary,
                                    '--preview-bg': theme.colors.background,
                                    '--preview-surface': theme.colors.surface,
                                    '--preview-text': theme.colors.text,
                                }"
                            >
                                <div class="clinic-theme-mini-sidebar">
                                    <span class="clinic-theme-mini-bar" />
                                    <span
                                        class="clinic-theme-mini-line-muted"
                                    />
                                    <span
                                        class="clinic-theme-mini-line-muted"
                                    />
                                </div>
                                <div class="clinic-theme-mini-main">
                                    <div class="clinic-theme-mini-card">
                                        <span class="clinic-theme-mini-line" />
                                        <span
                                            class="clinic-theme-mini-line-muted"
                                        />
                                        <span class="clinic-theme-mini-cta" />
                                    </div>
                                </div>
                            </div>

                            <div
                                class="d-flex align-items-start justify-content-between gap-2"
                            >
                                <div>
                                    <div
                                        class="clinic-text-sm fw-semibold lh-sm"
                                    >
                                        {{ theme.name }}
                                    </div>
                                    <span
                                        class="badge text-bg-light clinic-text-xs mt-1 border"
                                    >
                                        {{ theme.badge }}
                                    </span>
                                </div>
                                <span
                                    v-if="activeTheme.preset === theme.id"
                                    class="badge text-bg-primary d-inline-flex align-items-center"
                                    aria-label="Seleccionado"
                                >
                                    <Check :size="12" aria-hidden="true" />
                                </span>
                            </div>

                            <p class="clinic-text-xs text-body-secondary mb-0">
                                {{ theme.description }}
                            </p>

                            <div
                                class="d-flex align-items-center justify-content-between mt-auto pt-1"
                            >
                                <div class="clinic-theme-dots">
                                    <span
                                        class="clinic-theme-dot"
                                        :style="{
                                            backgroundColor:
                                                theme.colors.primary,
                                        }"
                                        title="Color primario"
                                    />
                                    <span
                                        class="clinic-theme-dot"
                                        :style="{
                                            backgroundColor:
                                                theme.colors.background,
                                        }"
                                        title="Color de fondo"
                                    />
                                    <span
                                        class="clinic-theme-dot"
                                        :style="{
                                            backgroundColor:
                                                theme.colors.surface,
                                        }"
                                        title="Superficie"
                                    />
                                </div>
                                <span
                                    class="clinic-text-xs text-body-secondary"
                                >
                                    {{
                                        theme.mode === 'dark'
                                            ? 'Modo oscuro'
                                            : 'Modo claro'
                                    }}
                                </span>
                            </div>
                        </button>
                    </div>
                </section>

                <section aria-labelledby="custom-theme-heading">
                    <div
                        class="clinic-theme-custom-box"
                        :class="{
                            'is-selected': activeTheme.preset === 'custom',
                        }"
                    >
                        <div
                            class="d-flex align-items-center justify-content-between gap-2"
                        >
                            <div>
                                <h3
                                    id="custom-theme-heading"
                                    class="clinic-text-sm fw-semibold mb-0"
                                >
                                    Tema personalizado
                                </h3>
                                <p
                                    class="clinic-text-xs text-body-secondary mb-0"
                                >
                                    Define tus propios colores con validación de
                                    contraste WCAG.
                                </p>
                            </div>
                            <button
                                type="button"
                                class="btn btn-sm"
                                :class="
                                    activeTheme.preset === 'custom'
                                        ? 'btn-primary'
                                        : 'btn-outline-primary'
                                "
                                :aria-pressed="activeTheme.preset === 'custom'"
                                @click="selectCustomMode"
                            >
                                {{
                                    activeTheme.preset === 'custom'
                                        ? 'Activo'
                                        : 'Personalizar'
                                }}
                            </button>
                        </div>

                        <div
                            v-if="activeTheme.preset === 'custom'"
                            class="d-flex flex-column gap-3"
                        >
                            <div class="clinic-theme-color-grid">
                                <div class="clinic-theme-color-field">
                                    <label
                                        for="theme-custom-primary"
                                        class="clinic-text-xs fw-medium"
                                    >
                                        Color principal
                                    </label>
                                    <div class="clinic-theme-color-control">
                                        <input
                                            id="theme-custom-primary"
                                            type="color"
                                            class="clinic-theme-color-picker"
                                            :value="draftCustom.primary"
                                            @input="
                                                updateCustomColor(
                                                    'primary',
                                                    (
                                                        $event.target as HTMLInputElement
                                                    ).value,
                                                )
                                            "
                                        />
                                        <input
                                            type="text"
                                            class="form-control form-control-sm font-monospace"
                                            maxlength="7"
                                            aria-label="Código hexadecimal del color principal"
                                            :value="draftCustom.primary"
                                            @change="
                                                updateCustomColor(
                                                    'primary',
                                                    (
                                                        $event.target as HTMLInputElement
                                                    ).value,
                                                )
                                            "
                                        />
                                    </div>
                                </div>

                                <div class="clinic-theme-color-field">
                                    <label
                                        for="theme-custom-background"
                                        class="clinic-text-xs fw-medium"
                                    >
                                        Fondo del lienzo
                                    </label>
                                    <div class="clinic-theme-color-control">
                                        <input
                                            id="theme-custom-background"
                                            type="color"
                                            class="clinic-theme-color-picker"
                                            :value="draftCustom.background"
                                            @input="
                                                updateCustomColor(
                                                    'background',
                                                    (
                                                        $event.target as HTMLInputElement
                                                    ).value,
                                                )
                                            "
                                        />
                                        <input
                                            type="text"
                                            class="form-control form-control-sm font-monospace"
                                            maxlength="7"
                                            aria-label="Código hexadecimal del fondo"
                                            :value="draftCustom.background"
                                            @change="
                                                updateCustomColor(
                                                    'background',
                                                    (
                                                        $event.target as HTMLInputElement
                                                    ).value,
                                                )
                                            "
                                        />
                                    </div>
                                </div>

                                <div class="clinic-theme-color-field">
                                    <label
                                        for="theme-custom-surface"
                                        class="clinic-text-xs fw-medium"
                                    >
                                        Superficie de tarjetas
                                    </label>
                                    <div class="clinic-theme-color-control">
                                        <input
                                            id="theme-custom-surface"
                                            type="color"
                                            class="clinic-theme-color-picker"
                                            :value="draftCustom.surface"
                                            @input="
                                                updateCustomColor(
                                                    'surface',
                                                    (
                                                        $event.target as HTMLInputElement
                                                    ).value,
                                                )
                                            "
                                        />
                                        <input
                                            type="text"
                                            class="form-control form-control-sm font-monospace"
                                            maxlength="7"
                                            aria-label="Código hexadecimal de superficie"
                                            :value="draftCustom.surface"
                                            @change="
                                                updateCustomColor(
                                                    'surface',
                                                    (
                                                        $event.target as HTMLInputElement
                                                    ).value,
                                                )
                                            "
                                        />
                                    </div>
                                </div>

                                <div class="clinic-theme-color-field">
                                    <div
                                        class="d-flex align-items-center justify-content-between"
                                    >
                                        <label
                                            for="theme-custom-text"
                                            class="clinic-text-xs fw-medium"
                                        >
                                            Texto principal
                                        </label>
                                        <button
                                            type="button"
                                            class="btn btn-link btn-sm clinic-text-xs text-decoration-none p-0"
                                            @click="handleAutoTextColor"
                                        >
                                            Auto
                                        </button>
                                    </div>
                                    <div class="clinic-theme-color-control">
                                        <input
                                            id="theme-custom-text"
                                            type="color"
                                            class="clinic-theme-color-picker"
                                            :value="draftCustom.text"
                                            @input="
                                                updateCustomColor(
                                                    'text',
                                                    (
                                                        $event.target as HTMLInputElement
                                                    ).value,
                                                )
                                            "
                                        />
                                        <input
                                            type="text"
                                            class="form-control form-control-sm font-monospace"
                                            maxlength="7"
                                            aria-label="Código hexadecimal del texto"
                                            :value="draftCustom.text"
                                            @change="
                                                updateCustomColor(
                                                    'text',
                                                    (
                                                        $event.target as HTMLInputElement
                                                    ).value,
                                                )
                                            "
                                        />
                                    </div>
                                </div>
                            </div>

                            <div
                                class="clinic-theme-contrast-panel"
                                :class="{
                                    'has-warning':
                                        contrastEvaluation.hasWarnings,
                                }"
                                :role="
                                    contrastEvaluation.hasWarnings
                                        ? 'alert'
                                        : 'status'
                                "
                            >
                                <div
                                    class="d-flex align-items-center justify-content-between gap-2"
                                >
                                    <div
                                        class="d-flex align-items-center clinic-text-xs fw-semibold gap-2"
                                    >
                                        <AlertTriangle
                                            v-if="
                                                contrastEvaluation.hasWarnings
                                            "
                                            :size="15"
                                            aria-hidden="true"
                                        />
                                        <Check
                                            v-else
                                            :size="15"
                                            aria-hidden="true"
                                        />
                                        <span>
                                            {{
                                                contrastEvaluation.hasWarnings
                                                    ? 'Contraste bajo detectado en lectura clínica'
                                                    : 'Contraste WCAG 2.1 óptimo para lectura'
                                            }}
                                        </span>
                                    </div>
                                </div>

                                <div class="d-flex flex-column gap-1">
                                    <div
                                        v-for="check in contrastEvaluation.checks"
                                        :key="check.id"
                                        class="d-flex align-items-center justify-content-between clinic-text-xs"
                                    >
                                        <span>{{ check.label }}</span>
                                        <span
                                            class="badge"
                                            :class="
                                                check.status === 'pass'
                                                    ? 'text-bg-success'
                                                    : 'text-bg-warning'
                                            "
                                        >
                                            {{ check.ratio.toFixed(1) }}:1 ·
                                            {{
                                                check.status === 'pass'
                                                    ? 'AA ✓'
                                                    : 'Bajo'
                                            }}
                                        </span>
                                    </div>
                                </div>

                                <button
                                    v-if="contrastEvaluation.hasWarnings"
                                    type="button"
                                    class="clinic-theme-recovery-chip"
                                    @click="handleAutoFixContrast"
                                >
                                    <Wand2 :size="13" aria-hidden="true" />
                                    <span>
                                        Corregir contraste automáticamente
                                    </span>
                                </button>
                            </div>
                        </div>
                    </div>
                </section>
            </div>

            <SheetFooter class="clinic-theme-sheet-footer">
                <button
                    type="button"
                    class="btn btn-outline-secondary btn-sm"
                    :disabled="isSaving"
                    @click="closeCustomizer"
                >
                    Cancelar
                </button>
                <button
                    type="button"
                    class="btn btn-primary btn-sm"
                    :disabled="isSaving || !hasUnsavedChanges"
                    @click="handleSave"
                >
                    {{ isSaving ? 'Guardando...' : 'Guardar tema' }}
                </button>
            </SheetFooter>
        </SheetContent>
    </Sheet>
</template>
