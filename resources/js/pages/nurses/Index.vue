<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import {
    CircleCheck,
    HelpCircle,
    Plus,
    RefreshCw,
    Search,
    X,
} from '@lucide/vue';
import { driver } from 'driver.js';
import 'driver.js/dist/driver.css';
import { onUnmounted, ref, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import NurseDetailSheet from '@/components/nurses/NurseDetailSheet.vue';
import NurseFormSheet from '@/components/nurses/NurseFormSheet.vue';
import NurseTable from '@/components/nurses/NurseTable.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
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
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { dashboard } from '@/routes';
import {
    destroy,
    index,
    toggleActive as toggleActiveRoute,
} from '@/routes/nurses';
import type { AvatarPresetOption } from '@/types/doctors';
import type {
    NurseModel,
    NurseOption,
    NurseParishOption,
} from '@/types/nurses';
import type {
    MunicipalityOption,
    StateOption,
    UserGenderOption,
    UserNacionalityOption,
    UserStatusOption,
} from '@/types/users';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: dashboard().url },
            { title: 'Enfermería', href: index().url },
        ],
    }),
});

const page = usePage();
const temporaryPassword = ref<string | null>(
    (page.flash as { temporary_password?: string } | undefined)
        ?.temporary_password ?? null,
);

const removeFlashListener = router.on('flash', (event) => {
    const flash = (event as CustomEvent).detail?.flash as
        | { temporary_password?: string }
        | undefined;

    if (flash?.temporary_password) {
        temporaryPassword.value = flash.temporary_password;
    }
});

onUnmounted(() => {
    removeFlashListener();
});

type Props = {
    items: {
        data: NurseModel[];
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
        from: number | null;
        to: number | null;
    };
    item?: NurseModel;
    availableStatuses?: UserStatusOption[];
    availableNacionalities?: UserNacionalityOption[];
    availableGenders?: UserGenderOption[];
    availableNursingLevels?: NurseOption[];
    availableServiceAreas?: NurseOption[];
    availableShifts?: NurseOption[];
    availableStates?: StateOption[];
    availableMunicipalities?: MunicipalityOption[];
    availableParishes?: NurseParishOption[];
    availableAvatars?: AvatarPresetOption[];
    filters?: {
        search?: string;
        nursing_level?: string;
        service_area?: string;
        shift?: string;
        status?: string;
        per_page?: number;
    };
};

const props = withDefaults(defineProps<Props>(), {
    availableStatuses: () => [],
    availableNacionalities: () => [],
    availableGenders: () => [],
    availableNursingLevels: () => [],
    availableServiceAreas: () => [],
    availableShifts: () => [],
    availableStates: () => [],
    availableMunicipalities: () => [],
    availableParishes: () => [],
    availableAvatars: () => [],
});

const open = ref(Boolean(props.item));
const editingItem = ref<NurseModel | null>(props.item ?? null);
const detailOpen = ref(false);
const viewingItem = ref<NurseModel | null>(null);
const deleteDialogOpen = ref(false);
const itemToDelete = ref<NurseModel | null>(null);
const isNavigating = ref(false);

const search = ref<string>(props.filters?.search ?? '');
const levelFilter = ref<string>(
    props.filters?.nursing_level && props.filters.nursing_level !== ''
        ? props.filters.nursing_level
        : 'all',
);
const areaFilter = ref<string>(
    props.filters?.service_area && props.filters.service_area !== ''
        ? props.filters.service_area
        : 'all',
);
const shiftFilter = ref<string>(
    props.filters?.shift && props.filters.shift !== ''
        ? props.filters.shift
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

let searchDebounce: ReturnType<typeof setTimeout> | null = null;

function buildQuery(pageNumber: number): Record<string, string | number> {
    const query: Record<string, string | number> = { page: pageNumber };

    if (search.value.trim() !== '') {
        query.search = search.value.trim();
    }

    if (levelFilter.value !== 'all') {
        query.nursing_level = levelFilter.value;
    }

    if (areaFilter.value !== 'all') {
        query.service_area = areaFilter.value;
    }

    if (shiftFilter.value !== 'all') {
        query.shift = shiftFilter.value;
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

watch(levelFilter, () => applyFilters());
watch(areaFilter, () => applyFilters());
watch(shiftFilter, () => applyFilters());
watch(statusFilter, () => applyFilters());
watch(perPage, () => applyFilters());

watch(open, (isOpen) => {
    if (!isOpen) {
        editingItem.value = null;
    }
});

watch(detailOpen, (isOpen) => {
    if (!isOpen) {
        viewingItem.value = null;
    }
});

function openCreateSheet(): void {
    editingItem.value = null;
    open.value = true;
}

function openDetailSheet(item: NurseModel): void {
    viewingItem.value = item;
    detailOpen.value = true;
}

function openEditSheet(item: NurseModel): void {
    detailOpen.value = false;
    editingItem.value = item;
    open.value = true;
}

function onFormSuccess(): void {
    open.value = false;
    editingItem.value = null;
}

function toggleNurseStatus(item: NurseModel): void {
    router.patch(
        toggleActiveRoute({ nurse: item.id }).url,
        {},
        {
            preserveScroll: true,
            preserveState: true,
        },
    );
}

function confirmDelete(item: NurseModel): void {
    itemToDelete.value = item;
    deleteDialogOpen.value = true;
}

function deleteItem(): void {
    if (!itemToDelete.value) {
        return;
    }

    router.delete(destroy({ nurse: itemToDelete.value.id }), {
        preserveScroll: true,
        onSuccess: () => {
            deleteDialogOpen.value = false;
            itemToDelete.value = null;
        },
    });
}

const startTour = (): void => {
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
                    title: 'Módulo de Enfermería',
                    description:
                        'Registra personal de enfermería nuevo o vincula usuarios existentes con colegiatura, nivel profesional, área clínica, turno y certificación BLS.',
                },
            },
            {
                element: '#tour-search',
                popover: {
                    title: 'Buscar personal',
                    description:
                        'Filtra en tiempo real por nombre, correo, documento, colegiatura, nivel, área o turno.',
                    side: 'left',
                    align: 'start',
                },
            },
            {
                element: '#tour-new-btn',
                popover: {
                    title: 'Registrar enfermero/a',
                    description:
                        'Abre el formulario con recorte de fotografía 512×512 y datos operativos de turno.',
                    side: 'left',
                    align: 'start',
                },
            },
            {
                element: '#tour-table',
                popover: {
                    title: 'Directorio de enfermería',
                    description:
                        'Consulta colegiatura, nivel, área asignada, turno, fecha de ingreso y estatus activo.',
                    side: 'top',
                    align: 'start',
                },
            },
            {
                element: '#tour-pagination',
                popover: {
                    title: 'Paginación',
                    description:
                        'Navega entre páginas y ajusta la cantidad de registros visibles.',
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
        <Head title="Enfermería" />

        <div class="crud-header">
            <Heading
                variant="page"
                title="Enfermería"
                description="Directorio de personal de enfermería con colegiatura, nivel profesional, área clínica, turno y certificación BLS."
            />
            <div class="crud-toolbar">
                <div class="crud-search-input" id="tour-search">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
                    />
                    <Input
                        id="nurses-search"
                        name="search"
                        v-model="search"
                        type="search"
                        placeholder="Buscar por nombre, DNI, colegiatura..."
                        class="bg-card pl-8"
                    />
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <Select v-model="levelFilter">
                        <SelectTrigger
                            class="w-40 bg-card"
                            aria-label="Filtrar por nivel profesional"
                        >
                            <SelectValue placeholder="Todos los niveles" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">
                                Todos los niveles
                            </SelectItem>
                            <SelectItem
                                v-for="opt in availableNursingLevels"
                                :key="opt.value"
                                :value="opt.value"
                            >
                                {{ opt.label }}
                            </SelectItem>
                        </SelectContent>
                    </Select>

                    <Select v-model="areaFilter">
                        <SelectTrigger
                            class="w-40 bg-card"
                            aria-label="Filtrar por área o servicio"
                        >
                            <SelectValue placeholder="Todas las áreas" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">Todas las áreas</SelectItem>
                            <SelectItem
                                v-for="opt in availableServiceAreas"
                                :key="opt.value"
                                :value="opt.value"
                            >
                                {{ opt.label }}
                            </SelectItem>
                        </SelectContent>
                    </Select>

                    <Select v-model="shiftFilter">
                        <SelectTrigger
                            class="w-36 bg-card"
                            aria-label="Filtrar por turno"
                        >
                            <SelectValue placeholder="Todos los turnos" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">
                                Todos los turnos
                            </SelectItem>
                            <SelectItem
                                v-for="opt in availableShifts"
                                :key="opt.value"
                                :value="opt.value"
                            >
                                {{ opt.label }}
                            </SelectItem>
                        </SelectContent>
                    </Select>

                    <Select v-model="statusFilter">
                        <SelectTrigger
                            class="w-32 bg-card"
                            aria-label="Filtrar por estatus"
                        >
                            <SelectValue placeholder="Todos" />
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
                        <span class="hidden sm:inline">Nuevo enfermero/a</span>
                        <span class="sm:hidden">Nuevo</span>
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

        <Alert
            v-if="temporaryPassword"
            variant="default"
            class="relative border-emerald-500/40 bg-emerald-50 dark:bg-emerald-950/60"
        >
            <CircleCheck class="size-4" />
            <Button
                type="button"
                variant="ghost"
                size="icon"
                class="absolute top-2 right-2 size-7"
                aria-label="Cerrar alerta"
                @click="temporaryPassword = null"
            >
                <X class="size-4" />
            </Button>
            <AlertTitle>Enfermero/a registrado exitosamente</AlertTitle>
            <AlertDescription>
                La contraseña temporal para la nueva cuenta de enfermería es:
                <strong class="mt-2 block font-mono text-lg">{{
                    temporaryPassword
                }}</strong>
                <p class="mt-2 text-sm">
                    Compártela de forma segura; el sistema le pedirá actualizarla
                    en su primer inicio de sesión.
                </p>
            </AlertDescription>
        </Alert>

        <NurseFormSheet
            v-model:open="open"
            :editing-item="editingItem"
            :available-statuses="availableStatuses"
            :available-nacionalities="availableNacionalities"
            :available-genders="availableGenders"
            :available-nursing-levels="availableNursingLevels"
            :available-service-areas="availableServiceAreas"
            :available-shifts="availableShifts"
            :available-states="availableStates"
            :available-municipalities="availableMunicipalities"
            :available-parishes="availableParishes"
            :available-avatars="availableAvatars"
            @success="onFormSuccess"
        />

        <NurseDetailSheet
            v-model:open="detailOpen"
            :item="viewingItem"
            :available-nacionalities="availableNacionalities"
            :available-genders="availableGenders"
            @edit="openEditSheet"
        />

        <Dialog
            :open="deleteDialogOpen"
            @update:open="(v) => (deleteDialogOpen = v)"
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Eliminar registro de Enfermería</DialogTitle>
                    <DialogDescription>
                        ¿Estás seguro de que quieres eliminar a "{{
                            itemToDelete?.name
                        }}" del directorio de enfermería? Su cuenta de usuario
                        permanecerá para mantener la trazabilidad histórica.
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

        <NurseTable
            :items="items"
            :loading="isNavigating"
            v-model:per-page="perPage"
            @navigate="navigateToPage"
            @view="openDetailSheet"
            @edit="openEditSheet"
            @toggle-active="toggleNurseStatus"
            @delete="confirmDelete"
        />
    </div>
</template>
