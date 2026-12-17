<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    Building2,
    ExternalLink,
    Eye,
    ImagePlus,
    MapPin,
    MoreVertical,
    Pencil,
    Plus,
    RefreshCw,
    Search,
    Trash,
    X,
} from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import TableSkeletonRows from '@/components/TableSkeletonRows.vue';
import type { TableSkeletonColumn } from '@/components/TableSkeletonRows.vue';
import AmbulatoryDetailSheet from '@/components/ambulatories/AmbulatoryDetailSheet.vue';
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
import {
    resolveGoogleMapsEmbedUrl,
    resolveGoogleMapsExternalUrl,
} from '@/lib/googleMaps';
import { dashboard } from '@/routes';
import {
    destroy,
    index,
    store,
    toggleActive,
    update,
} from '@/routes/ambulatories';
import type {
    Ambulatory,
    AmbulatoryHealthCenterOption,
} from '@/types/ambulatories';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: dashboard().url },
            { title: 'Sucursales', href: index().url },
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
        data: Ambulatory[];
        meta?: PaginationMeta;
    };
    item?: Ambulatory;
    healthCenters?: AmbulatoryHealthCenterOption[];
    filters?: {
        search?: string;
        status?: string;
        health_center_id?: string;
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
const editingItem = ref<Ambulatory | null>(props.item ?? null);
const detailOpen = ref(false);
const detailItem = ref<Ambulatory | null>(null);
const deleteDialogOpen = ref(false);
const itemToDelete = ref<Ambulatory | null>(null);
const isNavigating = ref(false);
const togglingId = ref<number | null>(null);

const skeletonColumns: TableSkeletonColumn[] = [
    { variant: 'media', widthClass: 'w-44' },
    { variant: 'badge', widthClass: 'w-32' },
    { variant: 'text' },
    { variant: 'badge', widthClass: 'w-28' },
    { variant: 'badge', widthClass: 'w-20' },
    { variant: 'actions', align: 'right' },
];

const search = ref<string>(props.filters?.search ?? '');
const statusFilter = ref<string>(
    props.filters?.status &&
        ['all', 'active', 'inactive'].includes(String(props.filters.status))
        ? String(props.filters.status)
        : 'all',
);
const healthCenterFilter = ref<string>(
    props.filters?.health_center_id
        ? String(props.filters.health_center_id)
        : 'all',
);
const perPage = ref<string>(
    props.filters?.per_page &&
        [10, 25, 50, 100].includes(Number(props.filters.per_page))
        ? String(props.filters.per_page)
        : '10',
);

const fileInputRef = ref<HTMLInputElement | null>(null);
const localPreviewUrl = ref<string | null>(null);

const form = useForm<{
    health_center_id: string;
    name: string;
    description: string;
    google_maps_url: string;
    image: File | null;
    remove_image: boolean;
    is_active: boolean;
}>({
    health_center_id: props.item?.health_center_id
        ? String(props.item.health_center_id)
        : 'none',
    name: props.item?.name ?? '',
    description: props.item?.description ?? '',
    google_maps_url: props.item?.google_maps_url ?? '',
    image: null,
    remove_image: false,
    is_active: props.item?.is_active ?? true,
});

function revokeLocalPreview(): void {
    if (localPreviewUrl.value) {
        URL.revokeObjectURL(localPreviewUrl.value);
        localPreviewUrl.value = null;
    }
}

onBeforeUnmount(() => revokeLocalPreview());

const previewImageUrl = computed<string | null>(() => {
    if (localPreviewUrl.value) {
        return localPreviewUrl.value;
    }

    if (form.remove_image) {
        return null;
    }

    return editingItem.value?.imageUrl ?? null;
});

const liveMapEmbedUrl = computed(() =>
    resolveGoogleMapsEmbedUrl(form.google_maps_url),
);

const liveMapExternalUrl = computed(() =>
    resolveGoogleMapsExternalUrl(form.google_maps_url),
);

let searchDebounce: ReturnType<typeof setTimeout> | null = null;

function buildQuery(pageNumber?: number): Record<string, string | number> {
    const query: Record<string, string | number> = {};

    if (search.value.trim() !== '') {
        query.search = search.value.trim();
    }

    if (statusFilter.value !== 'all') {
        query.status = statusFilter.value;
    }

    if (healthCenterFilter.value !== 'all') {
        query.health_center_id = healthCenterFilter.value;
    }

    if (perPage.value !== '10') {
        query.per_page = Number(perPage.value);
    }

    if (pageNumber && pageNumber > 1) {
        query.page = pageNumber;
    }

    return query;
}

function applyFilters(): void {
    router.get(index().url, buildQuery(1), {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        onStart: () => {
            isNavigating.value = true;
        },
        onFinish: () => {
            isNavigating.value = false;
        },
    });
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

function refreshTable(): void {
    router.reload({
        only: ['items'],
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

watch(statusFilter, () => applyFilters());
watch(healthCenterFilter, () => applyFilters());
watch(perPage, () => applyFilters());

watch(open, (isOpen) => {
    if (!isOpen) {
        editingItem.value = null;
        revokeLocalPreview();
        form.clearErrors();
    }
});

function populateForm(record: Ambulatory | null): void {
    revokeLocalPreview();
    form.clearErrors();
    form.health_center_id = record?.health_center_id
        ? String(record.health_center_id)
        : 'none';
    form.name = record?.name ?? '';
    form.description = record?.description ?? '';
    form.google_maps_url = record?.google_maps_url ?? '';
    form.image = null;
    form.remove_image = false;
    form.is_active = record?.is_active ?? true;

    if (fileInputRef.value) {
        fileInputRef.value.value = '';
    }
}

function openCreateSheet(): void {
    editingItem.value = null;
    populateForm(null);
    open.value = true;
}

function openEditSheet(record: Ambulatory): void {
    detailOpen.value = false;
    editingItem.value = record;
    populateForm(record);
    open.value = true;
}

function openDetailSheet(record: Ambulatory): void {
    detailItem.value = record;
    detailOpen.value = true;
}

function closeSheet(): void {
    open.value = false;
    editingItem.value = null;
    revokeLocalPreview();
}

function onImageSelected(event: Event): void {
    const target = event.target as HTMLInputElement;
    const file = target.files?.[0] ?? null;

    revokeLocalPreview();

    if (file) {
        form.image = file;
        form.remove_image = false;
        localPreviewUrl.value = URL.createObjectURL(file);
    }
}

function clearImage(): void {
    revokeLocalPreview();
    form.image = null;
    form.remove_image = true;

    if (fileInputRef.value) {
        fileInputRef.value.value = '';
    }
}

function submitForm(): void {
    if (editingItem.value) {
        form.transform((data) => ({
            ...data,
            health_center_id:
                data.health_center_id === 'none' ? '' : data.health_center_id,
            is_active: data.is_active ? '1' : '0',
            remove_image: data.remove_image ? '1' : '0',
            _method: 'patch',
        })).post(update(editingItem.value.id).url, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => closeSheet(),
        });

        return;
    }

    form.transform((data) => ({
        health_center_id:
            data.health_center_id === 'none' ? '' : data.health_center_id,
        name: data.name,
        description: data.description,
        google_maps_url: data.google_maps_url,
        image: data.image,
        is_active: data.is_active ? '1' : '0',
    })).post(store().url, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => closeSheet(),
    });
}

function handleToggleActive(record: Ambulatory): void {
    togglingId.value = record.id;

    router.patch(
        toggleActive(record.id).url,
        {},
        {
            preserveScroll: true,
            preserveState: true,
            onFinish: () => {
                togglingId.value = null;
            },
        },
    );
}

function confirmDelete(record: Ambulatory): void {
    itemToDelete.value = record;
    deleteDialogOpen.value = true;
}

function deleteItem(): void {
    if (!itemToDelete.value) {
        return;
    }

    router.delete(destroy(itemToDelete.value.id), {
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
        <Head title="Sucursales" />

        <!-- Cabecera y Toolbar -->
        <div class="crud-header">
            <Heading
                variant="page"
                title="Sucursales"
                description="Catálogo de sucursales asistenciales, centro de salud asociado, ubicación en Google Maps, fotografía referencial y estatus."
            />

            <div class="crud-toolbar">
                <div class="crud-search-input">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3 z-10 size-4 -translate-y-1/2 text-muted-foreground"
                    />
                    <Input
                        id="ambulatories-search"
                        name="search"
                        v-model="search"
                        type="search"
                        placeholder="Buscar sucursal o centro..."
                        aria-label="Buscar sucursal"
                        class="bg-card pl-9"
                    />
                </div>

                <Select
                    v-if="healthCenters && healthCenters.length > 0"
                    v-model="healthCenterFilter"
                    name="health_center_id"
                >
                    <SelectTrigger
                        id="ambulatories-health-center-filter"
                        aria-label="Filtrar por centro de salud"
                        class="w-full bg-card sm:w-[190px]"
                    >
                        <SelectValue placeholder="Centro de salud" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">Todos los centros</SelectItem>
                        <SelectItem value="none">
                            Independientes (sin centro)
                        </SelectItem>
                        <SelectItem
                            v-for="hc in healthCenters"
                            :key="hc.id"
                            :value="String(hc.id)"
                        >
                            {{ hc.name }}
                        </SelectItem>
                    </SelectContent>
                </Select>

                <Select v-model="statusFilter" name="status">
                    <SelectTrigger
                        id="ambulatories-status-filter"
                        aria-label="Filtrar por estatus"
                        class="w-full bg-card sm:w-[140px]"
                    >
                        <SelectValue placeholder="Estatus" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">Todos</SelectItem>
                        <SelectItem value="active">Activas</SelectItem>
                        <SelectItem value="inactive">Inactivas</SelectItem>
                    </SelectContent>
                </Select>

                <Button
                    type="button"
                    variant="outline"
                    size="icon"
                    class="size-9 shrink-0 bg-card"
                    aria-label="Actualizar tabla de sucursales"
                    title="Actualizar"
                    @click="refreshTable"
                >
                    <RefreshCw
                        class="size-4"
                        :class="{ 'animate-spin': isNavigating }"
                    />
                </Button>

                <Button
                    type="button"
                    class="gap-1.5"
                    @click="openCreateSheet"
                >
                    <Plus class="size-4" />
                    Nueva sucursal
                </Button>
            </div>
        </div>

        <!-- Tabla de Sucursales -->
        <section class="crud-table-card" :aria-busy="isNavigating">
            <table class="crud-table">
                <thead class="crud-table-head">
                    <tr>
                        <th class="crud-table-th">Sucursal</th>
                        <th class="crud-table-th">Centro de Salud</th>
                        <th class="crud-table-th">Descripción</th>
                        <th class="crud-table-th">Ubicación</th>
                        <th class="crud-table-th">Estatus</th>
                        <th class="crud-table-th text-right">Acciones</th>
                    </tr>
                </thead>

                <tbody class="crud-table-body">
                    <TableSkeletonRows
                        v-if="isNavigating"
                        :columns="skeletonColumns"
                        :rows="5"
                    />

                    <tr v-else-if="items.data.length === 0">
                        <td colspan="6" class="crud-table-empty">
                            <p class="font-medium text-foreground">
                                No se encontraron sucursales registradas.
                            </p>
                            <p class="mt-1 text-xs text-muted-foreground">
                                Ajusta la búsqueda o crea una nueva sucursal con
                                su centro de salud y ubicación.
                            </p>
                        </td>
                    </tr>

                    <tr
                        v-for="record in items.data"
                        v-else
                        :key="record.id"
                        class="crud-table-row"
                    >
                        <td class="crud-table-cell">
                            <div class="flex items-center gap-3">
                                <div
                                    class="flex size-11 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-border bg-muted/40"
                                >
                                    <img
                                        v-if="record.imageUrl"
                                        :src="record.imageUrl"
                                        :alt="record.name"
                                        class="size-full object-cover"
                                    />
                                    <Building2
                                        v-else
                                        class="size-5 text-primary/70"
                                    />
                                </div>
                                <div class="min-w-0">
                                    <p
                                        class="truncate font-semibold text-foreground"
                                    >
                                        {{ record.name }}
                                    </p>
                                    <p
                                        class="text-xs text-muted-foreground tabular-nums"
                                    >
                                        ID #{{ record.id }}
                                    </p>
                                </div>
                            </div>
                        </td>

                        <td class="crud-table-cell">
                            <span
                                v-if="record.healthCenterName"
                                class="inline-flex rounded-md border border-border bg-muted/40 px-2 py-0.5 text-xs font-medium text-foreground"
                            >
                                {{ record.healthCenterName }}
                            </span>
                            <span
                                v-else
                                class="text-xs text-muted-foreground"
                            >
                                Independiente
                            </span>
                        </td>

                        <td class="crud-table-cell max-w-xs">
                            <p
                                class="line-clamp-2 text-xs leading-relaxed text-muted-foreground"
                            >
                                {{
                                    richTextToPlainText(record.description) ||
                                    'Sin descripción'
                                }}
                            </p>
                        </td>

                        <td class="crud-table-cell">
                            <a
                                v-if="
                                    resolveGoogleMapsExternalUrl(
                                        record.google_maps_url,
                                    )
                                "
                                :href="
                                    resolveGoogleMapsExternalUrl(
                                        record.google_maps_url,
                                    ) ?? '#'
                                "
                                target="_blank"
                                rel="noopener noreferrer"
                                class="inline-flex items-center gap-1.5 rounded-md border border-primary/30 bg-primary/8 px-2.5 py-1 text-xs font-medium text-primary transition-colors hover:bg-primary/15"
                            >
                                <MapPin class="size-3.5 shrink-0" />
                                <span>Google Maps</span>
                                <ExternalLink class="size-3 shrink-0" />
                            </a>
                            <span
                                v-else
                                class="text-xs text-muted-foreground"
                            >
                                Sin ubicación
                            </span>
                        </td>

                        <td class="crud-table-cell">
                            <div class="flex items-center gap-2.5">
                                <button
                                    type="button"
                                    role="switch"
                                    :aria-checked="record.is_active"
                                    :aria-label="
                                        record.is_active
                                            ? `Desactivar ${record.name}`
                                            : `Activar ${record.name}`
                                    "
                                    :disabled="togglingId === record.id"
                                    class="status-switch"
                                    :class="
                                        record.is_active
                                            ? 'bg-primary'
                                            : 'bg-muted-foreground/30'
                                    "
                                    @click="handleToggleActive(record)"
                                >
                                    <span
                                        class="status-switch-thumb"
                                        :class="
                                            record.is_active
                                                ? 'translate-x-4'
                                                : 'translate-x-0.5'
                                        "
                                    />
                                </button>
                                <span
                                    class="text-xs font-medium"
                                    :class="
                                        record.is_active
                                            ? 'text-foreground'
                                            : 'text-muted-foreground'
                                    "
                                >
                                    {{
                                        record.is_active ? 'Activo' : 'Inactivo'
                                    }}
                                </span>
                            </div>
                        </td>

                        <td class="crud-table-cell text-right">
                            <DropdownMenu>
                                <DropdownMenuTrigger as-child>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        class="size-8"
                                        :aria-label="`Acciones para ${record.name}`"
                                    >
                                        <MoreVertical class="size-4" />
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end" class="w-44">
                                    <DropdownMenuItem
                                        @click="openDetailSheet(record)"
                                    >
                                        <Eye class="mr-2 size-4" />
                                        Ver detalles
                                    </DropdownMenuItem>
                                    <DropdownMenuItem
                                        @click="openEditSheet(record)"
                                    >
                                        <Pencil class="mr-2 size-4" />
                                        Editar
                                    </DropdownMenuItem>
                                    <DropdownMenuItem
                                        class="text-destructive focus:text-destructive"
                                        @click="confirmDelete(record)"
                                    >
                                        <Trash class="mr-2 size-4" />
                                        Eliminar
                                    </DropdownMenuItem>
                                </DropdownMenuContent>
                            </DropdownMenu>
                        </td>
                    </tr>
                </tbody>
            </table>
        </section>

        <!-- Paginación Sticky -->
        <div class="crud-pagination">
            <p class="text-xs text-muted-foreground tabular-nums">
                Mostrando
                <strong class="font-semibold text-foreground">
                    {{ pagination.from ?? 0 }}–{{ pagination.to ?? 0 }}
                </strong>
                de
                <strong class="font-semibold text-foreground">
                    {{ pagination.total }}
                </strong>
                sucursales
            </p>

            <div class="crud-pagination-controls">
                <div class="flex items-center gap-2 text-xs text-muted-foreground">
                    <span>Filas:</span>
                    <Select v-model="perPage">
                        <SelectTrigger
                            id="ambulatories-per-page"
                            aria-label="Filas por página"
                            class="h-8 w-[74px] bg-card text-xs"
                        >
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

                <div class="flex items-center gap-1.5">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        class="h-8 bg-card text-xs"
                        :disabled="pagination.current_page <= 1"
                        @click="navigateToPage(pagination.current_page - 1)"
                    >
                        Anterior
                    </Button>
                    <span
                        class="px-2 text-xs font-medium text-muted-foreground tabular-nums"
                    >
                        {{ pagination.current_page }} /
                        {{ pagination.last_page }}
                    </span>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        class="h-8 bg-card text-xs"
                        :disabled="
                            pagination.current_page >= pagination.last_page
                        "
                        @click="navigateToPage(pagination.current_page + 1)"
                    >
                        Siguiente
                    </Button>
                </div>
            </div>
        </div>

        <!-- Sheet de Creación / Edición -->
        <Sheet v-model:open="open">
            <SheetContent class="flex w-full flex-col sm:max-w-lg">
                <SheetHeader class="border-b border-border pb-4">
                    <SheetTitle class="text-base font-semibold text-foreground">
                        {{
                            editingItem
                                ? 'Editar Sucursal'
                                : 'Nueva Sucursal'
                        }}
                    </SheetTitle>
                    <SheetDescription class="text-xs text-muted-foreground">
                        Completa el nombre, centro de salud padre (opcional),
                        descripción, enlace de Google Maps y fotografía.
                    </SheetDescription>
                </SheetHeader>

                <form
                    class="flex flex-1 flex-col overflow-hidden"
                    @submit.prevent="submitForm"
                >
                    <div class="flex-1 space-y-4 overflow-y-auto px-1 py-4">
                        <!-- Centro de Salud padre (opcional) -->
                        <div class="space-y-1.5">
                            <Label for="ambulatory-health-center">
                                Centro de Salud (opcional)
                            </Label>
                            <Select
                                v-model="form.health_center_id"
                                name="health_center_id"
                            >
                                <SelectTrigger
                                    id="ambulatory-health-center"
                                    class="w-full"
                                >
                                    <SelectValue placeholder="Seleccionar centro" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="none">
                                        Ninguno (Sucursal independiente)
                                    </SelectItem>
                                    <SelectItem
                                        v-for="hc in healthCenters ?? []"
                                        :key="hc.id"
                                        :value="String(hc.id)"
                                    >
                                        {{ hc.name }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <InputError
                                :message="form.errors.health_center_id"
                            />
                        </div>

                        <!-- Nombre -->
                        <div class="space-y-1.5">
                            <Label for="ambulatory-name">
                                Nombre de la sucursal *
                            </Label>
                            <Input
                                id="ambulatory-name"
                                name="name"
                                v-model="form.name"
                                type="text"
                                required
                                placeholder="Ej. Sucursal Sede Central Chacao"
                            />
                            <InputError :message="form.errors.name" />
                        </div>

                        <!-- Descripción -->
                        <div class="space-y-1.5">
                            <Label for="ambulatory-description">
                                Descripción
                            </Label>
                            <RichTextEditor
                                id="ambulatory-description"
                                name="description"
                                v-model="form.description"
                                min-height="104px"
                                :invalid="Boolean(form.errors.description)"
                                placeholder="Servicios disponibles, horarios y referencias de acceso..."
                            />
                            <InputError :message="form.errors.description" />
                        </div>

                        <!-- Ubicación en Google Maps -->
                        <div class="space-y-1.5">
                            <div class="flex items-center justify-between gap-2">
                                <Label for="ambulatory-maps">
                                    Ubicación en Google Maps
                                </Label>
                                <a
                                    v-if="liveMapExternalUrl"
                                    :href="liveMapExternalUrl"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="inline-flex items-center gap-1 text-[11px] font-semibold text-primary hover:underline"
                                >
                                    Probar enlace
                                    <ExternalLink class="size-3" />
                                </a>
                            </div>
                            <Input
                                id="ambulatory-maps"
                                name="google_maps_url"
                                v-model="form.google_maps_url"
                                type="text"
                                placeholder="https://www.google.com/maps?q=10.4959,-66.8537 o 10.4959, -66.8537"
                            />
                            <p class="text-[11px] text-muted-foreground">
                                Pega un enlace de Google Maps o ingresa las
                                coordenadas (latitud, longitud).
                            </p>
                            <InputError
                                :message="form.errors.google_maps_url"
                            />

                            <!-- Vista previa de mapa en vivo -->
                            <div
                                v-if="liveMapEmbedUrl"
                                class="mt-2 overflow-hidden rounded-lg border border-border bg-muted/20"
                            >
                                <iframe
                                    :src="liveMapEmbedUrl"
                                    title="Vista previa de ubicación en Google Maps"
                                    class="h-40 w-full border-0"
                                    loading="lazy"
                                    referrerpolicy="no-referrer-when-downgrade"
                                />
                            </div>
                        </div>

                        <!-- Fotografía referencial -->
                        <div class="space-y-2">
                            <Label for="ambulatory-image">
                                Fotografía referencial
                            </Label>

                            <div
                                v-if="previewImageUrl"
                                class="relative overflow-hidden rounded-lg border border-border bg-muted/20"
                            >
                                <img
                                    :src="previewImageUrl"
                                    alt="Vista previa de fotografía referencial"
                                    class="aspect-video w-full object-cover"
                                />
                                <button
                                    type="button"
                                    aria-label="Quitar fotografía referencial"
                                    title="Quitar fotografía"
                                    class="absolute top-2 right-2 flex size-8 items-center justify-center rounded-md bg-foreground/80 text-background transition-colors hover:bg-destructive hover:text-destructive-foreground"
                                    @click="clearImage"
                                >
                                    <X class="size-4" />
                                </button>
                            </div>

                            <div class="flex items-center gap-2">
                                <input
                                    id="ambulatory-image"
                                    ref="fileInputRef"
                                    name="image"
                                    type="file"
                                    accept="image/jpeg,image/png,image/webp"
                                    class="hidden"
                                    @change="onImageSelected"
                                />
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    class="gap-1.5 bg-card"
                                    @click="fileInputRef?.click()"
                                >
                                    <ImagePlus class="size-4 text-primary" />
                                    {{
                                        previewImageUrl
                                            ? 'Cambiar fotografía'
                                            : 'Seleccionar fotografía'
                                    }}
                                </Button>
                                <span class="text-[11px] text-muted-foreground">
                                    JPG, PNG o WebP (máx. 2 MB)
                                </span>
                            </div>
                            <InputError :message="form.errors.image" />
                        </div>

                        <!-- Estatus Activo -->
                        <div
                            class="flex items-center justify-between gap-3 rounded-lg border border-border bg-muted/25 px-4 py-3"
                        >
                            <div>
                                <p class="text-sm font-medium text-foreground">
                                    Sucursal activa
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    Permite seleccionarla en citas y operaciones
                                    clínicas.
                                </p>
                            </div>
                            <button
                                type="button"
                                role="switch"
                                :aria-checked="form.is_active"
                                aria-label="Activar o desactivar sucursal"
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

                    <SheetFooter class="crud-sheet-footer">
                        <SheetClose as-child>
                            <Button
                                type="button"
                                variant="outline"
                                @click="closeSheet"
                            >
                                Cancelar
                            </Button>
                        </SheetClose>
                        <Button type="submit" :disabled="form.processing">
                            {{
                                editingItem
                                    ? 'Guardar cambios'
                                    : 'Crear sucursal'
                            }}
                        </Button>
                    </SheetFooter>
                </form>
            </SheetContent>
        </Sheet>

        <!-- Ficha de Detalle (Solo lectura con Mapa Google Maps) -->
        <AmbulatoryDetailSheet
            v-model:open="detailOpen"
            :ambulatory="detailItem"
            @edit="openEditSheet"
        />

        <!-- Diálogo de Confirmación de Eliminación -->
        <Dialog v-model:open="deleteDialogOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Eliminar Sucursal</DialogTitle>
                    <DialogDescription>
                        ¿Confirmas que deseas eliminar
                        <strong class="font-semibold text-foreground">
                            {{ itemToDelete?.name }}
                        </strong>
                        ? Esta acción enviará el registro a la papelera lógica.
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
                        @click="deleteItem"
                    >
                        Eliminar
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
