import { router, usePage } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import { setUrlDefaults } from '@/wayfinder';

export type RoleRoutingAuth = {
    routeRoleSlug?: string | null;
    isPreviewingRoleRoute?: boolean;
    activeRole?: {
        slug?: string | null;
    } | null;
    user?: {
        role?: string | null;
    } | null;
};

const ROLE_PATH_PATTERN = /^\/dashboard\/([a-z0-9\-_]+)(?:\/|\?|$)/i;

export function extractRoleFromPath(url?: string | null): string | null {
    if (!url || typeof url !== 'string') {
        return null;
    }

    const match = ROLE_PATH_PATTERN.exec(url);

    return match?.[1] ? match[1].toLowerCase() : null;
}

export function resolveActiveRouteRoleSlug(
    auth?: RoleRoutingAuth | null,
    currentUrl?: string | null,
): string {
    const urlRole = extractRoleFromPath(currentUrl);
    if (urlRole) {
        return urlRole;
    }

    const routeRole = auth?.routeRoleSlug?.trim().toLowerCase();
    if (routeRole) {
        return routeRole;
    }

    const activeRole = auth?.activeRole?.slug?.trim().toLowerCase();
    if (activeRole) {
        return activeRole;
    }

    const userRole = auth?.user?.role?.trim().toLowerCase();
    if (userRole) {
        return userRole;
    }

    return 'superusuario';
}

export function roleHomePath(roleSlug: string): string {
    const slug = roleSlug.trim().toLowerCase() || 'superusuario';

    return `/dashboard/${slug}`;
}

export function roleModulePath(roleSlug: string, modulePath: string): string {
    const slug = roleSlug.trim().toLowerCase() || 'superusuario';
    const cleanPath = modulePath.trim().replace(/^\/+/, '');

    if (cleanPath === '') {
        return `/dashboard/${slug}`;
    }

    if (cleanPath.startsWith('dashboard/')) {
        return `/${cleanPath}`;
    }

    return `/dashboard/${slug}/${cleanPath}`;
}

let currentRoleDefault = 'superusuario';

export function syncWayfinderRoleDefault(roleSlug: string): void {
    const normalized = roleSlug.trim().toLowerCase() || 'superusuario';
    currentRoleDefault = normalized;
    setUrlDefaults(() => ({ role: currentRoleDefault }));
}

let bootstrapped = false;

export function bootstrapRoleUrlDefaults(): void {
    if (bootstrapped) {
        return;
    }

    bootstrapped = true;

    const page = usePage<{ auth?: RoleRoutingAuth }>();

    const updateFromPage = (urlOverride?: string): void => {
        const slug = resolveActiveRouteRoleSlug(
            page.props?.auth,
            urlOverride ??
                (typeof window !== 'undefined'
                    ? window.location.pathname
                    : page.url),
        );

        syncWayfinderRoleDefault(slug);
    };

    updateFromPage();

    watch(
        () => [
            page.url,
            page.props?.auth?.routeRoleSlug,
            page.props?.auth?.activeRole?.slug,
        ],
        () => updateFromPage(),
    );

    if (typeof window !== 'undefined') {
        router.on('navigate', (event) => {
            updateFromPage(event.detail.page.url);
        });
    }
}

export function useRoleRouting() {
    const page = usePage<{ auth?: RoleRoutingAuth }>();

    const roleSlug = computed<string>(() =>
        resolveActiveRouteRoleSlug(page.props?.auth, page.url),
    );

    const homeUrl = computed<string>(() => roleHomePath(roleSlug.value));

    function moduleUrl(modulePath: string): string {
        return roleModulePath(roleSlug.value, modulePath);
    }

    return {
        roleSlug,
        homeUrl,
        moduleUrl,
    };
}
