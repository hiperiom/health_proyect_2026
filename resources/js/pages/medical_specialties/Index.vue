<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    HelpCircle,
    ImagePlus,
    MoreVertical,
    Pencil,
    Plus,
    RefreshCw,
    Search,
    Stethoscope,
    Trash,
    X,
} from '@lucide/vue';
import { driver } from 'driver.js';
import 'driver.js/dist/driver.css';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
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
} from '@/routes/medical-specialties';
import type {
    MedicalSpecialty,
    MedicalSpecialtyParentOption,
} from '@/types/medical_specialties';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: dashboard().url },
            { title: 'Especialidades Médicas', href: index().url },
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
        data: MedicalSpecialty[];
        meta?: PaginationMeta;
    };
    item?: MedicalSpecialty;
    availableParents?: MedicalSpecialtyParentOption[];
    filters?: {
        search?: string;
        parent_id?: string;
        status?: string;
        per_page?: number;
    };
};

const props = withDefaults(defineProps<Props>(), {
    availableParents: () => [],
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
    if (parentFilter.value !== 'all') {
        count++;
    }
    if (statusFilter.value !== 'all') {
        count++;
    }
    return count;
});

function resetMobileFilters(): void {
    parentFilter.value = 'all';
    statusFilter.value = 'all';
}

const open = ref(Boolean(props.item));
const editingItem = ref<MedicalSpecialty | null>(props.item ?? null);
const deleteDialogOpen = ref(false);
const itemToDelete = ref<MedicalSpecialty | null>(null);
const isNavigating = ref(false);
const togglingId = ref<number | null>(null);

const skeletonColumns: TableSkeletonColumn[] = [
    { variant: 'media', widthClass: 'w-36' },
    { variant: 'badge', widthClass: 'w-24' },
    { variant: 'text' },
    { variant: 'switch-label' },
    { variant: 'actions', align: 'right' },
];

const search = ref<string>(props.filters?.search ?? '');
const parentFilter = ref<string>(
    props.filters?.parent_id && props.filters.parent_id !== ''
        ? String(props.filters.parent_id)
        : 'all',
);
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

const fileInputRef = ref<HTMLInputElement | null>(null);
const localPreviewUrl = ref<string | null>(null);

const form = useForm<{
    name: string;
    description: string;
    parent_id: string;
    is_active: boolean;
    image: File | null;
    remove_image: boolean;
}>({
    name: props.item?.name ?? '',
    description: props.item?.description ?? '',
    parent_id: props.item?.parent_id ? String(props.item.parent_id) : 'none',
    is_active: props.item?.isActive ?? true,
    image: null,
    remove_image: false,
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

/**
 * Exclude the edited specialty and all of its descendants from parent options
 * to prevent circular hierarchies in the UI.
 */
const selectableParents = computed<MedicalSpecialtyParentOption[]>(() => {
    const currentId = editingItem.value?.id;

    if (!currentId) {
        return props.availableParents;
    }

    const excluded = new Set<number>([currentId]);
    const queue = [currentId];

    while (queue.length > 0) {
        const parentId = queue.shift();

        for (const candidate of props.availableParents) {
            if (candidate.parent_id === parentId && !excluded.has(candidate.id)) {
                excluded.add(candidate.id);
                queue.push(candidate.id);
            }
        }
    }

    return props.availableParents.filter((opt) => !excluded.has(opt.id));
});

const filterParentOptions = computed<MedicalSpecialtyParentOption[]>(() =>
    props.availableParents.filter((opt) => opt.parent_id === null),
);

let searchDebounce: ReturnType<typeof setTimeout> | null = null;

function buildQuery(pageNumber: number): Record<string, string | number> {
    const query: Record<string, string | number> = { page: pageNumber };

    if (search.value.trim() !== '') {
        query.search = search.value.trim();
    }

    if (parentFilter.value !== 'all') {
        query.parent_id = parentFilter.value;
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

watch(parentFilter, () => applyFilters());
watch(statusFilter, () => applyFilters());
watch(perPage, () => applyFilters());

watch(open, (isOpen) => {
    if (!isOpen) {
        editingItem.value = null;
        revokeLocalPreview();
        form.clearErrors();
    }
});

function populateForm(specialty: MedicalSpecialty | null): void {
    revokeLocalPreview();
    form.clearErrors();
    form.name = specialty?.name ?? '';
    form.description = specialty?.description ?? '';
    form.parent_id = specialty?.parent_id ? String(specialty.parent_id) : 'none';
    form.is_active = specialty ? specialty.isActive : true;
    form.image = null;
    form.remove_image = false;

    if (fileInputRef.value) {
        fileInputRef.value.value = '';
    }
}

function openCreateSheet(): void {
    editingItem.value = null;
    populateForm(null);
    open.value = true;
}

function openEditSheet(item: MedicalSpecialty): void {
    editingItem.value = item;
    populateForm(item);
    open.value = true;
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
            parent_id: data.parent_id === 'none' ? null : data.parent_id,
            is_active: data.is_active ? 1 : 0,
            _method: 'patch',
        })).post(update({ item: editingItem.value.id }).url, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => closeSheet(),
        });

        return;
    }

    form.transform((data) => ({
        name: data.name,
        description: data.description,
        parent_id: data.parent_id === 'none' ? null : data.parent_id,
        is_active: data.is_active ? 1 : 0,
        image: data.image,
    })).post(store().url, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => closeSheet(),
    });
}

function toggleItemStatus(item: MedicalSpecialty): void {
    router.patch(
        toggleActiveRoute({ item: item.id }).url,
        {},
        {
            preserveScroll: true,
            preserveState: true,
            onStart: () => {
                togglingId.value = item.id;
            },
            onFinish: () => {
                togglingId.value = null;
            },
        },
    );
}

function confirmDelete(item: MedicalSpecialty): void {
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
                        'Guía rápida para gestionar Especialidades Médicas y sus subespecialidades.',
                },
            },
            {
                element: '#tour-search',
                popover: {
                    title: 'Buscar especialidades',
                    description:
                        'Filtra en tiempo real por nombre, descripción o especialidad padre.',
                    side: 'left',
                    align: 'start',
                },
            },
            {
                element: '#tour-new-btn',
                popover: {
                    title: 'Crear especialidad',
                    description:
                        'Abre el panel lateral para registrar una especialidad principal o una subespecialidad con imagen.',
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
                        'Define el nombre, la especialidad padre (opcional), una descripción y una imagen representativa.',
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
                    title: 'Listado jerárquico',
                    description:
                        'Consulta cada especialidad, su relación padre-hijo y el número de subespecialidades vinculadas.',
                    side: 'top',
                    align: 'start',
                },
            },
            {
                element: '#tour-actions',
                popover: {
                    title: 'Acciones por registro',
                    description:
                        'Edita o elimina una especialidad desde el menú contextual.',
                    side: 'left',
                    align: 'start',
                },
            },
            {
                element: '#tour-pagination',
                popover: {
                    title: 'Paginación y controles',
                    description:
                        'Navega entre páginas y ajusta la cantidad de especialidades visibles.',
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
        <Head title="Especialidades Médicas" />

        <div class="crud-header">
            <Heading
                variant="page"
                title="Especialidades Médicas"
                description="Catálogo jerárquico de especialidades y subespecialidades clínicas."
            />
            <div class="crud-toolbar">
                <div class="crud-search-input" id="tour-search">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
                    />
                    <Input
                        id="medical-specialties-search"
                        name="search"
                        v-model="search"
                        type="search"
                        placeholder="Buscar por nombre o descripción..."
                        class="bg-card pl-8"
                    />
                </div>

                <div class="d-flex flex-wrap align-items-center gap-2">
                    <MobileFiltersSheet
                        title="Filtrar especialidades"
                        :active-count="activeFiltersCount"
                        @reset="resetMobileFilters"
                    >
                        <div>
                            <label class="form-label clinic-text-xs mb-1">Jerarquía</label>
                            <Select v-model="parentFilter">
                                <SelectTrigger class="w-full bg-card" aria-label="Filtrar por jerarquía">
                                    <SelectValue placeholder="Todas las jerarquías" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">Todas las jerarquías</SelectItem>
                                    <SelectItem value="root">Solo principales</SelectItem>
                                    <SelectItem
                                        v-for="parent in filterParentOptions"
                                        :key="`mob-parent-${parent.id}`"
                                        :value="String(parent.id)"
                                    >
                                        {{ parent.name }}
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
                                    <SelectItem value="active">Activas</SelectItem>
                                    <SelectItem value="inactive">Inactivas</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                    </MobileFiltersSheet>

                    <div class="d-none d-md-inline-flex align-items-center gap-2">
                        <Select v-model="parentFilter">
                            <SelectTrigger
                                class="w-44 bg-card"
                                aria-label="Filtrar por jerarquía"
                            >
                                <SelectValue placeholder="Todas las jerarquías" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">
                                    Todas las jerarquías
                                </SelectItem>
                                <SelectItem value="root">
                                    Solo principales
                                </SelectItem>
                                <SelectItem
                                    v-for="parent in filterParentOptions"
                                    :key="parent.id"
                                    :value="String(parent.id)"
                                >
                                    {{ parent.name }}
                                </SelectItem>
                            </SelectContent>
                        </Select>

                        <Select v-model="statusFilter">
                            <SelectTrigger
                                class="w-36 bg-card"
                                aria-label="Filtrar por estatus"
                            >
                                <SelectValue placeholder="Todos los estatus" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">
                                    Todos los estatus
                                </SelectItem>
                                <SelectItem value="active">Activas</SelectItem>
                                <SelectItem value="inactive">Inactivas</SelectItem>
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
                        <span class="hidden sm:inline">
                            Nueva especialidad
                        </span>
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
                        {{ editingItem ? 'Editar' : 'Crear' }} Especialidad
                        Médica
                    </SheetTitle>
                    <SheetDescription>
                        {{
                            editingItem
                                ? 'Actualiza los datos, jerarquía o imagen de la especialidad.'
                                : 'Registra una nueva especialidad o subespecialidad médica.'
                        }}
                    </SheetDescription>
                </SheetHeader>

                <form
                    class="space-y-6 px-4 pt-4"
                    @submit.prevent="submitForm"
                >
                    <div id="tour-form" class="space-y-4">
                        <div class="grid gap-2">
                            <Label for="specialty-name">
                                Nombre
                                <span class="text-destructive">*</span>
                            </Label>
                            <Input
                                id="specialty-name"
                                name="name"
                                v-model="form.name"
                                placeholder="Ej. Cardiología Pediátrica"
                                required
                            />
                            <InputError :message="form.errors.name" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="specialty-parent">
                                Especialidad padre
                            </Label>
                            <Select v-model="form.parent_id">
                                <SelectTrigger
                                    id="specialty-parent"
                                    class="w-full"
                                >
                                    <SelectValue
                                        placeholder="Ninguna (especialidad principal)"
                                    />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="none">
                                        Ninguna (especialidad principal)
                                    </SelectItem>
                                    <SelectItem
                                        v-for="option in selectableParents"
                                        :key="option.id"
                                        :value="String(option.id)"
                                    >
                                        {{ option.name }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <InputError :message="form.errors.parent_id" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="specialty-description">
                                Descripción
                            </Label>
                            <RichTextEditor
                                id="specialty-description"
                                name="description"
                                v-model="form.description"
                                min-height="96px"
                                :invalid="Boolean(form.errors.description)"
                                placeholder="Describe el alcance clínico de la especialidad..."
                            />
                            <InputError :message="form.errors.description" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="specialty-image">Imagen</Label>
                            <div
                                class="flex items-center gap-4 rounded-lg border border-border bg-muted/30 p-3"
                            >
                                <div
                                    class="flex size-16 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-border bg-card"
                                >
                                    <img
                                        v-if="previewImageUrl"
                                        :src="previewImageUrl"
                                        :alt="form.name || 'Vista previa'"
                                        class="size-full object-cover"
                                    />
                                    <Stethoscope
                                        v-else
                                        class="size-6 text-muted-foreground"
                                    />
                                </div>

                                <div class="flex min-w-0 flex-1 flex-col gap-2">
                                    <input
                                        ref="fileInputRef"
                                        id="specialty-image"
                                        name="image"
                                        type="file"
                                        accept="image/jpeg,image/png,image/webp"
                                        class="sr-only"
                                        @change="onImageSelected"
                                    />
                                    <div class="flex flex-wrap items-center gap-2">
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            class="bg-card"
                                            @click="fileInputRef?.click()"
                                        >
                                            <ImagePlus class="size-4" />
                                            {{
                                                previewImageUrl
                                                    ? 'Cambiar imagen'
                                                    : 'Subir imagen'
                                            }}
                                        </Button>
                                        <Button
                                            v-if="previewImageUrl"
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            class="text-destructive hover:text-destructive"
                                            @click="clearImage"
                                        >
                                            <X class="size-4" />
                                            Quitar
                                        </Button>
                                    </div>
                                    <p class="text-xs text-muted-foreground">
                                        JPG, PNG o WebP. Máximo 2 MB.
                                    </p>
                                </div>
                            </div>
                            <InputError :message="form.errors.image" />
                        </div>

                        <div
                            class="d-flex align-items-center justify-content-between gap-3 rounded-3 border border-secondary-subtle bg-body-tertiary p-3"
                        >
                            <div class="min-w-0">
                                <Label
                                    for="specialty-is-active"
                                    class="d-block mb-1"
                                >
                                    Disponible para citas
                                </Label>
                                <p class="clinic-text-xs text-body-secondary mb-0">
                                    Las especialidades inactivas no estarán
                                    disponibles al crear citas médicas.
                                </p>
                            </div>
                            <div class="d-flex align-items-center gap-2 flex-shrink-0">
                                <button
                                    id="specialty-is-active"
                                    type="button"
                                    role="switch"
                                    :aria-checked="form.is_active"
                                    :aria-label="
                                        form.is_active
                                            ? 'Desactivar especialidad para citas'
                                            : 'Activar especialidad para citas'
                                    "
                                    class="status-switch"
                                    :class="{ 'is-checked': form.is_active }"
                                    @click="form.is_active = !form.is_active"
                                >
                                    <span class="status-switch-thumb" />
                                </button>
                                <span
                                    class="clinic-text-xs fw-medium"
                                    :class="
                                        form.is_active
                                            ? 'text-primary'
                                            : 'text-body-secondary'
                                    "
                                >
                                    {{ form.is_active ? 'Activa' : 'Inactiva' }}
                                </span>
                            </div>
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
                    <DialogTitle>Eliminar Especialidad Médica</DialogTitle>
                    <DialogDescription>
                        ¿Estás seguro de que quieres eliminar "{{
                            itemToDelete?.name
                        }}"?
                        <template v-if="(itemToDelete?.childrenCount ?? 0) > 0">
                            Sus {{ itemToDelete?.childrenCount }}
                            subespecialidad(es) pasarán a ser especialidades
                            principales.
                        </template>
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
                    :key="`spec-mobile-skel-${idx}`"
                    class="clinic-mobile-record-card"
                    aria-hidden="true"
                >
                    <div class="clinic-mobile-record-header">
                        <span class="clinic-skeleton" style="width: 55%; height: 1rem" />
                        <span class="clinic-skeleton" style="width: 4.5rem; height: 1.35rem; border-radius: 9999px" />
                    </div>
                    <span class="clinic-skeleton" style="width: 80%; height: 0.9rem" />
                </div>
            </template>

            <div v-else-if="!(items?.data?.length)" class="clinic-mobile-record-empty">
                No se encontraron especialidades médicas.
            </div>

            <article
                v-for="item in items?.data ?? []"
                v-else
                :key="`spec-mobile-${item.id}`"
                class="clinic-mobile-record-card is-tappable"
                tabindex="0"
                @click="openEditSheet(item)"
                @keydown.enter.prevent="openEditSheet(item)"
            >
                <div class="clinic-mobile-record-header">
                    <div class="d-flex align-items-center gap-2 min-w-0">
                        <span
                            class="d-inline-flex align-items-center justify-content-center rounded border bg-primary-subtle text-primary overflow-hidden flex-shrink-0"
                            style="width: 2.25rem; height: 2.25rem"
                        >
                            <img
                                v-if="item.imageUrl"
                                :src="item.imageUrl"
                                :alt="item.name"
                                class="w-100 h-100 object-fit-cover"
                                loading="lazy"
                            />
                            <Stethoscope v-else :size="16" aria-hidden="true" />
                        </span>
                        <div class="min-w-0">
                            <div class="clinic-text-sm fw-semibold text-body text-break">
                                {{ item.name }}
                            </div>
                            <div
                                v-if="item.childrenCount > 0"
                                class="clinic-text-xs text-body-secondary clinic-tabular"
                            >
                                {{ item.childrenCount }}
                                {{ item.childrenCount === 1 ? 'subespecialidad' : 'subespecialidades' }}
                            </div>
                        </div>
                    </div>
                    <span
                        class="badge rounded-pill clinic-text-xs fw-medium flex-shrink-0"
                        :class="item.parent ? 'bg-secondary-subtle text-body border' : 'bg-primary-subtle text-primary-emphasis border border-primary-subtle'"
                    >
                        {{ item.parent ? item.parent.name : 'Principal' }}
                    </span>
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
                            :aria-checked="item.isActive"
                            :aria-label="item.isActive ? `Desactivar ${item.name}` : `Activar ${item.name}`"
                            :disabled="togglingId === item.id"
                            class="status-switch"
                            :class="{ 'is-checked': item.isActive }"
                            @click.stop="toggleItemStatus(item)"
                        >
                            <span class="status-switch-thumb" />
                        </button>
                        <span class="clinic-text-xs fw-medium" :class="item.isActive ? 'text-primary' : 'text-body-secondary'">
                            {{ item.isActive ? 'Activa' : 'Inactiva' }}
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
                        <th class="crud-table-th">Especialidad</th>
                        <th class="crud-table-th">Especialidad padre</th>
                        <th class="crud-table-th">Descripción</th>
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
                    v-if="isNavigating"
                    :columns="skeletonColumns"
                    :rows="items?.data?.length || 6"
                    label="Cargando especialidades médicas..."
                />
                <tbody v-else class="crud-table-body">
                    <tr
                        v-for="item in items?.data ?? []"
                        :key="item.id"
                        class="crud-table-row"
                    >
                        <td class="crud-table-cell">
                            <div class="flex items-center gap-3">
                                <div
                                    class="flex size-10 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-border bg-primary/10 text-primary"
                                >
                                    <img
                                        v-if="item.imageUrl"
                                        :src="item.imageUrl"
                                        :alt="item.name"
                                        class="size-full object-cover"
                                        loading="lazy"
                                    />
                                    <Stethoscope v-else class="size-4" />
                                </div>
                                <div class="min-w-0">
                                    <p class="font-medium text-foreground">
                                        {{ item.name }}
                                    </p>
                                    <p
                                        v-if="item.childrenCount > 0"
                                        class="text-xs text-muted-foreground tabular-nums"
                                    >
                                        {{ item.childrenCount }}
                                        {{
                                            item.childrenCount === 1
                                                ? 'subespecialidad'
                                                : 'subespecialidades'
                                        }}
                                    </p>
                                </div>
                            </div>
                        </td>
                        <td class="crud-table-cell">
                            <span
                                v-if="item.parent"
                                class="inline-flex items-center rounded-full border border-border bg-muted px-2.5 py-0.5 text-xs font-medium text-foreground"
                            >
                                {{ item.parent.name }}
                            </span>
                            <span
                                v-else
                                class="inline-flex items-center rounded-full bg-primary/10 px-2.5 py-0.5 text-xs font-medium text-primary"
                            >
                                Principal
                            </span>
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
                            <div class="d-flex align-items-center gap-2">
                                <button
                                    type="button"
                                    role="switch"
                                    :aria-checked="item.isActive"
                                    :aria-label="
                                        item.isActive
                                            ? `Desactivar ${item.name}`
                                            : `Activar ${item.name}`
                                    "
                                    :disabled="togglingId === item.id"
                                    class="status-switch"
                                    :class="{ 'is-checked': item.isActive }"
                                    @click="toggleItemStatus(item)"
                                >
                                    <span class="status-switch-thumb" />
                                </button>
                                <span
                                    class="clinic-text-xs fw-medium"
                                    :class="
                                        item.isActive
                                            ? 'text-primary'
                                            : 'text-body-secondary'
                                    "
                                >
                                    {{ item.isActive ? 'Activa' : 'Inactiva' }}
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
                        <td colspan="5" class="crud-table-empty">
                            No se encontraron especialidades médicas.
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
