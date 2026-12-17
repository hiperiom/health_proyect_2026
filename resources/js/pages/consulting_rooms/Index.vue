<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    Building2,
    MoreVertical,
    Pencil,
    Plus,
    RefreshCw,
    Search,
    Trash,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import TableSkeletonRows from '@/components/TableSkeletonRows.vue';
import type { TableSkeletonColumn } from '@/components/TableSkeletonRows.vue';
import { Button } from '@/components/ui/button';
import { RichTextEditor } from '@/components/ui/rich-text';
import { richTextToPlainText } from '@/lib/richText';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Sheet,
    SheetClose,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { dashboard } from '@/routes';
import {
    destroy,
    index,
    store,
    toggleActive as toggleActiveRoute,
    update,
} from '@/routes/consulting-rooms';
import type { ConsultingRoom } from '@/types/consulting_rooms';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: dashboard().url },
            { title: 'Consultorios', href: index().url },
        ],
    }),
});

type PaginationMeta = {
    current_page?: number;
    last_page?: number;
    per_page?: number;
    total?: number;
    from?: number | null;
    to?: number | null;
};

type Props = {
    items: PaginationMeta & {
        data: ConsultingRoom[];
        meta?: PaginationMeta;
    };
    item?: ConsultingRoom;
    filters?: {
        search?: string;
        status?: string;
        per_page?: number;
    };
};

const props = defineProps<Props>();

const pagination = computed(() => {
    const source = props.items?.meta ?? props.items;

    return {
        current_page: Number(source?.current_page ?? 1),
        last_page: Number(source?.last_page ?? 1),
        total: Number(source?.total ?? props.items?.data?.length ?? 0),
        from: source?.from ?? null,
        to: source?.to ?? null,
    };
});

const open = ref(Boolean(props.item));
const editingItem = ref<ConsultingRoom | null>(props.item ?? null);
const deleteDialogOpen = ref(false);
const itemToDelete = ref<ConsultingRoom | null>(null);
const isNavigating = ref(false);

const skeletonColumns: TableSkeletonColumn[] = [
    { variant: 'badge', widthClass: 'w-20' },
    { variant: 'icon-text', widthClass: 'w-36' },
    { variant: 'two-line', widthClass: 'w-32' },
    { variant: 'text' },
    { variant: 'switch-label' },
    { variant: 'actions', align: 'right' },
];

const search = ref<string>(props.filters?.search ?? '');
const statusFilter = ref<string>(
    props.filters?.status &&
        ['active', 'inactive'].includes(props.filters.status)
        ? props.filters.status
        : 'all',
);
const perPage = ref<string>(
    props.filters?.per_page &&
        [10, 25, 50, 100].includes(Number(props.filters.per_page))
        ? String(props.filters.per_page)
        : '10',
);

const form = useForm<{
    code: string;
    name: string;
    floor: string;
    wing: string;
    description: string;
    is_active: boolean;
}>({
    code: props.item?.code ?? '',
    name: props.item?.name ?? '',
    floor: props.item?.floor ?? '',
    wing: props.item?.wing ?? '',
    description: props.item?.description ?? '',
    is_active: props.item?.isActive ?? true,
});

let searchDebounce: ReturnType<typeof setTimeout> | null = null;

function buildQuery(pageNumber: number): Record<string, string | number> {
    const query: Record<string, string | number> = { page: pageNumber };

    if (search.value.trim() !== '') {
        query.search = search.value.trim();
    }

    if (statusFilter.value !== 'all') {
        query.status = statusFilter.value;
    }

    if (perPage.value !== '10') {
        query.per_page = perPage.value;
    }

    return query;
}

function applyFilters(): void {
    router.get(index().url, buildQuery(1), {
        preserveState: true,
        replace: true,
        preserveScroll: true,
        onStart: () => {
            isNavigating.value = true;
        },
        onFinish: () => {
            isNavigating.value = false;
        },
    });
}

function reloadList(): void {
    router.get(
        index().url,
        {},
        {
            preserveState: false,
            preserveScroll: true,
            onStart: () => {
                isNavigating.value = true;
            },
            onFinish: () => {
                isNavigating.value = false;
            },
        },
    );
}

watch(search, () => {
    if (searchDebounce) {
        clearTimeout(searchDebounce);
    }
    searchDebounce = setTimeout(() => {
        applyFilters();
    }, 300);
});

watch(statusFilter, () => {
    applyFilters();
});

watch(perPage, () => {
    applyFilters();
});

function goToPage(pageNumber: number): void {
    if (pageNumber < 1 || pageNumber > pagination.value.last_page) {
        return;
    }

    router.get(index().url, buildQuery(pageNumber), {
        preserveState: true,
        preserveScroll: true,
        onStart: () => {
            isNavigating.value = true;
        },
        onFinish: () => {
            isNavigating.value = false;
        },
    });
}

function openCreate(): void {
    editingItem.value = null;
    form.reset();
    form.clearErrors();
    form.code = '';
    form.name = '';
    form.floor = '';
    form.wing = '';
    form.description = '';
    form.is_active = true;
    open.value = true;
}

function openEdit(room: ConsultingRoom): void {
    editingItem.value = room;
    form.clearErrors();
    form.code = room.code;
    form.name = room.name;
    form.floor = room.floor ?? '';
    form.wing = room.wing ?? '';
    form.description = room.description ?? '';
    form.is_active = room.isActive;
    open.value = true;
}

function submit(): void {
    if (editingItem.value) {
        form.patch(update(editingItem.value.id).url, {
            preserveScroll: true,
            onSuccess: () => {
                open.value = false;
                editingItem.value = null;
            },
        });

        return;
    }

    form.post(store().url, {
        preserveScroll: true,
        onSuccess: () => {
            open.value = false;
            form.reset();
        },
    });
}

function toggleRoomActive(room: ConsultingRoom): void {
    router.patch(
        toggleActiveRoute(room.id).url,
        {},
        {
            preserveScroll: true,
            preserveState: true,
        },
    );
}

function confirmDelete(room: ConsultingRoom): void {
    itemToDelete.value = room;
    deleteDialogOpen.value = true;
}

function performDelete(): void {
    if (!itemToDelete.value) {
        return;
    }

    router.delete(destroy(itemToDelete.value.id).url, {
        preserveScroll: true,
        onSuccess: () => {
            deleteDialogOpen.value = false;
            itemToDelete.value = null;
        },
    });
}

const pageNumbers = computed<number[]>(() => {
    const totalPages = pagination.value.last_page;
    const current = pagination.value.current_page;
    const delta = 2;
    const pages: number[] = [];

    for (
        let i = Math.max(1, current - delta);
        i <= Math.min(totalPages, current + delta);
        i++
    ) {
        pages.push(i);
    }

    return pages;
});
</script>

<template>
    <div class="crud-page">
        <Head title="Consultorios" />

        <div class="crud-header">
            <Heading
                variant="page"
                title="Consultorios"
                description="Catálogo de consultorios físicos disponibles para asignación dinámica en el Organizador de Citas."
            />
        </div>

        <div class="crud-toolbar">
            <div class="crud-search-wrap">
                <Search class="crud-search-icon" />
                <Input
                    v-model="search"
                    type="search"
                    placeholder="Buscar por código, nombre, piso o ala..."
                    class="pl-9"
                    aria-label="Buscar consultorios"
                />
            </div>

            <div class="crud-toolbar-actions">
                <Select v-model="statusFilter">
                    <SelectTrigger
                        class="w-[155px] bg-card"
                        aria-label="Filtrar por estado"
                    >
                        <SelectValue placeholder="Estado" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">Todos los estados</SelectItem>
                        <SelectItem value="active">Activos</SelectItem>
                        <SelectItem value="inactive">Inactivos</SelectItem>
                    </SelectContent>
                </Select>

                <Select v-model="perPage">
                    <SelectTrigger
                        class="w-[100px] bg-card"
                        aria-label="Registros por página"
                    >
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="10">10 / pág</SelectItem>
                        <SelectItem value="25">25 / pág</SelectItem>
                        <SelectItem value="50">50 / pág</SelectItem>
                        <SelectItem value="100">100 / pág</SelectItem>
                    </SelectContent>
                </Select>

                <Button
                    type="button"
                    variant="outline"
                    size="icon"
                    class="bg-card"
                    aria-label="Recargar listado"
                    @click="reloadList"
                >
                    <RefreshCw
                        class="size-4"
                        :class="{ 'animate-spin': isNavigating }"
                    />
                </Button>

                <Button type="button" @click="openCreate">
                    <Plus class="size-4" />
                    Nuevo consultorio
                </Button>
            </div>
        </div>

        <div class="crud-table-card">
            <div class="overflow-x-auto">
                <table class="crud-table">
                    <thead>
                        <tr>
                            <th>Código</th>
                            <th>Consultorio</th>
                            <th>Ubicación</th>
                            <th>Descripción</th>
                            <th>Estado</th>
                            <th class="text-right">Acciones</th>
                        </tr>
                    </thead>

                    <TableSkeletonRows
                        v-if="isNavigating"
                        :columns="skeletonColumns"
                        :rows="6"
                    />

                    <tbody v-else-if="items.data.length === 0">
                        <tr>
                            <td
                                colspan="6"
                                class="py-12 text-center text-sm text-muted-foreground"
                            >
                                No se encontraron consultorios con los criterios
                                seleccionados.
                            </td>
                        </tr>
                    </tbody>

                    <tbody v-else>
                        <tr v-for="room in items.data" :key="room.id">
                            <td>
                                <span
                                    class="inline-flex items-center rounded-md border border-border bg-muted/60 px-2 py-0.5 font-mono text-xs font-semibold text-foreground tabular-nums"
                                >
                                    {{ room.code }}
                                </span>
                            </td>
                            <td>
                                <div class="flex items-center gap-2.5">
                                    <span
                                        class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary"
                                    >
                                        <Building2 class="size-4" />
                                    </span>
                                    <div class="min-w-0">
                                        <p
                                            class="truncate font-medium text-foreground"
                                        >
                                            {{ room.name }}
                                        </p>
                                        <p
                                            class="text-xs text-muted-foreground tabular-nums"
                                        >
                                            {{ room.schedulesCount }}
                                            {{
                                                room.schedulesCount === 1
                                                    ? 'agenda asociada'
                                                    : 'agendas asociadas'
                                            }}
                                        </p>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <div class="text-sm text-foreground">
                                    {{ room.floor || 'Sin piso' }}
                                </div>
                                <div class="text-xs text-muted-foreground">
                                    {{ room.wing || '—' }}
                                </div>
                            </td>
                            <td class="max-w-xs">
                                <p
                                    class="truncate text-sm text-muted-foreground"
                                    :title="
                                        richTextToPlainText(room.description)
                                    "
                                >
                                    {{
                                        richTextToPlainText(room.description) ||
                                        '—'
                                    }}
                                </p>
                            </td>
                            <td>
                                <div class="flex items-center gap-2">
                                    <button
                                        type="button"
                                        role="switch"
                                        :aria-checked="room.isActive"
                                        :aria-label="
                                            room.isActive
                                                ? `Desactivar ${room.name}`
                                                : `Activar ${room.name}`
                                        "
                                        class="status-switch"
                                        :class="
                                            room.isActive
                                                ? 'bg-primary'
                                                : 'bg-muted-foreground/30'
                                        "
                                        @click="toggleRoomActive(room)"
                                    >
                                        <span
                                            class="status-switch-thumb"
                                            :class="
                                                room.isActive
                                                    ? 'translate-x-4'
                                                    : 'translate-x-0.5'
                                            "
                                        />
                                    </button>
                                    <span
                                        class="text-xs font-medium"
                                        :class="
                                            room.isActive
                                                ? 'text-foreground'
                                                : 'text-muted-foreground'
                                        "
                                    >
                                        {{
                                            room.isActive
                                                ? 'Activo'
                                                : 'Inactivo'
                                        }}
                                    </span>
                                </div>
                            </td>
                            <td class="text-right">
                                <DropdownMenu>
                                    <DropdownMenuTrigger as-child>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            :aria-label="`Acciones para ${room.name}`"
                                        >
                                            <MoreVertical class="size-4" />
                                        </Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent align="end">
                                        <DropdownMenuItem
                                            @click="openEdit(room)"
                                        >
                                            <Pencil class="size-4" />
                                            Editar
                                        </DropdownMenuItem>
                                        <DropdownMenuItem
                                            class="text-destructive focus:text-destructive"
                                            @click="confirmDelete(room)"
                                        >
                                            <Trash class="size-4" />
                                            Eliminar
                                        </DropdownMenuItem>
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="crud-pagination">
                <p class="text-xs text-muted-foreground tabular-nums">
                    <template v-if="pagination.total > 0">
                        Mostrando {{ pagination.from ?? 0 }} a
                        {{ pagination.to ?? 0 }} de
                        {{ pagination.total }} resultados
                    </template>
                    <template v-else>0 resultados</template>
                </p>

                <div
                    v-if="pagination.last_page > 1"
                    class="flex items-center gap-1"
                >
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        :disabled="pagination.current_page <= 1"
                        @click="goToPage(pagination.current_page - 1)"
                    >
                        Anterior
                    </Button>
                    <Button
                        v-for="p in pageNumbers"
                        :key="p"
                        type="button"
                        size="sm"
                        :variant="
                            p === pagination.current_page
                                ? 'default'
                                : 'outline'
                        "
                        class="tabular-nums"
                        @click="goToPage(p)"
                    >
                        {{ p }}
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        :disabled="
                            pagination.current_page >= pagination.last_page
                        "
                        @click="goToPage(pagination.current_page + 1)"
                    >
                        Siguiente
                    </Button>
                </div>
            </div>
        </div>

        <!-- Sheet Crear / Editar Consultorio -->
        <Sheet v-model:open="open">
            <SheetContent class="overflow-y-auto sm:max-w-lg">
                <SheetHeader>
                    <SheetTitle>
                        {{
                            editingItem
                                ? 'Editar Consultorio'
                                : 'Nuevo Consultorio'
                        }}
                    </SheetTitle>
                    <SheetDescription>
                        {{
                            editingItem
                                ? 'Actualiza la identificación, ubicación física o disponibilidad del consultorio.'
                                : 'Registra un consultorio físico para habilitarlo en la programación de agendas médicas.'
                        }}
                    </SheetDescription>
                </SheetHeader>

                <form class="space-y-4 px-4 pt-4" @submit.prevent="submit">
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="room-code">
                                Código
                                <span class="text-destructive">*</span>
                            </Label>
                            <Input
                                id="room-code"
                                name="code"
                                v-model="form.code"
                                placeholder="Ej. CON-101"
                                required
                            />
                            <InputError :message="form.errors.code" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="room-name">
                                Nombre
                                <span class="text-destructive">*</span>
                            </Label>
                            <Input
                                id="room-name"
                                name="name"
                                v-model="form.name"
                                placeholder="Ej. Consultorio 101"
                                required
                            />
                            <InputError :message="form.errors.name" />
                        </div>
                    </div>

                    <div class="grid gap-3 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="room-floor">Piso / Nivel</Label>
                            <Input
                                id="room-floor"
                                name="floor"
                                v-model="form.floor"
                                placeholder="Ej. Piso 1"
                            />
                            <InputError :message="form.errors.floor" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="room-wing">Ala / Módulo</Label>
                            <Input
                                id="room-wing"
                                name="wing"
                                v-model="form.wing"
                                placeholder="Ej. Ala Norte"
                            />
                            <InputError :message="form.errors.wing" />
                        </div>
                    </div>

                    <div class="grid gap-2">
                        <Label for="room-description">
                            Descripción / Equipamiento
                        </Label>
                        <RichTextEditor
                            id="room-description"
                            name="description"
                            v-model="form.description"
                            min-height="96px"
                            :invalid="Boolean(form.errors.description)"
                            placeholder="Ej. Consulta general equipada con camilla, tensiómetro y balanza..."
                        />
                        <InputError :message="form.errors.description" />
                    </div>

                    <div
                        class="flex items-center justify-between rounded-lg border border-border bg-muted/25 px-3.5 py-2.5"
                    >
                        <div>
                            <Label for="room-active">Consultorio activo</Label>
                            <p class="text-xs text-muted-foreground">
                                Solo los consultorios activos aparecen como
                                disponibles al crear agendas.
                            </p>
                        </div>
                        <button
                            id="room-active"
                            type="button"
                            role="switch"
                            :aria-checked="form.is_active"
                            aria-label="Activar o desactivar consultorio"
                            class="status-switch"
                            :class="
                                form.is_active
                                    ? 'bg-primary'
                                    : 'bg-muted-foreground/30'
                            "
                            @click="form.is_active = !form.is_active"
                        >
                            <span
                                class="status-switch-thumb"
                                :class="
                                    form.is_active
                                        ? 'translate-x-4'
                                        : 'translate-x-0.5'
                                "
                            />
                        </button>
                    </div>

                    <SheetFooter class="crud-sheet-footer">
                        <SheetClose as-child>
                            <Button type="button" variant="outline">
                                Cancelar
                            </Button>
                        </SheetClose>
                        <Button type="submit" :disabled="form.processing">
                            {{
                                editingItem
                                    ? 'Guardar cambios'
                                    : 'Crear consultorio'
                            }}
                        </Button>
                    </SheetFooter>
                </form>
            </SheetContent>
        </Sheet>

        <!-- Dialog Eliminar -->
        <Dialog v-model:open="deleteDialogOpen">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Eliminar consultorio</DialogTitle>
                    <DialogDescription>
                        ¿Confirmas que deseas eliminar
                        <strong>{{ itemToDelete?.name }}</strong>
                        ({{ itemToDelete?.code }})? El registro dejará de estar
                        disponible para nuevas agendas.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <DialogClose as-child>
                        <Button type="button" variant="outline">
                            Cancelar
                        </Button>
                    </DialogClose>
                    <Button
                        type="button"
                        variant="destructive"
                        @click="performDelete"
                    >
                        Eliminar
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
