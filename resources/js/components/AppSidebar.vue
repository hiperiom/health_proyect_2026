<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import NavFooter from '@/components/NavFooter.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import SidebarRolePreviewSwitcher from '@/components/SidebarRolePreviewSwitcher.vue';
import ThemeCustomizerSheet from '@/components/ThemeCustomizerSheet.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useSidebarRolePreview } from '@/composables/useSidebarRolePreview';
import {
    type AssistanceNavCounts,
    resolveSidebarGroups,
} from '@/config/sidebarMenus';
import {
    collectNavGroupVisibilityKeys,
    filterVisibleNavGroups,
    toggleChildVisibility,
    toggleItemVisibility,
} from '@/lib/sidebarVisibility';
import { dashboard } from '@/routes';
import { update as updateSidebarVisibility } from '@/routes/sidebar-visibility';
import type { NavGroup, NavItem, RoleModel } from '@/types';

type AuthUser = {
    id: number;
    name: string;
    email: string;
    role: string | null;
    roleName: string | null;
    permissions: string[];
};

type Auth = {
    user: AuthUser | null;
    roles: RoleModel[];
    activeRole: {
        id: number | null;
        name: string | null;
        slug: string | null;
    } | null;
    hasMultipleRoles: boolean;
    isSuperuser: boolean;
    homeUrl?: string;
    accessibleModules: string[];
    moduleDisplayNames: Record<string, string>;
};

type PageProps = {
    auth: Auth;
    sidebarHiddenItems?: string[];
    patientNavCounts?: {
        relativesCount?: number;
        documentsCount?: number;
        activeHomeCareCount?: number;
    } | null;
    assistanceNavCounts?: Partial<AssistanceNavCounts> | null;
    stageCounts?: Partial<AssistanceNavCounts> | null;
    selectedDate?: string | null;
};

const page = usePage<PageProps>();

const dashboardUrl = computed(() => dashboard().url);

const accessibleModules = computed<string[]>(
    () => page.props.auth.accessibleModules ?? [],
);

const isSuperuser = computed(() => page.props.auth.isSuperuser ?? false);

const activeRoleSlug = computed(
    () =>
        page.props.auth.activeRole?.slug ?? page.props.auth.user?.role ?? null,
);

const isPatientRole = computed(
    () => !isSuperuser.value && activeRoleSlug.value === 'paciente',
);

const homeUrl = computed(
    () =>
        page.props.auth.homeUrl ??
        (isPatientRole.value ? '/patient-dashboard' : dashboardUrl.value),
);

const moduleDisplayNames = computed<Record<string, string>>(
    () => page.props.auth.moduleDisplayNames ?? {},
);

const visibleModules = computed<string[]>(() => {
    const seen = new Set<string>();

    for (const name of accessibleModules.value) {
        if (name) {
            seen.add(name);
        }
    }

    return Array.from(seen);
});

const patientNavCounts = computed(() => ({
    relativesCount: page.props.patientNavCounts?.relativesCount ?? 0,
    documentsCount: page.props.patientNavCounts?.documentsCount ?? 0,
    activeHomeCareCount: page.props.patientNavCounts?.activeHomeCareCount ?? 0,
}));

const assistanceNavCounts = computed<AssistanceNavCounts>(() => {
    const source = page.props.stageCounts ?? page.props.assistanceNavCounts;

    return {
        pending_confirmation: source?.pending_confirmation ?? 0,
        to_check: source?.to_check ?? 0,
        preconsultation: source?.preconsultation ?? 0,
        cancelled: source?.cancelled ?? 0,
        rescheduled: source?.rescheduled ?? 0,
        in_consultation: source?.in_consultation ?? 0,
        completed: source?.completed ?? 0,
    };
});

const assistanceSelectedDate = computed<string | null>(() => {
    const url = (page.url as string | undefined) ?? '';
    const queryIndex = url.indexOf('?');

    if (queryIndex >= 0) {
        const params = new URLSearchParams(url.slice(queryIndex + 1));
        const queryDate = params.get('date');

        if (queryDate && /^\d{4}-\d{2}-\d{2}$/.test(queryDate)) {
            return queryDate;
        }
    }

    const propDate = page.props.selectedDate;

    return typeof propDate === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(propDate)
        ? propDate
        : null;
});

const {
    roleMenuPreviews,
    activePreviewRole,
    isPreviewingRole,
    selectPreviewRole,
} = useSidebarRolePreview();

const navGroups = computed<NavGroup[]>(() => {
    if (activePreviewRole.value) {
        return resolveSidebarGroups({
            roleSlug: activePreviewRole.value.slug,
            isSuperuser: false,
            homeUrl: activePreviewRole.value.homeUrl,
            dashboardUrl: dashboardUrl.value,
            visibleModules: activePreviewRole.value.accessibleModules,
            moduleDisplayNames: moduleDisplayNames.value,
            patientNavCounts: patientNavCounts.value,
            assistanceNavCounts: assistanceNavCounts.value,
            assistanceSelectedDate: assistanceSelectedDate.value,
        });
    }

    return resolveSidebarGroups({
        roleSlug: activeRoleSlug.value,
        isSuperuser: isSuperuser.value,
        homeUrl: homeUrl.value,
        dashboardUrl: dashboardUrl.value,
        visibleModules: visibleModules.value,
        moduleDisplayNames: moduleDisplayNames.value,
        patientNavCounts: patientNavCounts.value,
        assistanceNavCounts: assistanceNavCounts.value,
        assistanceSelectedDate: assistanceSelectedDate.value,
    });
});

const isEditingVisibility = ref(false);
const isSavingVisibility = ref(false);
const localHiddenKeys = ref<string[]>([
    ...(page.props.sidebarHiddenItems ?? []),
]);
let persistTimer: ReturnType<typeof setTimeout> | null = null;
let hasPendingPersist = false;

watch(
    () => page.props.sidebarHiddenItems,
    (next) => {
        if (!isSavingVisibility.value && !hasPendingPersist) {
            localHiddenKeys.value = [...(next ?? [])];
        }
    },
);

function flushPersistHiddenKeys(keysToSave = localHiddenKeys.value): void {
    if (persistTimer) {
        clearTimeout(persistTimer);
        persistTimer = null;
    }

    hasPendingPersist = false;

    if (!isSuperuser.value) {
        return;
    }

    router.patch(
        updateSidebarVisibility().url,
        { hidden_items: keysToSave },
        {
            preserveScroll: true,
            preserveState: true,
            only: ['sidebarHiddenItems'],
            onStart: () => {
                isSavingVisibility.value = true;
            },
            onError: () => {
                localHiddenKeys.value = [
                    ...(page.props.sidebarHiddenItems ?? []),
                ];
            },
            onFinish: () => {
                isSavingVisibility.value = false;
            },
        },
    );
}

function schedulePersistHiddenKeys(nextKeys: string[]): void {
    if (persistTimer) {
        clearTimeout(persistTimer);
    }

    hasPendingPersist = true;
    persistTimer = setTimeout(() => {
        flushPersistHiddenKeys(nextKeys);
    }, 220);
}

onBeforeUnmount(() => {
    if (persistTimer) {
        clearTimeout(persistTimer);
        persistTimer = null;
    }
});

function handleToggleEditVisibility(): void {
    if (!isSuperuser.value) {
        return;
    }

    if (isEditingVisibility.value) {
        isEditingVisibility.value = false;

        if (hasPendingPersist) {
            flushPersistHiddenKeys(localHiddenKeys.value);
        }

        return;
    }

    isEditingVisibility.value = true;
}

function handleToggleItemVisibility(item: NavItem): void {
    const next = toggleItemVisibility(item, localHiddenKeys.value);
    localHiddenKeys.value = next;
    schedulePersistHiddenKeys(next);
}

function handleToggleChildVisibility(parent: NavItem, child: NavItem): void {
    const next = toggleChildVisibility(parent, child, localHiddenKeys.value);
    localHiddenKeys.value = next;
    schedulePersistHiddenKeys(next);
}

const currentMenuHiddenCount = computed<number>(() => {
    const menuKeys = new Set(collectNavGroupVisibilityKeys(navGroups.value));

    return localHiddenKeys.value.filter((key) => menuKeys.has(key)).length;
});

function handleShowAllVisibility(): void {
    if (isPreviewingRole.value) {
        const menuKeys = new Set(
            collectNavGroupVisibilityKeys(navGroups.value),
        );
        const next = localHiddenKeys.value.filter((key) => !menuKeys.has(key));
        localHiddenKeys.value = next;
        flushPersistHiddenKeys(next);

        return;
    }

    localHiddenKeys.value = [];
    flushPersistHiddenKeys([]);
}

const displayedNavGroups = computed<NavGroup[]>(() =>
    filterVisibleNavGroups(
        navGroups.value,
        localHiddenKeys.value,
        isEditingVisibility.value,
    ),
);

const footerNavItems: NavItem[] = [];
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton
                        size="lg"
                        as-child
                        class="clinic-sidebar-brand-btn"
                    >
                        <Link :href="homeUrl">
                            <AppLogo variant="sidebar" :collapsible="true" />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
            <SidebarRolePreviewSwitcher
                v-if="isSuperuser && roleMenuPreviews.length > 0"
                :roles="roleMenuPreviews"
                :active-role="activePreviewRole"
                @select="selectPreviewRole"
            />
        </SidebarHeader>

        <SidebarContent>
            <NavMain
                :groups="displayedNavGroups"
                :can-edit-visibility="isSuperuser"
                :is-editing-visibility="isEditingVisibility"
                :hidden-keys="localHiddenKeys"
                :hidden-count="currentMenuHiddenCount"
                :is-saving-visibility="isSavingVisibility"
                @toggle-edit-visibility="handleToggleEditVisibility"
                @toggle-item-visibility="handleToggleItemVisibility"
                @toggle-child-visibility="handleToggleChildVisibility"
                @show-all-visibility="handleShowAllVisibility"
            />
        </SidebarContent>

        <SidebarFooter>
            <NavFooter
                v-if="footerNavItems.length > 0"
                :items="footerNavItems"
            />
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <ThemeCustomizerSheet v-if="isSuperuser" />
    <slot />
</template>
