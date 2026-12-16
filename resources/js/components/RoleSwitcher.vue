<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { Check, ChevronsUpDown, Shield } from '@lucide/vue';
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
    hasMultipleRoles: boolean;
};

const page = usePage<{ auth: Auth }>();

const roles = computed<Role[]>(() => page.props.auth.roles ?? []);
const activeRole = computed(() => page.props.auth.activeRole);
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
    <div class="d-flex flex-column gap-1">
        <div v-if="hasMultipleRoles" class="d-flex flex-column gap-1">
            <DropdownMenu>
                <DropdownMenuTrigger as-child>
                    <Button
                        variant="ghost"
                        class="d-flex w-100 align-items-center justify-content-between border-0 px-2 py-1 small fw-medium text-start"
                    >
                        <span class="text-truncate">{{
                            activeRole?.name ?? 'Seleccionar rol'
                        }}</span>
                        <ChevronsUpDown
                            :size="16"
                            class="ms-2 flex-shrink-0 opacity-75"
                            aria-hidden="true"
                        />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent style="min-width: 14rem" align="start">
                    <DropdownMenuItem
                        v-for="role in roles"
                        :key="role.id"
                        :class="{
                            'bg-body-secondary': activeRole?.id === role.id,
                        }"
                        @click="switchRole(role.id)"
                    >
                        <Check
                            :size="16"
                            class="me-2"
                            :class="{
                                'opacity-0': activeRole?.id !== role.id,
                            }"
                            aria-hidden="true"
                        />
                        <span>{{ role.name }}</span>
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </div>

        <div
            v-else-if="activeRole?.name"
            class="clinic-sidebar-hide-collapsed d-flex align-items-center gap-2 px-2 py-1 small text-body-secondary"
        >
            <Shield
                :size="14"
                class="flex-shrink-0 text-primary"
                aria-hidden="true"
            />
            <span class="text-truncate">Rol: {{ activeRole.name }}</span>
        </div>
    </div>
</template>
