const DARK_BG_MAP: Record<string, string> = {
    'bg-gray-50': 'dark:bg-slate-800/90',
    'bg-gray-100': 'dark:bg-slate-800',
    'bg-slate-50': 'dark:bg-slate-800/90',
    'bg-slate-100': 'dark:bg-slate-800',
    'bg-rose-50': 'dark:bg-rose-950/70',
    'bg-rose-100': 'dark:bg-rose-950/70',
    'bg-red-50': 'dark:bg-red-950/70',
    'bg-red-100': 'dark:bg-red-950/70',
    'bg-indigo-50': 'dark:bg-indigo-950/70',
    'bg-indigo-100': 'dark:bg-indigo-950/70',
    'bg-blue-50': 'dark:bg-blue-950/70',
    'bg-blue-100': 'dark:bg-blue-950/70',
    'bg-sky-50': 'dark:bg-sky-950/70',
    'bg-sky-100': 'dark:bg-sky-950/70',
    'bg-teal-50': 'dark:bg-teal-950/70',
    'bg-teal-100': 'dark:bg-teal-950/70',
    'bg-emerald-50': 'dark:bg-emerald-950/70',
    'bg-emerald-100': 'dark:bg-emerald-950/70',
    'bg-green-50': 'dark:bg-green-950/70',
    'bg-green-100': 'dark:bg-green-950/70',
    'bg-amber-50': 'dark:bg-amber-950/70',
    'bg-amber-100': 'dark:bg-amber-950/70',
    'bg-yellow-50': 'dark:bg-yellow-950/70',
    'bg-yellow-100': 'dark:bg-yellow-950/70',
    'bg-orange-50': 'dark:bg-orange-950/70',
    'bg-orange-100': 'dark:bg-orange-950/70',
    'bg-purple-50': 'dark:bg-purple-950/70',
    'bg-purple-100': 'dark:bg-purple-950/70',
    'bg-violet-50': 'dark:bg-violet-950/70',
    'bg-violet-100': 'dark:bg-violet-950/70',
    'bg-pink-50': 'dark:bg-pink-950/70',
    'bg-pink-100': 'dark:bg-pink-950/70',
};

const DARK_TEXT_MAP: Record<string, string> = {
    'text-gray-700': 'dark:text-slate-200',
    'text-gray-800': 'dark:text-slate-200',
    'text-slate-700': 'dark:text-slate-200',
    'text-slate-800': 'dark:text-slate-200',
    'text-rose-700': 'dark:text-rose-300',
    'text-rose-800': 'dark:text-rose-300',
    'text-red-700': 'dark:text-red-300',
    'text-red-800': 'dark:text-red-300',
    'text-indigo-700': 'dark:text-indigo-300',
    'text-indigo-800': 'dark:text-indigo-300',
    'text-blue-700': 'dark:text-blue-300',
    'text-blue-800': 'dark:text-blue-300',
    'text-sky-700': 'dark:text-sky-300',
    'text-sky-800': 'dark:text-sky-300',
    'text-teal-700': 'dark:text-teal-300',
    'text-teal-800': 'dark:text-teal-300',
    'text-emerald-700': 'dark:text-emerald-300',
    'text-emerald-800': 'dark:text-emerald-300',
    'text-green-700': 'dark:text-green-300',
    'text-green-800': 'dark:text-green-300',
    'text-amber-700': 'dark:text-amber-300',
    'text-amber-800': 'dark:text-amber-300',
    'text-yellow-700': 'dark:text-yellow-300',
    'text-yellow-800': 'dark:text-yellow-300',
    'text-orange-700': 'dark:text-orange-300',
    'text-orange-800': 'dark:text-orange-300',
    'text-purple-700': 'dark:text-purple-300',
    'text-purple-800': 'dark:text-purple-300',
    'text-violet-700': 'dark:text-violet-300',
    'text-violet-800': 'dark:text-violet-300',
    'text-pink-700': 'dark:text-pink-300',
    'text-pink-800': 'dark:text-pink-300',
};

export function resolveRoleBadgeClasses(role: {
    color_class?: string | null;
    text_class?: string | null;
}): string {
    const parts: string[] = ['border-current/15'];

    if (role.color_class) {
        parts.push(role.color_class);
        if (!role.color_class.includes('dark:')) {
            const darkBg = DARK_BG_MAP[role.color_class.trim()];
            if (darkBg) {
                parts.push(darkBg);
            }
        }
    } else {
        parts.push('bg-secondary');
    }

    if (role.text_class) {
        parts.push(role.text_class);
        if (!role.text_class.includes('dark:')) {
            const darkText = DARK_TEXT_MAP[role.text_class.trim()];
            if (darkText) {
                parts.push(darkText);
            }
        }
    } else {
        parts.push('text-secondary-foreground');
    }

    return parts.join(' ');
}
