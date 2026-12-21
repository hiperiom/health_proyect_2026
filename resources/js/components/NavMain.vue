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
import { usePatientDashboardState } from '@/composables/usePatientDashboard';
import { getGroupVisibilityState } from '@/lib/sidebarVisibility';
import type { NavGroup, NavItem } from '@/types';

const props = withDefaults(
    defineProps<{
        groups?: NavGroup[];
        items?: NavItem[];
        canEditVisibility?: boolean;
        isEditingVisibility?: boolean;
        hiddenKeys?: string[];
        hiddenCount?: number;
        isSavingVisibility?: boolean;
    }>(),
    {
        groups: undefined,
        items: () => [],
        canEditVisibility: false,
        isEditingVisibility: false,
        hiddenKeys: () => [],
        hiddenCount: undefined,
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
const { selectMobileHome } = usePatientDashboardState();

const normalizedGroups = computed<NavGroup[]>(() => {
    if (props.groups !== undefined) {
        return props.groups;
    }

    return [
        {
            id: 'platform',
            label: 'Plataforma',
            items: props.items,
        },
    ];
});

const visibilityHeaderGroupIndex = computed<number>(() => {
    const firstLabeled = normalizedGroups.value.findIndex((group) =>
        Boolean(group.label),
    );

    return firstLabeled >= 0 ? firstLabeled : 0;
});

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

const currentSearchParams = computed<URLSearchParams>(() => {
    const queryIndex = currentUrl.value.indexOf('?');

    if (queryIndex < 0) {
        return new URLSearchParams();
    }

    return new URLSearchParams(currentUrl.value.slice(queryIndex + 1));
});

/**
 * Active match for top-level items:
 *   - exact match against `item.href` (and query params when present)
 *   - optional exactQuery check so base links do not stay active when a filter param is set
 *   - optional prefix match only when `item.matchPrefixes` is explicitly set
 */
const isItemActive = (item: NavItem): boolean => {
    const href = normalizeHref(item.href);

    if (href && currentPath.value === href) {
        if (item.exactQuery && currentSearchParams.value.has('stage')) {
            return false;
        }

        const rawHref = item.href ?? '';
        const queryIndex = rawHref.indexOf('?');

        if (queryIndex >= 0) {
            const targetParams = new URLSearchParams(
                rawHref.slice(queryIndex + 1),
            );
            let allMatch = true;

            targetParams.forEach((value, key) => {
                if (currentSearchParams.value.get(key) !== value) {
                    allMatch = false;
                }
            });

            return allMatch;
        }

        return true;
    }

    if (item.matchPrefixes && item.matchPrefixes.length > 0) {
        return item.matchPrefixes.some((prefix) => {
            const normalizedPrefix = normalizeHref(prefix);

            return (
                normalizedPrefix !== '' &&
                (currentPath.value === normalizedPrefix ||
                    currentPath.value.startsWith(`${normalizedPrefix}/`))
            );
        });
    }

    return false;
};

const handleNavItemClick = (event: MouseEvent, item: NavItem): void => {
    if (
        item.id === 'patient-home-link-btn' &&
        page.component === 'patient_dashboard/Index'
    ) {
        event.preventDefault();
        selectMobileHome(true);
    }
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

const hiddenCount = computed(
    () => props.hiddenCount ?? props.hiddenKeys.length,
);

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
    <SidebarGroup
        v-for="(group, groupIndex) in normalizedGroups"
        :key="group.id"
        class="clinic-sidebar-nav-group"
    >
        <div
            v-if="
                groupIndex === visibilityHeaderGroupIndex && canEditVisibility
            "
            class="clinic-sidebar-vis-bar group-data-[collapsible=icon]:hidden"
        >
            <span class="clinic-sidebar-vis-bar-label">
                Visibilidad del menú
            </span>
            <TooltipProvider :delay-duration="150">
                <Tooltip>
                    <TooltipTrigger as-child>
                        <button
                            id="sidebar-visibility-toggle-btn"
                            type="button"
                            class="clinic-sidebar-vis-btn"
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
            v-if="group.label"
            class="clinic-sidebar-group-header"
        >
            <SidebarGroupLabel class="clinic-sidebar-section-label">
                {{ group.label }}
            </SidebarGroupLabel>

            <span
                v-if="
                    group.badge !== undefined &&
                    group.badge !== null
                "
                class="clinic-sidebar-group-badge clinic-text-xs"
            >
                {{ group.badge }}
            </span>
        </div>

        <div
            v-if="
                groupIndex === visibilityHeaderGroupIndex && isEditingVisibility
            "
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
                v-for="item in group.items"
                :key="item.visibilityKey ?? item.id ?? item.title"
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
                                    <component
                                        :is="item.icon"
                                        v-if="item.icon"
                                        aria-hidden="true"
                                    />
                                    <span
                                        class="clinic-sidebar-item-label"
                                        :title="item.title"
                                        >{{ item.title }}</span
                                    >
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
                                                    aria-hidden="true"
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
                                            <Link
                                                :id="subItem.id"
                                                :href="subItem.href"
                                                :aria-current="
                                                    isSubItemActive(
                                                        subItem.href,
                                                    )
                                                        ? 'page'
                                                        : undefined
                                                "
                                            >
                                                <component
                                                    :is="subItem.icon"
                                                    v-if="subItem.icon"
                                                    aria-hidden="true"
                                                />
                                                <span :title="subItem.title">{{
                                                    subItem.title
                                                }}</span>
                                            </Link>
                                        </SidebarMenuSubButton>
                                    </div>
                                </SidebarMenuSubItem>
                                <SidebarMenuSubItem
                                    v-if="item.items.length === 0"
                                >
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
                                !item.alwaysVisible &&
                                isKeyHidden(item.visibilityKey),
                        }"
                    >
                        <input
                            v-if="
                                isEditingVisibility &&
                                !item.alwaysVisible &&
                                Boolean(item.visibilityKey)
                            "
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
                            <Link
                                :id="item.id"
                                :href="item.href!"
                                :aria-current="
                                    isItemActive(item) ? 'page' : undefined
                                "
                                @click="handleNavItemClick($event, item)"
                            >
                                <component
                                    :is="item.icon"
                                    v-if="item.icon"
                                    aria-hidden="true"
                                />
                                <span
                                    class="clinic-sidebar-item-label"
                                    :title="item.title"
                                    >{{ item.title }}</span
                                >
                                <span
                                    v-if="
                                        item.badge !== undefined &&
                                        item.badge !== null
                                    "
                                    class="clinic-sidebar-item-badge clinic-tabular"
                                >
                                    {{ item.badge }}
                                </span>
                            </Link>
                        </SidebarMenuButton>
                    </div>
                </SidebarMenuItem>
            </template>
        </SidebarMenu>
    </SidebarGroup>
</template>
