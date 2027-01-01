import { router, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { useSidebarRolePreview } from '@/composables/useSidebarRolePreview';
import {
    buildCustomThemeCssVars,
    CLINICAL_THEMES,
    CUSTOM_THEME_CSS_VAR_KEYS,
    DEFAULT_CUSTOM_COLORS,
    getPresetDefinition,
    isDarkColor,
    normalizeThemeSettings,
} from '@/lib/clinicalThemes';
import type {
    ClinicalThemeDefinition,
    ClinicalThemeSettings,
} from '@/lib/clinicalThemes';
import { update as updateTheme } from '@/routes/theme';

type ClinicalThemeAuth = {
    isSuperuser?: boolean;
    activeRole?: {
        slug?: string | null;
    } | null;
    isPreviewingRoleRoute?: boolean;
};

function isStrictSuperuserAuth(auth?: ClinicalThemeAuth): boolean {
    return (
        auth?.isSuperuser === true &&
        auth?.activeRole?.slug === 'superusuario' &&
        !auth?.isPreviewingRoleRoute
    );
}

const CLINICAL_THEME_COOKIE = 'clinical_theme';
const CLINICAL_THEME_STORAGE_KEY = 'clinical_theme_settings';

const savedTheme = ref<ClinicalThemeSettings>({
    preset: 'default',
    custom: null,
});
const activeTheme = ref<ClinicalThemeSettings>({
    preset: 'default',
    custom: null,
});
const isSaving = ref(false);
const isCustomizerOpen = ref(false);
const canCustomizeClinicalTheme = ref(false);

function setCookie(name: string, value: string, days = 365): void {
    if (typeof document === 'undefined') {
        return;
    }

    const maxAge = days * 24 * 60 * 60;
    document.cookie = `${name}=${encodeURIComponent(value)};path=/;max-age=${maxAge};SameSite=Lax`;
}

function setDocumentBsDark(isDark: boolean): void {
    if (typeof document === 'undefined') {
        return;
    }

    const root = document.documentElement;
    root.setAttribute('data-bs-theme', isDark ? 'dark' : 'light');
    root.classList.toggle('dark', isDark);
}

function resolveDefaultBsDark(): boolean {
    if (typeof window === 'undefined') {
        return false;
    }

    const appearance = localStorage.getItem('appearance') || 'system';

    if (appearance === 'system') {
        return window.matchMedia('(prefers-color-scheme: dark)').matches;
    }

    return appearance === 'dark';
}

function clearCustomCssVars(): void {
    if (typeof document === 'undefined') {
        return;
    }

    const style = document.documentElement.style;

    for (const key of CUSTOM_THEME_CSS_VAR_KEYS) {
        style.removeProperty(key);
    }

    style.removeProperty('background-color');
}

export function applyClinicalTheme(
    settings: ClinicalThemeSettings,
    options: { persistLocal?: boolean } = {},
): void {
    const normalized = normalizeThemeSettings(settings);
    activeTheme.value = normalized;

    if (typeof document === 'undefined') {
        return;
    }

    const root = document.documentElement;
    clearCustomCssVars();
    root.setAttribute('data-clinic-theme', normalized.preset);

    if (normalized.preset === 'custom' && normalized.custom) {
        const cssVars = buildCustomThemeCssVars(normalized.custom);

        for (const [key, value] of Object.entries(cssVars)) {
            root.style.setProperty(key, value);
        }

        root.style.backgroundColor = normalized.custom.background;
        setDocumentBsDark(isDarkColor(normalized.custom.background));
    } else if (normalized.preset === 'night-guard-dark') {
        setDocumentBsDark(true);
    } else if (normalized.preset === 'default') {
        setDocumentBsDark(resolveDefaultBsDark());
    } else {
        setDocumentBsDark(false);
    }

    if (options.persistLocal !== false) {
        setCookie(CLINICAL_THEME_COOKIE, normalized.preset);

        try {
            localStorage.setItem(
                CLINICAL_THEME_STORAGE_KEY,
                JSON.stringify(normalized),
            );
        } catch {
            // Ignore storage quota errors in restricted browsing contexts.
        }
    }
}

export function bootstrapClinicalThemeFromInertia(): void {
    const page = usePage<{
        themeSettings?: unknown;
        auth?: ClinicalThemeAuth;
    }>();
    const { isPreviewingRole } = useSidebarRolePreview();
    const initial = normalizeThemeSettings(page.props.themeSettings);

    savedTheme.value = initial;
    applyClinicalTheme(initial);

    watch(
        [() => isStrictSuperuserAuth(page.props.auth), isPreviewingRole],
        ([allowed, previewing]) => {
            canCustomizeClinicalTheme.value = allowed && !previewing;

            if (!canCustomizeClinicalTheme.value && isCustomizerOpen.value) {
                closeCustomizer();
            }
        },
        { immediate: true, flush: 'sync' },
    );

    watch(
        () => page.props.themeSettings,
        (next) => {
            const normalized = normalizeThemeSettings(next);
            savedTheme.value = normalized;

            if (isCustomizerOpen.value && isPreviewing.value) {
                return;
            }

            applyClinicalTheme(normalized);
        },
        { deep: true },
    );
}

const isPreviewing = computed<boolean>(
    () =>
        JSON.stringify(activeTheme.value) !== JSON.stringify(savedTheme.value),
);

const activePresetDefinition = computed<ClinicalThemeDefinition | null>(() => {
    if (activeTheme.value.preset === 'custom') {
        return null;
    }

    return getPresetDefinition(activeTheme.value.preset);
});

const activePrimaryHex = computed<string>(() => {
    if (activeTheme.value.preset === 'custom' && activeTheme.value.custom) {
        return activeTheme.value.custom.primary;
    }

    return getPresetDefinition(activeTheme.value.preset).colors.primary;
});

const activeThemeName = computed<string>(() => {
    if (activeTheme.value.preset === 'custom') {
        return 'Tema personalizado';
    }

    return getPresetDefinition(activeTheme.value.preset).name;
});

function previewTheme(settings: ClinicalThemeSettings): void {
    applyClinicalTheme(settings, { persistLocal: false });
}

function cancelPreview(): void {
    applyClinicalTheme(savedTheme.value, { persistLocal: false });
}

function closeCustomizer(): void {
    if (isPreviewing.value && !isSaving.value) {
        cancelPreview();
    }

    isCustomizerOpen.value = false;
}

function saveTheme(settings: ClinicalThemeSettings): void {
    if (!canCustomizeClinicalTheme.value) {
        return;
    }

    const normalized = normalizeThemeSettings(settings);

    const payload =
        normalized.preset === 'custom' && normalized.custom
            ? {
                  preset: 'custom',
                  custom: normalized.custom,
              }
            : {
                  preset: normalized.preset,
                  custom: null,
              };

    router.patch(updateTheme().url, payload, {
        preserveScroll: true,
        preserveState: true,
        only: ['themeSettings'],
        onStart: () => {
            isSaving.value = true;
        },
        onSuccess: () => {
            savedTheme.value = normalized;
            applyClinicalTheme(normalized, { persistLocal: true });
            isCustomizerOpen.value = false;
        },
        onFinish: () => {
            isSaving.value = false;
        },
    });
}

export function useClinicalTheme() {
    const page = usePage<{
        auth?: ClinicalThemeAuth;
    }>();
    const { isPreviewingRole } = useSidebarRolePreview();

    const canCustomizeTheme = computed<boolean>(
        () => isStrictSuperuserAuth(page.props.auth) && !isPreviewingRole.value,
    );

    function openCustomizerForCurrentContext(): void {
        if (!canCustomizeTheme.value) {
            return;
        }

        canCustomizeClinicalTheme.value = true;
        isCustomizerOpen.value = true;
    }

    function saveThemeForCurrentContext(settings: ClinicalThemeSettings): void {
        if (!canCustomizeTheme.value) {
            return;
        }

        canCustomizeClinicalTheme.value = true;
        saveTheme(settings);
    }

    return {
        themes: CLINICAL_THEMES,
        defaultCustomColors: DEFAULT_CUSTOM_COLORS,
        savedTheme,
        activeTheme,
        isSaving,
        isCustomizerOpen,
        isPreviewing,
        canCustomizeTheme,
        activePresetDefinition,
        activePrimaryHex,
        activeThemeName,
        previewTheme,
        cancelPreview,
        openCustomizer: openCustomizerForCurrentContext,
        closeCustomizer,
        saveTheme: saveThemeForCurrentContext,
    };
}
