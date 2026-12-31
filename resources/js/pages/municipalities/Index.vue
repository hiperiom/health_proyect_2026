<script setup lang="ts">
    import { driver } from 'driver.js';
    import 'driver.js/dist/driver.css';
    import { computed, ref, watch } from 'vue';

    import { 
        Form, 
        Head, 
        router, 
        usePage 
    } from '@inertiajs/vue3';

    import { 
        CircleCheck, 
        Key, 
        MoreVertical, 
        Pencil, 
        Plus, 
        Search, 
        Shield, 
        Trash, 
        HelpCircle 
    } from '@lucide/vue';

    import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
    import { Button } from '@/components/ui/button';
    import { Dialog, DialogClose, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
    import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
    import { Input } from '@/components/ui/input';
    import { Label } from '@/components/ui/label';
    import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
    import { Sheet, SheetClose, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle, SheetTrigger } from '@/components/ui/sheet';

    import Heading from '@/components/Heading.vue';
    import InputError from '@/components/InputError.vue';
    import TableSkeletonRows from '@/components/TableSkeletonRows.vue';
    import type { TableSkeletonColumn } from '@/components/TableSkeletonRows.vue';
    import type { Municipality } from '@/types/municipalities';
    import { dashboard } from '@/routes';
    import { index, store, update, destroy, toggleActive as toggleActiveRoute } from '@/routes/municipalities';

    defineOptions({
        layout: () => ({
            breadcrumbs: [
                { title: 'Panel Principal', href: dashboard().url },
                { title: 'Municipios', href: index().url },
            ],
        }),
    });

    const page = usePage();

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
            data: Municipality[];
            meta?: PaginationMeta;
        };
        filters?: { search?: string; status?: string; per_page?: number; };
    };

    const props = withDefaults(defineProps<Props>(), {});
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
    const open = ref(false);
    const editingItem = ref<Municipality | null>(null);
    const deleteDialogOpen = ref(false);
    const itemToDelete = ref<Municipality | null>(null);
    const search = ref<string>(props.filters?.search ?? '');
    const statusFilter = ref<string>(
        props.filters?.status && ['active', 'inactive'].includes(props.filters.status)
            ? props.filters.status
            : 'all',
    );
    const perPage = ref<string>(props.filters?.per_page && [10, 25, 50, 100].includes(props.filters.per_page) ? String(props.filters.per_page) : '10');
    const isLoading = ref(false);

    const skeletonColumns: TableSkeletonColumn[] = [
        { variant: 'text', widthClass: 'w-32' },
        { variant: 'text', widthClass: 'w-28' },
        { variant: 'text' },
        { variant: 'text', widthClass: 'w-16' },
        { variant: 'switch-label' },
        { variant: 'actions', align: 'right' },
    ];

    let searchDebounce: ReturnType<typeof setTimeout> | null = null;

    function buildQuery(pageNumber: number): Record<string, string | number> {
        const query: Record<string, string | number> = { page: pageNumber };
        if (search.value.trim() !== '') query.search = search.value.trim();
        if (statusFilter.value !== 'all') query.status = statusFilter.value;
        if (perPage.value !== '10') query.per_page = perPage.value;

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
        router.get(
            index().url,
            buildQuery(pageNumber),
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
        if (searchDebounce) clearTimeout(searchDebounce);
        searchDebounce = setTimeout(() => applyFilters(), 300);
    });
    watch(statusFilter, () => applyFilters());
    watch(perPage, () => applyFilters());

    function openEditSheet(item: Municipality) { editingItem.value = item; open.value = true; }
    function toggleItemStatus(item: Municipality) {
        router.patch(
            toggleActiveRoute({ item: item.id }).url,
            {},
            {
                preserveScroll: true,
                preserveState: true,
            },
        );
    }
    function confirmDelete(item: Municipality) { itemToDelete.value = item; deleteDialogOpen.value = true; }
    function deleteItem() {
        if (!itemToDelete.value) return;
        router.delete(destroy({ item: itemToDelete.value.id }), {
            preserveScroll: true,
            onSuccess: () => { deleteDialogOpen.value = false; itemToDelete.value = null; },
        });
    }
    function closeSheet() { open.value = false; editingItem.value = null; }
    const startTour = () => {
        const driverObj = driver({
            showProgress: true,
            animate: true,
            allowClose: true,
            overlayOpacity: 0.5,
            nextBtnText: 'Siguiente →',
            prevBtnText: '← Anterior',
            doneBtnText: 'Finalizar',
            steps: [
                {
                    popover: {
                        title: '¡Bienvenidos!',
                        description: 'Bienvenidos al módulo Municipios. Esta es una guia rápida sobre el uso de esta pantalla.',
                    },
                },
                {
                    element: '#tour-search',
                    popover: {
                        title: '🔍 Buscar Municipio',
                        description: 'Escribe la Municipio para filtrar la lista en tiempo real.',
                        side: 'left',
                        align: 'start',
                    },
                },
                {
                    element: '#tour-new-btn',
                    popover: {
                        title: '➕ Crear Municipio',
                        description: 'Al hacer clic aquí, se abrirá un panel lateral para registrar una nueva Municipio. ¡Vamos a abrirlo!',
                        side: 'left',
                        align: 'start',
                        onNextClick: () => {
                            // Abrimos el Sheet en modo CREACIÓN
                            editingItem.value = null;
                            open.value = true;
                            // Esperamos un poco a que el DOM se actualice y avanzamos
                            setTimeout(() => driverObj.moveNext(), 300);
                        },
                    },
                },
                {
                    element: '#tour-form',
                    popover: {
                        title: '📝 Completa los datos del formulario',
                        description: 'Rellena toda la información requerida por el formulario. Los datos sin el asterisco pueden ser omitidos.',
                        side: 'left',
                        align: 'start',
                    },
                },
                {
                    element: '#tour-sheet-footer',
                    popover: {
                        title: '💾 Guardar o Cancelar',
                        description: 'Usa "Guardar" para guardar la nueva Municipio, o "Cancelar" para descartar los cambios y cerrar el panel.',
                        side: 'top',
                        align: 'center',
                        onNextClick: () => {
                            // Cerramos el Sheet antes de avanzar a la tabla
                            open.value = false;
                            setTimeout(() => driverObj.moveNext(), 300);
                        },
                    },
                },
                {
                    element: '#tour-table',
                    popover: {
                        title: '📋 Tabla de Registros',
                        description: 'Aquí se listan las Municipios.',
                        side: 'top',
                        align: 'start',
                    },
                },
                {
                    element: '#tour-actions',
                    popover: {
                        title: '⚙️ Acciones por Municipio',
                        description: 'Usa este menú (icono de 3 puntos) para Editar o Eliminar un Municipio en específico.',
                        side: 'left',
                        align: 'start',
                    },
                },
                {
                    element: '#tour-pagination',
                    popover: {
                        title: '📄 Paginación y Controles',
                        description: 'Navega entre las páginas y ajusta la cantidad de registros que deseas ver por página (10, 50, 100).',
                        side: 'top',
                        align: 'end',
                    },
                },
            ],
        });

        driverObj.drive();
    };  
</script>
<template>
    <Head title="Municipios" />
    <div class="crud-page">
        <div class="crud-header">
            <Heading
                variant="page"
                title="Municipios"
                description="Gestión y administración de municipios."
            />
            <div class="crud-toolbar">
                <div class="crud-search-input" id="tour-search">
                    <Search class="pointer-events-none absolute top-1/2 left-2.5 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                    <Input id="municipalities-search" name="search" v-model="search" type="search" placeholder="Buscar por municipio..." class="bg-card pl-8" />
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <Select v-model="statusFilter">
                        <SelectTrigger class="w-40 bg-card" aria-label="Filtrar por estatus">
                            <SelectValue placeholder="Todos los estatus" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">Todos los estatus</SelectItem>
                            <SelectItem value="active">Activos</SelectItem>
                            <SelectItem value="inactive">Inactivos</SelectItem>
                        </SelectContent>
                    </Select>
                    <Sheet v-model:open="open">
                        <SheetTrigger as-child id="tour-new-btn">
                            <Button @click="editingItem = null"><Plus class="h-4 w-4" /> Nuevo municipio</Button>
                        </SheetTrigger>
                    <SheetContent>
                        <SheetHeader>
                            <SheetTitle>{{ editingItem ? 'Editar' : 'Crear' }} Municipio</SheetTitle>
                            <SheetDescription>{{ editingItem ? 'Actualizar' : 'Crear una nueva' }} Municipio.</SheetDescription>
                        </SheetHeader>
                        <Form :key="editingItem?.id ?? 'create'" v-bind="editingItem ? update.form({ item: editingItem.id }) : store.form()" class="space-y-6 px-4 mt-4" v-slot="{ errors, processing }" @success="closeSheet">
                            <div id="tour-form" class="space-y-4">
                                <div class="grid gap-2">
                                    <Label for="name">Nombre <span class="text-destructive">*</span></Label>
                                    <Input id="name" name="name" :default-value="editingItem?.name" placeholder="Municipio" required />
                                    <InputError :message="errors.name" />
                                </div>
                                <div class="grid gap-2">
                                    <Label for="description">Descripción</Label>
                                    <Input id="description" name="description" :default-value="editingItem?.description ?? ''" placeholder="Descripción" />
                                    <InputError :message="errors.description" />
                                </div>
                                <div class="grid gap-2">
                                    <Label for="value">Valor</Label>
                                    <Input id="value" name="value" :default-value="editingItem?.value ?? ''" placeholder="Valor" />
                                    <InputError :message="errors.value" />
                                </div>
                            </div>

                            <SheetFooter id="tour-sheet-footer" class="crud-sheet-footer">
                                <SheetClose as-child><Button type="button" variant="outline">Cancelar</Button></SheetClose>
                                <Button type="submit" :disabled="processing">{{ editingItem ? 'Actualizar' : 'Guardar' }}</Button>
                            </SheetFooter>
                        </Form>
                    </SheetContent>
                </Sheet>
                    <Button variant="outline" size="icon" class="shrink-0 bg-card" @click="startTour" aria-label="Guía del módulo" title="Guía del módulo">
                        <HelpCircle class="h-4 w-4" />
                    </Button>
                </div>
            </div>
        </div>
        
        <Dialog :open="deleteDialogOpen" @update:open="(v) => (deleteDialogOpen = v)">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Eliminar Municipio</DialogTitle>
                    <DialogDescription>¿Estás seguro que quieres eliminar "{{ itemToDelete?.name }}"? Esta acción no se puede revertir.</DialogDescription>
                </DialogHeader>
                <DialogFooter class="gap-2">
                    <DialogClose as-child><Button variant="secondary">Cancelar</Button></DialogClose>
                    <Button variant="destructive" @click="deleteItem">Eliminar</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <div class="clinic-mobile-card-list d-md-none" :aria-busy="isLoading">
            <template v-if="isLoading">
                <div
                    v-for="idx in items.data.length || 4"
                    :key="`mun-mobile-skel-${idx}`"
                    class="clinic-mobile-record-card"
                    aria-hidden="true"
                >
                    <div class="clinic-mobile-record-header">
                        <span class="clinic-skeleton" style="width: 55%; height: 1rem" />
                        <span class="clinic-skeleton" style="width: 4rem; height: 1.35rem; border-radius: 9999px" />
                    </div>
                    <span class="clinic-skeleton" style="width: 80%; height: 0.9rem" />
                </div>
            </template>

            <div v-else-if="!items.data.length" class="clinic-mobile-record-empty">
                No se encontraron municipios.
            </div>

            <article
                v-for="item in items.data"
                v-else
                :key="`mun-mobile-${item.id}`"
                class="clinic-mobile-record-card is-tappable"
                tabindex="0"
                @click="openEditSheet(item)"
                @keydown.enter.prevent="openEditSheet(item)"
            >
                <div class="clinic-mobile-record-header">
                    <div class="clinic-text-sm fw-semibold text-body min-w-0">
                        {{ item.name }}
                    </div>
                    <span class="badge rounded-pill bg-primary-subtle text-primary-emphasis border border-primary-subtle clinic-text-xs flex-shrink-0">
                        {{ item.stateName ?? '—' }}
                    </span>
                </div>

                <div class="clinic-mobile-record-meta">
                    <div class="clinic-mobile-record-meta-item">
                        <span class="clinic-mobile-record-meta-label">Valor</span>
                        <span class="clinic-mobile-record-meta-value font-monospace">
                            {{ item.value || '—' }}
                        </span>
                    </div>
                    <div class="clinic-mobile-record-meta-item">
                        <span class="clinic-mobile-record-meta-label">Descripción</span>
                        <span class="clinic-mobile-record-meta-value">
                            {{ item.description || '—' }}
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
                            :class="item.isActive ? 'bg-primary' : 'bg-muted-foreground/30'"
                            @click.stop="toggleItemStatus(item)"
                        >
                            <span
                                class="status-switch-thumb"
                                :class="item.isActive ? 'translate-x-4' : 'translate-x-0.5'"
                            />
                        </button>
                        <span class="clinic-text-xs fw-medium" :class="item.isActive ? 'text-primary' : 'text-body-secondary'">
                            {{ item.isActive ? 'Activo' : 'Inactivo' }}
                        </span>
                    </div>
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

        <div class="crud-table-card d-none d-md-block" :aria-busy="isLoading" id="tour-table">
            <table class="crud-table">
                <thead class="crud-table-head">
                    <tr>
                        <th class="crud-table-th">Nombre</th>
                        <th class="crud-table-th">Estado</th>
                        <th class="crud-table-th">Descripción</th>
                        <th class="crud-table-th">Valor</th>
                        <th class="crud-table-th">Estatus</th>
                        <th class="crud-table-th text-right" id="tour-actions">Acciones</th>
                    </tr>
                </thead>
                <TableSkeletonRows
                    v-if="isLoading"
                    :columns="skeletonColumns"
                    :rows="items.data.length || 6"
                    label="Cargando municipios..."
                />
                <tbody v-else class="crud-table-body">
                    <tr v-for="item in items.data" :key="item.id" class="crud-table-row">
                        <td class="crud-table-cell font-medium text-foreground">{{ item.name }}</td>
                        <td class="crud-table-cell text-muted-foreground">{{ item.stateName ?? '—' }}</td>
                        <td class="crud-table-cell text-muted-foreground">{{ item.description }}</td>
                        <td class="crud-table-cell text-muted-foreground">{{ item.value }}</td>
                        <td class="crud-table-cell">
                            <div class="flex items-center gap-2">
                                <button
                                    type="button"
                                    role="switch"
                                    :aria-checked="item.isActive"
                                    :aria-label="`Cambiar estatus de ${item.name}`"
                                    class="status-switch"
                                    :class="item.isActive ? 'bg-primary' : 'bg-muted-foreground/30'"
                                    @click="toggleItemStatus(item)"
                                >
                                    <span
                                        class="status-switch-thumb"
                                        :class="item.isActive ? 'translate-x-4' : 'translate-x-0.5'"
                                    />
                                </button>
                                <span class="text-xs font-medium" :class="item.isActive ? 'text-primary' : 'text-muted-foreground'">
                                    {{ item.isActive ? 'Activo' : 'Inactivo' }}
                                </span>
                            </div>
                        </td>
                        <td class="crud-table-cell text-right">
                            <div class="flex items-center justify-end">
                                <DropdownMenu>
                                    <DropdownMenuTrigger as-child>
                                        <Button variant="ghost" size="icon" class="size-9" aria-label="Acciones"><MoreVertical class="h-4 w-4" /></Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent align="end">
                                        <DropdownMenuItem @click="openEditSheet(item)"><Pencil class="mr-2 h-4 w-4" /> Editar</DropdownMenuItem>
                                        <DropdownMenuItem @click="confirmDelete(item)"><Trash class="mr-2 h-4 w-4" /> Eliminar</DropdownMenuItem>
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            </div>
                        </td>
                    </tr>
                    <tr v-if="!items.data.length">
                        <td colspan="6" class="crud-table-empty">No se encontraron municipios.</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="crud-pagination" id="tour-pagination">
            <div class="text-sm text-muted-foreground tabular-nums">
                <template v-if="pagination.total > 0">Mostrando {{ pagination.from }} a {{ pagination.to }} de {{ pagination.total }} resultados.</template>
                <template v-else>Mostrando 0 resultados.</template>
            </div>
            <div class="crud-pagination-controls">
                <div class="flex items-center gap-2">
                    <span class="text-sm text-muted-foreground">Por página</span>
                    <Select v-model="perPage">
                        <SelectTrigger class="w-20 bg-card"><SelectValue /></SelectTrigger>
                        <SelectContent>
                            <SelectItem value="10">10</SelectItem><SelectItem value="25">25</SelectItem>
                            <SelectItem value="50">50</SelectItem><SelectItem value="100">100</SelectItem>
                        </SelectContent>
                    </Select>
                </div>
                <div class="flex items-center gap-2">
                    <Button variant="outline" size="sm" class="bg-card" :disabled="isLoading || pagination.current_page <= 1" @click="navigateToPage(pagination.current_page - 1)">Anterior</Button>
                    <Button variant="outline" size="sm" class="bg-card" :disabled="isLoading || pagination.current_page >= pagination.last_page" @click="navigateToPage(pagination.current_page + 1)">Siguiente</Button>
                </div>
            </div>
        </div>
    </div>
</template>