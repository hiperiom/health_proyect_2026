<script setup lang="ts">
import { Form, Head, router, usePage } from '@inertiajs/vue3';
import { MoreVertical, Pencil, Plus, Search, Trash } from '@lucide/vue';
import { ref, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import TableSkeletonRows from '@/components/TableSkeletonRows.vue';
import type { TableSkeletonColumn } from '@/components/TableSkeletonRows.vue';
import { Button } from '@/components/ui/button';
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
    SheetTrigger,
} from '@/components/ui/sheet';
import { dashboard } from '@/routes';
import { destroy, index, store, update } from '@/routes/modules';
import type { ModuleModel, ModuleTypeOption } from '@/types/modules';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: dashboard().url },
            { title: 'Módulos', href: index().url },
        ],
    }),
});

usePage();

type Props = {
    items: {
        data: ModuleModel[];
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
        from: number | null;
        to: number | null;
    };
    item?: ModuleModel;
    availableTypes?: ModuleTypeOption[];
    filters?: {
        search?: string;
        type?: string;
        per_page?: number;
    };
};

const props = withDefaults(defineProps<Props>(), {
    availableTypes: () => [],
});

const open = ref(false);
const editingItem = ref<ModuleModel | null>(props.item ?? null);
const selectedType = ref<string>(props.item?.type ?? 'crud');
const deleteDialogOpen = ref(false);
const itemToDelete = ref<ModuleModel | null>(null);
const search = ref<string>(props.filters?.search ?? '');
const typeFilter = ref<string>(
    props.filters?.type && props.filters.type !== ''
        ? props.filters.type
        : 'all',
);
const perPage = ref<string>(
    props.filters?.per_page && [10, 50, 100].includes(props.filters.per_page)
        ? String(props.filters.per_page)
        : '10',
);
const isLoading = ref(false);

const skeletonColumns: TableSkeletonColumn[] = [
    { variant: 'text', widthClass: 'w-32' },
    { variant: 'text', widthClass: 'w-36' },
    { variant: 'badge' },
    { variant: 'text' },
    { variant: 'actions', align: 'right' },
];

let searchDebounce: ReturnType<typeof setTimeout> | null = null;

function buildQuery(pageNumber: number): Record<string, string | number> {
    const query: Record<string, string | number> = { page: pageNumber };

    if (search.value.trim() !== '') {
        query.search = search.value;
    }

    if (typeFilter.value !== 'all') {
        query.type = typeFilter.value;
    }

    if (perPage.value !== '10') {
        query.per_page = perPage.value;
    }

    return query;
}

function applyFilters() {
    router.get(index().url, buildQuery(1), {
        preserveState: true,
        replace: true,
        preserveScroll: true,
        onStart: () => {
            isLoading.value = true;
        },
        onFinish: () => {
            isLoading.value = false;
        },
    });
}

function navigateToPage(pageNumber: number) {
    router.get(index().url, buildQuery(pageNumber), {
        preserveState: true,
        preserveScroll: true,
        onStart: () => {
            isLoading.value = true;
        },
        onFinish: () => {
            isLoading.value = false;
        },
    });
}

watch(search, () => {
    if (searchDebounce) {
        clearTimeout(searchDebounce);
    }

    searchDebounce = setTimeout(() => applyFilters(), 300);
});
watch(typeFilter, () => applyFilters());
watch(perPage, () => applyFilters());

function openCreateSheet() {
    editingItem.value = null;
    selectedType.value = 'crud';
}

function openEditSheet(item: ModuleModel) {
    editingItem.value = item;
    selectedType.value = item.type || 'crud';
    open.value = true;
}

function confirmDelete(item: ModuleModel) {
    itemToDelete.value = item;
    deleteDialogOpen.value = true;
}

function deleteItem() {
    if (!itemToDelete.value) {
        return;
    }

    router.delete(destroy({ item: itemToDelete.value.id }), {
        preserveScroll: true,
        onSuccess: () => {
            deleteDialogOpen.value = false;
            itemToDelete.value = null;
        },
    });
}
</script>

<template>
    <div class="crud-page">
        <Head title="Módulos" />

        <div class="crud-header">
            <Heading
                variant="page"
                title="Módulos"
                description="Administra los módulos del sistema y clasifica su tipo funcional."
            />
            <div class="crud-toolbar">
                <div class="crud-search-input">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-2.5 h-4 w-4 -translate-y-1/2 text-muted-foreground"
                    />
                    <Input
                        id="modules-search"
                        name="search"
                        v-model="search"
                        type="search"
                        placeholder="Buscar por nombre o descripción..."
                        class="bg-card pl-8"
                    />
                </div>

                <Select v-model="typeFilter">
                    <SelectTrigger
                        class="w-40 bg-card"
                        aria-label="Filtrar por tipo de módulo"
                    >
                        <SelectValue placeholder="Todos los tipos" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">Todos los tipos</SelectItem>
                        <SelectItem
                            v-for="opt in availableTypes"
                            :key="opt.value"
                            :value="opt.value"
                        >
                            {{ opt.label }}
                        </SelectItem>
                    </SelectContent>
                </Select>

                <Sheet v-model:open="open">
                    <SheetTrigger as-child>
                        <Button class="shrink-0" @click="openCreateSheet">
                            <Plus class="h-4 w-4" />
                            Nuevo módulo
                        </Button>
                    </SheetTrigger>
                    <SheetContent class="overflow-y-auto">
                        <SheetHeader>
                            <SheetTitle>
                                {{ editingItem ? 'Editar' : 'Crear' }} Módulo
                            </SheetTitle>
                            <SheetDescription>
                                {{
                                    editingItem
                                        ? 'Actualiza el tipo, nombre visible y descripción del módulo.'
                                        : 'Crea un nuevo módulo indicando su tipo funcional.'
                                }}
                            </SheetDescription>
                        </SheetHeader>
                        <Form
                            :key="editingItem?.id ?? 'create'"
                            v-bind="
                                editingItem
                                    ? update.form({ item: editingItem.id })
                                    : store.form()
                            "
                            class="space-y-5 px-4 pt-4"
                            v-slot="{ errors, processing }"
                            @success="
                                open = false;
                                editingItem = null;
                                selectedType = 'crud';
                            "
                        >
                            <div class="grid gap-2">
                                <Label for="name">Nombre (PascalCase)</Label>
                                <Input
                                    id="name"
                                    name="name"
                                    :default-value="editingItem?.name"
                                    placeholder="UsersProfile"
                                    required
                                />
                                <InputError :message="errors.name" />
                                <p class="text-xs text-muted-foreground">
                                    Debe comenzar con una letra mayúscula al
                                    crear (ej. "UsersProfile", "OrderItem").
                                </p>
                            </div>

                            <div class="grid gap-2">
                                <Label for="display_name">
                                    Nombre visible (barra lateral)
                                </Label>
                                <Input
                                    id="display_name"
                                    name="display_name"
                                    :default-value="
                                        editingItem?.display_name ?? ''
                                    "
                                    placeholder="Usuarios (se muestra en la barra lateral)"
                                />
                                <InputError :message="errors.display_name" />
                                <p class="text-xs text-muted-foreground">
                                    Opcional. Etiqueta legible que se muestra en
                                    la barra lateral. Por defecto usa el nombre
                                    en formato título.
                                </p>
                            </div>

                            <div class="grid gap-2">
                                <Label for="module-type">
                                    Tipo <span class="text-destructive">*</span>
                                </Label>
                                <input
                                    type="hidden"
                                    name="type"
                                    :value="selectedType"
                                />
                                <Select v-model="selectedType">
                                    <SelectTrigger
                                        id="module-type"
                                        class="w-full"
                                    >
                                        <SelectValue
                                            placeholder="Seleccione un tipo"
                                        />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem
                                            v-for="opt in availableTypes"
                                            :key="opt.value"
                                            :value="opt.value"
                                        >
                                            {{ opt.label }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <InputError :message="errors.type" />
                            </div>

                            <div class="grid gap-2">
                                <Label for="description">Descripción</Label>
                                <textarea
                                    id="description"
                                    name="description"
                                    :default-value="
                                        editingItem?.description ?? ''
                                    "
                                    placeholder="Para qué sirve este módulo"
                                    class="crud-textarea min-h-[100px]"
                                />
                                <InputError :message="errors.description" />
                            </div>

                            <SheetFooter class="crud-sheet-footer">
                                <SheetClose as-child>
                                    <Button type="button" variant="outline">
                                        Cancelar
                                    </Button>
                                </SheetClose>
                                <Button type="submit" :disabled="processing">
                                    {{
                                        editingItem
                                            ? 'Actualizar'
                                            : 'Generar módulo'
                                    }}
                                </Button>
                            </SheetFooter>
                        </Form>
                    </SheetContent>
                </Sheet>
            </div>
        </div>

        <Dialog
            :open="deleteDialogOpen"
            @update:open="(v) => (deleteDialogOpen = v)"
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Eliminar Módulo</DialogTitle>
                    <DialogDescription>
                        ¿Estás seguro de que quieres eliminar "{{
                            itemToDelete?.name
                        }}"? Los archivos CRUD generados permanecerán en el
                        disco; solo se eliminará el registro de la tabla de
                        módulos.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button variant="outline">Cancelar</Button>
                    </DialogClose>
                    <Button variant="destructive" @click="deleteItem">
                        Eliminar
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <div class="clinic-mobile-card-list d-md-none" :aria-busy="isLoading">
            <template v-if="isLoading">
                <div
                    v-for="idx in items.data.length || 4"
                    :key="`modules-mobile-skel-${idx}`"
                    class="clinic-mobile-record-card"
                    aria-hidden="true"
                >
                    <div class="clinic-mobile-record-header">
                        <span class="clinic-skeleton" style="width: 55%; height: 1rem" />
                        <span class="clinic-skeleton" style="width: 4.5rem; height: 1.35rem; border-radius: 9999px" />
                    </div>
                    <span class="clinic-skeleton" style="width: 85%; height: 0.9rem" />
                </div>
            </template>

            <div v-else-if="!items.data.length" class="clinic-mobile-record-empty">
                No se encontraron módulos.
            </div>

            <article
                v-for="item in items.data"
                v-else
                :key="`modules-mobile-${item.id}`"
                class="clinic-mobile-record-card is-tappable"
                tabindex="0"
                @click="openEditSheet(item)"
                @keydown.enter.prevent="openEditSheet(item)"
            >
                <div class="clinic-mobile-record-header">
                    <div class="min-w-0">
                        <div class="clinic-text-sm fw-semibold text-body text-break">
                            {{ item.display_name ?? item.name }}
                        </div>
                        <div class="clinic-text-xs text-body-secondary font-monospace text-break">
                            {{ item.name }}
                        </div>
                    </div>
                    <span
                        class="badge rounded-pill clinic-text-xs fw-medium flex-shrink-0"
                        :class="item.typeBadgeClass || 'bg-primary-subtle text-primary-emphasis'"
                    >
                        {{ item.typeLabel || 'CRUD' }}
                    </span>
                </div>

                <div class="clinic-mobile-record-meta-item">
                    <span class="clinic-mobile-record-meta-label">Descripción</span>
                    <span class="clinic-mobile-record-meta-value">
                        {{ item.description || '—' }}
                    </span>
                </div>

                <div class="clinic-mobile-record-footer">
                    <span class="clinic-text-xs text-body-secondary">Módulo registrado</span>
                    <div class="clinic-mobile-record-actions">
                        <button
                            type="button"
                            class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1"
                            style="min-height: 2.75rem"
                            @click.stop="openEditSheet(item)"
                        >
                            <Pencil :size="14" aria-hidden="true" />
                            <span>Editar</span>
                        </button>
                        <button
                            type="button"
                            class="btn btn-sm btn-outline-danger d-inline-flex align-items-center justify-content-center"
                            style="min-width: 2.75rem; min-height: 2.75rem"
                            :aria-label="`Eliminar ${item.name}`"
                            @click.stop="confirmDelete(item)"
                        >
                            <Trash :size="15" aria-hidden="true" />
                        </button>
                    </div>
                </div>
            </article>
        </div>

        <div class="crud-table-card d-none d-md-block" :aria-busy="isLoading">
            <table class="crud-table">
                <thead class="crud-table-head">
                    <tr>
                        <th class="crud-table-th">Nombre</th>
                        <th class="crud-table-th">Nombre visible</th>
                        <th class="crud-table-th">Tipo</th>
                        <th class="crud-table-th">Descripción</th>
                        <th class="crud-table-th text-right">Acciones</th>
                    </tr>
                </thead>
                <TableSkeletonRows
                    v-if="isLoading"
                    :columns="skeletonColumns"
                    :rows="items.data.length || 6"
                    label="Cargando módulos..."
                />
                <tbody v-else class="crud-table-body">
                    <tr
                        v-for="item in items.data"
                        :key="item.id"
                        class="crud-table-row"
                    >
                        <td class="crud-table-cell font-medium text-foreground">
                            {{ item.name }}
                        </td>
                        <td class="crud-table-cell">
                            {{ item.display_name ?? '—' }}
                        </td>
                        <td class="crud-table-cell whitespace-nowrap">
                            <span
                                class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium"
                                :class="
                                    item.typeBadgeClass ||
                                    'bg-primary/10 text-primary'
                                "
                            >
                                {{ item.typeLabel || 'CRUD' }}
                            </span>
                        </td>
                        <td class="crud-table-cell text-muted-foreground">
                            {{ item.description || '—' }}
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
                                            @click="openEditSheet(item)"
                                        >
                                            <Pencil class="mr-2 h-4 w-4" />
                                            Editar
                                        </DropdownMenuItem>
                                        <DropdownMenuItem
                                            class="text-destructive focus:text-destructive"
                                            @click="confirmDelete(item)"
                                        >
                                            <Trash class="mr-2 h-4 w-4" />
                                            Eliminar
                                        </DropdownMenuItem>
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            </div>
                        </td>
                    </tr>
                    <tr v-if="!items.data.length">
                        <td colspan="5" class="crud-table-empty">
                            No se encontraron módulos.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="crud-pagination">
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
                    <Select v-model="perPage">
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
                        :disabled="isLoading || items.current_page <= 1"
                        @click="navigateToPage(items.current_page - 1)"
                    >
                        Anterior
                    </Button>
                    <Button
                        variant="outline"
                        size="sm"
                        class="bg-card"
                        :disabled="
                            isLoading || items.current_page >= items.last_page
                        "
                        @click="navigateToPage(items.current_page + 1)"
                    >
                        Siguiente
                    </Button>
                </div>
            </div>
        </div>
    </div>
</template>
