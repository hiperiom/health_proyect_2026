<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    Building2,
    ChevronLeft,
    ChevronRight,
    Filter,
    Hospital,
    RotateCcw,
    Search,
    Stethoscope,
    X,
} from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import DirectoryEntityCard from '@/components/doctor_directory/DirectoryEntityCard.vue';
import DoctorDirectoryCard from '@/components/doctor_directory/DoctorDirectoryCard.vue';
import DoctorProfileSheet from '@/components/doctor_directory/DoctorProfileSheet.vue';
import Heading from '@/components/Heading.vue';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { dashboard } from '@/routes';
import { index } from '@/routes/doctor-directory';
import { index as newAppointmentIndexRoute } from '@/routes/new-appointment';
import type {
    DoctorDirectoryBranchOption,
    DoctorDirectoryCenterOption,
    DoctorDirectorySpecialtyOption,
    DoctorModel,
} from '@/types/doctors';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: dashboard().url },
            {
                title: 'Directorio Médico',
                href: index().url,
            },
        ],
    }),
});

type DirectoryLevel = 'centers' | 'branches' | 'specialties' | 'doctors';
type DirectoryQuery = Record<string, string | number>;

type FilterOption = {
    value: string;
    label: string;
    shortLabel?: string;
};

type Props = {
    directoryLevel: DirectoryLevel;
    isPatientView?: boolean;
    healthCenters: DoctorDirectoryCenterOption[];
    branches: DoctorDirectoryBranchOption[];
    specialties: DoctorDirectorySpecialtyOption[];
    selectedHealthCenter: DoctorDirectoryCenterOption | null;
    selectedBranch: DoctorDirectoryBranchOption | null;
    selectedSpecialty: DoctorDirectorySpecialtyOption | null;
    autoSkippedLevels?: {
        centers: boolean;
        branches: boolean;
        specialties: boolean;
    };
    items?: {
        data: DoctorModel[];
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
        from: number | null;
        to: number | null;
    } | null;
    canCreateAppointment: boolean;
    filters: {
        health_center_id: number | null;
        ambulatory_id: number | null;
        medical_specialty_id: number | null;
        doctor_id: number | null;
        search: string;
        availability: string;
        shift: string;
        modality: string;
        min_rating: number;
        per_page: number;
    };
    filterOptions: {
        shifts: FilterOption[];
        modalities: FilterOption[];
    };
};

const props = withDefaults(defineProps<Props>(), {
    isPatientView: false,
    autoSkippedLevels: () => ({
        centers: false,
        branches: false,
        specialties: false,
    }),
});

const search = ref(props.filters.search);
const availability = ref(props.filters.availability || 'all');
const shift = ref(props.filters.shift || 'all');
const modality = ref(props.filters.modality || 'all');
const minRating = ref(String(props.filters.min_rating || 0));
const perPage = ref(String(props.filters.per_page || 9));
const isNavigating = ref(false);
const filterMenuOpen = ref(false);

watch(
    () => props.directoryLevel,
    () => {
        filterMenuOpen.value = false;
    },
);

const profileSheetOpen = ref(false);
const inspectedDoctor = ref<DoctorModel | null>(null);

const doctors = computed<DoctorModel[]>(() => props.items?.data ?? []);

let searchDebounce: ReturnType<typeof setTimeout> | null = null;
let skipNextFilterWatch = false;

watch(
    () => props.filters,
    (next) => {
        skipNextFilterWatch = true;
        search.value = next.search ?? '';
        availability.value = next.availability || 'all';
        shift.value = next.shift || 'all';
        modality.value = next.modality || 'all';
        minRating.value = String(next.min_rating || 0);
        perPage.value = String(next.per_page || 9);
        setTimeout(() => {
            skipNextFilterWatch = false;
        }, 0);
    },
    { deep: true },
);

function directoryHref(query: DirectoryQuery = {}): string {
    return index.url(
        undefined,
        Object.keys(query).length > 0 ? { query } : undefined,
    );
}

const centerLevelHref = computed<string>(() => index().url);

const branchLevelHref = computed<string>(() =>
    props.selectedHealthCenter
        ? directoryHref({
              health_center_id: props.selectedHealthCenter.id,
          })
        : centerLevelHref.value,
);

const specialtyLevelHref = computed<string>(() =>
    props.selectedHealthCenter && props.selectedBranch
        ? directoryHref({
              health_center_id: props.selectedHealthCenter.id,
              ambulatory_id: props.selectedBranch.id,
          })
        : branchLevelHref.value,
);

const canGoToCenters = computed<boolean>(
    () => !props.autoSkippedLevels.centers,
);

const canGoToBranches = computed<boolean>(
    () =>
        props.selectedHealthCenter !== null &&
        !props.autoSkippedLevels.branches,
);

const canGoToSpecialties = computed<boolean>(
    () =>
        props.selectedBranch !== null &&
        !props.autoSkippedLevels.specialties,
);

const showCentersCrumb = computed<boolean>(
    () => canGoToCenters.value || props.directoryLevel === 'centers',
);

const backTarget = computed<{ href: string; label: string } | null>(() => {
    if (props.directoryLevel === 'doctors') {
        if (canGoToSpecialties.value) {
            return {
                href: specialtyLevelHref.value,
                label: 'Volver a especialidades',
            };
        }

        if (canGoToBranches.value) {
            return {
                href: branchLevelHref.value,
                label: 'Volver a sucursales',
            };
        }

        if (canGoToCenters.value) {
            return {
                href: centerLevelHref.value,
                label: 'Volver a centros',
            };
        }

        return null;
    }

    if (props.directoryLevel === 'specialties') {
        if (canGoToBranches.value) {
            return {
                href: branchLevelHref.value,
                label: 'Volver a sucursales',
            };
        }

        if (canGoToCenters.value) {
            return {
                href: centerLevelHref.value,
                label: 'Volver a centros',
            };
        }

        return null;
    }

    if (props.directoryLevel === 'branches' && canGoToCenters.value) {
        return {
            href: centerLevelHref.value,
            label: 'Volver a centros',
        };
    }

    return null;
});

const backHref = computed<string | null>(() => backTarget.value?.href ?? null);

const backLabel = computed<string>(() => backTarget.value?.label ?? '');

const searchPlaceholder = computed<string>(() => {
    switch (props.directoryLevel) {
        case 'centers':
            return 'Buscar centro de salud, tipo o teléfono...';
        case 'branches':
            return 'Buscar sucursal por nombre o código...';
        case 'specialties':
            return 'Buscar especialidad médica...';
        default:
            return 'Buscar médico, especialidad o título...';
    }
});

const sectionTitle = computed<string>(() => {
    switch (props.directoryLevel) {
        case 'centers':
            return 'Centros de salud';
        case 'branches':
            return `Sucursales de ${props.selectedHealthCenter?.name ?? ''}`;
        case 'specialties':
            return `Especialidades en ${props.selectedBranch?.name ?? ''}`;
        default:
            return `Médicos de ${props.selectedSpecialty?.name ?? ''}`;
    }
});

const sectionSubtitle = computed<string>(() => {
    switch (props.directoryLevel) {
        case 'centers':
            return 'Selecciona un centro de salud para explorar sus sucursales.';
        case 'branches':
            return 'Elige la sucursal de tu preferencia para ver las especialidades disponibles.';
        case 'specialties':
            return 'Selecciona la especialidad que necesitas para consultar a los médicos.';
        default:
            return doctors.value.length === 0 && !hasActiveFilters.value
                ? 'Actualmente no hay horarios con cupos disponibles en esta especialidad.'
                : 'Consulta la disponibilidad, revisa el perfil del especialista y agenda tu cita.';
    }
});

const hasActiveFilters = computed<boolean>(() => {
    if (search.value.trim() !== '') {
        return true;
    }

    if (props.directoryLevel === 'doctors') {
        return (
            (!props.isPatientView && availability.value !== 'all') ||
            shift.value !== 'all' ||
            modality.value !== 'all' ||
            minRating.value !== '0'
        );
    }

    return false;
});

const showFilterBar = computed<boolean>(() => {
    if (isNavigating.value || hasActiveFilters.value) {
        return true;
    }

    switch (props.directoryLevel) {
        case 'centers':
            return props.healthCenters.length > 0;
        case 'branches':
            return props.branches.length > 0;
        case 'specialties':
            return props.specialties.length > 0;
        default:
            return doctors.value.length > 0;
    }
});

const activeDropdownFiltersCount = computed<number>(() => {
    if (props.directoryLevel !== 'doctors') {
        return 0;
    }

    return (
        (!props.isPatientView && availability.value !== 'all' ? 1 : 0) +
        (shift.value !== 'all' ? 1 : 0) +
        (modality.value !== 'all' ? 1 : 0) +
        (Number(minRating.value) > 0 ? 1 : 0)
    );
});

const filterButtonAriaLabel = computed<string>(() =>
    activeDropdownFiltersCount.value > 0
        ? `Filtros (${activeDropdownFiltersCount.value} activos)`
        : 'Filtros',
);

const activeAvailabilityLabel = computed<string>(() => {
    if (availability.value === 'available') {
        return 'Solo disponibles';
    }

    if (availability.value === 'unavailable') {
        return 'Sin cupos';
    }

    return '';
});

const activeShiftLabel = computed<string>(() => {
    if (shift.value === 'all') {
        return '';
    }

    return (
        props.filterOptions.shifts.find(
            (option) => option.value === shift.value,
        )?.label ?? shift.value
    );
});

const activeModalityLabel = computed<string>(() => {
    if (modality.value === 'all') {
        return '';
    }

    const match = props.filterOptions.modalities.find(
        (option) => option.value === modality.value,
    );

    return match ? match.shortLabel || match.label : modality.value;
});

const activeMinRatingLabel = computed<string>(() => {
    const parsed = Number(minRating.value);

    if (Number.isNaN(parsed) || parsed <= 0) {
        return '';
    }

    const formatted = Number.isInteger(parsed)
        ? `${parsed}.0`
        : String(parsed);

    return `${formatted}+ estrellas`;
});

function buildCurrentQuery(page = 1): DirectoryQuery {
    const query: DirectoryQuery = {};

    if (props.filters.health_center_id !== null) {
        query.health_center_id = props.filters.health_center_id;
    }

    if (props.filters.ambulatory_id !== null) {
        query.ambulatory_id = props.filters.ambulatory_id;
    }

    if (props.filters.medical_specialty_id !== null) {
        query.medical_specialty_id = props.filters.medical_specialty_id;
    }

    const trimmedSearch = search.value.trim();

    if (trimmedSearch !== '') {
        query.search = trimmedSearch;
    }

    if (props.directoryLevel === 'doctors') {
        if (!props.isPatientView && availability.value !== 'all') {
            query.availability = availability.value;
        }

        if (shift.value !== 'all') {
            query.shift = shift.value;
        }

        if (modality.value !== 'all') {
            query.modality = modality.value;
        }

        if (Number(minRating.value) > 0) {
            query.min_rating = minRating.value;
        }

        if (perPage.value !== '9') {
            query.per_page = perPage.value;
        }

        if (page > 1) {
            query.page = page;
        }
    }

    return query;
}

function visitDirectory(query: DirectoryQuery, replace = false): void {
    if (searchDebounce) {
        clearTimeout(searchDebounce);
        searchDebounce = null;
    }

    router.get(index().url, query, {
        preserveState: true,
        preserveScroll: props.directoryLevel === 'doctors',
        replace,
        onStart: () => {
            isNavigating.value = true;
        },
        onFinish: () => {
            isNavigating.value = false;
        },
    });
}

function applyFilters(replace = true): void {
    visitDirectory(buildCurrentQuery(1), replace);
}

function resetDropdownFilters(): void {
    skipNextFilterWatch = true;
    availability.value = 'all';
    shift.value = 'all';
    modality.value = 'all';
    minRating.value = '0';
    filterMenuOpen.value = false;
    setTimeout(() => {
        skipNextFilterWatch = false;
    }, 0);

    visitDirectory(buildCurrentQuery(1), true);
}

function clearFilters(): void {
    skipNextFilterWatch = true;
    search.value = '';
    availability.value = 'all';
    shift.value = 'all';
    modality.value = 'all';
    minRating.value = '0';
    perPage.value = '9';
    filterMenuOpen.value = false;
    setTimeout(() => {
        skipNextFilterWatch = false;
    }, 0);

    visitDirectory(buildCurrentQuery(1), true);
}

function navigateToPage(page: number): void {
    visitDirectory(buildCurrentQuery(page), false);
}

function appointmentHref(doctor: DoctorModel): string | undefined {
    if (
        props.selectedHealthCenter === null ||
        props.selectedBranch === null ||
        props.selectedSpecialty === null
    ) {
        return undefined;
    }

    return newAppointmentIndexRoute.url(undefined, {
        query: {
            health_center_id: props.selectedHealthCenter.id,
            ambulatory_id: props.selectedBranch.id,
            medical_specialty_id: props.selectedSpecialty.id,
            doctor_id: doctor.id,
        },
    });
}

function openDoctorProfile(doctor: DoctorModel): void {
    inspectedDoctor.value = doctor;
    profileSheetOpen.value = true;
}

function centerMetaRows(center: DoctorDirectoryCenterOption) {
    const branchesLabel = `${center.branches_count} ${center.branches_count === 1 ? 'sucursal' : 'sucursales'}`;
    const specialtiesLabel = `${center.specialties_count} ${center.specialties_count === 1 ? 'especialidad' : 'especialidades'}`;

    return [
        { icon: 'building' as const, label: `${branchesLabel} · ${specialtiesLabel}` },
        {
            icon: 'phone' as const,
            label: center.phone?.trim() || 'Red de atención activa',
        },
    ];
}

function branchMetaRows(branch: DoctorDirectoryBranchOption) {
    return [
        {
            icon: 'stethoscope' as const,
            label: `${branch.specialties_count} ${branch.specialties_count === 1 ? 'especialidad activa' : 'especialidades activas'}`,
        },
        {
            icon: 'users' as const,
            label: `${branch.doctors_count} ${branch.doctors_count === 1 ? 'médico asignado' : 'médicos asignados'}`,
        },
    ];
}

function specialtyMetaRows(specialty: DoctorDirectorySpecialtyOption) {
    const modalitiesLabel =
        specialty.modalities.length > 0
            ? specialty.modalities.join(' · ')
            : 'Consulta en sede';

    return [
        {
            icon: 'users' as const,
            label: `${specialty.doctors_count} ${specialty.doctors_count === 1 ? 'especialista' : 'especialistas'}`,
        },
        {
            icon: 'video' as const,
            label: modalitiesLabel,
        },
    ];
}

watch(search, () => {
    if (skipNextFilterWatch) {
        return;
    }

    if (searchDebounce) {
        clearTimeout(searchDebounce);
    }

    searchDebounce = setTimeout(() => {
        applyFilters(true);
    }, 350);
});

watch([availability, shift, modality, minRating, perPage], () => {
    if (skipNextFilterWatch || props.directoryLevel !== 'doctors') {
        return;
    }

    applyFilters(true);
});

onMounted(() => {
    if (props.filters.doctor_id !== null && doctors.value.length > 0) {
        const match = doctors.value.find(
            (doctor) => doctor.id === props.filters.doctor_id,
        );

        if (match) {
            openDoctorProfile(match);
        }
    }
});

onBeforeUnmount(() => {
    if (searchDebounce) {
        clearTimeout(searchDebounce);
    }
});
</script>

<template>
    <div class="container-xxl px-3 px-sm-4 py-3 py-xl-4 dir-page">
        <Head title="Directorio Médico" />

        <div class="d-flex flex-column gap-3">
            <div class="d-flex flex-column flex-sm-row align-items-sm-start justify-content-between gap-2">
                <Heading
                    variant="page"
                    title="Directorio Médico"
                    description="Explora centros de salud, sucursales, especialidades y médicos disponibles para tu cita."
                />

                <Link
                    v-if="backHref"
                    :href="backHref"
                    class="btn btn-outline-secondary dir-back-btn clinic-text-sm align-self-start flex-shrink-0"
                >
                    <ChevronLeft :size="16" aria-hidden="true" />
                    <span>{{ backLabel }}</span>
                </Link>
            </div>

            <!-- Breadcrumb interactivo -->
            <nav aria-label="Ruta del directorio" class="dir-breadcrumb clinic-text-sm">
                <Link
                    v-if="showCentersCrumb"
                    :href="centerLevelHref"
                    class="dir-crumb-link"
                    :class="{ 'is-current': directoryLevel === 'centers' }"
                >
                    Centros de salud
                </Link>

                <template v-if="selectedHealthCenter">
                    <ChevronRight
                        v-if="showCentersCrumb"
                        :size="15"
                        class="text-body-secondary flex-shrink-0"
                        aria-hidden="true"
                    />
                    <Link
                        v-if="canGoToBranches && directoryLevel !== 'branches'"
                        :href="branchLevelHref"
                        class="dir-crumb-link"
                    >
                        {{ selectedHealthCenter.name }}
                    </Link>
                    <span
                        v-else
                        :class="
                            directoryLevel === 'branches'
                                ? 'dir-crumb-current fw-semibold'
                                : 'dir-crumb-static'
                        "
                    >
                        {{ selectedHealthCenter.name }}
                    </span>
                </template>

                <template v-if="selectedBranch">
                    <ChevronRight
                        :size="15"
                        class="text-body-secondary flex-shrink-0"
                        aria-hidden="true"
                    />
                    <Link
                        v-if="canGoToSpecialties && directoryLevel !== 'specialties'"
                        :href="specialtyLevelHref"
                        class="dir-crumb-link"
                    >
                        {{ selectedBranch.name }}
                    </Link>
                    <span
                        v-else
                        :class="
                            directoryLevel === 'specialties'
                                ? 'dir-crumb-current fw-semibold'
                                : 'dir-crumb-static'
                        "
                    >
                        {{ selectedBranch.name }}
                    </span>
                </template>

                <template v-if="selectedSpecialty">
                    <ChevronRight
                        :size="15"
                        class="text-body-secondary flex-shrink-0"
                        aria-hidden="true"
                    />
                    <span class="dir-crumb-current fw-semibold">
                        {{ selectedSpecialty.name }}
                    </span>
                </template>
            </nav>

            <!-- Barra de búsqueda y filtros -->
            <section
                v-if="showFilterBar"
                class="dir-filter-bar clinic-glass-surface"
                aria-label="Filtros del directorio médico"
            >
                <div class="dir-filter-row">
                    <div class="dir-search-field">
                        <Search
                            :size="16"
                            class="dir-search-icon"
                            aria-hidden="true"
                        />
                        <input
                            id="doctor-directory-search"
                            v-model="search"
                            type="search"
                            class="form-control dir-search-input clinic-text-sm"
                            :placeholder="searchPlaceholder"
                            :aria-label="searchPlaceholder"
                            @keydown.enter.prevent="applyFilters(false)"
                        />
                    </div>

                    <div class="dir-filter-actions">
                        <DropdownMenu
                            v-if="directoryLevel === 'doctors'"
                            v-model:open="filterMenuOpen"
                        >
                            <DropdownMenuTrigger as-child>
                                <button
                                    id="doctor-directory-filters-btn"
                                    type="button"
                                    class="btn btn-outline-secondary dir-filter-trigger clinic-text-sm"
                                    :class="{
                                        'has-active':
                                            activeDropdownFiltersCount > 0,
                                    }"
                                    :aria-label="filterButtonAriaLabel"
                                    title="Filtrar médicos"
                                >
                                    <Filter :size="16" aria-hidden="true" />
                                    <span>Filtros</span>
                                    <span
                                        v-if="activeDropdownFiltersCount > 0"
                                        class="dir-filter-count clinic-tabular"
                                    >
                                        {{ activeDropdownFiltersCount }}
                                    </span>
                                </button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent
                                align="end"
                                :side-offset="6"
                                class="dir-filter-menu"
                            >
                                <div class="d-flex flex-column gap-3 p-3">
                                    <div
                                        class="d-flex align-items-center justify-content-between gap-2"
                                    >
                                        <span
                                            class="clinic-text-xs fw-semibold text-uppercase text-body-secondary"
                                        >
                                            Filtros
                                        </span>
                                        <button
                                            v-if="
                                                activeDropdownFiltersCount > 0
                                            "
                                            type="button"
                                            class="dir-filter-reset"
                                            @click="resetDropdownFilters"
                                        >
                                            <RotateCcw
                                                :size="12"
                                                aria-hidden="true"
                                            />
                                            <span>Limpiar</span>
                                        </button>
                                    </div>

                                    <div
                                        v-if="!isPatientView"
                                        class="d-flex flex-column gap-1"
                                    >
                                        <label
                                            for="doctor-directory-availability-filter"
                                            class="clinic-text-xs fw-medium text-body"
                                        >
                                            Disponibilidad
                                        </label>
                                        <select
                                            id="doctor-directory-availability-filter"
                                            v-model="availability"
                                            class="form-select form-select-sm clinic-text-sm"
                                            aria-label="Filtrar por disponibilidad"
                                        >
                                            <option value="all">Todas</option>
                                            <option value="available">
                                                Solo disponibles
                                            </option>
                                            <option value="unavailable">
                                                Sin cupos
                                            </option>
                                        </select>
                                    </div>

                                    <div class="d-flex flex-column gap-1">
                                        <label
                                            for="doctor-directory-shift-filter"
                                            class="clinic-text-xs fw-medium text-body"
                                        >
                                            Turno
                                        </label>
                                        <select
                                            id="doctor-directory-shift-filter"
                                            v-model="shift"
                                            class="form-select form-select-sm clinic-text-sm"
                                            aria-label="Filtrar por turno"
                                        >
                                            <option value="all">Todos</option>
                                            <option
                                                v-for="option in filterOptions.shifts"
                                                :key="option.value"
                                                :value="option.value"
                                            >
                                                {{ option.label }}
                                            </option>
                                        </select>
                                    </div>

                                    <div class="d-flex flex-column gap-1">
                                        <label
                                            for="doctor-directory-modality-filter"
                                            class="clinic-text-xs fw-medium text-body"
                                        >
                                            Modalidad
                                        </label>
                                        <select
                                            id="doctor-directory-modality-filter"
                                            v-model="modality"
                                            class="form-select form-select-sm clinic-text-sm"
                                            aria-label="Filtrar por modalidad"
                                        >
                                            <option value="all">Todas</option>
                                            <option
                                                v-for="option in filterOptions.modalities"
                                                :key="option.value"
                                                :value="option.value"
                                            >
                                                {{
                                                    option.shortLabel ||
                                                    option.label
                                                }}
                                            </option>
                                        </select>
                                    </div>

                                    <div class="d-flex flex-column gap-1">
                                        <label
                                            for="doctor-directory-rating-filter"
                                            class="clinic-text-xs fw-medium text-body"
                                        >
                                            Valoración
                                        </label>
                                        <select
                                            id="doctor-directory-rating-filter"
                                            v-model="minRating"
                                            class="form-select form-select-sm clinic-text-sm"
                                            aria-label="Filtrar por valoración mínima"
                                        >
                                            <option value="0">Todas</option>
                                            <option value="4.5">
                                                4.5+ estrellas
                                            </option>
                                            <option value="4">
                                                4.0+ estrellas
                                            </option>
                                            <option value="3.5">
                                                3.5+ estrellas
                                            </option>
                                            <option value="3">
                                                3.0+ estrellas
                                            </option>
                                        </select>
                                    </div>

                                    <div
                                        v-if="activeDropdownFiltersCount > 0"
                                        class="pt-2 border-top border-secondary-subtle d-flex justify-content-end"
                                    >
                                        <button
                                            type="button"
                                            class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1"
                                            @click="resetDropdownFilters"
                                        >
                                            <RotateCcw
                                                :size="13"
                                                aria-hidden="true"
                                            />
                                            <span>Limpiar filtros</span>
                                        </button>
                                    </div>
                                </div>
                            </DropdownMenuContent>
                        </DropdownMenu>

                        <button
                            v-if="hasActiveFilters"
                            type="button"
                            class="btn btn-outline-secondary dir-clear-btn"
                            aria-label="Limpiar filtros"
                            title="Limpiar filtros"
                            @click="clearFilters"
                        >
                            <RotateCcw :size="16" aria-hidden="true" />
                        </button>

                        <button
                            type="button"
                            class="btn btn-primary dir-submit-btn clinic-text-sm"
                            :disabled="isNavigating"
                            @click="applyFilters(false)"
                        >
                            <Search :size="16" aria-hidden="true" />
                            <span>Buscar</span>
                        </button>
                    </div>
                </div>

                <div
                    v-if="
                        directoryLevel === 'doctors' &&
                        activeDropdownFiltersCount > 0
                    "
                    class="d-flex flex-wrap align-items-center gap-2 mt-2"
                    role="region"
                    aria-label="Filtros activos"
                >
                    <button
                        v-if="!isPatientView && activeAvailabilityLabel"
                        type="button"
                        class="dir-active-chip clinic-text-xs"
                        :aria-label="`Quitar filtro de disponibilidad: ${activeAvailabilityLabel}`"
                        @click="availability = 'all'"
                    >
                        <span>Disponibilidad: {{ activeAvailabilityLabel }}</span>
                        <X :size="12" aria-hidden="true" />
                    </button>

                    <button
                        v-if="activeShiftLabel"
                        type="button"
                        class="dir-active-chip clinic-text-xs"
                        :aria-label="`Quitar filtro de turno: ${activeShiftLabel}`"
                        @click="shift = 'all'"
                    >
                        <span>Turno: {{ activeShiftLabel }}</span>
                        <X :size="12" aria-hidden="true" />
                    </button>

                    <button
                        v-if="activeModalityLabel"
                        type="button"
                        class="dir-active-chip clinic-text-xs"
                        :aria-label="`Quitar filtro de modalidad: ${activeModalityLabel}`"
                        @click="modality = 'all'"
                    >
                        <span>Modalidad: {{ activeModalityLabel }}</span>
                        <X :size="12" aria-hidden="true" />
                    </button>

                    <button
                        v-if="activeMinRatingLabel"
                        type="button"
                        class="dir-active-chip clinic-text-xs"
                        :aria-label="`Quitar filtro de valoración: ${activeMinRatingLabel}`"
                        @click="minRating = '0'"
                    >
                        <span>Valoración: {{ activeMinRatingLabel }}</span>
                        <X :size="12" aria-hidden="true" />
                    </button>
                </div>
            </section>

            <!-- Encabezado de nivel -->
            <header class="d-flex flex-column gap-1 mt-1">
                <h2 class="clinic-text-section fw-semibold mb-0 text-body">
                    {{ sectionTitle }}
                </h2>
                <p class="clinic-text-sm text-body-secondary mb-0">
                    {{ sectionSubtitle }}
                </p>
            </header>

            <!-- Skeleton screens estructurales durante navegación -->
            <div
                v-if="isNavigating"
                role="status"
                aria-label="Cargando directorio médico..."
                aria-busy="true"
                class="dir-grid"
            >
                <div
                    v-for="n in 6"
                    :key="n"
                    class="dir-skeleton-card clinic-glass-surface"
                >
                    <div class="dir-skeleton-hero">
                        <div class="dir-skeleton-pill" />
                        <div class="dir-skeleton-circle" />
                    </div>
                    <div class="p-3 d-flex flex-column gap-2">
                        <div class="dir-skeleton-line w-75" />
                        <div class="dir-skeleton-line w-50" />
                        <div class="dir-skeleton-line w-100 mt-2" />
                        <div class="dir-skeleton-line w-75" />
                        <div class="d-flex gap-2 mt-2">
                            <div class="dir-skeleton-btn flex-grow-1" />
                            <div class="dir-skeleton-btn flex-grow-1" />
                        </div>
                    </div>
                </div>
            </div>

            <!-- Nivel 1: Centros de Salud -->
            <template v-else-if="directoryLevel === 'centers'">
                <TransitionGroup
                    v-if="healthCenters.length > 0"
                    tag="div"
                    name="dir-list"
                    class="dir-grid"
                >
                    <DirectoryEntityCard
                        v-for="center in healthCenters"
                        :key="center.id"
                        :title="center.name"
                        :badge-label="center.center_type_label"
                        badge-tone="primary"
                        :description="center.description"
                        :image="center.image"
                        fallback-icon="hospital"
                        :is-available="center.has_available_agenda"
                        :status-label="center.has_available_agenda ? 'Disponible' : 'Activo'"
                        :meta-rows="centerMetaRows(center)"
                        primary-label="Ver Sucursales"
                        :primary-href="directoryHref({ health_center_id: center.id })"
                        :map-url="center.google_maps_url"
                        map-label="Cómo llegar"
                    />
                </TransitionGroup>

                <div v-else class="dir-empty clinic-glass-surface">
                    <Hospital :size="36" class="text-body-secondary mb-2" aria-hidden="true" />
                    <h3 class="clinic-text-title fw-semibold mb-1">
                        {{
                            hasActiveFilters
                                ? 'No encontramos centros con esa búsqueda'
                                : isPatientView
                                  ? 'No existen centros de salud disponibles de momento'
                                  : 'No hay centros de salud activos'
                        }}
                    </h3>
                    <p class="clinic-text-sm text-body-secondary mb-3">
                        {{
                            hasActiveFilters
                                ? 'Prueba con otro término o limpia la búsqueda para ver todos los centros.'
                                : 'Aún no se han publicado centros de salud disponibles en la red.'
                        }}
                    </p>
                    <button
                        v-if="hasActiveFilters"
                        type="button"
                        class="btn btn-outline-secondary dir-empty-btn clinic-text-sm"
                        @click="clearFilters"
                    >
                        <RotateCcw :size="15" aria-hidden="true" />
                        <span>Limpiar búsqueda</span>
                    </button>
                </div>
            </template>

            <!-- Nivel 2: Sucursales -->
            <template v-else-if="directoryLevel === 'branches'">
                <TransitionGroup
                    v-if="branches.length > 0"
                    tag="div"
                    name="dir-list"
                    class="dir-grid"
                >
                    <DirectoryEntityCard
                        v-for="branch in branches"
                        :key="branch.id"
                        :title="branch.name"
                        :badge-label="branch.code ? `Sede ${branch.code}` : (selectedHealthCenter?.name ?? 'Sucursal')"
                        badge-tone="info"
                        :description="branch.description"
                        :image="branch.image"
                        fallback-icon="building"
                        :is-available="branch.has_available_agenda"
                        :status-label="branch.has_available_agenda ? 'Disponible' : 'Sin cupos'"
                        :meta-rows="branchMetaRows(branch)"
                        primary-label="Ver Especialidades"
                        :primary-href="
                            directoryHref({
                                health_center_id: selectedHealthCenter!.id,
                                ambulatory_id: branch.id,
                            })
                        "
                        :map-url="branch.google_maps_url"
                        map-label="Ver Mapa"
                    />
                </TransitionGroup>

                <div v-else class="dir-empty clinic-glass-surface">
                    <Building2 :size="36" class="text-body-secondary mb-2" aria-hidden="true" />
                    <h3 class="clinic-text-title fw-semibold mb-1">
                        {{
                            hasActiveFilters
                                ? 'No encontramos sucursales con esa búsqueda'
                                : isPatientView
                                  ? 'No existen sucursales disponibles de momento'
                                  : 'Este centro aún no tiene sucursales activas'
                        }}
                    </h3>
                    <p class="clinic-text-sm text-body-secondary mb-3">
                        {{
                            hasActiveFilters
                                ? 'Intenta con otro término o limpia el filtro.'
                                : backHref
                                  ? 'Vuelve a los centros de salud para elegir otra sede.'
                                  : 'Vuelve a intentarlo más tarde cuando se habiliten nuevas sucursales.'
                        }}
                    </p>
                    <button
                        v-if="hasActiveFilters"
                        type="button"
                        class="btn btn-outline-secondary dir-empty-btn clinic-text-sm"
                        @click="clearFilters"
                    >
                        <RotateCcw :size="15" aria-hidden="true" />
                        <span>Limpiar búsqueda</span>
                    </button>
                    <Link
                        v-else-if="backHref"
                        :href="backHref"
                        class="btn btn-outline-secondary dir-empty-btn clinic-text-sm"
                    >
                        <ChevronLeft :size="15" aria-hidden="true" />
                        <span>{{ backLabel }}</span>
                    </Link>
                </div>
            </template>

            <!-- Nivel 3: Especialidades -->
            <template v-else-if="directoryLevel === 'specialties'">
                <TransitionGroup
                    v-if="specialties.length > 0"
                    tag="div"
                    name="dir-list"
                    class="dir-grid"
                >
                    <DirectoryEntityCard
                        v-for="specialty in specialties"
                        :key="specialty.id"
                        :title="specialty.name"
                        :badge-label="specialty.parent_name ?? 'Especialidad Médica'"
                        :badge-tone="specialty.parent_name ? 'warning' : 'primary'"
                        :description="specialty.description"
                        :image="specialty.image"
                        fallback-icon="stethoscope"
                        :is-available="specialty.has_available_agenda"
                        :status-label="specialty.has_available_agenda ? 'Disponible' : 'Sin cupos'"
                        :meta-rows="specialtyMetaRows(specialty)"
                        primary-label="Ver Médicos"
                        :primary-href="
                            directoryHref({
                                health_center_id: selectedHealthCenter!.id,
                                ambulatory_id: selectedBranch!.id,
                                medical_specialty_id: specialty.id,
                            })
                        "
                    />
                </TransitionGroup>

                <div v-else class="dir-empty clinic-glass-surface">
                    <Stethoscope :size="36" class="text-body-secondary mb-2" aria-hidden="true" />
                    <h3 class="clinic-text-title fw-semibold mb-1">
                        {{
                            hasActiveFilters
                                ? 'No encontramos especialidades con esa búsqueda'
                                : isPatientView
                                  ? 'No existen especialidades disponibles de momento'
                                  : 'Esta sucursal aún no tiene especialidades activas'
                        }}
                    </h3>
                    <p class="clinic-text-sm text-body-secondary mb-3">
                        {{
                            hasActiveFilters
                                ? 'Intenta con otro término o limpia el filtro.'
                                : backHref
                                  ? 'Vuelve a las sucursales para seleccionar otra sede.'
                                  : 'Vuelve a intentarlo más tarde cuando se habiliten nuevas especialidades.'
                        }}
                    </p>
                    <button
                        v-if="hasActiveFilters"
                        type="button"
                        class="btn btn-outline-secondary dir-empty-btn clinic-text-sm"
                        @click="clearFilters"
                    >
                        <RotateCcw :size="15" aria-hidden="true" />
                        <span>Limpiar búsqueda</span>
                    </button>
                    <Link
                        v-else-if="backHref"
                        :href="backHref"
                        class="btn btn-outline-secondary dir-empty-btn clinic-text-sm"
                    >
                        <ChevronLeft :size="15" aria-hidden="true" />
                        <span>{{ backLabel }}</span>
                    </Link>
                </div>
            </template>

            <!-- Nivel 4: Médicos -->
            <template v-else>
                <TransitionGroup
                    v-if="doctors.length > 0"
                    tag="div"
                    name="dir-list"
                    class="dir-grid"
                >
                    <DoctorDirectoryCard
                        v-for="doctor in doctors"
                        :key="doctor.id"
                        :item="doctor"
                        :specialty-name="selectedSpecialty?.name"
                        :appointment-href="appointmentHref(doctor)"
                        :can-create-appointment="canCreateAppointment"
                        @inspect="openDoctorProfile"
                    />
                </TransitionGroup>

                <div v-else class="dir-empty clinic-glass-surface">
                    <Stethoscope :size="36" class="text-body-secondary mb-2" aria-hidden="true" />
                    <h3 class="clinic-text-title fw-semibold mb-1">
                        {{
                            hasActiveFilters
                                ? 'No encontramos médicos con esos filtros'
                                : isPatientView
                                  ? 'No existen médicos disponibles de momento'
                                  : 'No hay médicos activos en esta especialidad'
                        }}
                    </h3>
                    <p class="clinic-text-sm text-body-secondary mb-3">
                        {{
                            hasActiveFilters
                                ? 'Ajusta o limpia los filtros de búsqueda, turno, modalidad o valoración.'
                                : backHref
                                  ? 'Puedes volver para consultar otra especialidad o sede disponible.'
                                  : 'Vuelve a intentarlo más tarde cuando se habiliten nuevos horarios de atención.'
                        }}
                    </p>
                    <button
                        v-if="hasActiveFilters"
                        type="button"
                        class="btn btn-outline-secondary dir-empty-btn clinic-text-sm"
                        @click="clearFilters"
                    >
                        <RotateCcw :size="15" aria-hidden="true" />
                        <span>Limpiar filtros</span>
                    </button>
                    <Link
                        v-else-if="backHref"
                        :href="backHref"
                        class="btn btn-outline-secondary dir-empty-btn clinic-text-sm"
                    >
                        <ChevronLeft :size="15" aria-hidden="true" />
                        <span>{{ backLabel }}</span>
                    </Link>
                </div>

                <!-- Paginación -->
                <div
                    v-if="items && items.total > 0"
                    class="dir-pagination d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3 pt-3"
                >
                    <p class="clinic-text-sm text-body-secondary clinic-tabular mb-0">
                        Mostrando {{ items.from }} a {{ items.to }} de
                        {{ items.total }}
                        {{ items.total === 1 ? 'médico' : 'médicos' }}.
                    </p>

                    <div class="d-flex flex-wrap align-items-center gap-3">
                        <div class="d-flex align-items-center gap-2">
                            <label
                                for="dir-per-page"
                                class="clinic-text-sm text-body-secondary mb-0"
                            >
                                Por página
                            </label>
                            <select
                                id="dir-per-page"
                                v-model="perPage"
                                class="form-select dir-per-page clinic-text-sm"
                            >
                                <option value="9">9</option>
                                <option value="12">12</option>
                                <option value="24">24</option>
                                <option value="48">48</option>
                            </select>
                        </div>

                        <div class="d-flex align-items-center gap-2">
                            <button
                                type="button"
                                class="btn btn-outline-secondary dir-page-btn clinic-text-sm"
                                :disabled="isNavigating || items.current_page <= 1"
                                @click="navigateToPage(items.current_page - 1)"
                            >
                                Anterior
                            </button>
                            <button
                                type="button"
                                class="btn btn-outline-secondary dir-page-btn clinic-text-sm"
                                :disabled="
                                    isNavigating ||
                                    items.current_page >= items.last_page
                                "
                                @click="navigateToPage(items.current_page + 1)"
                            >
                                Siguiente
                            </button>
                        </div>
                    </div>
                </div>
            </template>
        </div>

        <DoctorProfileSheet
            v-model:open="profileSheetOpen"
            :doctor="inspectedDoctor"
            :selected-health-center="selectedHealthCenter"
            :selected-branch="selectedBranch"
            :selected-specialty="selectedSpecialty"
            :appointment-href="
                inspectedDoctor ? appointmentHref(inspectedDoctor) : undefined
            "
            :can-create-appointment="canCreateAppointment"
        />
    </div>
</template>

<style>
.dir-filter-menu {
    width: min(20rem, calc(100vw - 1.5rem));
    padding: 0;
}

.dir-filter-reset {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    padding: 0.15rem 0.4rem;
    border: 0;
    border-radius: var(--bs-border-radius-sm);
    background: transparent;
    color: var(--bs-primary-text-emphasis);
    font-size: var(--clinic-text-xs);
    font-weight: 600;
    cursor: pointer;
}

.dir-filter-reset:hover {
    background-color: var(--bs-primary-bg-subtle);
}

.dir-filter-reset:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width, 3px) var(--bs-focus-ring-color);
}
</style>

<style scoped>
.dir-page {
    overflow-x: clip;
}

.dir-back-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    min-height: 2.75rem;
    border-radius: var(--bs-border-radius-lg);
    font-weight: 600;
    border-color: var(--bs-border-color);
    color: var(--bs-body-color);
    text-decoration: none;
}

.dir-breadcrumb {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.35rem;
    color: var(--bs-secondary-color);
}

.dir-crumb-link {
    color: var(--bs-secondary-color);
    text-decoration: none;
    transition: color var(--clinic-duration-fast) var(--clinic-ease-out);
}

.dir-crumb-link:hover,
.dir-crumb-link.is-current {
    color: var(--bs-primary-text-emphasis);
    font-weight: 600;
}

.dir-crumb-current {
    color: var(--bs-emphasis-color);
}

.dir-crumb-static {
    color: var(--bs-secondary-color);
}

.dir-filter-bar {
    padding: 0.75rem;
    border-radius: var(--bs-border-radius-xl);
    border: 1px solid var(--clinic-glass-surface-border);
}

.dir-filter-row {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.65rem;
}

.dir-search-field {
    position: relative;
    flex: 1 1 16rem;
    min-width: 0;
}

.dir-search-icon {
    position: absolute;
    top: 50%;
    left: 0.85rem;
    transform: translateY(-50%);
    color: var(--bs-secondary-color);
    pointer-events: none;
    transition:
        color var(--clinic-duration-fast) var(--clinic-ease-out),
        transform var(--clinic-duration-fast) var(--clinic-ease-out);
}

.dir-search-field:focus-within .dir-search-icon {
    color: var(--bs-primary);
    transform: translateY(-50%) scale(1.06);
}

.dir-search-input {
    min-height: 2.75rem;
    padding-inline-start: 2.45rem;
    border-radius: var(--bs-border-radius-lg);
    background-color: var(--clinic-input-bg);
    border-color: var(--clinic-input-border);
}

.dir-filter-trigger {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.45rem;
    min-height: 2.75rem;
    padding-inline: 0.9rem;
    border-radius: var(--bs-border-radius-lg);
    border-color: var(--bs-border-color);
    background-color: var(--clinic-surface, var(--bs-body-bg));
    color: var(--bs-body-color);
    font-weight: 500;
    white-space: nowrap;
    transition:
        background-color var(--clinic-duration-fast, 150ms)
            var(--clinic-ease-out, cubic-bezier(0.16, 1, 0.3, 1)),
        border-color var(--clinic-duration-fast, 150ms)
            var(--clinic-ease-out, cubic-bezier(0.16, 1, 0.3, 1)),
        color var(--clinic-duration-fast, 150ms)
            var(--clinic-ease-out, cubic-bezier(0.16, 1, 0.3, 1)),
        transform 120ms
            var(--clinic-ease-out, cubic-bezier(0.16, 1, 0.3, 1));
}

.dir-filter-trigger:hover,
.dir-filter-trigger.has-active {
    border-color: var(--bs-primary-border-subtle);
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
}

.dir-filter-trigger:focus-visible,
.dir-active-chip:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width, 3px) var(--bs-focus-ring-color);
}

.dir-filter-trigger:active,
.dir-active-chip:active {
    transform: scale(0.98);
}

.dir-filter-count {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 1.2rem;
    height: 1.2rem;
    padding: 0 0.32rem;
    border-radius: var(--bs-border-radius-pill);
    background-color: var(--bs-primary);
    color: var(--clinic-primary-fg, var(--bs-white));
    font-size: 0.7rem;
    font-weight: 700;
    line-height: 1;
}

.dir-active-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    padding: 0.22rem 0.6rem;
    border: 1px solid var(--bs-primary-border-subtle);
    border-radius: var(--bs-border-radius-pill);
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    font-weight: 500;
    cursor: pointer;
    transition:
        background-color var(--clinic-duration-fast, 150ms)
            var(--clinic-ease-out, cubic-bezier(0.16, 1, 0.3, 1)),
        border-color var(--clinic-duration-fast, 150ms)
            var(--clinic-ease-out, cubic-bezier(0.16, 1, 0.3, 1)),
        transform 120ms
            var(--clinic-ease-out, cubic-bezier(0.16, 1, 0.3, 1));
}

.dir-active-chip:hover {
    border-color: var(--bs-primary);
}

.dir-filter-actions {
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.dir-clear-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 2.75rem;
    min-height: 2.75rem;
    padding: 0;
    border-radius: var(--bs-border-radius-lg);
    border-color: var(--bs-border-color);
}

.dir-submit-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.4rem;
    min-height: 2.75rem;
    padding-inline: 1.15rem;
    border-radius: var(--bs-border-radius-lg);
    font-weight: 600;
    color: var(--clinic-primary-fg);
    white-space: nowrap;
}

.dir-grid {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 1.15rem;
}

@media (min-width: 640px) {
    .dir-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (min-width: 992px) {
    .dir-grid {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }
}

@media (min-width: 1200px) {
    .dir-grid {
        grid-template-columns: repeat(4, minmax(0, 1fr));
    }
}

@media (max-width: 639.98px) {
    .dir-filter-actions {
        width: 100%;
    }

    .dir-submit-btn {
        flex: 1 1 auto;
    }
}

.dir-empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    text-align: center;
    padding: 3rem 1.5rem;
    border-radius: var(--bs-border-radius-xl);
    border: 1px dashed var(--bs-border-color);
}

.dir-empty-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    min-height: 2.75rem;
    border-radius: var(--bs-border-radius-lg);
    font-weight: 600;
    text-decoration: none;
}

.dir-pagination {
    border-top: 1px solid var(--bs-border-color-translucent);
}

.dir-per-page {
    width: 5rem;
    min-height: 2.5rem;
    border-radius: var(--bs-border-radius-lg);
    background-color: var(--clinic-input-bg);
}

.dir-page-btn {
    min-height: 2.5rem;
    border-radius: var(--bs-border-radius-lg);
    font-weight: 600;
}

/* Skeleton screens */
.dir-skeleton-card {
    border-radius: var(--bs-border-radius-xl);
    border: 1px solid var(--clinic-glass-surface-border);
    overflow: hidden;
}

.dir-skeleton-hero {
    position: relative;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 1.5rem 1rem 1.15rem;
    background-color: color-mix(
        in srgb,
        var(--bs-secondary-bg) 50%,
        transparent
    );
}

.dir-skeleton-pill {
    position: absolute;
    top: 0.75rem;
    right: 0.75rem;
    width: 4.5rem;
    height: 1.35rem;
    border-radius: 9999px;
    background-color: var(--bs-secondary-bg);
    animation: dir-pulse 1.4s ease-in-out infinite;
}

.dir-skeleton-circle {
    width: 6rem;
    height: 6rem;
    border-radius: 9999px;
    background-color: var(--bs-secondary-bg);
    animation: dir-pulse 1.4s ease-in-out infinite;
}

.dir-skeleton-line {
    height: 0.9rem;
    border-radius: var(--bs-border-radius-sm);
    background-color: var(--bs-secondary-bg);
    animation: dir-pulse 1.4s ease-in-out infinite;
}

.dir-skeleton-btn {
    height: 2.6rem;
    border-radius: var(--bs-border-radius-lg);
    background-color: var(--bs-secondary-bg);
    animation: dir-pulse 1.4s ease-in-out infinite;
}

@keyframes dir-pulse {
    0%,
    100% {
        opacity: 0.55;
    }
    50% {
        opacity: 1;
    }
}

/* Vue TransitionGroup choreography */
.dir-list-enter-active,
.dir-list-leave-active {
    transition:
        opacity 220ms var(--clinic-ease-out),
        transform 220ms var(--clinic-ease-out);
}

.dir-list-enter-from,
.dir-list-leave-to {
    opacity: 0;
    transform: translate3d(0, 8px, 0);
}

.dir-list-move {
    transition: transform 220ms var(--clinic-ease-out);
}

@media (prefers-reduced-motion: reduce) {
    .dir-crumb-link,
    .dir-search-icon,
    .dir-filter-trigger,
    .dir-active-chip,
    .dir-list-enter-active,
    .dir-list-leave-active,
    .dir-list-move {
        transition: none;
    }

    .dir-filter-trigger:active,
    .dir-active-chip:active {
        transform: none;
    }

    .dir-skeleton-pill,
    .dir-skeleton-circle,
    .dir-skeleton-line,
    .dir-skeleton-btn {
        animation: none;
    }
}
</style>
