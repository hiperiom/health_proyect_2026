export type ClinicalThemePresetId =
    | 'default'
    | 'surgical-emerald'
    | 'serene-hospital-blue'
    | 'pediatric-mint'
    | 'night-guard-dark'
    | 'custom';

export type PredefinedClinicalThemeId = Exclude<
    ClinicalThemePresetId,
    'custom'
>;

export type CustomThemeColors = {
    primary: string;
    background: string;
    surface: string;
    text: string;
};

export type ClinicalThemeSettings = {
    preset: ClinicalThemePresetId;
    custom: CustomThemeColors | null;
};

export type ClinicalThemeDefinition = {
    id: PredefinedClinicalThemeId;
    name: string;
    badge: string;
    description: string;
    mode: 'light' | 'dark';
    colors: {
        primary: string;
        secondary: string;
        background: string;
        surface: string;
        text: string;
    };
};

export type ContrastCheckItem = {
    id: 'textOnSurface' | 'textOnBackground' | 'primaryOnSurface';
    label: string;
    ratio: number;
    minRatio: number;
    status: 'pass' | 'warn';
};

export type ContrastEvaluation = {
    hasWarnings: boolean;
    checks: ContrastCheckItem[];
    primaryButtonForeground: '#ffffff' | '#0f172a';
};

export const CLINICAL_THEMES: readonly ClinicalThemeDefinition[] = [
    {
        id: 'default',
        name: 'Clínico Turquesa',
        badge: 'Por defecto',
        description:
            'Paleta turquesa clínica actual del sistema, compatible con modo claro/oscuro.',
        mode: 'light',
        colors: {
            primary: '#299d8f',
            secondary: '#e8eef5',
            background: '#f1f6fa',
            surface: '#ffffff',
            text: '#0f172a',
        },
    },
    {
        id: 'surgical-emerald',
        name: 'Verde Quirófano',
        badge: 'Quirófano',
        description:
            'Tonos esmeralda estériles de bajo reflejo para sesiones prolongadas.',
        mode: 'light',
        colors: {
            primary: '#0f766e',
            secondary: '#e4f2ef',
            background: '#f1f7f5',
            surface: '#ffffff',
            text: '#0f1f1c',
        },
    },
    {
        id: 'serene-hospital-blue',
        name: 'Azul Hospitalario Sereno',
        badge: 'Institucional',
        description:
            'Azul diagnóstico clásico que transmite claridad y confianza institucional.',
        mode: 'light',
        colors: {
            primary: '#0369a1',
            secondary: '#e6f0fa',
            background: '#f3f7fc',
            surface: '#ffffff',
            text: '#0c1b2e',
        },
    },
    {
        id: 'pediatric-mint',
        name: 'Menta Bienestar',
        badge: 'Consulta',
        description:
            'Paleta verde menta suave pensada para consulta externa y pediatría.',
        mode: 'light',
        colors: {
            primary: '#15803d',
            secondary: '#e9f5ed',
            background: '#f6faf7',
            surface: '#ffffff',
            text: '#13261b',
        },
    },
    {
        id: 'night-guard-dark',
        name: 'Guardia Nocturna',
        badge: 'Oscuro',
        description:
            'Modo oscuro clínico calibrado para guardias nocturnas sin fatiga visual.',
        mode: 'dark',
        colors: {
            primary: '#38bdf8',
            secondary: '#1b2940',
            background: '#0b1220',
            surface: '#131e31',
            text: '#f1f5f9',
        },
    },
] as const;

export const DEFAULT_CUSTOM_COLORS: CustomThemeColors = {
    primary: '#0369a1',
    background: '#f3f7fc',
    surface: '#ffffff',
    text: '#0f172a',
};

const HEX_PATTERN = /^#[0-9a-fA-F]{6}$/;

export function isValidHex(value: unknown): value is string {
    return typeof value === 'string' && HEX_PATTERN.test(value);
}

export function normalizeHex(value: unknown, fallback: string): string {
    if (!isValidHex(value)) {
        return fallback.toLowerCase();
    }

    return value.toLowerCase();
}

export function hexToRgb(hex: string): { r: number; g: number; b: number } {
    const clean = normalizeHex(hex, '#000000').slice(1);

    return {
        r: Number.parseInt(clean.slice(0, 2), 16),
        g: Number.parseInt(clean.slice(2, 4), 16),
        b: Number.parseInt(clean.slice(4, 6), 16),
    };
}

export function rgbToHex(r: number, g: number, b: number): string {
    const clamp = (value: number): string =>
        Math.max(0, Math.min(255, Math.round(value)))
            .toString(16)
            .padStart(2, '0');

    return `#${clamp(r)}${clamp(g)}${clamp(b)}`;
}

export function rgbTupleString(hex: string): string {
    const { r, g, b } = hexToRgb(hex);

    return `${r}, ${g}, ${b}`;
}

export function rgbaString(hex: string, alpha: number): string {
    const { r, g, b } = hexToRgb(hex);

    return `rgba(${r}, ${g}, ${b}, ${alpha})`;
}

export function mixHex(hexA: string, hexB: string, weightA: number): string {
    const a = hexToRgb(hexA);
    const b = hexToRgb(hexB);
    const w = Math.max(0, Math.min(1, weightA));

    return rgbToHex(
        a.r * w + b.r * (1 - w),
        a.g * w + b.g * (1 - w),
        a.b * w + b.b * (1 - w),
    );
}

export function getRelativeLuminance(hex: string): number {
    const { r, g, b } = hexToRgb(hex);

    const toLinear = (channel: number): number => {
        const srgb = channel / 255;

        return srgb <= 0.03928
            ? srgb / 12.92
            : Math.pow((srgb + 0.055) / 1.055, 2.4);
    };

    return 0.2126 * toLinear(r) + 0.7152 * toLinear(g) + 0.0722 * toLinear(b);
}

export function getContrastRatio(hexA: string, hexB: string): number {
    const lumA = getRelativeLuminance(hexA);
    const lumB = getRelativeLuminance(hexB);
    const lighter = Math.max(lumA, lumB);
    const darker = Math.min(lumA, lumB);

    return (lighter + 0.05) / (darker + 0.05);
}

export function isDarkColor(hex: string): boolean {
    return getRelativeLuminance(hex) < 0.22;
}

export function pickReadableForeground(bgHex: string): '#ffffff' | '#0f172a' {
    const whiteContrast = getContrastRatio('#ffffff', bgHex);
    const darkContrast = getContrastRatio('#0f172a', bgHex);

    return darkContrast > whiteContrast ? '#0f172a' : '#ffffff';
}

export function getPresetDefinition(
    preset: ClinicalThemePresetId,
): ClinicalThemeDefinition {
    return (
        CLINICAL_THEMES.find((theme) => theme.id === preset) ??
        CLINICAL_THEMES[0]
    );
}

export function normalizeThemeSettings(raw: unknown): ClinicalThemeSettings {
    if (!raw || typeof raw !== 'object') {
        return { preset: 'default', custom: null };
    }

    const candidate = raw as Record<string, unknown>;
    const preset = candidate.preset;

    const validPresets: readonly ClinicalThemePresetId[] = [
        'default',
        'surgical-emerald',
        'serene-hospital-blue',
        'pediatric-mint',
        'night-guard-dark',
        'custom',
    ];

    if (
        typeof preset !== 'string' ||
        !validPresets.includes(preset as ClinicalThemePresetId)
    ) {
        return { preset: 'default', custom: null };
    }

    if (preset !== 'custom') {
        return {
            preset: preset as PredefinedClinicalThemeId,
            custom: null,
        };
    }

    const rawCustom = candidate.custom;

    if (!rawCustom || typeof rawCustom !== 'object') {
        return { preset: 'default', custom: null };
    }

    const customObj = rawCustom as Record<string, unknown>;

    if (
        !isValidHex(customObj.primary) ||
        !isValidHex(customObj.background) ||
        !isValidHex(customObj.surface)
    ) {
        return { preset: 'default', custom: null };
    }

    const surface = normalizeHex(
        customObj.surface,
        DEFAULT_CUSTOM_COLORS.surface,
    );

    const fallbackText = isDarkColor(surface) ? '#f8fafc' : '#0f172a';

    return {
        preset: 'custom',
        custom: {
            primary: normalizeHex(
                customObj.primary,
                DEFAULT_CUSTOM_COLORS.primary,
            ),
            background: normalizeHex(
                customObj.background,
                DEFAULT_CUSTOM_COLORS.background,
            ),
            surface,
            text: normalizeHex(customObj.text, fallbackText),
        },
    };
}

export function evaluateCustomThemeContrast(
    colors: CustomThemeColors,
): ContrastEvaluation {
    const textOnSurface = getContrastRatio(colors.text, colors.surface);
    const textOnBackground = getContrastRatio(colors.text, colors.background);
    const primaryOnSurface = getContrastRatio(colors.primary, colors.surface);

    const checks: ContrastCheckItem[] = [
        {
            id: 'textOnSurface',
            label: 'Texto sobre tarjetas',
            ratio: Number(textOnSurface.toFixed(2)),
            minRatio: 4.5,
            status: textOnSurface >= 4.5 ? 'pass' : 'warn',
        },
        {
            id: 'textOnBackground',
            label: 'Texto sobre fondo general',
            ratio: Number(textOnBackground.toFixed(2)),
            minRatio: 4.5,
            status: textOnBackground >= 4.5 ? 'pass' : 'warn',
        },
        {
            id: 'primaryOnSurface',
            label: 'Color principal sobre tarjetas',
            ratio: Number(primaryOnSurface.toFixed(2)),
            minRatio: 3.0,
            status: primaryOnSurface >= 3.0 ? 'pass' : 'warn',
        },
    ];

    return {
        hasWarnings: checks.some((item) => item.status === 'warn'),
        checks,
        primaryButtonForeground: pickReadableForeground(colors.primary),
    };
}

export function suggestAccessibleColors(
    colors: CustomThemeColors,
): CustomThemeColors {
    const lightText = '#f8fafc';
    const darkText = '#0f172a';

    const lightScore = Math.min(
        getContrastRatio(lightText, colors.surface),
        getContrastRatio(lightText, colors.background),
    );
    const darkScore = Math.min(
        getContrastRatio(darkText, colors.surface),
        getContrastRatio(darkText, colors.background),
    );

    const bestText = darkScore >= lightScore ? darkText : lightText;

    let adjustedPrimary = normalizeHex(
        colors.primary,
        DEFAULT_CUSTOM_COLORS.primary,
    );

    if (getContrastRatio(adjustedPrimary, colors.surface) < 3.0) {
        const targetAnchor = isDarkColor(colors.surface)
            ? '#ffffff'
            : '#0f172a';

        for (let step = 1; step <= 10; step += 1) {
            const candidate = mixHex(
                targetAnchor,
                adjustedPrimary,
                step * 0.08,
            );

            adjustedPrimary = candidate;

            if (getContrastRatio(candidate, colors.surface) >= 4.5) {
                break;
            }
        }
    }

    return {
        ...colors,
        primary: adjustedPrimary,
        text: bestText,
    };
}

export const CUSTOM_THEME_CSS_VAR_KEYS = [
    '--color-primary',
    '--color-secondary',
    '--color-background',
    '--color-surface',
    '--color-text',
    '--bs-primary',
    '--bs-primary-rgb',
    '--bs-primary-text-emphasis',
    '--bs-primary-bg-subtle',
    '--bs-primary-border-subtle',
    '--bs-link-color',
    '--bs-link-color-rgb',
    '--bs-link-hover-color',
    '--bs-link-hover-color-rgb',
    '--bs-body-bg',
    '--bs-body-bg-rgb',
    '--bs-body-color',
    '--bs-body-color-rgb',
    '--bs-secondary-bg',
    '--bs-secondary-bg-rgb',
    '--bs-secondary-color',
    '--bs-secondary-color-rgb',
    '--bs-tertiary-bg',
    '--bs-tertiary-bg-rgb',
    '--bs-emphasis-color',
    '--bs-emphasis-color-rgb',
    '--bs-border-color',
    '--clinic-primary-fg',
    '--clinic-surface',
    '--clinic-surface-hover',
    '--clinic-input-bg',
    '--clinic-input-border',
    '--clinic-sidebar-bg',
    '--clinic-sidebar-fg',
    '--clinic-sidebar-border',
    '--clinic-sidebar-active-bg',
    '--clinic-sidebar-active-fg',
    '--clinic-banner-start',
    '--clinic-banner-end',
    '--clinic-glass-shell-bg',
    '--clinic-glass-surface-bg',
    '--clinic-glass-subtle-bg',
    '--clinic-glass-overlay-bg',
    '--clinic-bg-base-start',
    '--clinic-bg-base-mid',
    '--clinic-bg-base-end',
    '--clinic-bg-orb-teal',
    '--clinic-bg-orb-sky',
    '--clinic-bg-orb-mint',
    '--clinic-bg-accent',
    '--primary',
    '--primary-foreground',
    '--ring',
    '--background',
    '--foreground',
    '--card',
    '--card-foreground',
    '--popover',
    '--popover-foreground',
    '--secondary',
    '--secondary-foreground',
    '--muted',
    '--accent',
    '--border',
    '--sidebar',
    '--sidebar-background',
    '--sidebar-foreground',
    '--sidebar-primary',
    '--sidebar-primary-foreground',
    '--sidebar-accent',
    '--sidebar-accent-foreground',
    '--sidebar-border',
    '--sidebar-ring',
] as const;

export function buildCustomThemeCssVars(
    colors: CustomThemeColors,
): Record<string, string> {
    const primary = normalizeHex(colors.primary, DEFAULT_CUSTOM_COLORS.primary);
    const background = normalizeHex(
        colors.background,
        DEFAULT_CUSTOM_COLORS.background,
    );
    const surface = normalizeHex(colors.surface, DEFAULT_CUSTOM_COLORS.surface);
    const dark = isDarkColor(background);
    const text = normalizeHex(colors.text, dark ? '#f8fafc' : '#0f172a');

    const primaryFg = pickReadableForeground(primary);
    const secondary = dark
        ? mixHex(surface, '#ffffff', 0.88)
        : mixHex(background, primary, 0.92);
    const secondaryColor = dark
        ? mixHex(text, background, 0.78)
        : mixHex(text, surface, 0.72);
    const borderColor = dark
        ? mixHex(surface, '#ffffff', 0.82)
        : mixHex(background, text, 0.86);
    const primaryEmphasis = dark
        ? mixHex(primary, '#ffffff', 0.45)
        : mixHex(primary, '#000000', 0.72);
    const primarySubtle = dark
        ? mixHex(primary, surface, 0.24)
        : mixHex(primary, '#ffffff', 0.14);
    const primaryBorderSubtle = dark
        ? mixHex(primary, surface, 0.44)
        : mixHex(primary, '#ffffff', 0.34);
    const linkHover = dark
        ? mixHex(primary, '#ffffff', 0.78)
        : mixHex(primary, '#000000', 0.8);
    const surfaceHover = dark
        ? mixHex(surface, '#ffffff', 0.92)
        : mixHex(surface, background, 0.4);
    const sidebarActiveFg = dark
        ? mixHex(primary, '#ffffff', 0.4)
        : mixHex(primary, '#000000', 0.65);

    return {
        '--color-primary': primary,
        '--color-secondary': secondary,
        '--color-background': background,
        '--color-surface': surface,
        '--color-text': text,

        '--bs-primary': primary,
        '--bs-primary-rgb': rgbTupleString(primary),
        '--bs-primary-text-emphasis': primaryEmphasis,
        '--bs-primary-bg-subtle': primarySubtle,
        '--bs-primary-border-subtle': primaryBorderSubtle,
        '--bs-link-color': primary,
        '--bs-link-color-rgb': rgbTupleString(primary),
        '--bs-link-hover-color': linkHover,
        '--bs-link-hover-color-rgb': rgbTupleString(linkHover),

        '--bs-body-bg': background,
        '--bs-body-bg-rgb': rgbTupleString(background),
        '--bs-body-color': text,
        '--bs-body-color-rgb': rgbTupleString(text),
        '--bs-secondary-bg': secondary,
        '--bs-secondary-bg-rgb': rgbTupleString(secondary),
        '--bs-secondary-color': secondaryColor,
        '--bs-secondary-color-rgb': rgbTupleString(secondaryColor),
        '--bs-tertiary-bg': surface,
        '--bs-tertiary-bg-rgb': rgbTupleString(surface),
        '--bs-emphasis-color': text,
        '--bs-emphasis-color-rgb': rgbTupleString(text),
        '--bs-border-color': borderColor,

        '--clinic-primary-fg': primaryFg,
        '--clinic-surface': surface,
        '--clinic-surface-hover': surfaceHover,
        '--clinic-input-bg': dark
            ? rgbaString(background, 0.78)
            : rgbaString(surface, 0.92),
        '--clinic-input-border': dark
            ? 'rgba(248, 250, 252, 0.2)'
            : 'rgba(15, 23, 42, 0.16)',
        '--clinic-sidebar-bg': surface,
        '--clinic-sidebar-fg': text,
        '--clinic-sidebar-border': borderColor,
        '--clinic-sidebar-active-bg': rgbaString(primary, dark ? 0.22 : 0.14),
        '--clinic-sidebar-active-fg': sidebarActiveFg,
        '--clinic-banner-start': mixHex(primary, '#0f172a', 0.68),
        '--clinic-banner-end': mixHex(primary, '#0f172a', 0.45),

        '--clinic-glass-shell-bg': rgbaString(surface, 0.76),
        '--clinic-glass-surface-bg': rgbaString(surface, 0.78),
        '--clinic-glass-subtle-bg': rgbaString(secondary, 0.62),
        '--clinic-glass-overlay-bg': rgbaString(surface, 0.92),

        '--clinic-bg-base-start': mixHex(background, primary, 0.96),
        '--clinic-bg-base-mid': background,
        '--clinic-bg-base-end': mixHex(background, secondary, 0.85),
        '--clinic-bg-orb-teal': rgbaString(primary, 0.2),
        '--clinic-bg-orb-sky': rgbaString(
            mixHex(primary, '#388ce0', 0.5),
            0.16,
        ),
        '--clinic-bg-orb-mint': rgbaString(primary, 0.14),
        '--clinic-bg-accent': primary,

        '--primary': primary,
        '--primary-foreground': primaryFg,
        '--ring': primary,
        '--background': background,
        '--foreground': text,
        '--card': surface,
        '--card-foreground': text,
        '--popover': surface,
        '--popover-foreground': text,
        '--secondary': secondary,
        '--secondary-foreground': text,
        '--muted': secondary,
        '--accent': secondary,
        '--border': borderColor,
        '--sidebar': surface,
        '--sidebar-background': surface,
        '--sidebar-foreground': text,
        '--sidebar-primary': primary,
        '--sidebar-primary-foreground': primaryFg,
        '--sidebar-accent': primarySubtle,
        '--sidebar-accent-foreground': sidebarActiveFg,
        '--sidebar-border': borderColor,
        '--sidebar-ring': primary,
    };
}
