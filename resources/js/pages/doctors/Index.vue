<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import {
    CircleCheck,
    HelpCircle,
    Plus,
    RefreshCw,
    RotateCcw,
    Search,
    SlidersHorizontal,
    X,
} from '@lucide/vue';
import { driver } from 'driver.js';
import 'driver.js/dist/driver.css';
import { computed, onUnmounted, ref, watch } from 'vue';
import DoctorDetailSheet from '@/components/doctors/DoctorDetailSheet.vue';
import DoctorFormSheet from '@/components/doctors/DoctorFormSheet.vue';
import DoctorTable from '@/components/doctors/DoctorTable.vue';
import Heading from '@/components/Heading.vue';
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
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { dashboard } from '@/routes';
import { index as organizerIndexRoute } from '@/routes/appointment-organizer';
import {
    destroy,
    index,
    toggleActive as toggleActiveRoute,
} from '@/routes/doctors';
import type {
    AvatarPresetOption,
    DoctorHealthCenterOption,
    DoctorModel,
    DoctorParishOption,
    DoctorPrefixOption,
    DoctorSpecialtyItem,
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
            { title: 'Doctores', href: index().url },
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
    if (searchDebounce) {
        clearTimeout(searchDebounce);
    }

    removeFlashListener();
});

type Props = {
    items: {
        data: DoctorModel[];
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
        from: number | null;
        to: number | null;
    };
    item?: DoctorModel;
    availableStatuses?: UserStatusOption[];
    availableNacionalities?: UserNacionalityOption[];
    availableGenders?: UserGenderOption[];
    availablePrefixes?: DoctorPrefixOption[];
    availableSpecialties?: DoctorSpecialtyItem[];
    availableHealthCenters?: DoctorHealthCenterOption[];
    availableStates?: StateOption[];
    availableMunicipalities?: MunicipalityOption[];
    availableParishes?: DoctorParishOption[];
    availableAvatars?: AvatarPresetOption[];
    filters?: {
        search?: string;
        specialty_id?: string;
        status?: string;
        per_page?: number;
    };
};

const props = withDefaults(defineProps<Props>(), {
    availableStatuses: () => [],
    availableNacionalities: () => [],
    availableGenders: () => [],
    availablePrefixes: () => [],
    availableSpecialties: () => [],
    availableHealthCenters: () => [],
    availableStates: () => [],
    availableMunicipalities: () => [],
    availableParishes: () => [],
    availableAvatars: () => [],
});

const open = ref(Boolean(props.item));
const editingItem = ref<DoctorModel | null>(props.item ?? null);
const detailOpen = ref(false);
const viewingItem = ref<DoctorModel | null>(null);
const deleteDialogOpen = ref(false);
const itemToDelete = ref<DoctorModel | null>(null);
const isNavigating = ref(false);
const filterMenuOpen = ref(false);

const search = ref<string>(props.filters?.search ?? '');
const specialtyFilter = ref<string>(
    props.filters?.specialty_id && props.filters.specialty_id !== ''
        ? String(props.filters.specialty_id)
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

const STATUS_FILTER_OPTIONS = [
    { value: 'all', label: 'Todos' },
    { value: 'active', label: 'Activos' },
    { value: 'inactive', label: 'Inactivos' },
] as const;

const activeFiltersCount = computed<number>(() => {
    let count = 0;

    if (specialtyFilter.value !== 'all') {
        count += 1;
    }

    if (statusFilter.value !== 'all') {
        count += 1;
    }

    return count;
});

const filterButtonAriaLabel = computed<string>(() =>
    activeFiltersCount.value > 0
        ? `Filtros (${activeFiltersCount.value} activos)`
        : 'Filtros',
);

let searchDebounce: ReturnType<typeof setTimeout> | null = null;

function buildQuery(pageNumber: number): Record<string, string | number> {
    const query: Record<string, string | number> = { page: pageNumber };

    if (search.value.trim() !== '') {
        query.search = search.value.trim();
    }

    if (specialtyFilter.value !== 'all') {
        query.specialty_id = specialtyFilter.value;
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

function resetFilters(): void {
    specialtyFilter.value = 'all';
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

watch(specialtyFilter, () => applyFilters());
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

const canManageAgenda = computed<boolean>(() => {
    const auth = (
        page.props as {
            auth?: {
                isSuperuser?: boolean;
                accessibleModules?: string[];
                user?: { permissions?: string[] } | null;
            };
        }
    ).auth;

    if (auth?.isSuperuser) {
        return true;
    }

    return Boolean(
        auth?.accessibleModules?.includes('appointment-organizer') &&
            auth?.user?.permissions?.includes('appointment-organizer.read'),
    );
});

function openDoctorAgenda(item: DoctorModel): void {
    detailOpen.value = false;
    router.get(organizerIndexRoute().url, {
        doctor_id: String(item.id),
        personal: '1',
    });
}

function openCreateSheet(): void {
    editingItem.value = null;
    open.value = true;
}

function openDetailSheet(item: DoctorModel): void {
    viewingItem.value = item;
    detailOpen.value = true;
}

function openEditSheet(item: DoctorModel): void {
    detailOpen.value = false;
    editingItem.value = item;
    open.value = true;
}

function onFormSuccess(): void {
    open.value = false;
    editingItem.value = null;
}

function toggleDoctorStatus(item: DoctorModel): void {
    router.patch(
        toggleActiveRoute({ doctor: item.id }).url,
        {},
        {
            preserveScroll: true,
            preserveState: true,
        },
    );
}

function confirmDelete(item: DoctorModel): void {
    itemToDelete.value = item;
    deleteDialogOpen.value = true;
}

function deleteItem(): void {
    if (!itemToDelete.value) {
        return;
    }

    router.delete(destroy({ doctor: itemToDelete.value.id }), {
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
                    title: 'Módulo de Doctores',
                    description:
                        'Registra médicos nuevos o vincula usuarios existentes con sus especialidades, días de atención, títulos profesionales, fotografía 512×512 y firma digital.',
                },
            },
            {
                element: '#tour-search',
                popover: {
                    title: 'Buscar doctores',
                    description:
                        'Filtra en tiempo real por nombre, correo, documento, matrícula MPPS o especialidad.',
                    side: 'bottom',
                    align: 'start',
                },
            },
            {
                element: '#tour-filters',
                popover: {
                    title: 'Filtros avanzados',
                    description:
                        'Agrupa el filtro por especialidad y el estatus (activos o inactivos) en un solo menú desplegable.',
                    side: 'bottom',
                    align: 'end',
                },
            },
            {
                element: '#tour-new-btn',
                popover: {
                    title: 'Registrar doctor',
                    description:
                        'Abre el formulario completo con recorte de fotografía, lista de títulos, firma y sello.',
                    side: 'left',
                    align: 'start',
                },
            },
            {
                element: '#tour-table',
                popover: {
                    title: 'Directorio médico',
                    description:
                        'Consulta especialidades, estatus, días de atención con citas vigentes (L–D) y porcentaje de completitud del perfil.',
                    side: 'top',
                    align: 'start',
                },
            },
            {
                element: '#tour-pagination',
                popover: {
                    title: 'Paginación',
                    description:
                        'Navega entre páginas y ajusta la cantidad de doctores visibles.',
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
    <div class="crud-page doctors-page">
        <Head title="Doctores" />

        <div class="crud-header">
            <Heading
                variant="page"
                title="Doctores"
                description="Directorio médico con especialidades, días de atención, citas vigentes y completitud de perfil."
            />

            <div class="doctors-toolbar">
                <div class="doctors-search-group">
                    <div class="doctors-search-wrap" id="tour-search">
                        <Search
                            :size="16"
                            class="doctors-search-icon"
                            aria-hidden="true"
                        />
                        <Input
                            id="doctors-search"
                            name="search"
                            v-model="search"
                            type="search"
                            placeholder="Buscar por nombre, DNI, matrícula..."
                            class="doctors-search-input"
                        />
                    </div>

                    <DropdownMenu v-model:open="filterMenuOpen">
                        <DropdownMenuTrigger as-child>
                            <button
                                id="tour-filters"
                                type="button"
                                class="doctors-filter-trigger"
                                :class="{ 'has-active': activeFiltersCount > 0 }"
                                :aria-label="filterButtonAriaLabel"
                                title="Filtrar doctores"
                            >
                                <SlidersHorizontal :size="15" aria-hidden="true" />
                                <span class="d-none d-sm-inline">Filtros</span>
                                <span
                                    v-if="activeFiltersCount > 0"
                                    class="doctors-filter-count clinic-tabular"
                                >
                                    {{ activeFiltersCount }}
                                </span>
                            </button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent
                            align="end"
                            :side-offset="6"
                            class="doctors-filter-menu"
                        >
                            <div class="d-flex flex-column gap-3 p-3">
                                <div class="d-flex align-items-center justify-content-between gap-2">
                                    <span class="clinic-text-xs fw-semibold text-uppercase text-body-secondary">
                                        Filtros del directorio
                                    </span>
                                    <button
                                        v-if="activeFiltersCount > 0"
                                        type="button"
                                        class="doctors-filter-reset"
                                        @click="resetFilters"
                                    >
                                        <RotateCcw :size="12" aria-hidden="true" />
                                        <span>Limpiar</span>
                                    </button>
                                </div>

                                <div class="d-flex flex-column gap-1">
                                    <label
                                        for="doctors-specialty-filter"
                                        class="clinic-text-xs fw-medium text-body"
                                    >
                                        Especialidad
                                    </label>
                                    <select
                                        id="doctors-specialty-filter"
                                        v-model="specialtyFilter"
                                        class="form-select form-select-sm doctors-filter-select"
                                        aria-label="Filtrar por especialidad"
                                    >
                                        <option value="all">
                                            Todas las especialidades
                                        </option>
                                        <option
                                            v-for="spec in availableSpecialties"
                                            :key="spec.id"
                                            :value="String(spec.id)"
                                        >
                                            {{ spec.name }}
                                        </option>
                                    </select>
                                </div>

                                <div class="d-flex flex-column gap-1">
                                    <span class="clinic-text-xs fw-medium text-body">
                                        Estatus
                                    </span>
                                    <div
                                        class="doctors-status-segmented"
                                        role="group"
                                        aria-label="Filtrar por estatus"
                                    >
                                        <button
                                            v-for="option in STATUS_FILTER_OPTIONS"
                                            :key="option.value"
                                            type="button"
                                            class="doctors-segment-btn"
                                            :class="{ 'is-active': statusFilter === option.value }"
                                            :aria-pressed="statusFilter === option.value"
                                            @click="statusFilter = option.value"
                                        >
                                            {{ option.label }}
                                        </button>
                                    </div>
                                </div>

                                <div
                                    v-if="activeFiltersCount > 0"
                                    class="pt-2 border-top d-flex justify-content-end"
                                >
                                    <button
                                        type="button"
                                        class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1"
                                        @click="resetFilters"
                                    >
                                        <RotateCcw :size="13" aria-hidden="true" />
                                        <span>Limpiar filtros</span>
                                    </button>
                                </div>
                            </div>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </div>

                <div class="d-flex align-items-center gap-2 flex-shrink-0">
                    <Button
                        type="button"
                        variant="outline"
                        size="icon"
                        class="doctors-icon-btn"
                        aria-label="Recargar listado"
                        title="Recargar listado"
                        :disabled="isNavigating"
                        @click="reloadList"
                    >
                        <RefreshCw
                            :size="16"
                            :class="{ 'doctors-spin': isNavigating }"
                            aria-hidden="true"
                        />
                    </Button>

                    <Button
                        id="tour-new-btn"
                        type="button"
                        class="doctors-create-btn"
                        @click="openCreateSheet"
                    >
                        <Plus :size="16" aria-hidden="true" />
                        <span class="d-none d-sm-inline">Nuevo doctor</span>
                        <span class="d-sm-none">Nuevo</span>
                    </Button>

                    <Button
                        type="button"
                        variant="outline"
                        size="icon"
                        class="doctors-icon-btn"
                        aria-label="Guía del módulo"
                        title="Guía del módulo"
                        @click="startTour"
                    >
                        <HelpCircle :size="16" aria-hidden="true" />
                    </Button>
                </div>
            </div>
        </div>

        <Alert
            v-if="temporaryPassword"
            variant="default"
            class="doctors-success-alert position-relative"
        >
            <CircleCheck :size="16" aria-hidden="true" />
            <Button
                type="button"
                variant="ghost"
                size="icon"
                class="doctors-alert-close"
                aria-label="Cerrar alerta"
                @click="temporaryPassword = null"
            >
                <X :size="15" aria-hidden="true" />
            </Button>
            <AlertTitle>Doctor registrado exitosamente</AlertTitle>
            <AlertDescription>
                La contraseña temporal para la nueva cuenta médica es:
                <strong class="d-block mt-2 font-monospace fs-5 clinic-tabular">
                    {{ temporaryPassword }}
                </strong>
                <p class="mt-2 mb-0 clinic-text-sm">
                    Compártela de forma segura con el doctor; el sistema le
                    pedirá actualizarla en su primer inicio de sesión.
                </p>
            </AlertDescription>
        </Alert>

        <DoctorFormSheet
            v-model:open="open"
            :editing-item="editingItem"
            :available-statuses="availableStatuses"
            :available-nacionalities="availableNacionalities"
            :available-genders="availableGenders"
            :available-prefixes="availablePrefixes"
            :available-specialties="availableSpecialties"
            :available-health-centers="availableHealthCenters"
            :available-states="availableStates"
            :available-municipalities="availableMunicipalities"
            :available-parishes="availableParishes"
            :available-avatars="availableAvatars"
            @success="onFormSuccess"
        />

        <DoctorDetailSheet
            v-model:open="detailOpen"
            :item="viewingItem"
            :can-manage-agenda="canManageAgenda"
            :available-nacionalities="availableNacionalities"
            :available-genders="availableGenders"
            @edit="openEditSheet"
            @manage-agenda="openDoctorAgenda"
        />

        <Dialog
            :open="deleteDialogOpen"
            @update:open="(v) => (deleteDialogOpen = v)"
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Eliminar Doctor</DialogTitle>
                    <DialogDescription>
                        ¿Estás seguro de que quieres eliminar a "{{
                            itemToDelete?.name
                        }}" del directorio médico? Su cuenta de usuario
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

        <DoctorTable
            :items="items"
            :loading="isNavigating"
            :can-manage-agenda="canManageAgenda"
            v-model:per-page="perPage"
            @navigate="navigateToPage"
            @view="openDetailSheet"
            @edit="openEditSheet"
            @manage-agenda="openDoctorAgenda"
            @toggle-active="toggleDoctorStatus"
            @delete="confirmDelete"
        />
    </div>
</template>

<style scoped>
.doctors-toolbar {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
    width: 100%;
}

@media (min-width: 992px) {
    .doctors-toolbar {
        flex-direction: row;
        align-items: center;
        justify-content: flex-end;
        width: auto;
    }
}

.doctors-search-group {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    width: 100%;
}

@media (min-width: 992px) {
    .doctors-search-group {
        width: auto;
    }
}

.doctors-search-wrap {
    position: relative;
    flex: 1 1 auto;
    min-width: 0;
}

@media (min-width: 992px) {
    .doctors-search-wrap {
        width: 17.5rem;
        flex: 0 0 17.5rem;
    }
}

.doctors-search-icon {
    position: absolute;
    top: 50%;
    left: 0.7rem;
    transform: translateY(-50%);
    color: var(--bs-secondary-color);
    pointer-events: none;
    z-index: 1;
}

:deep(.doctors-search-input) {
    padding-left: 2.15rem;
    background-color: var(--clinic-surface, var(--bs-body-bg));
    border-color: var(--bs-border-color);
    color: var(--bs-body-color);
}

.doctors-filter-trigger {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.4rem;
    flex-shrink: 0;
    min-height: 2.375rem;
    padding: 0 0.85rem;
    border-radius: var(--bs-border-radius);
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-surface, var(--bs-body-bg));
    color: var(--bs-body-color);
    font-size: var(--clinic-text-sm);
    font-weight: 500;
    cursor: pointer;
    transition:
        background-color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        border-color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        box-shadow var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out);
}

.doctors-filter-trigger:hover {
    background-color: var(--bs-tertiary-bg);
    border-color: var(--bs-primary-border-subtle);
}

.doctors-filter-trigger:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.doctors-filter-trigger:active {
    transform: scale(0.98);
}

.doctors-filter-trigger.has-active {
    background-color: var(--bs-primary-bg-subtle);
    border-color: var(--bs-primary-border-subtle);
    color: var(--bs-primary-text-emphasis);
    font-weight: 600;
}

.doctors-filter-count {
    min-width: 1.2rem;
    height: 1.2rem;
    padding: 0 0.3rem;
    border-radius: 9999px;
    background-color: var(--bs-primary);
    color: var(--clinic-primary-fg, #fff);
    font-size: 0.7rem;
    font-weight: 700;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    line-height: 1;
}

:deep(.doctors-filter-menu) {
    width: min(20rem, calc(100vw - 1.5rem));
    padding: 0;
}

.doctors-filter-reset {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    padding: 0.15rem 0.45rem;
    border: 0;
    border-radius: 9999px;
    background-color: transparent;
    color: var(--bs-primary-text-emphasis);
    font-size: var(--clinic-text-xs);
    font-weight: 600;
    cursor: pointer;
    transition: background-color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out);
}

.doctors-filter-reset:hover {
    background-color: var(--bs-primary-bg-subtle);
}

.doctors-filter-reset:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.doctors-filter-select {
    background-color: var(--bs-body-bg);
    color: var(--bs-body-color);
    border-color: var(--bs-border-color);
}

.doctors-status-segmented {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 0.25rem;
    padding: 0.2rem;
    border-radius: var(--bs-border-radius);
    background-color: var(--bs-tertiary-bg);
    border: 1px solid var(--bs-border-color);
}

.doctors-segment-btn {
    padding: 0.35rem 0.45rem;
    border: 1px solid transparent;
    border-radius: calc(var(--bs-border-radius) - 0.15rem);
    background-color: transparent;
    color: var(--bs-secondary-color);
    font-size: var(--clinic-text-xs);
    font-weight: 500;
    cursor: pointer;
    transition:
        background-color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        border-color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out);
}

.doctors-segment-btn:hover {
    color: var(--bs-body-color);
}

.doctors-segment-btn:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.doctors-segment-btn.is-active {
    background-color: var(--clinic-surface, var(--bs-body-bg));
    border-color: var(--bs-primary-border-subtle);
    color: var(--bs-primary-text-emphasis);
    font-weight: 600;
}

.doctors-icon-btn {
    flex-shrink: 0;
    background-color: var(--clinic-surface, var(--bs-body-bg));
}

.doctors-create-btn {
    flex-shrink: 0;
}

.doctors-success-alert {
    border-color: var(--bs-success-border-subtle);
    background-color: var(--bs-success-bg-subtle);
    color: var(--bs-success-text-emphasis);
    padding-right: 2.75rem;
}

.doctors-alert-close {
    position: absolute;
    top: 0.5rem;
    right: 0.5rem;
    width: 1.75rem;
    height: 1.75rem;
}

@keyframes doctors-spin {
    from {
        transform: rotate(0deg);
    }

    to {
        transform: rotate(360deg);
    }
}

.doctors-spin {
    animation: doctors-spin 0.8s linear infinite;
}

@media (prefers-reduced-motion: reduce) {
    .doctors-filter-trigger,
    .doctors-filter-reset,
    .doctors-segment-btn {
        transition: none;
    }

    .doctors-filter-trigger:active {
        transform: none;
    }

    .doctors-spin {
        animation: none;
    }
}
</style>
