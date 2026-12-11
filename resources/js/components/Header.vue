<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { Moon, Sun } from '@lucide/vue';
import { computed } from 'vue';
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import { Button } from '@/components/ui/button';
import { Separator } from '@/components/ui/separator';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { useAppearance } from '@/composables/useAppearance';
import type { BreadcrumbItem } from '@/types';

const props = withDefaults(
    defineProps<{
        breadcrumbs?: BreadcrumbItem[];
    }>(),
    {
        breadcrumbs: () => [],
    },
);

const page = usePage();
const { resolvedAppearance, updateAppearance } = useAppearance();

const STATIC_SECTION_LABELS: Record<string, string> = {
    dashboard: 'Panel Principal',
    users: 'Usuarios',
    roles: 'Roles',
    permissions: 'Permisos',
    modules: 'Módulos',
    states: 'Estados',
    municipalities: 'Municipios',
    settings: 'Configuración',
};

const resolvedBreadcrumbs = computed<BreadcrumbItem[]>(() => {
    if (props.breadcrumbs.length > 0) {
        return props.breadcrumbs;
    }

    const rawPath = ((page.url as string | undefined) ?? '').split('?')[0] ?? '';
    const segments = rawPath.split('/').filter(Boolean);
    const primarySegment = segments[0] ?? 'dashboard';
    const moduleNames =
        (page.props.auth as { moduleDisplayNames?: Record<string, string> } | undefined)
            ?.moduleDisplayNames ?? {};

    const label =
        moduleNames[primarySegment] ??
        STATIC_SECTION_LABELS[primarySegment] ??
        primarySegment.charAt(0).toUpperCase() + primarySegment.slice(1);

    if (primarySegment === 'dashboard') {
        return [{ title: 'Panel Principal', href: '/dashboard' }];
    }

    return [
        { title: 'Panel Principal', href: '/dashboard' },
        { title: label, href: `/${primarySegment}` },
    ];
});

const activeRoleName = computed<string | null>(
    () =>
        (page.props.auth as { activeRole?: { name?: string | null } } | undefined)
            ?.activeRole?.name ?? null,
);

function toggleAppearance(): void {
    updateAppearance(resolvedAppearance.value === 'dark' ? 'light' : 'dark');
}
</script>

<template>
    <header class="app-header-bar">
        <div class="d-flex align-items-center gap-2 min-w-0">
            <SidebarTrigger aria-label="Alternar barra lateral" />
            <Separator orientation="vertical" class="clinic-header-sep me-1" />
            <Breadcrumbs :breadcrumbs="resolvedBreadcrumbs" />
        </div>

        <div class="d-flex align-items-center gap-2">
            <span
                v-if="activeRoleName"
                class="d-none d-sm-inline-flex align-items-center rounded-pill border border-secondary-subtle bg-body-tertiary px-3 py-1 small fw-medium text-body-secondary"
            >
                {{ activeRoleName }}
            </span>

            <Button
                type="button"
                variant="ghost"
                size="icon"
                class="rounded-circle"
                :aria-label="
                    resolvedAppearance === 'dark'
                        ? 'Cambiar a modo claro'
                        : 'Cambiar a modo oscuro'
                "
                :title="
                    resolvedAppearance === 'dark'
                        ? 'Cambiar a modo claro'
                        : 'Cambiar a modo oscuro'
                "
                @click="toggleAppearance"
            >
                <Sun
                    v-if="resolvedAppearance === 'dark'"
                    :size="16"
                    class="text-body-secondary"
                    aria-hidden="true"
                />
                <Moon
                    v-else
                    :size="16"
                    class="text-body-secondary"
                    aria-hidden="true"
                />
            </Button>
        </div>
    </header>
</template>
