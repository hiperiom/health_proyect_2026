<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    Check,
    ChevronsUpDown,
    Eye,
    Layers,
    Shield,
} from '@lucide/vue';
import { computed } from 'vue';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useSidebar } from '@/components/ui/sidebar';
import {
    Tooltip,
    TooltipContent,
    TooltipProvider,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import type { SidebarRolePreview } from '@/types';

const props = defineProps<{
    roles: SidebarRolePreview[];
    activeRole: SidebarRolePreview | null;
}>();

const emit = defineEmits<{
    (e: 'select', slug: string | null): void;
}>();

const { isMobile, state } = useSidebar();

const isCollapsedDesktop = computed(
    () => !isMobile.value && state.value === 'collapsed',
);

const triggerTitle = computed(() =>
    props.activeRole
        ? `Previsualizando rol: ${props.activeRole.name}`
        : 'Vista de menú: Superusuario (Maestro)',
);
</script>

<template>
    <div class="clinic-sidebar-preview">
        <DropdownMenu>
            <TooltipProvider :delay-duration="150">
                <Tooltip>
                    <TooltipTrigger as-child>
                        <DropdownMenuTrigger as-child>
                            <button
                                id="sidebar-role-preview-trigger"
                                type="button"
                                class="clinic-sidebar-preview-trigger"
                                :class="{
                                    'is-previewing': Boolean(activeRole),
                                }"
                                :aria-label="triggerTitle"
                            >
                                <span
                                    class="clinic-sidebar-preview-icon"
                                    aria-hidden="true"
                                >
                                    <Eye
                                        v-if="activeRole"
                                        :size="15"
                                        aria-hidden="true"
                                    />
                                    <Layers
                                        v-else
                                        :size="15"
                                        aria-hidden="true"
                                    />
                                </span>
                                <span
                                    class="clinic-sidebar-preview-text clinic-sidebar-collapsed-hide"
                                >
                                    <span class="clinic-sidebar-preview-eyebrow">
                                        {{
                                            activeRole
                                                ? 'Previsualizando rol'
                                                : 'Vista de menú'
                                        }}
                                    </span>
                                    <span class="clinic-sidebar-preview-label">
                                        {{
                                            activeRole
                                                ? activeRole.name
                                                : 'Superusuario (Maestro)'
                                        }}
                                    </span>
                                </span>
                                <ChevronsUpDown
                                    :size="14"
                                    class="clinic-sidebar-collapsed-hide flex-shrink-0 opacity-75"
                                    aria-hidden="true"
                                />
                            </button>
                        </DropdownMenuTrigger>
                    </TooltipTrigger>
                    <TooltipContent v-if="isCollapsedDesktop" side="right">
                        {{ triggerTitle }}
                    </TooltipContent>
                </Tooltip>
            </TooltipProvider>

            <DropdownMenuContent
                class="clinic-sidebar-preview-menu rounded-3"
                :side="isMobile ? 'bottom' : state === 'collapsed' ? 'right' : 'bottom'"
                align="start"
                :side-offset="6"
            >
                <DropdownMenuLabel class="clinic-text-xs text-body-secondary">
                    Previsualizar menú por rol
                </DropdownMenuLabel>
                <DropdownMenuSeparator />

                <DropdownMenuItem
                    class="d-flex align-items-center gap-2 rounded-2 py-2 px-2"
                    :class="{
                        'bg-body-secondary fw-semibold': !activeRole,
                    }"
                    @select="emit('select', null)"
                >
                    <Check
                        :size="14"
                        class="flex-shrink-0 text-primary"
                        :class="{ 'opacity-0': Boolean(activeRole) }"
                        aria-hidden="true"
                    />
                    <Shield
                        :size="14"
                        class="flex-shrink-0 text-primary"
                        aria-hidden="true"
                    />
                    <span class="d-flex flex-column min-w-0 flex-grow-1">
                        <span class="text-truncate clinic-text-sm">
                            Superusuario (Maestro)
                        </span>
                        <span class="text-truncate text-body-secondary clinic-text-xs">
                            Todos los módulos y administración
                        </span>
                    </span>
                </DropdownMenuItem>

                <DropdownMenuSeparator />

                <DropdownMenuItem
                    v-for="role in roles"
                    :key="role.id"
                    class="d-flex align-items-center gap-2 rounded-2 py-1 px-2"
                    :class="{
                        'bg-body-secondary fw-semibold':
                            activeRole?.slug === role.slug,
                    }"
                    @select="emit('select', role.slug)"
                >
                    <Check
                        :size="14"
                        class="flex-shrink-0 text-primary"
                        :class="{
                            'opacity-0': activeRole?.slug !== role.slug,
                        }"
                        aria-hidden="true"
                    />
                    <span class="text-truncate flex-grow-1 clinic-text-sm">
                        {{ role.name }}
                    </span>
                    <span class="clinic-sidebar-preview-count clinic-tabular">
                        {{ role.accessibleModules.length }} mód.
                    </span>
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>

        <Transition name="clinic-sidebar-fade">
            <div
                v-if="activeRole"
                class="clinic-sidebar-preview-banner clinic-sidebar-collapsed-hide"
                role="status"
            >
                <span class="text-truncate">Sigues como Superusuario</span>
                <button
                    id="sidebar-role-preview-exit-btn"
                    type="button"
                    class="clinic-sidebar-preview-exit"
                    @click="emit('select', null)"
                >
                    Volver
                </button>
            </div>
        </Transition>

        <Transition name="clinic-sidebar-fade">
            <div
                v-if="activeRole && activeRole.accessibleModules.length === 0"
                class="clinic-sidebar-preview-empty clinic-sidebar-collapsed-hide"
            >
                <span>Sin módulos asignados.</span>
                <Link
                    href="/roles"
                    class="clinic-sidebar-preview-roles-link"
                >
                    Asignar en Roles
                </Link>
            </div>
        </Transition>
    </div>
</template>
