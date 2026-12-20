<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { Check, ChevronRight, SlidersHorizontal } from '@lucide/vue';
import { computed } from 'vue';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarMenuSub,
    SidebarMenuSubButton,
    SidebarMenuSubItem,
} from '@/components/ui/sidebar';
import {
    Tooltip,
    TooltipContent,
    TooltipProvider,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { getGroupVisibilityState } from '@/lib/sidebarVisibility';
import type { NavItem } from '@/types';

const props = withDefaults(
    defineProps<{
        items: NavItem[];
        canEditVisibility?: boolean;
        isEditingVisibility?: boolean;
        hiddenKeys?: string[];
        isSavingVisibility?: boolean;
    }>(),
    {
        canEditVisibility: false,
        isEditingVisibility: false,
        hiddenKeys: () => [],
        isSavingVisibility: false,
    },
);

const emit = defineEmits<{
    (e: 'toggle-edit-visibility'): void;
    (e: 'toggle-item-visibility', item: NavItem): void;
    (e: 'toggle-child-visibility', parent: NavItem, child: NavItem): void;
    (e: 'show-all-visibility'): void;
}>();

const page = usePage();

/**
 * Current request URL (e.g. "/users" or "/users?page=2").
 * Inertia always provides this; falling back to window.location covers
 * the rare SSR/hard-load edge case.
 */
const currentUrl = computed<string>(() => {
    const url = (page.url as string | undefined) ?? '';

    if (url) {
        return url;
    }

    return typeof window !== 'undefined' ? window.location.pathname + window.location.search : '';
});

/**
 * Normalise an href for comparison:
 *   - treat null/undefined as inactive
 *   - strip the query string and trailing slash
 *   - prepend "/" when the href is relative (e.g. "users" → "/users")
 */
const normalizeHref = (href?: string | null): string => {
    if (!href) {
        return '';
    }

    let path = href.split('?')[0] ?? '';

    if (path !== '/' && path.endsWith('/')) {
        path = path.slice(0, -1);
    }

    if (!path.startsWith('/')) {
        path = '/' + path;
    }

    return path;
};

const currentPath = computed<string>(() => {
    const url = currentUrl.value;
    const path = url.split('?')[0] ?? '';

    if (path !== '/' && path.endsWith('/')) {
        return path.slice(0, -1);
    }

    return path;
});

/**
 * Exact match: a top-level item is active when its href equals the
 * current path. For "Dashboard"-style root items we compare against "/".
 */
const isItemActive = (item: NavItem): boolean => {
    const href = normalizeHref(item.href);

    if (!href) {
        return false;
    }

    return currentPath.value === href;
};

/**
 * Sub-items inherit activeness from their parent — if any of the
 * children is active the group should also be highlighted.
 */
const isSubItemActive = (subHref?: string | null): boolean => {
    const href = normalizeHref(subHref);

    if (!href) {
        return false;
    }

    if (currentPath.value === href) {
        return true;
    }

    return href !== '/dashboard' && currentPath.value.startsWith(`${href}/`);
};

const hasActiveSubItem = (item: NavItem): boolean => {
    if (!item.items || item.items.length === 0) {
        return false;
    }

    return item.items.some((sub) => isSubItemActive(sub.href));
};

const isParentActive = (item: NavItem): boolean =>
    isItemActive(item) || hasActiveSubItem(item);

const handleUnavailableClick = (): void => {
    if (typeof window !== 'undefined') {
        window.alert('No disponible');
    }
};

const hiddenCount = computed(() => props.hiddenKeys.length);

const isKeyHidden = (key?: string): boolean => {
    if (!key) {
        return false;
    }

    return props.hiddenKeys.includes(key);
};

const isGroupChecked = (item: NavItem): boolean =>
    getGroupVisibilityState(item, props.hiddenKeys) === 'checked';

const isGroupUnchecked = (item: NavItem): boolean =>
    getGroupVisibilityState(item, props.hiddenKeys) === 'unchecked';

const isGroupIndeterminate = (item: NavItem): boolean =>
    getGroupVisibilityState(item, props.hiddenKeys) === 'indeterminate';
</script>

<template>
    <SidebarGroup>
        <div class="clinic-sidebar-group-header">
            <SidebarGroupLabel>Plataforma</SidebarGroupLabel>

            <TooltipProvider v-if="canEditVisibility" :delay-duration="150">
                <Tooltip>
                    <TooltipTrigger as-child>
                        <button
                            id="sidebar-visibility-toggle-btn"
                            type="button"
                            class="clinic-sidebar-vis-btn group-data-[collapsible=icon]:hidden"
                            :class="{ 'is-editing': isEditingVisibility }"
                            :aria-pressed="isEditingVisibility"
                            :aria-label="
                                isEditingVisibility
                                    ? 'Finalizar edición del menú'
                                    : 'Configurar visibilidad del menú'
                            "
                            :disabled="isSavingVisibility"
                            @click="emit('toggle-edit-visibility')"
                        >
                            <Check
                                v-if="isEditingVisibility"
                                :size="13"
                                aria-hidden="true"
                            />
                            <SlidersHorizontal
                                v-else
                                :size="13"
                                aria-hidden="true"
                            />
                            <span v-if="isEditingVisibility">Listo</span>
                            <span
                                v-else-if="hiddenCount > 0"
                                class="clinic-sidebar-vis-count"
                            >
                                {{ hiddenCount }}
                            </span>
                        </button>
                    </TooltipTrigger>
                    <TooltipContent side="right">
                        {{
                            isEditingVisibility
                                ? 'Finalizar edición del menú'
                                : 'Configurar visibilidad del menú'
                        }}
                    </TooltipContent>
                </Tooltip>
            </TooltipProvider>
        </div>

        <div
            v-if="isEditingVisibility"
            id="sidebar-visibility-banner"
            class="clinic-sidebar-vis-banner group-data-[collapsible=icon]:hidden"
        >
            <span>Marca qué opciones mostrar</span>
            <button
                v-if="hiddenCount > 0"
                type="button"
                class="clinic-sidebar-vis-reset"
                :disabled="isSavingVisibility"
                @click="emit('show-all-visibility')"
            >
                Mostrar todo
            </button>
        </div>

        <SidebarMenu>
            <template
                v-for="item in items"
                :key="item.visibilityKey ?? item.title"
            >
                <!-- Si el elemento tiene subítems (incluso vacío si es grupo padre), renderizamos un Collapsible -->
                <Collapsible
                    v-if="Array.isArray(item.items)"
                    as-child
                    :default-open="hasActiveSubItem(item)"
                    class="group/collapsible"
                >
                    <SidebarMenuItem>
                        <div
                            class="clinic-sidebar-vis-row"
                            :class="{
                                'is-hidden-preview':
                                    isEditingVisibility &&
                                    isGroupUnchecked(item),
                            }"
                        >
                            <input
                                v-if="isEditingVisibility"
                                type="checkbox"
                                class="form-check-input clinic-sidebar-vis-check"
                                :checked="isGroupChecked(item)"
                                :indeterminate.prop="isGroupIndeterminate(item)"
                                :disabled="isSavingVisibility"
                                :aria-label="`Mostrar sección ${item.title}`"
                                @click.stop
                                @change="emit('toggle-item-visibility', item)"
                            />
                            <CollapsibleTrigger as-child>
                                <SidebarMenuButton
                                    :tooltip="item.title"
                                    :is-active="isParentActive(item)"
                                >
                                    <component :is="item.icon" v-if="item.icon" />
                                    <span :title="item.title">{{
                                        item.title
                                    }}</span>
                                    <ChevronRight
                                        class="clinic-sidebar-collapsed-hide ml-auto transition-transform duration-200 group-data-[state=open]/collapsible:rotate-90"
                                    />
                                </SidebarMenuButton>
                            </CollapsibleTrigger>
                        </div>
                        <CollapsibleContent>
                            <SidebarMenuSub>
                                <SidebarMenuSubItem
                                    v-for="subItem in item.items"
                                    :key="subItem.visibilityKey ?? subItem.title"
                                >
                                    <div
                                        class="clinic-sidebar-vis-row"
                                        :class="{
                                            'is-hidden-preview':
                                                isEditingVisibility &&
                                                isKeyHidden(
                                                    subItem.visibilityKey,
                                                ),
                                        }"
                                    >
                                        <input
                                            v-if="isEditingVisibility"
                                            type="checkbox"
                                            class="form-check-input clinic-sidebar-vis-check"
                                            :checked="
                                                !isKeyHidden(
                                                    subItem.visibilityKey,
                                                )
                                            "
                                            :disabled="isSavingVisibility"
                                            :aria-label="`Mostrar ${subItem.title}`"
                                            @click.stop
                                            @change="
                                                emit(
                                                    'toggle-child-visibility',
                                                    item,
                                                    subItem,
                                                )
                                            "
                                        />
                                        <SidebarMenuSubButton
                                            v-if="
                                                subItem.unavailable ||
                                                !subItem.href
                                            "
                                            as-child
                                            :is-active="false"
                                        >
                                            <button
                                                type="button"
                                                class="w-full cursor-pointer text-left text-muted-foreground hover:text-foreground"
                                                @click="handleUnavailableClick"
                                            >
                                                <component
                                                    :is="subItem.icon"
                                                    v-if="subItem.icon"
                                                    class="opacity-70"
                                                />
                                                <span :title="subItem.title">{{
                                                    subItem.title
                                                }}</span>
                                            </button>
                                        </SidebarMenuSubButton>
                                        <SidebarMenuSubButton
                                            v-else
                                            as-child
                                            :is-active="
                                                isSubItemActive(subItem.href)
                                            "
                                        >
                                            <Link :href="subItem.href">
                                                <component
                                                    :is="subItem.icon"
                                                    v-if="subItem.icon"
                                                />
                                                <span :title="subItem.title">{{
                                                    subItem.title
                                                }}</span>
                                            </Link>
                                        </SidebarMenuSubButton>
                                    </div>
                                </SidebarMenuSubItem>
                                <SidebarMenuSubItem v-if="item.items.length === 0">
                                    <span
                                        class="block px-2 py-1.5 text-xs text-muted-foreground"
                                    >
                                        Sin módulos aún
                                    </span>
                                </SidebarMenuSubItem>
                            </SidebarMenuSub>
                        </CollapsibleContent>
                    </SidebarMenuItem>
                </Collapsible>

                <!-- Si es un elemento sencillo de nivel superior -->
                <SidebarMenuItem v-else>
                    <div
                        class="clinic-sidebar-vis-row"
                        :class="{
                            'is-hidden-preview':
                                isEditingVisibility &&
                                isKeyHidden(item.visibilityKey),
                        }"
                    >
                        <input
                            v-if="isEditingVisibility"
                            type="checkbox"
                            class="form-check-input clinic-sidebar-vis-check"
                            :checked="!isKeyHidden(item.visibilityKey)"
                            :disabled="isSavingVisibility"
                            :aria-label="`Mostrar ${item.title}`"
                            @click.stop
                            @change="emit('toggle-item-visibility', item)"
                        />
                        <SidebarMenuButton
                            as-child
                            :tooltip="item.title"
                            :is-active="isItemActive(item)"
                        >
                            <Link :href="item.href!">
                                <component :is="item.icon" v-if="item.icon" />
                                <span :title="item.title">{{
                                    item.title
                                }}</span>
                            </Link>
                        </SidebarMenuButton>
                    </div>
                </SidebarMenuItem>
            </template>
        </SidebarMenu>
    </SidebarGroup>
</template>
