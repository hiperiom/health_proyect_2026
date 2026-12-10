/**
 * Extract coordinates or a search query from a Google Maps URL (or raw "lat, lng" string)
 * and return a safe embeddable Google Maps iframe URL without requiring an API key.
 */
export function resolveGoogleMapsEmbedUrl(raw: string | null | undefined): string | null {
    const trimmed = (raw ?? '').trim();
    if (!trimmed) {
        return null;
    }

    const coordOnly = trimmed.match(
        /^\s*(-?\d{1,2}(?:\.\d+)?)\s*,\s*(-?\d{1,3}(?:\.\d+)?)\s*$/,
    );
    if (coordOnly) {
        return `https://maps.google.com/maps?q=${encodeURIComponent(`${coordOnly[1]},${coordOnly[2]}`)}&z=15&output=embed`;
    }

    try {
        const parsed = new URL(trimmed);
        const host = parsed.hostname.toLowerCase();
        const isGoogleMaps =
            host === 'google.com' ||
            host === 'www.google.com' ||
            host === 'maps.google.com' ||
            host.endsWith('.google.com');

        if (!isGoogleMaps) {
            return null;
        }

        const qParam =
            parsed.searchParams.get('q') ||
            parsed.searchParams.get('query') ||
            parsed.searchParams.get('ll');
        if (qParam) {
            return `https://maps.google.com/maps?q=${encodeURIComponent(qParam)}&z=15&output=embed`;
        }

        const atCoords = parsed.pathname.match(/@(-?\d+\.\d+),(-?\d+\.\d+)/);
        if (atCoords) {
            return `https://maps.google.com/maps?q=${encodeURIComponent(`${atCoords[1]},${atCoords[2]}`)}&z=15&output=embed`;
        }

        const placeMatch = parsed.pathname.match(/\/place\/([^/]+)/);
        if (placeMatch?.[1]) {
            const decodedPlace = decodeURIComponent(placeMatch[1]).replace(/\+/g, ' ');
            return `https://maps.google.com/maps?q=${encodeURIComponent(decodedPlace)}&z=15&output=embed`;
        }
    } catch {
        return null;
    }

    return null;
}

export function resolveGoogleMapsExternalUrl(raw: string | null | undefined): string | null {
    const trimmed = (raw ?? '').trim();
    if (!trimmed) {
        return null;
    }

    const coordOnly = trimmed.match(
        /^\s*(-?\d{1,2}(?:\.\d+)?)\s*,\s*(-?\d{1,3}(?:\.\d+)?)\s*$/,
    );
    if (coordOnly) {
        return `https://www.google.com/maps?q=${coordOnly[1]},${coordOnly[2]}`;
    }

    if (trimmed.startsWith('http://') || trimmed.startsWith('https://')) {
        return trimmed;
    }

    return null;
}
