<script setup lang="ts">
import { Form, Head, router, usePage } from '@inertiajs/vue3';
import { MoreVertical, Pencil, Plus, Search, Trash } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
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
import { index, store, update, destroy } from '@/routes/permissions';
import type { PermissionModel } from '@/types/permissions';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: dashboard().url },
            { title: 'Permisos', href: index().url },
        ],
    }),
});

type Props = {
    items: {
        data: PermissionModel[];
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
        from: number;
        to: number;
    };
    item?: PermissionModel;
    availableModules?: string[];
    filters?: {
        search?: string;
        module?: string;
        per_page?: number;
    };
};

const props = withDefaults(defineProps<Props>(), {
    availableModules: () => [],
});

const filters = computed<{ search?: string; module?: string; per_page?: number }>(
    () => props.filters ?? {},
);

const availableModules = computed<string[]>(() => props.availableModules);
const selectedModule = ref<string>(
    props.filters?.module && props.filters.module !== ''
        ? props.filters.module
        : 'all',
);

const open = ref(false);
const editingItem = ref<PermissionModel | null>(props.item ?? null);
const deleteDialogOpen = ref(false);
const itemToDelete = ref<PermissionModel | null>(null);
const search = ref<string>(props.filters?.search ?? '');
const perPage = ref<string>(
    props.filters?.per_page && [10, 50, 100].includes(props.filters.per_page)
        ? String(props.filters.per_page)
        : '10',
);
const isLoading = ref(false);

const skeletonColumns: TableSkeletonColumn[] = [
    { variant: 'text', widthClass: 'w-28' },
    { variant: 'text', widthClass: 'w-36' },
    { variant: 'badge', widthClass: 'w-24' },
    { variant: 'text' },
    { variant: 'actions', align: 'right' },
];

let searchDebounce: ReturnType<typeof setTimeout> | null = null;

function applyFilters() {
    const query: Record<string, string | number> = { page: 1 };

    if (search.value.trim() !== '') {
        query.search = search.value;
    }

    if (selectedModule.value !== 'all') {
        query.module = selectedModule.value;
    }

    if (perPage.value !== '10') {
        query.per_page = perPage.value;
    }

    router.get(index().url, query, {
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
    router.get(
        index().url,
        { ...filters.value, page: pageNumber },
        {
            preserveState: true,
            preserveScroll: true,
            onStart: () => {
                isLoading.value = true;
            },
            onFinish: () => {
                isLoading.value = false;
            },
        },
    );
}

watch(search, () => {
    if (searchDebounce) {
        clearTimeout(searchDebounce);
    }

    searchDebounce = setTimeout(() => applyFilters(), 300);
});

watch(selectedModule, () => applyFilters());
watch(perPage, () => applyFilters());

function openEditSheet(item: PermissionModel) {
    editingItem.value = item;
    open.value = true;
}

function confirmDelete(item: PermissionModel) {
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
    <Head title="Permisos" />

    <div class="crud-page">
        <div class="crud-header">
            <Heading
                variant="page"
                title="Permisos"
                description="Gestiona los permisos del sistema"
            />
            <div class="crud-toolbar">
                <div class="crud-search-input">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-2.5 h-4 w-4 -translate-y-1/2 text-muted-foreground"
                    />
                    <Input
                        id="permissions-search"
                        name="search"
                        v-model="search"
                        type="search"
                        placeholder="Buscar por nombre o slug..."
                        class="bg-card pl-8"
                    />
                </div>
                <div class="flex items-center gap-2">
                    <Select v-model="selectedModule">
                        <SelectTrigger class="w-full bg-card sm:w-40">
                            <SelectValue placeholder="Todos los módulos" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all"
                                >Todos los módulos</SelectItem
                            >
                            <SelectItem
                                v-for="module in availableModules"
                                :key="module"
                                :value="module"
                            >
                                {{ module }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                    <Sheet v-model:open="open">
                        <SheetTrigger as-child>
                            <Button
                                class="shrink-0"
                                @click="editingItem = null"
                            >
                                <Plus class="h-4 w-4" />
                                Nuevo permiso
                            </Button>
                        </SheetTrigger>
                    <SheetContent>
                        <SheetHeader>
                            <SheetTitle
                                >{{
                                    editingItem ? 'Editar' : 'Crear'
                                }}
                                Permiso</SheetTitle
                            >
                            <SheetDescription>
                                {{
                                    editingItem
                                        ? 'Actualiza el permiso.'
                                        : 'Crea un nuevo permiso.'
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
                            class="space-y-6 px-4"
                            v-slot="{ errors, processing }"
                            @success="
                                open = false;
                                editingItem = null;
                            "
                        >
                            <div class="grid gap-2">
                                <Label for="name">Nombre</Label>
                                <Input
                                    id="name"
                                    name="name"
                                    :default-value="editingItem?.name"
                                    placeholder="Ver"
                                    required
                                />
                                <InputError :message="errors.name" />
                            </div>
                            <div class="grid gap-2">
                                <Label for="slug">Slug</Label>
                                <Input
                                    id="slug"
                                    name="slug"
                                    :default-value="editingItem?.slug"
                                    placeholder="module.action"
                                    required
                                />
                                <InputError :message="errors.slug" />
                            </div>
                            <div class="grid gap-2">
                                <Label for="module">Módulo</Label>
                                <Input
                                    id="module"
                                    name="module"
                                    :default-value="editingItem?.module"
                                    placeholder="users"
                                    required
                                />
                                <InputError :message="errors.module" />
                            </div>
                            <div class="grid gap-2">
                                <Label for="description">Descripción</Label>
                                <textarea
                                    id="description"
                                    name="description"
                                    :default-value="
                                        editingItem?.description ?? ''
                                    "
                                    placeholder="Qué permite este permiso"
                                    class="crud-textarea"
                                />
                                <InputError :message="errors.description" />
                            </div>
                            <SheetFooter class="crud-sheet-footer">
                                <SheetClose as-child>
                                    <Button type="button" variant="outline">Cancelar</Button>
                                </SheetClose>
                                <Button type="submit" :disabled="processing">
                                    {{ editingItem ? 'Actualizar' : 'Crear' }}
                                </Button>
                            </SheetFooter>
                        </Form>
                    </SheetContent>
                </Sheet>
                </div>
            </div>
        </div>

        <Dialog
            :open="deleteDialogOpen"
            @update:open="(v) => (deleteDialogOpen = v)"
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Eliminar Permiso</DialogTitle>
                    <DialogDescription>
                        ¿Estás seguro de que quieres eliminar "{{
                            itemToDelete?.name
                        }}" ({{ itemToDelete?.slug }})? Esta acción no se
                        puede deshacer.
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

        <div class="crud-table-card" :aria-busy="isLoading">
            <table class="crud-table">
                <thead class="crud-table-head">
                    <tr>
                        <th class="crud-table-th">Nombre</th>
                        <th class="crud-table-th">Slug</th>
                        <th class="crud-table-th">Módulo</th>
                        <th class="crud-table-th">Descripción</th>
                        <th class="crud-table-th text-right">Acciones</th>
                    </tr>
                </thead>
                <TableSkeletonRows
                    v-if="isLoading"
                    :columns="skeletonColumns"
                    :rows="items.data.length || 6"
                    label="Cargando permisos..."
                />
                <tbody v-else class="crud-table-body">
                    <tr v-for="item in items.data" :key="item.id" class="crud-table-row">
                        <td class="crud-table-cell font-medium text-foreground">{{ item.name }}</td>
                        <td class="crud-table-cell text-muted-foreground">
                            {{ item.slug }}
                        </td>
                        <td class="crud-table-cell">
                            <span
                                class="inline-flex items-center rounded-full border border-transparent bg-secondary px-2.5 py-0.5 text-xs font-semibold text-secondary-foreground"
                            >
                                {{ item.module }}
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
                            No se encontraron permisos.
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
                    <span class="text-sm text-muted-foreground">Por página</span>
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
                        :disabled="isLoading || items.current_page >= items.last_page"
                        @click="navigateToPage(items.current_page + 1)"
                    >
                        Siguiente
                    </Button>
                </div>
            </div>
        </div>
    </div>
</template>
