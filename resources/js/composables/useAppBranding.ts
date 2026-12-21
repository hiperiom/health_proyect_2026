import { usePage } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import type { ComputedRef } from 'vue';
import type { AppBranding, AppLogoVariant } from '@/types/system_parameters';

export const DEFAULT_APP_BRANDING: AppBranding = {
    app_name: 'MedicAraguaney',
    subtitle: 'SISTEMA DE HISTORIAS MÉDICAS',
    title_accent_text: 'Araguaney',
    title_primary_color: '#0F7682',
    title_accent_color: '#CE8514',
    logo_variant: 'color',
    logo_color_url: '/brand/medicaraguaney-logo-color.png',
    logo_mono_url: '/brand/medicaraguaney-logo-mono.png',
    active_logo_url: '/brand/medicaraguaney-logo-color.png',
    is_custom_logo_color: false,
    is_custom_logo_mono: false,
};

const HEX_COLOR_RE = /^#[0-9A-Fa-f]{6}$/;

function normalizeHex(value: unknown, fallback: string): string {
    if (typeof value !== 'string') {
        return fallback;
    }

    const trimmed = value.trim();

    return HEX_COLOR_RE.test(trimmed) ? trimmed.toUpperCase() : fallback;
}

function normalizeVariant(value: unknown): AppLogoVariant {
    return value === 'mono' ? 'mono' : 'color';
}

export function resolveBrandingPayload(
    raw?: Partial<AppBranding> | null,
    fallbackAppName?: string,
): AppBranding {
    const appName =
        typeof raw?.app_name === 'string' && raw.app_name.trim() !== ''
            ? raw.app_name.trim()
            : typeof fallbackAppName === 'string' &&
                fallbackAppName.trim() !== ''
              ? fallbackAppName.trim()
              : DEFAULT_APP_BRANDING.app_name;

    // Preserve explicit empty strings ('') when superuser intentionally hides subtitle or accent
    const subtitle =
        typeof raw?.subtitle === 'string'
            ? raw.subtitle
            : DEFAULT_APP_BRANDING.subtitle;

    const titleAccentText =
        typeof raw?.title_accent_text === 'string'
            ? raw.title_accent_text
            : DEFAULT_APP_BRANDING.title_accent_text;

    const logoVariant = normalizeVariant(raw?.logo_variant);

    const logoColorUrl =
        typeof raw?.logo_color_url === 'string' &&
        raw.logo_color_url.trim() !== ''
            ? raw.logo_color_url.trim()
            : DEFAULT_APP_BRANDING.logo_color_url;

    const logoMonoUrl =
        typeof raw?.logo_mono_url === 'string' &&
        raw.logo_mono_url.trim() !== ''
            ? raw.logo_mono_url.trim()
            : DEFAULT_APP_BRANDING.logo_mono_url;

    const activeLogoUrl =
        typeof raw?.active_logo_url === 'string' &&
        raw.active_logo_url.trim() !== ''
            ? raw.active_logo_url.trim()
            : logoVariant === 'mono'
              ? logoMonoUrl
              : logoColorUrl;

    return {
        app_name: appName,
        subtitle,
        title_accent_text: titleAccentText,
        title_primary_color: normalizeHex(
            raw?.title_primary_color,
            DEFAULT_APP_BRANDING.title_primary_color,
        ),
        title_accent_color: normalizeHex(
            raw?.title_accent_color,
            DEFAULT_APP_BRANDING.title_accent_color,
        ),
        logo_variant: logoVariant,
        logo_color_url: logoColorUrl,
        logo_mono_url: logoMonoUrl,
        active_logo_url: activeLogoUrl,
        is_custom_logo_color: Boolean(raw?.is_custom_logo_color),
        is_custom_logo_mono: Boolean(raw?.is_custom_logo_mono),
    };
}

export function splitBrandTitle(
    fullName: string,
    accentText: string,
): { before: string; accent: string; after: string } {
    const cleanName = fullName.trim() || DEFAULT_APP_BRANDING.app_name;
    const cleanAccent = accentText.trim();

    if (!cleanAccent) {
        return { before: cleanName, accent: '', after: '' };
    }

    let matchIndex = cleanName.indexOf(cleanAccent);

    if (matchIndex === -1) {
        matchIndex = cleanName
            .toLowerCase()
            .indexOf(cleanAccent.toLowerCase());
    }

    if (matchIndex === -1) {
        return { before: cleanName, accent: '', after: '' };
    }

    return {
        before: cleanName.slice(0, matchIndex),
        accent: cleanName.slice(matchIndex, matchIndex + cleanAccent.length),
        after: cleanName.slice(matchIndex + cleanAccent.length),
    };
}

export function suggestAccentSegments(appName: string): string[] {
    const cleaned = appName.replace(/\s+/g, ' ').trim();

    if (!cleaned) {
        return [];
    }

    const suggestions: string[] = [];
    const seen = new Set<string>();

    const push = (segment: string): void => {
        const trimmed = segment.trim();
        if (
            trimmed.length < 2 ||
            trimmed === cleaned ||
            seen.has(trimmed.toLowerCase())
        ) {
            return;
        }
        seen.add(trimmed.toLowerCase());
        suggestions.push(trimmed);
    };

    // Split by spaces first (e.g. "Clínica Santa Ana")
    const words = cleaned.split(' ').filter((w) => w.length >= 2);
    if (words.length >= 2) {
        push(words[words.length - 1]);
        push(words[0]);
        if (words.length >= 3) {
            push(words.slice(1).join(' '));
        }
    }

    // Split CamelCase boundaries (e.g. "MedicAraguaney" -> ["Araguaney", "Medic"])
    const camelParts = cleaned
        .replace(/([a-záéíóúüñ])([A-ZÁÉÍÓÚÜÑ])/g, '$1|$2')
        .split('|')
        .filter((p) => p.trim().length >= 2);

    if (camelParts.length >= 2) {
        push(camelParts[camelParts.length - 1]);
        push(camelParts[0]);
    }

    return suggestions.slice(0, 4);
}

function updateDynamicFavicon(url: string): void {
    if (typeof document === 'undefined' || !url) {
        return;
    }

    const lower = url.toLowerCase();
    const mimeType = lower.endsWith('.svg')
        ? 'image/svg+xml'
        : lower.endsWith('.webp')
          ? 'image/webp'
          : lower.endsWith('.jpg') || lower.endsWith('.jpeg')
            ? 'image/jpeg'
            : 'image/png';

    let link = document.querySelector<HTMLLinkElement>(
        'link[data-dynamic-favicon]',
    );

    if (!link) {
        link = document.createElement('link');
        link.rel = 'icon';
        link.setAttribute('data-dynamic-favicon', '');
        document.head.appendChild(link);
    }

    link.type = mimeType;
    link.href = url;
}

export function bootstrapAppBrandingFromInertia(): void {
    const page = usePage<{ name?: string; branding?: Partial<AppBranding> }>();

    watch(
        () => page.props.branding?.active_logo_url,
        (nextUrl) => {
            if (typeof nextUrl === 'string' && nextUrl.trim() !== '') {
                updateDynamicFavicon(nextUrl.trim());
            }
        },
        { immediate: true },
    );
}

export function useAppBranding(): { branding: ComputedRef<AppBranding> } {
    const page = usePage<{ name?: string; branding?: Partial<AppBranding> }>();

    const branding = computed<AppBranding>(() =>
        resolveBrandingPayload(page.props.branding, page.props.name),
    );

    return {
        branding,
    };
}
