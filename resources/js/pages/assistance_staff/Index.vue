<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { HelpCircle, Plus, RefreshCw, Search } from '@lucide/vue';
import { driver } from 'driver.js';
import 'driver.js/dist/driver.css';
import { computed, ref, watch } from 'vue';
import AssistanceStaffDetailSheet from '@/components/assistance_staff/AssistanceStaffDetailSheet.vue';
import AssistanceStaffFormSheet from '@/components/assistance_staff/AssistanceStaffFormSheet.vue';
import AssistanceStaffTable from '@/components/assistance_staff/AssistanceStaffTable.vue';
import Heading from '@/components/Heading.vue';
import MobileFiltersSheet from '@/components/MobileFiltersSheet.vue';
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
} from '@/routes/assistance-staff';
import type {
    AssistanceStaffModel,
    AssistanceStaffOption,
    AssistanceStaffParishOption,
} from '@/types/assistance_staff';
import type {
    AvatarPresetOption,
    DoctorHealthCenterOption,
} from '@/types/doctors';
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
            { title: 'Personal Asistencial', href: index().url },
        ],
    }),
});

type Props = {
    items: {
        data: AssistanceStaffModel[];
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
        from: number | null;
        to: number | null;
    };
    item?: AssistanceStaffModel;
    availableStatuses?: UserStatusOption[];
    availableNacionalities?: UserNacionalityOption[];
    availableGenders?: UserGenderOption[];
    availablePositions?: AssistanceStaffOption[];
    availableServiceAreas?: AssistanceStaffOption[];
    availableShifts?: AssistanceStaffOption[];
    availableEmploymentTypes?: AssistanceStaffOption[];
    availableStates?: StateOption[];
    availableHealthCenters?: DoctorHealthCenterOption[];
    availableMunicipalities?: MunicipalityOption[];
    availableParishes?: AssistanceStaffParishOption[];
    availableAvatars?: AvatarPresetOption[];
    filters?: {
        search?: string;
        position?: string;
        service_area?: string;
        shift?: string;
        employment_type?: string;
        status?: string;
        per_page?: number;
    };
};

const props = withDefaults(defineProps<Props>(), {
    availableStatuses: () => [],
    availableNacionalities: () => [],
    availableGenders: () => [],
    availablePositions: () => [],
    availableServiceAreas: () => [],
    availableShifts: () => [],
    availableEmploymentTypes: () => [],
    availableStates: () => [],
    availableHealthCenters: () => [],
    availableMunicipalities: () => [],
    availableParishes: () => [],
    availableAvatars: () => [],
});

const open = ref(Boolean(props.item));
const editingItem = ref<AssistanceStaffModel | null>(props.item ?? null);
const detailOpen = ref(false);
const viewingItem = ref<AssistanceStaffModel | null>(null);
const deleteDialogOpen = ref(false);
const itemToDelete = ref<AssistanceStaffModel | null>(null);
const isNavigating = ref(false);

const search = ref<string>(props.filters?.search ?? '');
const positionFilter = ref<string>(
    props.filters?.position && props.filters.position !== ''
        ? props.filters.position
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

    if (positionFilter.value !== 'all') {
        query.position = positionFilter.value;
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

const activeFiltersCount = computed<number>(() => {
    let count = 0;
    if (positionFilter.value !== 'all') count += 1;
    if (areaFilter.value !== 'all') count += 1;
    if (shiftFilter.value !== 'all') count += 1;
    if (statusFilter.value !== 'all') count += 1;

    return count;
});

function resetFilters(): void {
    positionFilter.value = 'all';
    areaFilter.value = 'all';
    shiftFilter.value = 'all';
    statusFilter.value = 'all';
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

watch(positionFilter, () => applyFilters());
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

function openDetailSheet(item: AssistanceStaffModel): void {
    viewingItem.value = item;
    detailOpen.value = true;
}

function openEditSheet(item: AssistanceStaffModel): void {
    detailOpen.value = false;
    editingItem.value = item;
    open.value = true;
}

function onFormSuccess(): void {
    open.value = false;
    editingItem.value = null;
}

function toggleStaffStatus(item: AssistanceStaffModel): void {
    router.patch(
        toggleActiveRoute({ assistanceStaff: item.id }).url,
        {},
        {
            preserveScroll: true,
            preserveState: true,
        },
    );
}

function confirmDelete(item: AssistanceStaffModel): void {
    itemToDelete.value = item;
    deleteDialogOpen.value = true;
}

function deleteItem(): void {
    if (!itemToDelete.value) {
        return;
    }

    router.delete(destroy({ assistanceStaff: itemToDelete.value.id }), {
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
                    title: 'Módulo de Personal Asistencial',
                    description:
                        'Administra personal de admisión, camilleros, laboratorio, imágenes, farmacia y logística con código interno, puesto, extensión y turno.',
                },
            },
            {
                element: '#tour-search',
                popover: {
                    title: 'Buscar personal',
                    description:
                        'Filtra por nombre, DNI, código de empleado, estación, extensión, cargo, área o turno.',
                    side: 'left',
                    align: 'start',
                },
            },
            {
                element: '#tour-new-btn',
                popover: {
                    title: 'Registrar personal',
                    description:
                        'Crea una cuenta nueva con rol Asistencial o vincula un usuario existente por correo, con foto 512×512 o avatar SVG.',
                    side: 'left',
                    align: 'start',
                },
            },
            {
                element: '#tour-table',
                popover: {
                    title: 'Listado asistencial',
                    description:
                        'Consulta cargo, área, tipo de vinculación, turno, extensión interna y accede a Ver detalles.',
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
        <Head title="Personal Asistencial" />

        <div class="crud-header">
            <Heading
                variant="page"
                title="Personal Asistencial"
                description="Gestión de admisiones, logística hospitalaria, laboratorio, farmacia, puestos internos y turnos."
            />
            <div class="crud-toolbar">
                <div class="crud-search-input" id="tour-search">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
                    />
                    <Input
                        id="assistance-staff-search"
                        name="search"
                        v-model="search"
                        type="search"
                        placeholder="Buscar por nombre, DNI, código, ext..."
                        class="bg-card pl-8"
                    />
                </div>

                <div class="d-flex flex-wrap align-items-center gap-2">
                    <MobileFiltersSheet
                        title="Filtrar personal asistencial"
                        description="Filtra por cargo, área, turno o estatus."
                        :active-count="activeFiltersCount"
                        @reset="resetFilters"
                    >
                        <div class="d-flex flex-column gap-1">
                            <span class="clinic-text-xs fw-semibold text-body-secondary">
                                Cargo
                            </span>
                            <Select v-model="positionFilter">
                                <SelectTrigger class="w-100" aria-label="Filtrar por cargo en móvil">
                                    <SelectValue placeholder="Todos los cargos" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">Todos los cargos</SelectItem>
                                    <SelectItem
                                        v-for="opt in availablePositions"
                                        :key="opt.value"
                                        :value="opt.value"
                                    >
                                        {{ opt.label }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>

                        <div class="d-flex flex-column gap-1">
                            <span class="clinic-text-xs fw-semibold text-body-secondary">
                                Área
                            </span>
                            <Select v-model="areaFilter">
                                <SelectTrigger class="w-100" aria-label="Filtrar por área en móvil">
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
                        </div>

                        <div class="d-flex flex-column gap-1">
                            <span class="clinic-text-xs fw-semibold text-body-secondary">
                                Turno
                            </span>
                            <Select v-model="shiftFilter">
                                <SelectTrigger class="w-100" aria-label="Filtrar por turno en móvil">
                                    <SelectValue placeholder="Todos los turnos" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">Todos los turnos</SelectItem>
                                    <SelectItem
                                        v-for="opt in availableShifts"
                                        :key="opt.value"
                                        :value="opt.value"
                                    >
                                        {{ opt.label }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>

                        <div class="d-flex flex-column gap-1">
                            <span class="clinic-text-xs fw-semibold text-body-secondary">
                                Estatus
                            </span>
                            <Select v-model="statusFilter">
                                <SelectTrigger class="w-100" aria-label="Filtrar por estatus en móvil">
                                    <SelectValue placeholder="Todos" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">Todos</SelectItem>
                                    <SelectItem value="active">Activos</SelectItem>
                                    <SelectItem value="inactive">Inactivos</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                    </MobileFiltersSheet>

                    <div class="d-none d-md-flex flex-wrap align-items-center gap-2">
                    <Select v-model="positionFilter">
                        <SelectTrigger
                            class="w-44 bg-card"
                            aria-label="Filtrar por cargo"
                        >
                            <SelectValue placeholder="Todos los cargos" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">
                                Todos los cargos
                            </SelectItem>
                            <SelectItem
                                v-for="opt in availablePositions"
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
                            aria-label="Filtrar por área"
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
                        <span class="hidden sm:inline">Nuevo personal</span>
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

        <AssistanceStaffFormSheet
            v-model:open="open"
            :editing-item="editingItem"
            :available-statuses="availableStatuses"
            :available-nacionalities="availableNacionalities"
            :available-genders="availableGenders"
            :available-positions="availablePositions"
            :available-service-areas="availableServiceAreas"
            :available-shifts="availableShifts"
            :available-employment-types="availableEmploymentTypes"
            :available-states="availableStates"
            :available-health-centers="availableHealthCenters"
            :available-municipalities="availableMunicipalities"
            :available-parishes="availableParishes"
            :available-avatars="availableAvatars"
            @success="onFormSuccess"
        />

        <AssistanceStaffDetailSheet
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
                    <DialogTitle>Eliminar Personal Asistencial</DialogTitle>
                    <DialogDescription>
                        ¿Estás seguro de que quieres eliminar a "{{
                            itemToDelete?.name
                        }}" del registro de personal asistencial? Su cuenta de
                        usuario permanecerá para mantener la trazabilidad
                        histórica.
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

        <AssistanceStaffTable
            :items="items"
            :loading="isNavigating"
            v-model:per-page="perPage"
            @navigate="navigateToPage"
            @view="openDetailSheet"
            @edit="openEditSheet"
            @toggle-active="toggleStaffStatus"
            @delete="confirmDelete"
        />
    </div>
</template>
