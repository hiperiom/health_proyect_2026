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
    import type { Municipality } from '@/types/municipalities';
    import { index, store, update, destroy, toggleActive as toggleActiveRoute } from '@/routes/municipalities';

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
        filters?: { search?: string; per_page?: number; };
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
    const perPage = ref<string>(props.filters?.per_page && [10, 25, 50, 100].includes(props.filters.per_page) ? String(props.filters.per_page) : '10');

    let searchDebounce: ReturnType<typeof setTimeout> | null = null;

    function applyFilters() {
        const query: Record<string, string | number> = { page: 1 };
        if (search.value.trim() !== '') query.search = search.value;
        if (perPage.value !== '10') query.per_page = perPage.value;
        router.get(index().url, query, { preserveState: true, replace: true, preserveScroll: true });
    }

    watch(search, () => {
        if (searchDebounce) clearTimeout(searchDebounce);
        searchDebounce = setTimeout(() => applyFilters(), 300);
    });
    watch(perPage, () => applyFilters());

    function openEditSheet(item: Municipality) { editingItem.value = item; open.value = true; }
    function toggleItemStatus(item: Municipality) {
        router.patch(toggleActiveRoute(item.id), {
            preserveScroll: true,
        });
    }
    function confirmDelete(item: Municipality) { itemToDelete.value = item; deleteDialogOpen.value = true; }
    function deleteItem() {
        if (!itemToDelete.value) return;
        router.delete(destroy(itemToDelete.value.id), {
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
    <div class="flex h-full flex-col gap-6 px-4 pt-6 sm:px-6">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
            <Heading
                variant="page"
                title="Municipios"
                description="Gestión y administración de municipios."
            />
            <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
                <div class="relative w-full sm:w-64" id="tour-search">
                    <Search class="pointer-events-none absolute top-1/2 left-2.5 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                    <Input id="municipalities-search" name="search" v-model="search" type="search" placeholder="Buscar por municipio..." class="bg-card pl-8" />
                </div>
                <div class="flex items-center gap-2">
                    <Button variant="outline" size="icon" class="shrink-0 bg-card" @click="startTour" aria-label="Guía del módulo" title="Guía del módulo">
                        <HelpCircle class="h-4 w-4" />
                    </Button>
                    <Sheet v-model:open="open">
                        <SheetTrigger as-child id="tour-new-btn">
                            <Button @click="editingItem = null"><Plus class="h-4 w-4" /> Nuevo municipio</Button>
                        </SheetTrigger>
                    <SheetContent>
                        <SheetHeader>
                            <SheetTitle>{{ editingItem ? 'Editar' : 'Crear' }} Municipio</SheetTitle>
                            <SheetDescription>{{ editingItem ? 'Actualizar' : 'Crear una nueva' }} Municipio.</SheetDescription>
                        </SheetHeader>
                        <Form :key="editingItem?.id ?? 'create'" v-bind="editingItem ? update.form(editingItem.id) : store.form()" class="space-y-6 px-4 mt-4" v-slot="{ errors, processing }" @success="closeSheet">
                            <div id="tour-form" >
                                <div class="grid gap-2">
                                    <Label for="name">Nombre<span style="color:red">*</span></Label>
                                    <Input id="name" name="name" :default-value="editingItem?.name" placeholder="Municipio" required />
                                    <InputError :message="errors.name" />
                                </div>
                                <div class="grid gap-2">
                                    <Label for="description">Descripción</Label>
                                    <Input id="description" name="description" :default-value="editingItem?.description" placeholder="Descripción" />
                                    <InputError :message="errors.description" />
                                </div>
                                <div class="grid gap-2">
                                    <Label for="value">Valor</Label>
                                    <Input id="value" name="value" :default-value="editingItem?.value" placeholder="Valor" />
                                    <InputError :message="errors.value" />
                                </div>
                            </div>

                            <SheetFooter id="tour-sheet-footer" class="flex-row justify-end gap-2">
                                <SheetClose as-child><Button type="button" variant="outline">Cancelar</Button></SheetClose>
                                <Button type="submit" :disabled="processing">{{ editingItem ? 'Actualizar' : 'Guardar' }}</Button>
                            </SheetFooter>
                        </Form>
                    </SheetContent>
                </Sheet>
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

        <div class="min-h-0 flex-1 overflow-auto rounded-lg border border-border bg-card shadow-2xs" id="tour-table">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-border bg-muted/40">
                    <tr>
                        <th class="px-4 py-3 text-xs font-medium tracking-wide text-muted-foreground uppercase">Nombre</th>
                        <th class="px-4 py-3 text-xs font-medium tracking-wide text-muted-foreground uppercase">Estado</th>
                        <th class="px-4 py-3 text-xs font-medium tracking-wide text-muted-foreground uppercase">Descripción</th>
                        <th class="px-4 py-3 text-xs font-medium tracking-wide text-muted-foreground uppercase">Valor</th>
                        <th class="px-4 py-3 text-xs font-medium tracking-wide text-muted-foreground uppercase">Estatus</th>
                        <th class="px-4 py-3 text-right text-xs font-medium tracking-wide text-muted-foreground uppercase" id="tour-actions">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    <tr v-for="item in items.data" :key="item.id" class="transition-colors hover:bg-muted/40">
                        <td class="px-4 py-3 font-medium">{{ item.name }}</td>
                        <td class="px-4 py-3">{{ item.stateName ?? '—' }}</td>
                        <td class="px-4 py-3">{{ item.description }}</td>
                        <td class="px-4 py-3">{{ item.value }}</td>
                        <td class="px-4 py-3">
                            <div class="flex items-center gap-2">
                                <button
                                    type="button"
                                    role="switch"
                                    :aria-checked="item.isActive"
                                    :aria-label="`Cambiar estatus de ${item.name}`"
                                    class="relative inline-flex h-5 w-9 items-center rounded-full transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 disabled:pointer-events-none disabled:opacity-50"
                                    :class="item.isActive ? 'bg-primary' : 'bg-muted-foreground/30'"
                                    @click="toggleItemStatus(item)"
                                >
                                    <span
                                        class="inline-block h-4 w-4 transform rounded-full bg-white shadow transition-transform"
                                        :class="item.isActive ? 'translate-x-4' : 'translate-x-0.5'"
                                    />
                                </button>
                                <span class="text-xs font-medium" :class="item.isActive ? 'text-primary' : 'text-muted-foreground'">
                                    {{ item.isActive ? 'Activo' : 'Inactivo' }}
                                </span>
                            </div>
                        </td>
                        <td class="px-4 py-3 text-right">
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
                        <td colspan="6" class="px-4 py-10 text-center text-muted-foreground">No se encontraron municipios.</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="sticky bottom-0 z-10 flex flex-col gap-3 border-t border-border bg-background/95 py-3 backdrop-blur-xs sm:flex-row sm:items-center sm:justify-between" id="tour-pagination">
            <div class="text-sm text-muted-foreground tabular-nums">
                <template v-if="pagination.total > 0">Mostrando {{ pagination.from }} a {{ pagination.to }} de {{ pagination.total }} resultados.</template>
                <template v-else>Mostrando 0 resultados.</template>
            </div>
            <div class="flex flex-wrap items-center justify-between gap-3 sm:justify-end">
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
                    <Button variant="outline" size="sm" class="bg-card" :disabled="pagination.current_page <= 1" @click="router.get(index().url, { ...filters, page: pagination.current_page - 1 }, { preserveState: true, preserveScroll: true })">Anterior</Button>
                    <Button variant="outline" size="sm" class="bg-card" :disabled="pagination.current_page >= pagination.last_page" @click="router.get(index().url, { ...filters, page: pagination.current_page + 1 }, { preserveState: true, preserveScroll: true })">Siguiente</Button>
                </div>
            </div>
        </div>
    </div>
</template>