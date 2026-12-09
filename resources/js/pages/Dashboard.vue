<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    ArrowUpRight,
    Blocks,
    FileText,
    KeyRound,
    Map,
    MapPin,
    Shield,
    UserCheck,
    Users,
} from '@lucide/vue';
import type { Component } from 'vue';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { getInitials } from '@/composables/useInitials';
import { resolveRoleBadgeClasses } from '@/lib/roleBadge';
import { dashboard } from '@/routes';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            {
                title: 'Panel Principal',
                href: dashboard().url,
            },
        ],
    }),
});

type DashboardRole = {
    slug: string;
    name: string;
    color_class?: string | null;
    text_class?: string | null;
    icon_svg?: string | null;
};

type RecentUser = {
    id: number;
    name: string;
    email: string;
    status: string | null;
    statusLabel: string | null;
    statusColorClass: string | null;
    roles: DashboardRole[];
    createdAt: string | null;
};

type Metrics = {
    totalUsers: number;
    activeUsers: number;
    totalRoles: number;
    totalModules: number;
    totalStates: number;
    totalMunicipalities: number;
};

const props = withDefaults(
    defineProps<{
        metrics?: Metrics;
        recentUsers?: RecentUser[];
    }>(),
    {
        metrics: () => ({
            totalUsers: 0,
            activeUsers: 0,
            totalRoles: 0,
            totalModules: 0,
            totalStates: 0,
            totalMunicipalities: 0,
        }),
        recentUsers: () => [],
    },
);

const page = usePage();

const authUser = computed(
    () =>
        (page.props.auth as { user?: { name?: string } | null } | undefined)
            ?.user,
);

const activeRoleName = computed(
    () =>
        (
            page.props.auth as
                | { activeRole?: { name?: string | null } | null }
                | undefined
        )?.activeRole?.name ?? null,
);

const accessibleModules = computed<string[]>(
    () =>
        (page.props.auth as { accessibleModules?: string[] } | undefined)
            ?.accessibleModules ?? [],
);

const moduleDisplayNames = computed<Record<string, string>>(
    () =>
        (
            page.props.auth as
                | { moduleDisplayNames?: Record<string, string> }
                | undefined
        )?.moduleDisplayNames ?? {},
);

const MODULE_ICONS: Record<string, Component> = {
    users: Users,
    roles: Shield,
    permissions: KeyRound,
    modules: Blocks,
    states: Map,
    municipalities: MapPin,
};

const MODULE_DESCRIPTIONS: Record<string, string> = {
    users: 'Cuentas, perfiles clínicos y asignación de roles',
    roles: 'Perfiles de acceso y matriz de módulos',
    permissions: 'Permisos granulares por funcionalidad',
    modules: 'Catálogo de módulos habilitados',
    states: 'Entidades federales activas del sistema',
    municipalities: 'Catálogo municipal vinculado a estados',
};

const quickModules = computed(() =>
    accessibleModules.value.slice(0, 6).map((name) => ({
        name,
        title:
            moduleDisplayNames.value[name] ??
            name.charAt(0).toUpperCase() + name.slice(1),
        description:
            MODULE_DESCRIPTIONS[name] ?? 'Acceder a la gestión del módulo',
        href: `/${name}`,
        icon: MODULE_ICONS[name] ?? FileText,
    })),
);

const activeRate = computed(() => {
    if (props.metrics.totalUsers === 0) {
        return 0;
    }

    return Math.round(
        (props.metrics.activeUsers / props.metrics.totalUsers) * 100,
    );
});

const canAccessUsers = computed(() =>
    accessibleModules.value.includes('users'),
);
</script>

<template>
    <Head title="Panel Principal" />

    <div class="flex flex-1 flex-col gap-6 px-4 py-6 sm:px-6">
        <div
            class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between"
        >
            <Heading
                variant="page"
                :title="`Hola, ${authUser?.name ?? 'Usuario'}`"
                :description="
                    activeRoleName
                        ? `Sesión activa como ${activeRoleName} · Resumen general de la plataforma`
                        : 'Resumen general de la plataforma'
                "
            />
            <Button v-if="canAccessUsers" as-child>
                <Link href="/users">
                    <Users class="size-4" />
                    Gestionar usuarios
                </Link>
            </Button>
        </div>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <div
                class="rounded-xl border border-border bg-card p-5 shadow-2xs"
            >
                <div class="flex items-center justify-between">
                    <span class="text-xs font-medium text-muted-foreground">
                        Usuarios registrados
                    </span>
                    <Users class="size-4 text-primary" />
                </div>
                <div class="mt-3 flex items-baseline gap-2">
                    <span
                        class="text-3xl font-semibold tracking-tight tabular-nums text-foreground"
                    >
                        {{ metrics.totalUsers }}
                    </span>
                    <span class="text-xs text-muted-foreground tabular-nums">
                        {{ activeRate }}% activos
                    </span>
                </div>
            </div>

            <div
                class="rounded-xl border border-border bg-card p-5 shadow-2xs"
            >
                <div class="flex items-center justify-between">
                    <span class="text-xs font-medium text-muted-foreground">
                        Cuentas activas
                    </span>
                    <UserCheck class="size-4 text-primary" />
                </div>
                <div class="mt-3 flex items-baseline gap-2">
                    <span
                        class="text-3xl font-semibold tracking-tight tabular-nums text-foreground"
                    >
                        {{ metrics.activeUsers }}
                    </span>
                    <span class="text-xs text-muted-foreground">
                        con acceso vigente
                    </span>
                </div>
            </div>

            <div
                class="rounded-xl border border-border bg-card p-5 shadow-2xs"
            >
                <div class="flex items-center justify-between">
                    <span class="text-xs font-medium text-muted-foreground">
                        Roles y módulos
                    </span>
                    <Shield class="size-4 text-primary" />
                </div>
                <div class="mt-3 flex items-baseline gap-2">
                    <span
                        class="text-3xl font-semibold tracking-tight tabular-nums text-foreground"
                    >
                        {{ metrics.totalRoles }}
                    </span>
                    <span class="text-xs text-muted-foreground tabular-nums">
                        roles · {{ metrics.totalModules }} módulos
                    </span>
                </div>
            </div>

            <div
                class="rounded-xl border border-border bg-card p-5 shadow-2xs"
            >
                <div class="flex items-center justify-between">
                    <span class="text-xs font-medium text-muted-foreground">
                        Cobertura geográfica
                    </span>
                    <Map class="size-4 text-primary" />
                </div>
                <div class="mt-3 flex items-baseline gap-2">
                    <span
                        class="text-3xl font-semibold tracking-tight tabular-nums text-foreground"
                    >
                        {{ metrics.totalStates }}
                    </span>
                    <span class="text-xs text-muted-foreground tabular-nums">
                        estados · {{ metrics.totalMunicipalities }} municipios
                    </span>
                </div>
            </div>
        </div>

        <div class="grid gap-6 lg:grid-cols-12">
            <section
                class="flex flex-col rounded-xl border border-border bg-card shadow-2xs lg:col-span-8"
            >
                <div
                    class="flex items-center justify-between border-b border-border px-5 py-4"
                >
                    <div>
                        <h2
                            class="text-base font-semibold tracking-tight text-foreground"
                        >
                            Usuarios recientes
                        </h2>
                        <p class="text-xs text-muted-foreground">
                            Últimas cuentas incorporadas al sistema
                        </p>
                    </div>
                    <Button
                        v-if="canAccessUsers"
                        variant="ghost"
                        size="sm"
                        as-child
                    >
                        <Link href="/users">
                            Ver todos
                            <ArrowUpRight class="size-3.5" />
                        </Link>
                    </Button>
                </div>

                <div class="divide-y divide-border">
                    <div
                        v-for="user in recentUsers"
                        :key="user.id"
                        class="flex items-center justify-between gap-4 px-5 py-3.5 transition-colors hover:bg-muted/40"
                    >
                        <div class="flex min-w-0 items-center gap-3">
                            <Avatar class="size-9 shrink-0">
                                <AvatarFallback
                                    class="bg-primary/10 text-xs font-semibold text-primary"
                                >
                                    {{ getInitials(user.name) }}
                                </AvatarFallback>
                            </Avatar>
                            <div class="min-w-0">
                                <p
                                    class="truncate text-sm font-medium text-foreground"
                                >
                                    {{ user.name }}
                                </p>
                                <p
                                    class="truncate text-xs text-muted-foreground"
                                >
                                    {{ user.email }}
                                </p>
                            </div>
                        </div>

                        <div class="flex shrink-0 items-center gap-2">
                            <span
                                v-for="role in user.roles.slice(0, 2)"
                                :key="role.slug"
                                class="hidden items-center rounded-full border px-2.5 py-0.5 text-xs font-medium sm:inline-flex"
                                :class="resolveRoleBadgeClasses(role)"
                            >
                                {{ role.name }}
                            </span>
                            <span
                                v-if="user.status"
                                class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium"
                                :class="
                                    user.statusColorClass ??
                                    'bg-muted text-muted-foreground'
                                "
                            >
                                {{ user.statusLabel ?? user.status }}
                            </span>
                        </div>
                    </div>

                    <div
                        v-if="recentUsers.length === 0"
                        class="px-5 py-10 text-center text-sm text-muted-foreground"
                    >
                        Aún no hay usuarios registrados.
                    </div>
                </div>
            </section>

            <section
                class="flex flex-col rounded-xl border border-border bg-card shadow-2xs lg:col-span-4"
            >
                <div class="border-b border-border px-5 py-4">
                    <h2
                        class="text-base font-semibold tracking-tight text-foreground"
                    >
                        Accesos rápidos
                    </h2>
                    <p class="text-xs text-muted-foreground">
                        Módulos habilitados para tu rol actual
                    </p>
                </div>

                <div class="divide-y divide-border">
                    <Link
                        v-for="mod in quickModules"
                        :key="mod.name"
                        :href="mod.href"
                        class="group flex items-center gap-3 px-5 py-3.5 transition-colors hover:bg-muted/40"
                    >
                        <span
                            class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary transition-colors group-hover:bg-primary group-hover:text-primary-foreground"
                        >
                            <component :is="mod.icon" class="size-4" />
                        </span>
                        <div class="min-w-0 flex-1">
                            <p
                                class="truncate text-sm font-medium text-foreground"
                            >
                                {{ mod.title }}
                            </p>
                            <p class="truncate text-xs text-muted-foreground">
                                {{ mod.description }}
                            </p>
                        </div>
                        <ArrowUpRight
                            class="size-4 shrink-0 text-muted-foreground transition-transform group-hover:translate-x-0.5 group-hover:-translate-y-0.5 group-hover:text-foreground"
                        />
                    </Link>

                    <div
                        v-if="quickModules.length === 0"
                        class="px-5 py-10 text-center text-sm text-muted-foreground"
                    >
                        No hay módulos asignados a tu rol.
                    </div>
                </div>
            </section>
        </div>
    </div>
</template>
