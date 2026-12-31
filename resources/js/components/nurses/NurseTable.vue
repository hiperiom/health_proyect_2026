<script setup lang="ts">
import {
    CalendarDays,
    Clock,
    Eye,
    MoreVertical,
    Pencil,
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
import type { NurseModel } from '@/types/nurses';

type NursePagination = {
    data: NurseModel[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
};

defineProps<{
    items: NursePagination;
    perPage: string;
    loading?: boolean;
}>();

const emit = defineEmits<{
    'update:perPage': [value: string];
    navigate: [page: number];
    view: [item: NurseModel];
    edit: [item: NurseModel];
    toggleActive: [item: NurseModel];
    delete: [item: NurseModel];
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

function formatDate(isoDate: string | null): string {
    if (!isoDate) {
        return 'Sin fecha';
    }

    const parts = isoDate.split('-');
    if (parts.length !== 3) {
        return isoDate;
    }

    return `${parts[2]}/${parts[1]}/${parts[0]}`;
}
</script>

<template>
    <div class="flex min-h-0 flex-1 flex-col gap-4">
        <!-- Vista móvil en tarjetas (< 768px) -->
        <div
            class="clinic-mobile-card-list d-md-none"
            :aria-busy="loading"
        >
            <template v-if="loading">
                <div
                    v-for="row in 4"
                    :key="`nurse-skel-${row}`"
                    class="clinic-mobile-record-card"
                >
                    <div class="d-flex align-items-center gap-3">
                        <span
                            class="clinic-skeleton rounded-circle flex-shrink-0"
                            style="width: 2.5rem; height: 2.5rem"
                        />
                        <div class="d-flex flex-column gap-2 flex-grow-1 min-w-0">
                            <span class="clinic-skeleton" style="width: 56%; height: 0.9rem" />
                            <span class="clinic-skeleton" style="width: 75%; height: 0.75rem" />
                        </div>
                    </div>
                    <div class="clinic-skeleton" style="width: 100%; height: 2.25rem" />
                </div>
            </template>

            <div
                v-else-if="!(items?.data?.length)"
                class="clinic-mobile-record-empty"
            >
                No se encontró personal de enfermería registrado.
            </div>

            <template v-else>
                <article
                    v-for="item in items?.data ?? []"
                    :key="`nurse-card-${item.id}`"
                    class="clinic-mobile-record-card is-tappable"
                    tabindex="0"
                    :aria-label="`Ver detalles de ${item.name}`"
                    @click="emit('view', item)"
                    @keydown.enter.self="emit('view', item)"
                >
                    <div class="clinic-mobile-record-header">
                        <div class="d-flex align-items-center gap-2 min-w-0">
                            <Avatar class="flex-shrink-0" style="width: 2.5rem; height: 2.5rem">
                                <AvatarImage
                                    v-if="item.photoUrl"
                                    :src="item.photoUrl"
                                    :alt="item.name"
                                />
                                <AvatarFallback class="bg-primary-subtle text-primary-emphasis fw-semibold clinic-text-xs">
                                    {{ initials(item.name || 'EN') }}
                                </AvatarFallback>
                            </Avatar>
                            <div class="min-w-0">
                                <div class="fw-semibold text-body text-truncate clinic-text-sm">
                                    {{ item.name }}
                                </div>
                                <div class="text-body-secondary text-truncate clinic-text-xs">
                                    {{ item.email }}
                                </div>
                            </div>
                        </div>

                        <span
                            v-if="item.hasBlsCertification"
                            class="badge rounded-pill bg-success-subtle text-success-emphasis d-inline-flex align-items-center gap-1 flex-shrink-0"
                        >
                            <ShieldCheck :size="12" aria-hidden="true" />
                            <span>BLS</span>
                        </span>
                    </div>

                    <div class="clinic-mobile-record-meta">
                        <div class="clinic-mobile-record-meta-item">
                            <span class="clinic-mobile-record-meta-label">Colegiatura / DNI</span>
                            <span class="clinic-mobile-record-meta-value text-truncate clinic-tabular">
                                {{ item.licenseNumber || 'Sin colegiatura' }}
                            </span>
                        </div>
                        <div class="clinic-mobile-record-meta-item">
                            <span class="clinic-mobile-record-meta-label">Nivel</span>
                            <span class="clinic-mobile-record-meta-value text-truncate">
                                {{ item.nursingLevelLabel || '—' }}
                            </span>
                        </div>
                        <div class="clinic-mobile-record-meta-item">
                            <span class="clinic-mobile-record-meta-label">Área</span>
                            <span class="clinic-mobile-record-meta-value text-truncate">
                                {{ item.serviceAreaLabel || 'Sin área' }}
                            </span>
                        </div>
                        <div class="clinic-mobile-record-meta-item">
                            <span class="clinic-mobile-record-meta-label">Turno</span>
                            <span class="clinic-mobile-record-meta-value text-truncate">
                                {{ item.shiftLabel || 'Sin turno' }}
                            </span>
                        </div>
                    </div>

                    <div class="clinic-mobile-record-footer">
                        <div class="d-inline-flex align-items-center gap-2" @click.stop>
                            <button
                                type="button"
                                role="switch"
                                :aria-checked="item.isActive"
                                :aria-label="`Cambiar estatus de ${item.name}`"
                                class="status-switch"
                                :class="{ 'is-checked': item.isActive }"
                                @click="emit('toggleActive', item)"
                            >
                                <span class="status-switch-thumb" />
                            </button>
                            <span class="clinic-text-xs fw-medium text-body-secondary">
                                {{ item.isActive ? 'Activo' : 'Inactivo' }}
                            </span>
                        </div>

                        <div class="clinic-mobile-record-actions" @click.stop>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                @click="emit('view', item)"
                            >
                                <Eye :size="14" aria-hidden="true" />
                                <span>Ver</span>
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                @click="emit('edit', item)"
                            >
                                <Pencil :size="14" aria-hidden="true" />
                                <span>Editar</span>
                            </Button>
                            <DropdownMenu>
                                <DropdownMenuTrigger as-child>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        :aria-label="`Más acciones para ${item.name}`"
                                    >
                                        <MoreVertical :size="16" aria-hidden="true" />
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end">
                                    <DropdownMenuItem
                                        class="text-danger"
                                        @click="emit('delete', item)"
                                    >
                                        <Trash :size="15" class="me-2" aria-hidden="true" />
                                        Eliminar
                                    </DropdownMenuItem>
                                </DropdownMenuContent>
                            </DropdownMenu>
                        </div>
                    </div>
                </article>
            </template>
        </div>

        <div class="crud-table-card d-none d-md-block" :aria-busy="loading" id="tour-table">
            <table class="crud-table">
                <thead class="crud-table-head">
                    <tr>
                        <th class="crud-table-th">Enfermero/a</th>
                        <th class="crud-table-th">Colegiatura / DNI</th>
                        <th class="crud-table-th">Nivel y Área</th>
                        <th class="crud-table-th">Turno e Ingreso</th>
                        <th class="crud-table-th">Estatus</th>
                        <th
                            class="crud-table-th text-right"
                            id="tour-actions"
                        >
                            Acciones
                        </th>
                    </tr>
                </thead>
                <TableSkeletonRows
                    v-if="loading"
                    :columns="skeletonColumns"
                    :rows="items?.data?.length || 6"
                    label="Cargando personal de enfermería..."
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
                                        {{ initials(item.name || 'EN') }}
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
                                {{ item.licenseNumber || 'Sin colegiatura' }}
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
                                    v-if="item.nursingLevelLabel"
                                    class="inline-flex items-center rounded-full bg-primary/10 px-2.5 py-0.5 text-xs font-medium text-primary"
                                >
                                    {{ item.nursingLevelLabel }}
                                </span>
                                <span
                                    v-if="item.hasBlsCertification"
                                    class="inline-flex items-center gap-1 rounded-full bg-emerald-500/15 px-2 py-0.5 text-xs font-medium text-emerald-700 dark:text-emerald-400"
                                >
                                    <ShieldCheck class="size-3" />
                                    BLS / RCP
                                </span>
                            </div>
                            <p class="mt-1 text-xs text-muted-foreground">
                                {{ item.serviceAreaLabel || 'Sin área asignada' }}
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
                                    <CalendarDays class="size-3.5" />
                                    <span>
                                        {{ formatDate(item.hireDate) }}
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
                            No se encontró personal de enfermería registrado.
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
