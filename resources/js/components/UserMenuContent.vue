<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { Bell, LogOut, Settings, User } from '@lucide/vue';
import {
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
} from '@/components/ui/dropdown-menu';
import UserInfo from '@/components/UserInfo.vue';
import { logout } from '@/routes';
import { edit } from '@/routes/profile';
import type { User as UserType } from '@/types';

type Props = {
    user: UserType;
};

const handleLogout = () => {
    router.flushAll();
};

defineProps<Props>();
</script>

<template>
    <DropdownMenuLabel class="p-0 fw-normal">
        <div class="d-flex align-items-center gap-2 px-2 py-2 text-start small">
            <UserInfo :user="user" :show-email="true" />
        </div>
    </DropdownMenuLabel>
    <DropdownMenuSeparator />
    <DropdownMenuGroup>
        <DropdownMenuItem :as-child="true">
            <Link class="d-flex align-items-center w-100" :href="edit()" prefetch>
                <User :size="16" class="me-2" aria-hidden="true" />
                Mi Perfil
            </Link>
        </DropdownMenuItem>
        <DropdownMenuItem :as-child="true">
            <Link class="d-flex align-items-center w-100" :href="edit()" prefetch>
                <Settings :size="16" class="me-2" aria-hidden="true" />
                Configuración
            </Link>
        </DropdownMenuItem>
        <DropdownMenuItem :as-child="true">
            <span class="d-flex align-items-center w-100">
                <Bell :size="16" class="me-2" aria-hidden="true" />
                Notificaciones
            </span>
        </DropdownMenuItem>
    </DropdownMenuGroup>
    <DropdownMenuSeparator />
    <DropdownMenuItem :as-child="true">
        <Link
            class="d-flex align-items-center w-100 border-0 bg-transparent"
            :href="logout()"
            @click="handleLogout"
            as="button"
            data-test="logout-button"
        >
            <LogOut :size="16" class="me-2" aria-hidden="true" />
            Cerrar sesión
        </Link>
    </DropdownMenuItem>
</template>
