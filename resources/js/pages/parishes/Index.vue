<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    HelpCircle,
    MapPin,
    MoreVertical,
    Pencil,
    Plus,
    RefreshCw,
    Search,
    Trash,
} from '@lucide/vue';
import { driver } from 'driver.js';
import 'driver.js/dist/driver.css';
import { computed, nextTick, ref, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import MobileFiltersSheet from '@/components/MobileFiltersSheet.vue';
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
} from '@/routes/parishes';
import type {
    Parish,
    ParishMunicipalityOption,
    ParishStateOption,
} from '@/types/parishes';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: dashboard().url },
            { title: 'Parroquias', href: index().url },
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
        data: Parish[];
        meta?: PaginationMeta;
    };
    item?: Parish;
    availableStates?: ParishStateOption[];
    availableMunicipalities?: ParishMunicipalityOption[];
    filters?: {
        search?: string;
        state_id?: string;
        municipality_id?: string;
        status?: string;
        per_page?: number;
    };
};

const props = withDefaults(defineProps<Props>(), {
    availableStates: () => [],
    availableMunicipalities: () => [],
});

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

const activeFiltersCount = computed(() => {
    let count = 0;
    if (stateFilter.value !== 'all') {
        count++;
    }
    if (municipalityFilter.value !== 'all') {
        count++;
    }
    if (statusFilter.value !== 'all') {
        count++;
    }
    return count;
});

function resetMobileFilters(): void {
    stateFilter.value = 'all';
    municipalityFilter.value = 'all';
    statusFilter.value = 'all';
}

const open = ref(Boolean(props.item));
const editingItem = ref<Parish | null>(props.item ?? null);
const deleteDialogOpen = ref(false);
const itemToDelete = ref<Parish | null>(null);
const isNavigating = ref(false);
const isHydratingForm = ref(false);

const skeletonColumns: TableSkeletonColumn[] = [
    { variant: 'icon-text', widthClass: 'w-32' },
    { variant: 'two-line', widthClass: 'w-28' },
    { variant: 'badge', widthClass: 'w-16' },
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
const stateFilter = ref<string>(
    props.filters?.state_id && props.filters.state_id !== ''
        ? String(props.filters.state_id)
        : 'all',
);
const municipalityFilter = ref<string>(
    props.filters?.municipality_id && props.filters.municipality_id !== ''
        ? String(props.filters.municipality_id)
        : 'all',
);
const perPage = ref<string>(
    props.filters?.per_page &&
        [10, 25, 50, 100].includes(Number(props.filters.per_page))
        ? String(props.filters.per_page)
        : '10',
);

const selectedFormStateId = ref<string>(
    props.item?.municipality?.state_id
        ? String(props.item.municipality.state_id)
        : 'all',
);

const form = useForm<{
    name: string;
    description: string;
    value: string;
    municipality_id: string;
    is_active: boolean;
}>({
    name: props.item?.name ?? '',
    description: props.item?.description ?? '',
    value: props.item?.value ?? '',
    municipality_id: props.item?.municipality_id
        ? String(props.item.municipality_id)
        : '',
    is_active: props.item?.is_active ?? true,
});

const toolbarMunicipalities = computed<ParishMunicipalityOption[]>(() => {
    if (stateFilter.value === 'all') {
        return props.availableMunicipalities;
    }

    const targetStateId = Number(stateFilter.value);

    return props.availableMunicipalities.filter(
        (m) => m.state_id === targetStateId,
    );
});

const formMunicipalities = computed<ParishMunicipalityOption[]>(() => {
    if (selectedFormStateId.value === 'all') {
        return props.availableMunicipalities;
    }

    const targetStateId = Number(selectedFormStateId.value);

    return props.availableMunicipalities.filter(
        (m) => m.state_id === targetStateId,
    );
});

let searchDebounce: ReturnType<typeof setTimeout> | null = null;

function buildQuery(pageNumber: number): Record<string, string | number> {
    const query: Record<string, string | number> = { page: pageNumber };

    if (search.value.trim() !== '') {
        query.search = search.value.trim();
    }

    if (stateFilter.value !== 'all') {
        query.state_id = stateFilter.value;
    }

    if (municipalityFilter.value !== 'all') {
        query.municipality_id = municipalityFilter.value;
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

function navigateToPage(pageNumber: number): void {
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

watch(search, () => {
    if (searchDebounce) {
        clearTimeout(searchDebounce);
    }

    searchDebounce = setTimeout(() => applyFilters(), 300);
});

watch(stateFilter, () => {
    if (municipalityFilter.value !== 'all') {
        const stillValid = toolbarMunicipalities.value.some(
            (m) => String(m.id) === municipalityFilter.value,
        );
        if (!stillValid) {
            municipalityFilter.value = 'all';

            return;
        }
    }

    applyFilters();
});

watch(municipalityFilter, () => applyFilters());
watch(statusFilter, () => applyFilters());
watch(perPage, () => applyFilters());

watch(selectedFormStateId, () => {
    if (isHydratingForm.value) {
        return;
    }

    if (form.municipality_id !== '') {
        const belongsToState = formMunicipalities.value.some(
            (m) => String(m.id) === form.municipality_id,
        );
        if (!belongsToState) {
            form.municipality_id = '';
        }
    }
});

watch(open, (isOpen) => {
    if (!isOpen) {
        editingItem.value = null;
        form.clearErrors();
    }
});

async function populateForm(parish: Parish | null): Promise<void> {
    isHydratingForm.value = true;
    form.clearErrors();
    form.name = parish?.name ?? '';
    form.description = parish?.description ?? '';
    form.value = parish?.value ?? '';
    selectedFormStateId.value = parish?.municipality?.state_id
        ? String(parish.municipality.state_id)
        : 'all';
    form.municipality_id = parish?.municipality_id
        ? String(parish.municipality_id)
        : '';
    form.is_active = parish?.is_active ?? true;
    await nextTick();
    isHydratingForm.value = false;
}

function openCreateSheet(): void {
    editingItem.value = null;
    void populateForm(null);
    open.value = true;
}

function openEditSheet(item: Parish): void {
    editingItem.value = item;
    void populateForm(item);
    open.value = true;
}

function closeSheet(): void {
    open.value = false;
    editingItem.value = null;
}

function submitForm(): void {
    if (editingItem.value) {
        form.patch(update({ item: editingItem.value.id }).url, {
            preserveScroll: true,
            onSuccess: () => closeSheet(),
        });

        return;
    }

    form.post(store().url, {
        preserveScroll: true,
        onSuccess: () => closeSheet(),
    });
}

function toggleStatus(item: Parish): void {
    router.patch(
        toggleActiveRoute({ item: item.id }).url,
        {},
        {
            preserveScroll: true,
            preserveState: true,
        },
    );
}

function confirmDelete(item: Parish): void {
    itemToDelete.value = item;
    deleteDialogOpen.value = true;
}

function deleteItem(): void {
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

const startTour = () => {
    const driverObj = driver({
        showProgress: true,
        progressText: '{{current}} de {{total}}',
        animate: true,
        allowClose: true,
        overlayOpacity: 0.5,
        nextBtnText: 'Siguiente →',
        prevBtnText: '← Anterior',
        doneBtnText: 'Finalizar',
        steps: [
            {
                popover: {
                    title: '¡Bienvenido!',
                    description:
                        'Guía rápida para gestionar el catálogo de Parroquias vinculadas a municipios.',
                },
            },
            {
                element: '#tour-search',
                popover: {
                    title: 'Buscar parroquias',
                    description:
                        'Filtra en tiempo real por nombre, valor/código, municipio o estado.',
                    side: 'left',
                    align: 'start',
                },
            },
            {
                element: '#tour-new-btn',
                popover: {
                    title: 'Crear parroquia',
                    description:
                        'Abre el panel lateral para registrar una nueva parroquia asociada a un municipio.',
                    side: 'left',
                    align: 'start',
                    onNextClick: () => {
                        openCreateSheet();
                        setTimeout(() => driverObj.moveNext(), 300);
                    },
                },
            },
            {
                element: '#tour-form',
                popover: {
                    title: 'Completa el formulario',
                    description:
                        'Filtra opcionalmente por estado, selecciona el municipio e ingresa el nombre, valor y descripción.',
                    side: 'left',
                    align: 'start',
                },
            },
            {
                element: '#tour-sheet-footer',
                popover: {
                    title: 'Guardar o cancelar',
                    description:
                        'Guarda los cambios o cierra el panel sin guardar.',
                    side: 'top',
                    align: 'center',
                    onNextClick: () => {
                        closeSheet();
                        setTimeout(() => driverObj.moveNext(), 300);
                    },
                },
            },
            {
                element: '#tour-table',
                popover: {
                    title: 'Listado de parroquias',
                    description:
                        'Consulta cada parroquia junto con su municipio, estado y código de referencia.',
                    side: 'top',
                    align: 'start',
                },
            },
            {
                element: '#tour-actions',
                popover: {
                    title: 'Acciones por registro',
                    description:
                        'Edita o elimina una parroquia desde el menú contextual.',
                    side: 'left',
                    align: 'start',
                },
            },
            {
                element: '#tour-pagination',
                popover: {
                    title: 'Paginación y controles',
                    description:
                        'Navega entre páginas y ajusta el límite de parroquias visibles.',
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
    <div class="crud-page">
        <Head title="Parroquias" />

        <div class="crud-header">
            <Heading
                variant="page"
                title="Parroquias"
                description="Catálogo parroquial vinculado a los municipios y estados del país."
            />
            <div class="crud-toolbar">
                <div class="crud-search-input" id="tour-search">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
                    />
                    <Input
                        id="parishes-search"
                        name="search"
                        v-model="search"
                        type="search"
                        placeholder="Buscar por nombre, valor o municipio..."
                        class="bg-card pl-8"
                    />
                </div>

                <div class="d-flex flex-wrap align-items-center gap-2">
                    <MobileFiltersSheet
                        title="Filtrar parroquias"
                        :active-count="activeFiltersCount"
                        @reset="resetMobileFilters"
                    >
                        <div>
                            <label class="form-label clinic-text-xs mb-1">Estado</label>
                            <Select v-model="stateFilter">
                                <SelectTrigger class="w-full bg-card" aria-label="Filtrar por estado">
                                    <SelectValue placeholder="Todos los estados" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">Todos los estados</SelectItem>
                                    <SelectItem
                                        v-for="state in availableStates"
                                        :key="`mob-state-${state.id}`"
                                        :value="String(state.id)"
                                    >
                                        {{ state.name }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>

                        <div>
                            <label class="form-label clinic-text-xs mb-1">Municipio</label>
                            <Select v-model="municipalityFilter">
                                <SelectTrigger class="w-full bg-card" aria-label="Filtrar por municipio">
                                    <SelectValue placeholder="Todos los municipios" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">Todos los municipios</SelectItem>
                                    <SelectItem
                                        v-for="municipality in toolbarMunicipalities"
                                        :key="`mob-mun-${municipality.id}`"
                                        :value="String(municipality.id)"
                                    >
                                        {{ municipality.name }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>

                        <div>
                            <label class="form-label clinic-text-xs mb-1">Estatus</label>
                            <Select v-model="statusFilter">
                                <SelectTrigger class="w-full bg-card" aria-label="Filtrar por estatus">
                                    <SelectValue placeholder="Todos los estatus" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">Todos los estatus</SelectItem>
                                    <SelectItem value="active">Activos</SelectItem>
                                    <SelectItem value="inactive">Inactivos</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                    </MobileFiltersSheet>

                    <div class="d-none d-md-inline-flex flex-wrap align-items-center gap-2">
                        <Select v-model="stateFilter">
                            <SelectTrigger
                                class="w-40 bg-card"
                                aria-label="Filtrar por estado"
                            >
                                <SelectValue placeholder="Todos los estados" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">
                                    Todos los estados
                                </SelectItem>
                                <SelectItem
                                    v-for="state in availableStates"
                                    :key="state.id"
                                    :value="String(state.id)"
                                >
                                    {{ state.name }}
                                </SelectItem>
                            </SelectContent>
                        </Select>

                        <Select v-model="municipalityFilter">
                            <SelectTrigger
                                class="w-44 bg-card"
                                aria-label="Filtrar por municipio"
                            >
                                <SelectValue placeholder="Todos los municipios" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">
                                    Todos los municipios
                                </SelectItem>
                                <SelectItem
                                    v-for="municipality in toolbarMunicipalities"
                                    :key="municipality.id"
                                    :value="String(municipality.id)"
                                >
                                    {{ municipality.name }}
                                </SelectItem>
                            </SelectContent>
                        </Select>

                        <Select v-model="statusFilter">
                            <SelectTrigger
                                class="w-40 bg-card"
                                aria-label="Filtrar por estatus"
                            >
                                <SelectValue placeholder="Todos los estatus" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">
                                    Todos los estatus
                                </SelectItem>
                                <SelectItem value="active">Activos</SelectItem>
                                <SelectItem value="inactive">Inactivos</SelectItem>
                            </SelectContent>
                        </Select>
                    </div>

                    <Button
                        type="button"
                        variant="outline"
                        size="icon"
                        class="shrink-0 bg-card"
                        aria-label="Recargar listado"
                        title="Recargar listado"
                        :disabled="isNavigating"
                        @click="reloadList"
                    >
                        <RefreshCw
                            class="size-4"
                            :class="{ 'animate-spin': isNavigating }"
                        />
                    </Button>

                    <Button
                        id="tour-new-btn"
                        type="button"
                        class="shrink-0"
                        @click="openCreateSheet"
                    >
                        <Plus class="size-4" />
                        <span class="hidden sm:inline">Nueva parroquia</span>
                        <span class="sm:hidden">Nueva</span>
                    </Button>

                    <Button
                        type="button"
                        variant="outline"
                        size="icon"
                        class="shrink-0 bg-card"
                        aria-label="Guía del módulo"
                        title="Guía del módulo"
                        @click="startTour"
                    >
                        <HelpCircle class="size-4" />
                    </Button>
                </div>
            </div>
        </div>

        <Sheet v-model:open="open">
            <SheetContent class="overflow-y-auto">
                <SheetHeader>
                    <SheetTitle>
                        {{ editingItem ? 'Editar' : 'Crear' }} Parroquia
                    </SheetTitle>
                    <SheetDescription>
                        {{
                            editingItem
                                ? 'Actualiza los datos de la parroquia y su municipio asignado.'
                                : 'Registra una nueva parroquia vinculada a un municipio.'
                        }}
                    </SheetDescription>
                </SheetHeader>

                <form class="space-y-6 px-4 pt-4" @submit.prevent="submitForm">
                    <div id="tour-form" class="space-y-4">
                        <div class="grid gap-2">
                            <Label for="parish-state">
                                Filtrar por estado
                            </Label>
                            <Select v-model="selectedFormStateId">
                                <SelectTrigger id="parish-state" class="w-full">
                                    <SelectValue
                                        placeholder="Todos los estados"
                                    />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">
                                        Todos los estados
                                    </SelectItem>
                                    <SelectItem
                                        v-for="state in availableStates"
                                        :key="state.id"
                                        :value="String(state.id)"
                                    >
                                        {{ state.name }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>

                        <div class="grid gap-2">
                            <Label for="parish-municipality">
                                Municipio
                                <span class="text-destructive">*</span>
                            </Label>
                            <Select v-model="form.municipality_id">
                                <SelectTrigger
                                    id="parish-municipality"
                                    class="w-full"
                                >
                                    <SelectValue
                                        placeholder="Selecciona un municipio"
                                    />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem
                                        v-for="municipality in formMunicipalities"
                                        :key="municipality.id"
                                        :value="String(municipality.id)"
                                    >
                                        {{ municipality.name }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <InputError :message="form.errors.municipality_id" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="parish-name">
                                Nombre
                                <span class="text-destructive">*</span>
                            </Label>
                            <Input
                                id="parish-name"
                                name="name"
                                v-model="form.name"
                                placeholder="Ej. San Bernardino"
                                required
                            />
                            <InputError :message="form.errors.name" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="parish-value">Valor / Código</Label>
                            <Input
                                id="parish-value"
                                name="value"
                                v-model="form.value"
                                placeholder="Ej. DC-0103"
                            />
                            <InputError :message="form.errors.value" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="parish-description">Descripción</Label>
                            <RichTextEditor
                                id="parish-description"
                                name="description"
                                v-model="form.description"
                                min-height="96px"
                                :invalid="Boolean(form.errors.description)"
                                placeholder="Descripción o referencia geográfica de la parroquia..."
                            />
                            <InputError :message="form.errors.description" />
                        </div>

                        <div
                            class="flex items-center justify-between rounded-lg border border-border p-3"
                        >
                            <div class="space-y-0.5">
                                <Label for="parish-is-active">Estado activo</Label>
                                <p class="text-xs text-muted-foreground">
                                    Habilita esta parroquia en los selectores del
                                    sistema.
                                </p>
                            </div>
                            <button
                                id="parish-is-active"
                                type="button"
                                role="switch"
                                :aria-checked="form.is_active"
                                aria-label="Alternar estado activo de la parroquia"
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
                    </div>

                    <SheetFooter
                        id="tour-sheet-footer"
                        class="crud-sheet-footer"
                    >
                        <SheetClose as-child>
                            <Button type="button" variant="outline">
                                Cancelar
                            </Button>
                        </SheetClose>
                        <Button type="submit" :disabled="form.processing">
                            {{ editingItem ? 'Actualizar' : 'Guardar' }}
                        </Button>
                    </SheetFooter>
                </form>
            </SheetContent>
        </Sheet>

        <Dialog
            :open="deleteDialogOpen"
            @update:open="(v) => (deleteDialogOpen = v)"
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Eliminar Parroquia</DialogTitle>
                    <DialogDescription>
                        ¿Estás seguro de que quieres eliminar "{{
                            itemToDelete?.name
                        }}"? Esta acción retirará la parroquia del catálogo
                        activo.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button type="button" variant="outline">
                            Cancelar
                        </Button>
                    </DialogClose>
                    <Button
                        type="button"
                        variant="destructive"
                        @click="deleteItem"
                    >
                        Eliminar
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <div class="clinic-mobile-card-list d-md-none" :aria-busy="isNavigating">
            <template v-if="isNavigating">
                <div
                    v-for="idx in items?.data?.length || 4"
                    :key="`parish-mobile-skel-${idx}`"
                    class="clinic-mobile-record-card"
                    aria-hidden="true"
                >
                    <div class="clinic-mobile-record-header">
                        <span class="clinic-skeleton" style="width: 55%; height: 1rem" />
                        <span class="clinic-skeleton" style="width: 3rem; height: 1.35rem; border-radius: 0.375rem" />
                    </div>
                    <span class="clinic-skeleton" style="width: 75%; height: 0.9rem" />
                </div>
            </template>

            <div v-else-if="!(items?.data?.length)" class="clinic-mobile-record-empty">
                No se encontraron parroquias.
            </div>

            <article
                v-for="item in items?.data ?? []"
                v-else
                :key="`parish-mobile-${item.id}`"
                class="clinic-mobile-record-card is-tappable"
                tabindex="0"
                @click="openEditSheet(item)"
                @keydown.enter.prevent="openEditSheet(item)"
            >
                <div class="clinic-mobile-record-header">
                    <div class="d-flex align-items-center gap-2 min-w-0">
                        <MapPin :size="16" class="text-primary flex-shrink-0" aria-hidden="true" />
                        <span class="clinic-text-sm fw-semibold text-body text-break">
                            {{ item.name }}
                        </span>
                    </div>
                    <span
                        v-if="item.value"
                        class="badge bg-secondary-subtle text-body border font-monospace clinic-text-xs clinic-tabular flex-shrink-0"
                    >
                        {{ item.value }}
                    </span>
                </div>

                <div class="clinic-mobile-record-meta">
                    <div class="clinic-mobile-record-meta-item">
                        <span class="clinic-mobile-record-meta-label">Municipio</span>
                        <span class="clinic-mobile-record-meta-value">
                            {{ item.municipality?.name ?? '—' }}
                        </span>
                    </div>
                    <div class="clinic-mobile-record-meta-item">
                        <span class="clinic-mobile-record-meta-label">Estado</span>
                        <span class="clinic-mobile-record-meta-value">
                            {{ item.municipality?.state?.name ?? '—' }}
                        </span>
                    </div>
                </div>

                <div v-if="richTextToPlainText(item.description)" class="clinic-mobile-record-meta-item">
                    <span class="clinic-mobile-record-meta-label">Descripción</span>
                    <span class="clinic-mobile-record-meta-value text-body-secondary">
                        {{ richTextToPlainText(item.description) }}
                    </span>
                </div>

                <div class="clinic-mobile-record-footer">
                    <div class="d-inline-flex align-items-center gap-2" @click.stop>
                        <button
                            type="button"
                            role="switch"
                            :aria-checked="item.is_active"
                            :aria-label="`Cambiar estatus de ${item.name}`"
                            class="status-switch"
                            :class="item.is_active ? 'bg-primary' : 'bg-muted-foreground/30'"
                            @click.stop="toggleStatus(item)"
                        >
                            <span
                                class="status-switch-thumb"
                                :class="item.is_active ? 'translate-x-4' : 'translate-x-0.5'"
                            />
                        </button>
                        <span class="clinic-text-xs fw-medium" :class="item.is_active ? 'text-primary' : 'text-body-secondary'">
                            {{ item.is_active ? 'Activo' : 'Inactivo' }}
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

        <div
            class="crud-table-card d-none d-md-block"
            :aria-busy="isNavigating"
            id="tour-table"
        >
            <table class="crud-table">
                <thead class="crud-table-head">
                    <tr>
                        <th class="crud-table-th">Parroquia</th>
                        <th class="crud-table-th">Municipio / Estado</th>
                        <th class="crud-table-th">Valor</th>
                        <th class="crud-table-th">Descripción</th>
                        <th class="crud-table-th">Estado</th>
                        <th
                            class="crud-table-th text-right"
                            id="tour-actions"
                        >
                            Acciones
                        </th>
                    </tr>
                </thead>
                <TableSkeletonRows
                    v-if="isNavigating"
                    :columns="skeletonColumns"
                    :rows="items?.data?.length || 6"
                    label="Cargando parroquias..."
                />
                <tbody v-else class="crud-table-body">
                    <tr
                        v-for="item in items?.data ?? []"
                        :key="item.id"
                        class="crud-table-row"
                    >
                        <td class="crud-table-cell">
                            <div class="flex items-center gap-2.5">
                                <span
                                    class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary"
                                >
                                    <MapPin class="size-4" />
                                </span>
                                <span class="font-medium text-foreground">
                                    {{ item.name }}
                                </span>
                            </div>
                        </td>
                        <td class="crud-table-cell">
                            <p class="font-medium text-foreground">
                                {{ item.municipality?.name ?? '—' }}
                            </p>
                            <p
                                v-if="item.municipality?.state?.name"
                                class="text-xs text-muted-foreground"
                            >
                                {{ item.municipality.state.name }}
                            </p>
                        </td>
                        <td class="crud-table-cell whitespace-nowrap">
                            <span
                                v-if="item.value"
                                class="inline-flex items-center rounded-md border border-border bg-muted/60 px-2 py-0.5 font-mono text-xs text-foreground tabular-nums"
                            >
                                {{ item.value }}
                            </span>
                            <span v-else class="text-muted-foreground">—</span>
                        </td>
                        <td
                            class="crud-table-cell max-w-md text-muted-foreground"
                        >
                            <p class="line-clamp-2">
                                {{
                                    richTextToPlainText(item.description) || '—'
                                }}
                            </p>
                        </td>
                        <td class="crud-table-cell">
                            <div class="flex items-center gap-2">
                                <button
                                    type="button"
                                    role="switch"
                                    :aria-checked="item.is_active"
                                    :aria-label="`Cambiar estatus de ${item.name}`"
                                    class="status-switch"
                                    :class="
                                        item.is_active
                                            ? 'bg-primary'
                                            : 'bg-muted-foreground/30'
                                    "
                                    @click="toggleStatus(item)"
                                >
                                    <span
                                        class="status-switch-thumb"
                                        :class="
                                            item.is_active
                                                ? 'translate-x-4'
                                                : 'translate-x-0.5'
                                        "
                                    />
                                </button>
                                <span
                                    class="text-xs font-medium"
                                    :class="
                                        item.is_active
                                            ? 'text-primary'
                                            : 'text-muted-foreground'
                                    "
                                >
                                    {{ item.is_active ? 'Activo' : 'Inactivo' }}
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
                                            @click="openEditSheet(item)"
                                        >
                                            <Pencil class="mr-2 size-4" />
                                            Editar
                                        </DropdownMenuItem>
                                        <DropdownMenuItem
                                            class="text-destructive focus:text-destructive"
                                            @click="confirmDelete(item)"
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
                            No se encontraron parroquias.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="crud-pagination" id="tour-pagination">
            <div class="text-sm text-muted-foreground tabular-nums">
                <template v-if="pagination.total > 0">
                    Mostrando {{ pagination.from }} a {{ pagination.to }} de
                    {{ pagination.total }} resultados.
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
                        :disabled="isNavigating || pagination.current_page <= 1"
                        @click="navigateToPage(pagination.current_page - 1)"
                    >
                        Anterior
                    </Button>
                    <Button
                        variant="outline"
                        size="sm"
                        class="bg-card"
                        :disabled="
                            isNavigating ||
                            pagination.current_page >= pagination.last_page
                        "
                        @click="navigateToPage(pagination.current_page + 1)"
                    >
                        Siguiente
                    </Button>
                </div>
            </div>
        </div>
    </div>
</template>
