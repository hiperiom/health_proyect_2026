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
    <header
        class="sticky top-0 z-20 flex h-14 shrink-0 items-center justify-between gap-2 border-b border-border/80 bg-background/85 px-4 backdrop-blur-md transition-[width,height] ease-linear sm:px-6"
    >
        <div class="flex min-w-0 items-center gap-2">
            <SidebarTrigger
                class="-ml-1"
                aria-label="Alternar barra lateral"
            />
            <Separator orientation="vertical" class="mr-1 h-4" />
            <Breadcrumbs :breadcrumbs="resolvedBreadcrumbs" />
        </div>

        <div class="flex items-center gap-2">
            <span
                v-if="activeRoleName"
                class="hidden items-center rounded-full border border-border/80 bg-card px-2.5 py-0.5 text-xs font-medium text-muted-foreground sm:inline-flex"
            >
                {{ activeRoleName }}
            </span>

            <Button
                type="button"
                variant="ghost"
                size="icon"
                class="size-9 rounded-full"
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
                    class="size-4 text-muted-foreground"
                />
                <Moon v-else class="size-4 text-muted-foreground" />
            </Button>
        </div>
    </header>
</template>
