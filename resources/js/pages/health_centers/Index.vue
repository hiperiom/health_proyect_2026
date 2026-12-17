<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    Building2,
    ExternalLink,
    Eye,
    Hospital,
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
import HealthCenterDetailSheet from '@/components/health_centers/HealthCenterDetailSheet.vue';
import InputError from '@/components/InputError.vue';
import TableSkeletonRows from '@/components/TableSkeletonRows.vue';
import type { TableSkeletonColumn } from '@/components/TableSkeletonRows.vue';
import { Button } from '@/components/ui/button';
import { RichTextEditor } from '@/components/ui/rich-text';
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
import type {
    HealthCenter,
    HealthCenterBranchOption,
} from '@/types/health_centers';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: dashboard().url },
            { title: 'Centros de Salud', href: '/health-centers' },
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
        data: HealthCenter[];
        meta?: PaginationMeta;
    };
    item?: HealthCenter;
    centerTypes: Record<string, string>;
    branchOptions: HealthCenterBranchOption[];
    filters?: {
        search?: string;
        status?: string;
        center_type?: string;
        branches_filter?: string;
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
const editingItem = ref<HealthCenter | null>(props.item ?? null);
const detailOpen = ref(false);
const detailItem = ref<HealthCenter | null>(null);
const deleteDialogOpen = ref(false);
const itemToDelete = ref<HealthCenter | null>(null);
const isNavigating = ref(false);
const togglingId = ref<number | null>(null);

const skeletonColumns: TableSkeletonColumn[] = [
    { variant: 'media', widthClass: 'w-48' },
    { variant: 'badge', widthClass: 'w-28' },
    { variant: 'badge', widthClass: 'w-28' },
    { variant: 'badge', widthClass: 'w-24' },
    { variant: 'badge', widthClass: 'w-20' },
    { variant: 'actions', align: 'right' },
];

const search = ref<string>(props.filters?.search ?? '');
const statusFilter = ref<string>(props.filters?.status || 'all');
const centerTypeFilter = ref<string>(props.filters?.center_type || 'all');
const branchesFilter = ref<string>(props.filters?.branches_filter || 'all');
const perPage = ref<string>(
    props.filters?.per_page &&
        [10, 25, 50, 100].includes(Number(props.filters.per_page))
        ? String(props.filters.per_page)
        : '10',
);

const fileInputRef = ref<HTMLInputElement | null>(null);
const localPreviewUrl = ref<string | null>(null);

const form = useForm<{
    name: string;
    center_type: string;
    tax_id: string;
    phone: string;
    email: string;
    description: string;
    google_maps_url: string;
    image: File | null;
    remove_image: boolean;
    is_active: boolean;
    branch_ids: number[];
}>({
    name: props.item?.name ?? '',
    center_type: props.item?.center_type ?? 'clinica',
    tax_id: props.item?.tax_id ?? '',
    phone: props.item?.phone ?? '',
    email: props.item?.email ?? '',
    description: props.item?.description ?? '',
    google_maps_url: props.item?.google_maps_url ?? '',
    image: null,
    remove_image: false,
    is_active: props.item ? Boolean(props.item.is_active) : true,
    branch_ids: props.item?.branchIds ? [...props.item.branchIds] : [],
});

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

let searchTimer: ReturnType<typeof setTimeout> | null = null;

onBeforeUnmount(() => {
    if (searchTimer) {
        clearTimeout(searchTimer);
    }
    if (localPreviewUrl.value) {
        URL.revokeObjectURL(localPreviewUrl.value);
    }
});

function buildQuery(extra: Record<string, unknown> = {}): Record<string, string> {
    const params: Record<string, string> = {};

    const q = search.value.trim();
    if (q !== '') {
        params.search = q;
    }
    if (statusFilter.value !== 'all') {
        params.status = statusFilter.value;
    }
    if (centerTypeFilter.value !== 'all') {
        params.center_type = centerTypeFilter.value;
    }
    if (branchesFilter.value !== 'all') {
        params.branches_filter = branchesFilter.value;
    }
    if (perPage.value !== '10') {
        params.per_page = perPage.value;
    }

    for (const [k, v] of Object.entries(extra)) {
        if (v !== undefined && v !== null && v !== '') {
            params[k] = String(v);
        }
    }

    return params;
}

function reloadList(extra: Record<string, unknown> = {}): void {
    isNavigating.value = true;

    router.get('/health-centers', buildQuery(extra), {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        onFinish: () => {
            isNavigating.value = false;
        },
    });
}

watch(search, () => {
    if (searchTimer) {
        clearTimeout(searchTimer);
    }
    searchTimer = setTimeout(() => {
        reloadList({ page: 1 });
    }, 320);
});

watch([statusFilter, centerTypeFilter, branchesFilter, perPage], () => {
    reloadList({ page: 1 });
});

function refreshTable(): void {
    reloadList();
}

function navigateToPage(pageNumber: number): void {
    if (pageNumber < 1 || pageNumber > pagination.value.last_page) {
        return;
    }
    reloadList({ page: pageNumber });
}

function resetLocalPreview(): void {
    if (localPreviewUrl.value) {
        URL.revokeObjectURL(localPreviewUrl.value);
        localPreviewUrl.value = null;
    }
    if (fileInputRef.value) {
        fileInputRef.value.value = '';
    }
}

function openCreateSheet(): void {
    editingItem.value = null;
    resetLocalPreview();
    form.reset();
    form.clearErrors();
    form.center_type = 'clinica';
    form.is_active = true;
    form.branch_ids = [];
    open.value = true;
}

function openEditSheet(record: HealthCenter): void {
    detailOpen.value = false;
    editingItem.value = record;
    resetLocalPreview();
    form.clearErrors();
    form.name = record.name;
    form.center_type = record.center_type;
    form.tax_id = record.tax_id ?? '';
    form.phone = record.phone ?? '';
    form.email = record.email ?? '';
    form.description = record.description ?? '';
    form.google_maps_url = record.google_maps_url ?? '';
    form.image = null;
    form.remove_image = false;
    form.is_active = Boolean(record.is_active);
    form.branch_ids = [...record.branchIds];
    open.value = true;
}

function openDetailSheet(record: HealthCenter): void {
    detailItem.value = record;
    detailOpen.value = true;
}

function closeSheet(): void {
    open.value = false;
    resetLocalPreview();
}

function onImageSelected(event: Event): void {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0] ?? null;

    if (!file) {
        return;
    }

    resetLocalPreview();
    form.image = file;
    form.remove_image = false;
    localPreviewUrl.value = URL.createObjectURL(file);
}

function clearImage(): void {
    resetLocalPreview();
    form.image = null;
    form.remove_image = true;
}

function toggleBranchSelection(branchId: number): void {
    const idx = form.branch_ids.indexOf(branchId);
    if (idx === -1) {
        form.branch_ids.push(branchId);
    } else {
        form.branch_ids.splice(idx, 1);
    }
}

function submitForm(): void {
    if (editingItem.value) {
        form.transform((data) => ({
            _method: 'PATCH',
            name: data.name,
            center_type: data.center_type,
            tax_id: data.tax_id || null,
            phone: data.phone || null,
            email: data.email || null,
            description: data.description || null,
            google_maps_url: data.google_maps_url,
            image: data.image,
            remove_image: data.remove_image ? '1' : '0',
            is_active: data.is_active ? '1' : '0',
            branch_ids: data.branch_ids,
        })).post(`/health-centers/${editingItem.value.id}`, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => closeSheet(),
        });

        return;
    }

    form.transform((data) => ({
        name: data.name,
        center_type: data.center_type,
        tax_id: data.tax_id || null,
        phone: data.phone || null,
        email: data.email || null,
        description: data.description || null,
        google_maps_url: data.google_maps_url,
        image: data.image,
        is_active: data.is_active ? '1' : '0',
        branch_ids: data.branch_ids,
    })).post('/health-centers', {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => closeSheet(),
    });
}

function handleToggleActive(record: HealthCenter): void {
    togglingId.value = record.id;

    router.patch(
        `/health-centers/${record.id}/toggle-active`,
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

function confirmDelete(record: HealthCenter): void {
    itemToDelete.value = record;
    deleteDialogOpen.value = true;
}

function deleteItem(): void {
    if (!itemToDelete.value) {
        return;
    }

    router.delete(`/health-centers/${itemToDelete.value.id}`, {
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
        <Head title="Centros de Salud" />

        <!-- Cabecera y Toolbar -->
        <div class="crud-header">
            <Heading
                variant="page"
                title="Centros de Salud"
                description="Hospitales, clínicas, policlínicas y redes asistenciales que pueden agrupar o no múltiples sucursales."
            />

            <div class="crud-toolbar">
                <div class="crud-search-input">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3 z-10 size-4 -translate-y-1/2 text-muted-foreground"
                    />
                    <Input
                        id="health-centers-search"
                        v-model="search"
                        name="search"
                        type="search"
                        placeholder="Buscar centro o RIF..."
                        aria-label="Buscar centro de salud"
                        class="bg-card pl-9"
                    />
                </div>

                <Select v-model="centerTypeFilter" name="center_type">
                    <SelectTrigger
                        id="health-centers-type-filter"
                        aria-label="Filtrar por tipo de centro"
                        class="w-full bg-card sm:w-[165px]"
                    >
                        <SelectValue placeholder="Tipo" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">Todos los tipos</SelectItem>
                        <SelectItem
                            v-for="(label, key) in centerTypes"
                            :key="key"
                            :value="key"
                        >
                            {{ label }}
                        </SelectItem>
                    </SelectContent>
                </Select>

                <Select v-model="branchesFilter" name="branches_filter">
                    <SelectTrigger
                        id="health-centers-branches-filter"
                        aria-label="Filtrar por sucursales"
                        class="w-full bg-card sm:w-[160px]"
                    >
                        <SelectValue placeholder="Sucursales" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">Cualquier sede</SelectItem>
                        <SelectItem value="with_branches">
                            Con sucursales
                        </SelectItem>
                        <SelectItem value="without_branches">
                            Sede única (0)
                        </SelectItem>
                    </SelectContent>
                </Select>

                <Select v-model="statusFilter" name="status">
                    <SelectTrigger
                        id="health-centers-status-filter"
                        aria-label="Filtrar por estatus"
                        class="w-full bg-card sm:w-[130px]"
                    >
                        <SelectValue placeholder="Estatus" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">Todos</SelectItem>
                        <SelectItem value="active">Activos</SelectItem>
                        <SelectItem value="inactive">Inactivos</SelectItem>
                    </SelectContent>
                </Select>

                <Button
                    type="button"
                    variant="outline"
                    size="icon"
                    class="size-9 shrink-0 bg-card"
                    aria-label="Actualizar tabla de centros de salud"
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
                    Nuevo centro
                </Button>
            </div>
        </div>

        <!-- Tabla de Centros de Salud -->
        <section class="crud-table-card" :aria-busy="isNavigating">
            <table class="crud-table">
                <thead class="crud-table-head">
                    <tr>
                        <th class="crud-table-th">Centro de Salud</th>
                        <th class="crud-table-th">Tipo / RIF</th>
                        <th class="crud-table-th">Sucursales</th>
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
                                No se encontraron centros de salud registrados.
                            </p>
                            <p class="mt-1 text-xs text-muted-foreground">
                                Ajusta los filtros o crea un nuevo centro de
                                salud y opcionalmente vincula sus sucursales.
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
                                    <Hospital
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
                                        class="truncate text-xs text-muted-foreground"
                                    >
                                        {{
                                            record.phone ||
                                            record.email ||
                                            `ID #${record.id}`
                                        }}
                                    </p>
                                </div>
                            </div>
                        </td>

                        <td class="crud-table-cell whitespace-nowrap">
                            <span
                                class="inline-flex rounded-md bg-muted/60 px-2 py-0.5 text-xs font-medium text-foreground"
                            >
                                {{ record.centerTypeLabel }}
                            </span>
                            <p
                                v-if="record.tax_id"
                                class="mt-0.5 font-mono text-[11px] text-muted-foreground tabular-nums"
                            >
                                {{ record.tax_id }}
                            </p>
                        </td>

                        <td class="crud-table-cell whitespace-nowrap">
                            <Link
                                v-if="record.branchesCount > 0"
                                :href="`/ambulatories?health_center_id=${record.id}`"
                                class="inline-flex items-center gap-1.5 rounded-full border border-primary/25 bg-primary/10 px-2.5 py-0.5 text-xs font-medium text-primary transition-colors hover:bg-primary/15 tabular-nums"
                            >
                                <Building2 class="size-3.5" />
                                {{ record.branchesCount }}
                                {{
                                    record.branchesCount === 1
                                        ? 'sucursal'
                                        : 'sucursales'
                                }}
                            </Link>
                            <span
                                v-else
                                class="inline-flex items-center rounded-full border border-border bg-muted/40 px-2.5 py-0.5 text-xs text-muted-foreground"
                            >
                                Sede única
                            </span>
                        </td>

                        <td class="crud-table-cell whitespace-nowrap">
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

                        <td class="crud-table-cell whitespace-nowrap">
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

        <!-- Paginación -->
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
                centros de salud
            </p>

            <div class="crud-pagination-controls">
                <div class="flex items-center gap-2 text-xs text-muted-foreground">
                    <span>Filas:</span>
                    <Select v-model="perPage" name="per_page">
                        <SelectTrigger
                            id="health-centers-per-page"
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
                                ? 'Editar Centro de Salud'
                                : 'Nuevo Centro de Salud'
                        }}
                    </SheetTitle>
                    <SheetDescription class="text-xs text-muted-foreground">
                        Registra la institución de salud y opcionalmente vincula
                        las sucursales que operan bajo este centro.
                    </SheetDescription>
                </SheetHeader>

                <form
                    class="flex flex-1 flex-col overflow-hidden"
                    @submit.prevent="submitForm"
                >
                    <div class="flex-1 space-y-4 overflow-y-auto px-1 py-4">
                        <div class="space-y-1.5">
                            <Label for="hc-name">
                                Nombre del centro de salud *
                            </Label>
                            <Input
                                id="hc-name"
                                v-model="form.name"
                                name="name"
                                type="text"
                                required
                                placeholder="Ej. Centro Médico Metropolitano Caracas"
                            />
                            <InputError :message="form.errors.name" />
                        </div>

                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div class="space-y-1.5">
                                <Label for="hc-type">Tipo de centro *</Label>
                                <Select
                                    v-model="form.center_type"
                                    name="center_type"
                                >
                                    <SelectTrigger id="hc-type" class="w-full">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem
                                            v-for="(label, key) in centerTypes"
                                            :key="key"
                                            :value="key"
                                        >
                                            {{ label }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <InputError
                                    :message="form.errors.center_type"
                                />
                            </div>

                            <div class="space-y-1.5">
                                <Label for="hc-tax-id">RIF / Identificador</Label>
                                <Input
                                    id="hc-tax-id"
                                    v-model="form.tax_id"
                                    name="tax_id"
                                    placeholder="J-30412980-4"
                                    class="font-mono tabular-nums"
                                />
                                <InputError :message="form.errors.tax_id" />
                            </div>
                        </div>

                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div class="space-y-1.5">
                                <Label for="hc-phone">Teléfono</Label>
                                <Input
                                    id="hc-phone"
                                    v-model="form.phone"
                                    name="phone"
                                    placeholder="+58 212-9054100"
                                />
                                <InputError :message="form.errors.phone" />
                            </div>
                            <div class="space-y-1.5">
                                <Label for="hc-email">Correo institucional</Label>
                                <Input
                                    id="hc-email"
                                    v-model="form.email"
                                    name="email"
                                    type="email"
                                    placeholder="contacto@centro.com"
                                />
                                <InputError :message="form.errors.email" />
                            </div>
                        </div>

                        <!-- Sucursales hijas opcionales -->
                        <div class="space-y-2">
                            <div class="flex items-center justify-between">
                                <Label>Sucursales vinculadas (opcional)</Label>
                                <span
                                    class="text-[11px] text-muted-foreground tabular-nums"
                                >
                                    {{ form.branch_ids.length }}
                                    {{
                                        form.branch_ids.length === 1
                                            ? 'seleccionada'
                                            : 'seleccionadas'
                                    }}
                                </span>
                            </div>
                            <p class="text-[11px] text-muted-foreground">
                                Si no seleccionas ninguna, este centro funcionará
                                como sede única.
                            </p>

                            <div
                                v-if="branchOptions.length === 0"
                                class="rounded-lg bg-muted/30 p-3 text-xs text-muted-foreground"
                            >
                                No hay sucursales creadas todavía.
                            </div>

                            <div
                                v-else
                                class="max-h-40 divide-y divide-border overflow-y-auto rounded-lg border border-border bg-card"
                            >
                                <label
                                    v-for="branch in branchOptions"
                                    :key="branch.id"
                                    class="flex cursor-pointer items-center justify-between gap-2 px-3 py-2 text-xs transition-colors hover:bg-muted/30"
                                >
                                    <div class="flex min-w-0 items-center gap-2">
                                        <input
                                            :id="`hc-branch-${branch.id}`"
                                            name="branch_ids[]"
                                            type="checkbox"
                                            :checked="
                                                form.branch_ids.includes(
                                                    branch.id,
                                                )
                                            "
                                            class="size-4 rounded border-border accent-primary"
                                            @change="
                                                toggleBranchSelection(branch.id)
                                            "
                                        />
                                        <span
                                            class="truncate font-medium text-foreground"
                                        >
                                            {{ branch.name }}
                                        </span>
                                    </div>
                                    <span
                                        v-if="
                                            branch.health_center_name &&
                                            branch.health_center_id !==
                                                editingItem?.id
                                        "
                                        class="shrink-0 truncate text-[10px] text-muted-foreground"
                                    >
                                        En: {{ branch.health_center_name }}
                                    </span>
                                </label>
                            </div>
                        </div>

                        <!-- Descripción -->
                        <div class="space-y-1.5">
                            <Label for="hc-description">Descripción</Label>
                            <RichTextEditor
                                id="hc-description"
                                name="description"
                                v-model="form.description"
                                min-height="104px"
                                :invalid="Boolean(form.errors.description)"
                                placeholder="Servicios, nivel de complejidad y alcance asistencial..."
                            />
                            <InputError :message="form.errors.description" />
                        </div>

                        <!-- Ubicación Google Maps -->
                        <div class="space-y-1.5">
                            <div class="flex items-center justify-between gap-2">
                                <Label for="hc-maps">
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
                                id="hc-maps"
                                v-model="form.google_maps_url"
                                name="google_maps_url"
                                type="text"
                                placeholder="https://www.google.com/maps?q=10.4959,-66.8537 o 10.4959, -66.8537"
                            />
                            <InputError
                                :message="form.errors.google_maps_url"
                            />

                            <div
                                v-if="liveMapEmbedUrl"
                                class="mt-2 overflow-hidden rounded-lg border border-border bg-muted/20"
                            >
                                <iframe
                                    :src="liveMapEmbedUrl"
                                    title="Vista previa de ubicación en Google Maps"
                                    class="h-36 w-full border-0"
                                    loading="lazy"
                                    referrerpolicy="no-referrer-when-downgrade"
                                />
                            </div>
                        </div>

                        <!-- Fotografía referencial -->
                        <div class="space-y-2">
                            <Label for="hc-image">Fotografía referencial</Label>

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
                                    class="absolute top-2 right-2 flex size-8 items-center justify-center rounded-md bg-foreground/80 text-background transition-colors hover:bg-destructive hover:text-destructive-foreground"
                                    @click="clearImage"
                                >
                                    <X class="size-4" />
                                </button>
                            </div>

                            <div class="flex items-center gap-2">
                                <input
                                    id="hc-image"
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
                            class="flex items-center justify-between gap-3 rounded-lg bg-muted/30 px-4 py-3"
                        >
                            <div>
                                <p class="text-sm font-medium text-foreground">
                                    Centro de salud activo
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    Visible para asociar sucursales y
                                    operaciones clínicas.
                                </p>
                            </div>
                            <button
                                type="button"
                                role="switch"
                                :aria-checked="form.is_active"
                                aria-label="Activar o desactivar centro de salud"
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
                                    : 'Crear centro de salud'
                            }}
                        </Button>
                    </SheetFooter>
                </form>
            </SheetContent>
        </Sheet>

        <!-- Detalle Solo Lectura -->
        <HealthCenterDetailSheet
            v-model:open="detailOpen"
            :health-center="detailItem"
            @edit="openEditSheet"
        />

        <!-- Confirmación de Eliminación -->
        <Dialog v-model:open="deleteDialogOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Eliminar Centro de Salud</DialogTitle>
                    <DialogDescription>
                        ¿Confirmas que deseas eliminar
                        <strong class="font-semibold text-foreground">
                            {{ itemToDelete?.name }}
                        </strong>
                        ? Las sucursales asociadas quedarán independientes sin
                        eliminarse.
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
