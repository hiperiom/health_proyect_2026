<script setup lang="ts">
import {
    Clock,
    Eye,
    MoreVertical,
    Pencil,
    Phone,
    ShieldCheck,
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
import type { AssistanceStaffModel } from '@/types/assistance_staff';

type AssistanceStaffPagination = {
    data: AssistanceStaffModel[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
};

defineProps<{
    items: AssistanceStaffPagination;
    perPage: string;
    loading?: boolean;
}>();

const emit = defineEmits<{
    'update:perPage': [value: string];
    navigate: [page: number];
    view: [item: AssistanceStaffModel];
    edit: [item: AssistanceStaffModel];
    toggleActive: [item: AssistanceStaffModel];
    delete: [item: AssistanceStaffModel];
}>();

const skeletonColumns: TableSkeletonColumn[] = [
    { variant: 'media', widthClass: 'w-40' },
    { variant: 'two-line', widthClass: 'w-28' },
    { variant: 'badges' },
    { variant: 'two-line', widthClass: 'w-28' },
    { variant: 'switch-label' },
    { variant: 'actions', align: 'right' },
];

function initials(name: string): string {
    return name
        .split(' ')
        .filter(Boolean)
        .map((part) => part[0])
        .join('')
        .slice(0, 2)
        .toUpperCase();
}
</script>

<template>
    <div class="flex min-h-0 flex-1 flex-col gap-4">
        <div class="crud-table-card" :aria-busy="loading" id="tour-table">
            <table class="crud-table">
                <thead class="crud-table-head">
                    <tr>
                        <th class="crud-table-th">Personal</th>
                        <th class="crud-table-th">Código / DNI</th>
                        <th class="crud-table-th">Cargo y Área</th>
                        <th class="crud-table-th">Turno y Puesto</th>
                        <th class="crud-table-th">Estatus</th>
                        <th class="crud-table-th text-right" id="tour-actions">
                            Acciones
                        </th>
                    </tr>
                </thead>
                <TableSkeletonRows
                    v-if="loading"
                    :columns="skeletonColumns"
                    :rows="items?.data?.length || 6"
                    label="Cargando personal asistencial..."
                />
                <tbody v-else class="crud-table-body">
                    <tr
                        v-for="item in items?.data ?? []"
                        :key="item.id"
                        class="crud-table-row"
                    >
                        <td class="crud-table-cell">
                            <div class="flex items-center gap-3">
                                <Avatar class="size-10 shrink-0">
                                    <AvatarImage
                                        v-if="item.photoUrl"
                                        :src="item.photoUrl"
                                        :alt="item.name"
                                    />
                                    <AvatarFallback
                                        class="bg-primary/10 text-xs font-semibold text-primary"
                                    >
                                        {{ initials(item.name || 'PA') }}
                                    </AvatarFallback>
                                </Avatar>
                                <div class="min-w-0">
                                    <p
                                        class="truncate font-medium text-foreground"
                                    >
                                        {{ item.name }}
                                    </p>
                                    <p
                                        class="truncate text-xs text-muted-foreground"
                                    >
                                        {{ item.email }}
                                    </p>
                                </div>
                            </div>
                        </td>

                        <td class="crud-table-cell whitespace-nowrap tabular-nums">
                            <p class="font-medium text-foreground">
                                {{ item.employeeCode || 'Sin código' }}
                            </p>
                            <p class="text-xs text-muted-foreground">
                                <template v-if="item.dni">
                                    {{ item.nacionality ?? 'V' }}-{{ item.dni }}
                                </template>
                                <template v-else>—</template>
                            </p>
                        </td>

                        <td class="crud-table-cell">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span
                                    v-if="item.positionLabel"
                                    class="inline-flex items-center rounded-full bg-primary/10 px-2.5 py-0.5 text-xs font-medium text-primary"
                                >
                                    {{ item.positionLabel }}
                                </span>
                                <span
                                    v-if="item.hasBiosecurityTraining"
                                    class="inline-flex items-center gap-1 rounded-full bg-emerald-500/15 px-2 py-0.5 text-xs font-medium text-emerald-700 dark:text-emerald-400"
                                >
                                    <ShieldCheck class="size-3" />
                                    Bioseguridad
                                </span>
                            </div>
                            <p class="mt-1 text-xs text-muted-foreground">
                                {{ item.serviceAreaLabel || 'Sin área asignada' }}
                                <template v-if="item.employmentTypeLabel">
                                    · {{ item.employmentTypeLabel }}
                                </template>
                            </p>
                        </td>

                        <td class="crud-table-cell whitespace-nowrap">
                            <div class="space-y-1 text-xs">
                                <p class="flex items-center gap-1.5 text-foreground">
                                    <Clock
                                        class="size-3.5 text-muted-foreground"
                                    />
                                    <span>
                                        {{ item.shiftLabel || 'Sin turno' }}
                                    </span>
                                </p>
                                <p
                                    class="flex items-center gap-1.5 text-muted-foreground tabular-nums"
                                >
                                    <Phone class="size-3.5" />
                                    <span>
                                        {{
                                            item.internalExtension ||
                                            item.workstation ||
                                            'Sin puesto / ext.'
                                        }}
                                    </span>
                                </p>
                            </div>
                        </td>

                        <td class="crud-table-cell">
                            <div class="flex items-center gap-2">
                                <button
                                    type="button"
                                    role="switch"
                                    :aria-checked="item.isActive"
                                    :aria-label="`Cambiar estatus de ${item.name}`"
                                    class="status-switch"
                                    :class="
                                        item.isActive
                                            ? 'bg-primary'
                                            : 'bg-muted-foreground/30'
                                    "
                                    @click="emit('toggleActive', item)"
                                >
                                    <span
                                        class="status-switch-thumb"
                                        :class="
                                            item.isActive
                                                ? 'translate-x-4'
                                                : 'translate-x-0.5'
                                        "
                                    />
                                </button>
                                <span
                                    class="text-xs font-medium"
                                    :class="
                                        item.isActive
                                            ? 'text-primary'
                                            : 'text-muted-foreground'
                                    "
                                >
                                    {{ item.isActive ? 'Activo' : 'Inactivo' }}
                                </span>
                            </div>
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
                                            <MoreVertical class="size-4" />
                                        </Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent align="end">
                                        <DropdownMenuItem
                                            @click="emit('view', item)"
                                        >
                                            <Eye class="mr-2 size-4" />
                                            Ver detalles
                                        </DropdownMenuItem>
                                        <DropdownMenuItem
                                            @click="emit('edit', item)"
                                        >
                                            <Pencil class="mr-2 size-4" />
                                            Editar
                                        </DropdownMenuItem>
                                        <DropdownMenuItem
                                            class="text-destructive focus:text-destructive"
                                            @click="emit('delete', item)"
                                        >
                                            <Trash class="mr-2 size-4" />
                                            Eliminar
                                        </DropdownMenuItem>
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            </div>
                        </td>
                    </tr>
                    <tr v-if="!(items?.data?.length)">
                        <td colspan="6" class="crud-table-empty">
                            No se encontró personal asistencial registrado.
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
                <template v-else>Mostrando 0 resultados.</template>
            </div>
            <div class="crud-pagination-controls">
                <div class="flex items-center gap-2">
                    <span class="text-sm text-muted-foreground">
                        Por página
                    </span>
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
                            <SelectItem value="25">25</SelectItem>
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
                        :disabled="
                            loading || items.current_page >= items.last_page
                        "
                        @click="emit('navigate', items.current_page + 1)"
                    >
                        Siguiente
                    </Button>
                </div>
            </div>
        </div>
    </div>
</template>
