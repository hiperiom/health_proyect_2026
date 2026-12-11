<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { Check, ChevronsUpDown, Hospital, Shield } from '@lucide/vue';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import type { RoleModel } from '@/types';

type Role = RoleModel;

type ActiveFacility = {
    healthCenter: {
        id: number;
        name: string;
        centerTypeLabel: string;
    };
    branch: {
        id: number;
        name: string;
    } | null;
} | null;

type Auth = {
    user: {
        id: number;
        name: string;
        email: string;
        role: string | null;
        roleName: string | null;
        permissions: string[];
    } | null;
    roles: Role[];
    activeRole: {
        id: number | null;
        name: string | null;
        slug: string | null;
    } | null;
    activeFacility: ActiveFacility;
    hasFacilities: boolean;
    hasMultipleRoles: boolean;
};

const page = usePage<{ auth: Auth }>();

const roles = computed<Role[]>(() => page.props.auth.roles ?? []);
const activeRole = computed(() => page.props.auth.activeRole);
const activeFacility = computed(() => page.props.auth.activeFacility);
const hasFacilities = computed(() => Boolean(page.props.auth.hasFacilities));
const hasMultipleRoles = computed(() => page.props.auth.hasMultipleRoles);

function switchRole(roleId: number): void {
    router.post(
        '/switch-role',
        { role_id: roleId },
        {
            preserveScroll: true,
            preserveState: false,
        },
    );
}
</script>

<template>
    <div class="flex flex-col gap-1 px-1 py-1">
        <div v-if="hasMultipleRoles" class="flex flex-col gap-1">
            <DropdownMenu>
                <DropdownMenuTrigger as-child>
                    <Button
                        variant="ghost"
                        class="flex w-full items-center justify-between px-2 py-1.5 text-sm font-medium"
                    >
                        <span class="truncate">{{
                            activeRole?.name ?? 'Seleccionar rol'
                        }}</span>
                        <ChevronsUpDown
                            class="ml-2 h-4 w-4 shrink-0 opacity-60"
                        />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent class="w-56" align="start">
                    <DropdownMenuItem
                        v-for="role in roles"
                        :key="role.id"
                        :class="{ 'bg-accent': activeRole?.id === role.id }"
                        @click="switchRole(role.id)"
                    >
                        <Check
                            class="mr-2 h-4 w-4"
                            :class="{
                                'opacity-0': activeRole?.id !== role.id,
                            }"
                        />
                        <span>{{ role.name }}</span>
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </div>

        <div
            v-else-if="activeRole?.name"
            class="flex items-center gap-2 px-2 py-1 text-xs text-muted-foreground group-data-[collapsible=icon]:hidden"
        >
            <Shield class="size-3.5 shrink-0 text-primary" />
            <span class="truncate">Rol: {{ activeRole.name }}</span>
        </div>

        <!-- Sede / Centro de Salud activo -->
        <Link
            v-if="hasFacilities"
            href="/facility-selection"
            class="flex items-center gap-2 rounded-md px-2 py-1.5 text-xs text-muted-foreground transition-colors hover:bg-sidebar-accent hover:text-sidebar-accent-foreground group-data-[collapsible=icon]:hidden"
            title="Cambiar centro de salud o sucursal"
        >
            <Hospital class="size-3.5 shrink-0 text-primary" />
            <div class="min-w-0 flex-1">
                <p class="truncate font-medium text-foreground">
                    {{
                        activeFacility?.branch?.name ??
                        activeFacility?.healthCenter.name ??
                        'Seleccionar sede'
                    }}
                </p>
                <p
                    v-if="activeFacility?.branch"
                    class="truncate text-[10px] text-muted-foreground"
                >
                    {{ activeFacility.healthCenter.name }}
                </p>
            </div>
            <ChevronsUpDown class="size-3.5 shrink-0 opacity-60" />
        </Link>
    </div>
</template>
