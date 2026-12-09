<script setup lang="ts">
import {
    CheckCircle2,
    Key,
    MoreVertical,
    Pencil,
    Shield,
    Trash,
} from '@lucide/vue';
import TableSkeletonRows from '@/components/TableSkeletonRows.vue';
import type { TableSkeletonColumn } from '@/components/TableSkeletonRows.vue';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Tooltip,
    TooltipContent,
    TooltipProvider,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { resolveRoleBadgeClasses } from '@/lib/roleBadge';
import type { UserModel, UserRole } from '@/types/users';

type UserPagination = {
    data: UserModel[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number;
    to: number;
};

defineProps<{
    items: UserPagination;
    perPage: string;
    loading?: boolean;
}>();

const emit = defineEmits<{
    'update:perPage': [value: string];
    navigate: [page: number];
    edit: [item: UserModel];
    assignRole: [item: UserModel];
    resetPassword: [item: UserModel];
    delete: [item: UserModel];
}>();

const skeletonColumns: TableSkeletonColumn[] = [
    { variant: 'avatar' },
    { variant: 'text', widthClass: 'w-36' },
    { variant: 'text', widthClass: 'w-48' },
    { variant: 'badge', widthClass: 'w-20' },
    { variant: 'badges' },
    { variant: 'progress' },
    { variant: 'actions', align: 'right' },
];

function userRoleIcon(role: UserRole): string | null {
    return role.icon_svg ?? null;
}

function progressBarClass(percent: number): string {
    if (percent >= 100) {
        return 'bg-emerald-500';
    }

    if (percent >= 40) {
        return 'bg-primary';
    }

    return 'bg-amber-500';
}
</script>

<template>
    <TooltipProvider :delay-duration="150">
        <div
            class="crud-table-card"
            :aria-busy="loading"
            id="tour-table"
        >
            <table class="crud-table">
                <thead class="crud-table-head">
                    <tr>
                        <th class="crud-table-th">Foto</th>
                        <th class="crud-table-th">Nombre</th>
                        <th class="crud-table-th">Correo electrónico</th>
                        <th class="crud-table-th">Estatus</th>
                        <th class="crud-table-th">Rol</th>
                        <th class="crud-table-th">Perfil</th>
                        <th class="crud-table-th text-right" id="tour-actions">
                            Acciones
                        </th>
                    </tr>
                </thead>
                <TableSkeletonRows
                    v-if="loading"
                    :columns="skeletonColumns"
                    :rows="items?.data?.length || 6"
                    label="Cargando usuarios..."
                />
                <tbody v-else class="crud-table-body">
                    <tr
                        v-for="item in items?.data ?? []"
                        :key="item.id"
                        class="crud-table-row"
                    >
                        <td class="crud-table-cell">
                            <Avatar class="h-9 w-9">
                                <AvatarImage
                                    v-if="item.photoUrl"
                                    :src="item.photoUrl"
                                    :alt="item.name"
                                />
                                <AvatarFallback
                                    class="bg-primary/10 text-xs font-semibold text-primary"
                                >{{
                                    item.name
                                        .split(' ')
                                        .map((n) => n[0])
                                        .join('')
                                        .slice(0, 2)
                                        .toUpperCase()
                                }}</AvatarFallback>
                            </Avatar>
                        </td>
                        <td class="crud-table-cell font-medium text-foreground">
                            {{ item.name }}
                        </td>
                        <td class="crud-table-cell text-muted-foreground">
                            {{ item.email }}
                        </td>
                        <td class="crud-table-cell">
                            <span
                                v-if="item.status"
                                class="inline-flex items-center rounded-full border border-transparent px-2.5 py-0.5 text-xs font-semibold"
                                :class="
                                    item.statusColorClass ??
                                    'bg-muted text-muted-foreground'
                                "
                            >
                                {{ item.statusLabel ?? item.status }}
                            </span>
                            <span
                                v-else
                                class="text-xs text-muted-foreground"
                            >
                                —
                            </span>
                        </td>
                        <td class="crud-table-cell">
                            <div
                                v-if="item.roles && item.roles.length > 0"
                                class="flex flex-wrap items-center gap-1.5"
                            >
                                <span
                                    v-for="role in item.roles"
                                    :key="role.slug"
                                    class="role-badge"
                                    :class="resolveRoleBadgeClasses(role)"
                                >
                                    <span
                                        v-if="userRoleIcon(role)"
                                        class="role-badge-icon"
                                        v-html="userRoleIcon(role)"
                                    ></span>
                                    {{ role.name }}
                                </span>
                            </div>
                            <span
                                v-else
                                class="inline-flex items-center rounded-full border border-transparent bg-muted px-2.5 py-0.5 text-xs font-semibold text-muted-foreground"
                            >
                                Indefinido
                            </span>
                        </td>
                        <td class="crud-table-cell">
                            <Tooltip>
                                <TooltipTrigger as-child>
                                    <button
                                        type="button"
                                        class="inline-flex items-center gap-2 rounded-md py-1 pr-1 text-left outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                        :aria-label="`Perfil completado al ${item.profileCompletion}%`"
                                    >
                                        <div
                                            class="h-2 w-24 overflow-hidden rounded-full bg-muted"
                                        >
                                            <div
                                                class="h-full rounded-full transition-[width] duration-200 ease-out"
                                                :class="
                                                    progressBarClass(
                                                        item.profileCompletion,
                                                    )
                                                "
                                                :style="{
                                                    width: `${item.profileCompletion}%`,
                                                }"
                                            ></div>
                                        </div>
                                        <span
                                            class="w-9 text-xs tabular-nums text-muted-foreground"
                                        >
                                            {{ item.profileCompletion }}%
                                        </span>
                                    </button>
                                </TooltipTrigger>
                                <TooltipContent
                                    side="top"
                                    :side-offset="6"
                                    class="max-w-64 border border-border bg-popover p-3 text-popover-foreground shadow-md"
                                >
                                    <p class="mb-1.5 text-xs font-semibold">
                                        {{ item.profileCompletion }}% completado
                                        ({{ item.missingFields.length }} de 13
                                        pendientes)
                                    </p>
                                    <template
                                        v-if="item.missingFields.length > 0"
                                    >
                                        <p
                                            class="mb-1 text-[11px] text-muted-foreground"
                                        >
                                            Datos faltantes:
                                        </p>
                                        <p
                                            class="text-[11px] leading-relaxed text-popover-foreground/90"
                                        >
                                            {{ item.missingFields.join(', ') }}
                                        </p>
                                    </template>
                                    <p
                                        v-else
                                        class="flex items-center gap-1 text-xs text-emerald-600 dark:text-emerald-400"
                                    >
                                        <CheckCircle2 class="size-3.5" />
                                        Todos los datos completados
                                    </p>
                                </TooltipContent>
                            </Tooltip>
                        </td>
                        <td class="crud-table-cell text-right">
                            <div class="flex items-center justify-end">
                                <DropdownMenu>
                                    <DropdownMenuTrigger as-child>
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            class="size-9"
                                            aria-label="Acciones"
                                        >
                                            <MoreVertical class="h-4 w-4" />
                                        </Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent align="end">
                                        <DropdownMenuItem
                                            @click="emit('edit', item)"
                                        >
                                            <Pencil class="mr-2 h-4 w-4" />
                                            Editar
                                        </DropdownMenuItem>
                                        <DropdownMenuItem
                                            @click="emit('assignRole', item)"
                                        >
                                            <Shield class="mr-2 h-4 w-4" />
                                            Asignar roles
                                        </DropdownMenuItem>
                                        <DropdownMenuItem
                                            @click="emit('resetPassword', item)"
                                        >
                                            <Key class="mr-2 h-4 w-4" />
                                            Restablecer contraseña
                                        </DropdownMenuItem>
                                        <DropdownMenuItem
                                            @click="emit('delete', item)"
                                        >
                                            <Trash class="mr-2 h-4 w-4" />
                                            Eliminar
                                        </DropdownMenuItem>
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            </div>
                        </td>
                    </tr>
                    <tr v-if="!(items?.data?.length)">
                        <td colspan="7" class="crud-table-empty">
                            No se encontraron usuarios.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="crud-pagination" id="tour-pagination">
            <div class="text-sm text-muted-foreground tabular-nums">
                <template v-if="items.total > 0">
                    Mostrando {{ items.from }} a {{ items.to }} de
                    {{ items.total }} resultados.
                </template>
                <template v-else> Mostrando 0 resultados. </template>
            </div>
            <div class="crud-pagination-controls">
                <div class="flex items-center gap-2">
                    <span class="text-sm text-muted-foreground"
                        >Por página</span
                    >
                    <Select
                        :model-value="perPage"
                        @update:model-value="
                            (v) => emit('update:perPage', String(v))
                        "
                    >
                        <SelectTrigger class="w-20 bg-card">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="10">10</SelectItem>
                            <SelectItem value="50">50</SelectItem>
                            <SelectItem value="100">100</SelectItem>
                        </SelectContent>
                    </Select>
                </div>
                <div class="flex items-center gap-2">
                    <Button
                        variant="outline"
                        size="sm"
                        class="bg-card"
                        :disabled="loading || items.current_page <= 1"
                        @click="emit('navigate', items.current_page - 1)"
                    >
                        Anterior
                    </Button>
                    <Button
                        variant="outline"
                        size="sm"
                        class="bg-card"
                        :disabled="loading || items.current_page >= items.last_page"
                        @click="emit('navigate', items.current_page + 1)"
                    >
                        Siguiente
                    </Button>
                </div>
            </div>
        </div>
    </TooltipProvider>
</template>
