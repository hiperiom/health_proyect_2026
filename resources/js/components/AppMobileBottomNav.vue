<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    Activity,
    Blocks,
    Building2,
    CalendarDays,
    ClipboardList,
    Clock,
    FileText,
    HeartPulse,
    Home,
    LayoutGrid,
    Menu,
    Search,
    ShieldCheck,
    Siren,
    SlidersHorizontal,
    Stethoscope,
    Ticket,
    UserPlus,
    Users,
    Video,
} from '@lucide/vue';
import type { Component } from 'vue';
import { computed } from 'vue';
import { useSidebar } from '@/components/ui/sidebar/utils';
import { useRoleRouting } from '@/composables/useRoleRouting';
import { useSidebarRolePreview } from '@/composables/useSidebarRolePreview';
import {
    isMobileBottomNavItemActive,
    resolveMobileBottomNavItems,
} from '@/config/mobileBottomNav';
import type {
    MobileBottomNavIconKey,
    MobileBottomNavItem,
} from '@/config/mobileBottomNav';

type MobileBottomNavPageProps = {
    auth?: {
        accessibleModules?: string[];
        moduleDisplayNames?: Record<string, string>;
    };
    sidebarHiddenItems?: string[];
};

const ICON_MAP: Record<MobileBottomNavIconKey, Component> = {
    home: Home,
    stethoscope: Stethoscope,
    'clipboard-list': ClipboardList,
    'calendar-days': CalendarDays,
    activity: Activity,
    'heart-pulse': HeartPulse,
    siren: Siren,
    'user-plus': UserPlus,
    ticket: Ticket,
    'building-2': Building2,
    'sliders-horizontal': SlidersHorizontal,
    users: Users,
    'shield-check': ShieldCheck,
    blocks: Blocks,
    search: Search,
    'file-text': FileText,
    video: Video,
    clock: Clock,
    'layout-grid': LayoutGrid,
};

const page = usePage<MobileBottomNavPageProps>();
const sidebarContext = useSidebar(null);
const { roleSlug } = useRoleRouting();
const { isSuperuser, activePreviewRole } = useSidebarRolePreview();

const effectiveRoleSlug = computed<string>(() =>
    isSuperuser.value && activePreviewRole.value
        ? activePreviewRole.value.slug
        : roleSlug.value,
);

const effectiveAccessibleModules = computed<string[]>(() =>
    isSuperuser.value && activePreviewRole.value
        ? activePreviewRole.value.accessibleModules
        : (page.props.auth?.accessibleModules ?? []),
);

const items = computed<MobileBottomNavItem[]>(() =>
    resolveMobileBottomNavItems({
        roleSlug: effectiveRoleSlug.value,
        accessibleModules: effectiveAccessibleModules.value,
        hiddenItems: page.props.sidebarHiddenItems ?? [],
        moduleDisplayNames: page.props.auth?.moduleDisplayNames ?? {},
    }),
);

const navStyle = computed<Record<string, string>>(() => ({
    '--clinic-bottom-nav-cols': String(items.value.length + 1),
}));

function resolveIcon(key: MobileBottomNavIconKey): Component {
    return ICON_MAP[key] ?? LayoutGrid;
}

function isItemActive(item: MobileBottomNavItem): boolean {
    return isMobileBottomNavItemActive(
        item,
        page.url ?? '/',
        effectiveRoleSlug.value,
    );
}

function openMobileSidebar(): void {
    sidebarContext?.toggleSidebar();
}
</script>

<template>
    <nav
        class="clinic-mobile-bottom-nav clinic-glass-shell d-md-none"
        :style="navStyle"
        aria-label="Navegación rápida"
    >
        <Link
            v-for="item in items"
            :key="item.key"
            :href="item.href"
            class="clinic-bottom-nav-item"
            :class="{ 'is-active': isItemActive(item) }"
            :aria-current="isItemActive(item) ? 'page' : undefined"
        >
            <component :is="resolveIcon(item.icon)" :size="19" aria-hidden="true" />
            <span>{{ item.label }}</span>
        </Link>

        <button
            type="button"
            class="clinic-bottom-nav-item"
            aria-label="Abrir menú de navegación"
            @click="openMobileSidebar"
        >
            <Menu :size="19" aria-hidden="true" />
            <span>Menú</span>
        </button>
    </nav>
</template>
