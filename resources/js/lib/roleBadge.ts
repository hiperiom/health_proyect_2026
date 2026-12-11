const COLOR_TONE_PATTERNS: Array<[RegExp, string]> = [
    [/\b(?:bg|text)-(?:teal)\b/i, 'role-tone-teal'],
    [/\b(?:bg|text)-(?:emerald|green)\b/i, 'role-tone-emerald'],
    [/\b(?:bg|text)-(?:rose|red)\b/i, 'role-tone-rose'],
    [/\b(?:bg|text)-(?:amber|yellow|orange)\b/i, 'role-tone-amber'],
    [/\b(?:bg|text)-(?:blue|sky)\b/i, 'role-tone-blue'],
    [/\b(?:bg|text)-(?:indigo|purple|violet)\b/i, 'role-tone-indigo'],
    [/\b(?:bg|text)-(?:pink)\b/i, 'role-tone-pink'],
    [/\b(?:bg|text)-(?:gray|slate|neutral|zinc)\b/i, 'role-tone-slate'],
];

/**
 * Resolves role badge tone classes using pure native CSS semantic classes
 * (.role-tone-*) with automatic light & dark mode ([data-bs-theme="dark"]) parity,
 * remaining backward-compatible with legacy Tailwind class names stored in DB.
 */
export function resolveRoleBadgeClasses(role: {
    color_class?: string | null;
    text_class?: string | null;
}): string {
    const raw = `${role.color_class ?? ''} ${role.text_class ?? ''}`.trim();

    if (raw.includes('role-tone-')) {
        return raw;
    }

    for (const [pattern, toneClass] of COLOR_TONE_PATTERNS) {
        if (pattern.test(raw)) {
            return toneClass;
        }
    }

    return 'role-tone-slate';
}
