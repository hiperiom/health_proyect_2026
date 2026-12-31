import { roleHomePath, roleModulePath } from '@/composables/useRoleRouting';

export type MobileBottomNavIconKey =
    | 'home'
    | 'stethoscope'
    | 'clipboard-list'
    | 'calendar-days'
    | 'activity'
    | 'heart-pulse'
    | 'siren'
    | 'user-plus'
    | 'ticket'
    | 'building-2'
    | 'sliders-horizontal'
    | 'users'
    | 'shield-check'
    | 'blocks'
    | 'search'
    | 'file-text'
    | 'video'
    | 'clock'
    | 'layout-grid';

export type MobileBottomNavItem = {
    key: string;
    label: string;
    href: string;
    icon: MobileBottomNavIconKey;
    moduleName: string | null;
};

type RoleShortcutSeed = {
    moduleName: string;
    label: string;
    icon: MobileBottomNavIconKey;
};

const MAX_MODULE_SHORTCUTS = 3;

const IGNORED_FALLBACK_MODULES = new Set<string>([
    'ambulatories',
    'hospital-rooms',
    'consulting-rooms',
]);

const ROLE_DASHBOARD_SLUGS: Record<string, string> = {
    doctor: 'doctor-dashboard',
    enfermeria: 'nurse-dashboard',
    asistencial: 'assistance-dashboard',
    administrador: 'admin-dashboard',
    superusuario: 'admin-dashboard',
    paciente: 'patient-dashboard',
};

const MODULE_META: Record<
    string,
    { label: string; icon: MobileBottomNavIconKey }
> = {
    'medical-consultation': { label: 'Consulta', icon: 'stethoscope' },
    'medical-records': { label: 'Historias', icon: 'clipboard-list' },
    'appointment-organizer': { label: 'Agenda', icon: 'calendar-days' },
    'preconsultation-triage': { label: 'Triaje', icon: 'activity' },
    'nursing-care': { label: 'Cuidados', icon: 'heart-pulse' },
    'emergency-care': { label: 'Emergencias', icon: 'siren' },
    'patient-registration': { label: 'Registro', icon: 'user-plus' },
    'digital-queue': { label: 'Turnero', icon: 'ticket' },
    'waiting-room': { label: 'Espera', icon: 'clock' },
    'health-centers': { label: 'Centros', icon: 'building-2' },
    doctors: { label: 'Doctores', icon: 'stethoscope' },
    nurses: { label: 'Enfermería', icon: 'heart-pulse' },
    'assistance-staff': { label: 'Asistencial', icon: 'users' },
    'system-parameters': { label: 'Parámetros', icon: 'sliders-horizontal' },
    users: { label: 'Usuarios', icon: 'users' },
    roles: { label: 'Roles', icon: 'shield-check' },
    permissions: { label: 'Permisos', icon: 'shield-check' },
    modules: { label: 'Módulos', icon: 'blocks' },
    'audit-logs': { label: 'Auditoría', icon: 'file-text' },
    'patient-tracking': { label: 'Seguimiento', icon: 'activity' },
    telemedicine: { label: 'Telemedicina', icon: 'video' },
    'general-search': { label: 'Buscar', icon: 'search' },
};

const ROLE_PRIORITY_SHORTCUTS: Record<string, RoleShortcutSeed[]> = {
    doctor: [
        {
            moduleName: 'medical-consultation',
            label: 'Consulta',
            icon: 'stethoscope',
        },
        {
            moduleName: 'medical-records',
            label: 'Historias',
            icon: 'clipboard-list',
        },
        {
            moduleName: 'appointment-organizer',
            label: 'Agenda',
            icon: 'calendar-days',
        },
        {
            moduleName: 'patient-tracking',
            label: 'Seguimiento',
            icon: 'activity',
        },
        {
            moduleName: 'emergency-care',
            label: 'Emergencias',
            icon: 'siren',
        },
        {
            moduleName: 'telemedicine',
            label: 'Telemedicina',
            icon: 'video',
        },
        {
            moduleName: 'general-search',
            label: 'Buscar',
            icon: 'search',
        },
    ],
    enfermeria: [
        {
            moduleName: 'preconsultation-triage',
            label: 'Triaje',
            icon: 'activity',
        },
        {
            moduleName: 'nursing-care',
            label: 'Cuidados',
            icon: 'heart-pulse',
        },
        {
            moduleName: 'emergency-care',
            label: 'Emergencias',
            icon: 'siren',
        },
        {
            moduleName: 'patient-tracking',
            label: 'Seguimiento',
            icon: 'activity',
        },
        {
            moduleName: 'medical-records',
            label: 'Historias',
            icon: 'clipboard-list',
        },
        {
            moduleName: 'digital-queue',
            label: 'Turnero',
            icon: 'ticket',
        },
        {
            moduleName: 'general-search',
            label: 'Buscar',
            icon: 'search',
        },
    ],
    asistencial: [
        {
            moduleName: 'patient-registration',
            label: 'Registro',
            icon: 'user-plus',
        },
        {
            moduleName: 'digital-queue',
            label: 'Turnero',
            icon: 'ticket',
        },
        {
            moduleName: 'appointment-organizer',
            label: 'Citas',
            icon: 'calendar-days',
        },
        {
            moduleName: 'waiting-room',
            label: 'Espera',
            icon: 'clock',
        },
        {
            moduleName: 'emergency-care',
            label: 'Emergencias',
            icon: 'siren',
        },
        {
            moduleName: 'patient-tracking',
            label: 'Seguimiento',
            icon: 'activity',
        },
        {
            moduleName: 'general-search',
            label: 'Buscar',
            icon: 'search',
        },
    ],
    administrador: [
        {
            moduleName: 'health-centers',
            label: 'Centros',
            icon: 'building-2',
        },
        {
            moduleName: 'doctors',
            label: 'Doctores',
            icon: 'stethoscope',
        },
        {
            moduleName: 'system-parameters',
            label: 'Parámetros',
            icon: 'sliders-horizontal',
        },
        {
            moduleName: 'nurses',
            label: 'Enfermería',
            icon: 'heart-pulse',
        },
        {
            moduleName: 'assistance-staff',
            label: 'Asistencial',
            icon: 'users',
        },
        {
            moduleName: 'appointment-organizer',
            label: 'Agenda',
            icon: 'calendar-days',
        },
        {
            moduleName: 'audit-logs',
            label: 'Auditoría',
            icon: 'file-text',
        },
    ],
    superusuario: [
        {
            moduleName: 'users',
            label: 'Usuarios',
            icon: 'users',
        },
        {
            moduleName: 'roles',
            label: 'Roles',
            icon: 'shield-check',
        },
        {
            moduleName: 'modules',
            label: 'Módulos',
            icon: 'blocks',
        },
        {
            moduleName: 'permissions',
            label: 'Permisos',
            icon: 'shield-check',
        },
        {
            moduleName: 'system-parameters',
            label: 'Parámetros',
            icon: 'sliders-horizontal',
        },
        {
            moduleName: 'health-centers',
            label: 'Centros',
            icon: 'building-2',
        },
        {
            moduleName: 'audit-logs',
            label: 'Auditoría',
            icon: 'file-text',
        },
    ],
};

function shortenLabel(raw: string): string {
    const cleaned = raw.trim();
    if (cleaned === '') {
        return 'Módulo';
    }

    const firstWord = cleaned.split(/\s+/)[0] ?? cleaned;
    const candidate = cleaned.length <= 12 ? cleaned : firstWord;

    return candidate.length > 12 ? `${candidate.slice(0, 11)}…` : candidate;
}

function normalizePath(url: string): string {
    const withoutQuery = (url.split('?')[0] ?? '').split('#')[0] ?? '';
    const trimmed = withoutQuery.replace(/\/+$/, '');

    return trimmed === '' ? '/' : trimmed;
}

export type ResolveMobileBottomNavOptions = {
    roleSlug: string;
    accessibleModules?: string[];
    hiddenItems?: string[];
    moduleDisplayNames?: Record<string, string>;
};

export function resolveMobileBottomNavItems({
    roleSlug,
    accessibleModules = [],
    hiddenItems = [],
    moduleDisplayNames = {},
}: ResolveMobileBottomNavOptions): MobileBottomNavItem[] {
    const normalizedRole = roleSlug.trim().toLowerCase() || 'superusuario';
    const homeHref = roleHomePath(normalizedRole);

    const items: MobileBottomNavItem[] = [
        {
            key: 'home',
            label: 'Inicio',
            href: homeHref,
            icon: 'home',
            moduleName: null,
        },
    ];

    const accessibleSet = new Set(
        accessibleModules.map((mod) => mod.trim()).filter(Boolean),
    );
    const hiddenSet = new Set(
        hiddenItems.map((entry) => entry.trim()).filter(Boolean),
    );
    const addedModules = new Set<string>();

    const isEligible = (mod: string): boolean =>
        accessibleSet.has(mod) &&
        !hiddenSet.has(`item:${mod}`) &&
        !addedModules.has(mod);

    const prioritySeeds = ROLE_PRIORITY_SHORTCUTS[normalizedRole] ?? [];

    for (const seed of prioritySeeds) {
        if (items.length - 1 >= MAX_MODULE_SHORTCUTS) {
            break;
        }

        if (!isEligible(seed.moduleName)) {
            continue;
        }

        addedModules.add(seed.moduleName);
        items.push({
            key: seed.moduleName,
            label: seed.label,
            href: roleModulePath(normalizedRole, seed.moduleName),
            icon: seed.icon,
            moduleName: seed.moduleName,
        });
    }

    if (items.length - 1 < MAX_MODULE_SHORTCUTS) {
        for (const rawMod of accessibleModules) {
            if (items.length - 1 >= MAX_MODULE_SHORTCUTS) {
                break;
            }

            const mod = rawMod.trim();
            if (
                mod === '' ||
                mod.endsWith('-dashboard') ||
                IGNORED_FALLBACK_MODULES.has(mod) ||
                !isEligible(mod)
            ) {
                continue;
            }

            const meta = MODULE_META[mod];
            addedModules.add(mod);
            items.push({
                key: mod,
                label:
                    meta?.label ??
                    shortenLabel(moduleDisplayNames[mod] ?? mod.replace(/-/g, ' ')),
                href: roleModulePath(normalizedRole, mod),
                icon: meta?.icon ?? 'layout-grid',
                moduleName: mod,
            });
        }
    }

    return items;
}

export function isMobileBottomNavItemActive(
    item: MobileBottomNavItem,
    currentUrl: string,
    roleSlug: string,
): boolean {
    const cleanPath = normalizePath(currentUrl);
    const normalizedRole = roleSlug.trim().toLowerCase() || 'superusuario';
    const homeHref = normalizePath(roleHomePath(normalizedRole));

    if (item.key === 'home' || item.moduleName === null) {
        const dashboardSlug = ROLE_DASHBOARD_SLUGS[normalizedRole];
        const explicitDashboardPath = dashboardSlug
            ? normalizePath(roleModulePath(normalizedRole, dashboardSlug))
            : null;

        return (
            cleanPath === homeHref ||
            cleanPath === '/dashboard' ||
            (explicitDashboardPath !== null &&
                cleanPath === explicitDashboardPath)
        );
    }

    const itemHref = normalizePath(item.href);

    return cleanPath === itemHref || cleanPath.startsWith(`${itemHref}/`);
}
