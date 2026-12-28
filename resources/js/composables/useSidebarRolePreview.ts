import { usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { extractRoleFromPath } from '@/composables/useRoleRouting';
import type { SidebarRolePreview } from '@/types';

type PreviewPageProps = {
    auth?: {
        isSuperuser?: boolean;
        routeRoleSlug?: string | null;
        isPreviewingRoleRoute?: boolean;
        user?: {
            id?: number;
        } | null;
    };
    sidebarRolePreviews?: SidebarRolePreview[];
};

const STORAGE_PREFIX = 'clinic:sidebar-role-preview:';
const selectedPreviewSlug = ref<string | null>(null);
let hydratedForUserId: number | null = null;

function storageKey(userId: number): string {
    return `${STORAGE_PREFIX}${userId}`;
}

function readStoredSlug(userId: number): string | null {
    if (typeof window === 'undefined') {
        return null;
    }

    try {
        const value = window.sessionStorage.getItem(storageKey(userId));

        return value && value.trim() !== '' ? value.trim() : null;
    } catch {
        return null;
    }
}

function writeStoredSlug(userId: number, slug: string | null): void {
    if (typeof window === 'undefined') {
        return;
    }

    try {
        if (slug === null) {
            window.sessionStorage.removeItem(storageKey(userId));
        } else {
            window.sessionStorage.setItem(storageKey(userId), slug);
        }
    } catch {
        // Ignore storage errors (private mode / quota restrictions)
    }
}

export function clearSidebarRolePreviewStorage(userId?: number | null): void {
    selectedPreviewSlug.value = null;
    hydratedForUserId = null;

    if (typeof window === 'undefined') {
        return;
    }

    try {
        if (typeof userId === 'number') {
            window.sessionStorage.removeItem(storageKey(userId));

            return;
        }

        const keysToRemove: string[] = [];

        for (let index = 0; index < window.sessionStorage.length; index += 1) {
            const key = window.sessionStorage.key(index);

            if (key && key.startsWith(STORAGE_PREFIX)) {
                keysToRemove.push(key);
            }
        }

        for (const key of keysToRemove) {
            window.sessionStorage.removeItem(key);
        }
    } catch {
        // Ignore storage errors (private mode / quota restrictions)
    }
}

export function useSidebarRolePreview() {
    const page = usePage<PreviewPageProps>();

    const isSuperuser = computed<boolean>(() =>
        Boolean(page.props.auth?.isSuperuser),
    );

    const userId = computed<number | null>(() => {
        const id = page.props.auth?.user?.id;

        return typeof id === 'number' ? id : null;
    });

    const roleMenuPreviews = computed<SidebarRolePreview[]>(() =>
        isSuperuser.value ? (page.props.sidebarRolePreviews ?? []) : [],
    );

    watch(
        [
            isSuperuser,
            userId,
            roleMenuPreviews,
            () => page.url,
            () => page.props.auth?.routeRoleSlug,
            () => page.props.auth?.isPreviewingRoleRoute,
        ],
        ([
            superuser,
            currentUserId,
            previews,
            currentUrl,
            routeRoleSlug,
            isPreviewingRoute,
        ]) => {
            if (!superuser || currentUserId === null) {
                selectedPreviewSlug.value = null;
                hydratedForUserId = null;

                return;
            }

            const urlRoleSlug =
                extractRoleFromPath(currentUrl) ??
                (isPreviewingRoute && routeRoleSlug
                    ? routeRoleSlug.trim().toLowerCase()
                    : null);

            if (
                urlRoleSlug !== null &&
                urlRoleSlug !== 'superusuario' &&
                previews.some((role) => role.slug === urlRoleSlug)
            ) {
                selectedPreviewSlug.value = urlRoleSlug;
                hydratedForUserId = currentUserId;
                writeStoredSlug(currentUserId, urlRoleSlug);

                return;
            }

            if (urlRoleSlug === 'superusuario') {
                selectedPreviewSlug.value = null;
                hydratedForUserId = currentUserId;
                writeStoredSlug(currentUserId, null);

                return;
            }

            if (hydratedForUserId !== currentUserId) {
                selectedPreviewSlug.value = readStoredSlug(currentUserId);
                hydratedForUserId = currentUserId;
            }

            if (
                selectedPreviewSlug.value !== null &&
                !previews.some((role) => role.slug === selectedPreviewSlug.value)
            ) {
                selectedPreviewSlug.value = null;
                writeStoredSlug(currentUserId, null);
            }
        },
        { immediate: true },
    );

    const activePreviewRole = computed<SidebarRolePreview | null>(() => {
        if (!isSuperuser.value || selectedPreviewSlug.value === null) {
            return null;
        }

        return (
            roleMenuPreviews.value.find(
                (role) => role.slug === selectedPreviewSlug.value,
            ) ?? null
        );
    });

    const isPreviewingRole = computed<boolean>(() =>
        Boolean(activePreviewRole.value),
    );

    function selectPreviewRole(slug: string | null): void {
        if (!isSuperuser.value || userId.value === null) {
            return;
        }

        if (slug === null) {
            selectedPreviewSlug.value = null;
            writeStoredSlug(userId.value, null);

            return;
        }

        if (roleMenuPreviews.value.some((role) => role.slug === slug)) {
            selectedPreviewSlug.value = slug;
            writeStoredSlug(userId.value, slug);
        }
    }

    function clearPreviewRole(): void {
        selectPreviewRole(null);
    }

    return {
        isSuperuser,
        roleMenuPreviews,
        activePreviewRole,
        isPreviewingRole,
        selectPreviewRole,
        clearPreviewRole,
    };
}
