<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    Building2,
    Calendar,
    CalendarCheck,
    ChevronLeft,
    ChevronRight,
    MapPin,
    RotateCcw,
    Search,
    Stethoscope,
    UserRoundX,
    X,
} from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import AssistanceDoctorCard from '@/components/assistance_directory/AssistanceDoctorCard.vue';
import AssistanceDoctorTurnsSheet from '@/components/assistance_directory/AssistanceDoctorTurnsSheet.vue';
import DirectoryEntityCard from '@/components/doctor_directory/DirectoryEntityCard.vue';
import Heading from '@/components/Heading.vue';
import { dashboard } from '@/routes';
import { index } from '@/routes/assistance-directory';
import { turns as doctorTurnsRoute } from '@/routes/assistance-directory/doctors';
import type {
    AssistanceDirectoryBranch,
    AssistanceDirectoryDoctor,
    AssistanceDirectorySpecialty,
    AssistanceDirectoryTurnsPayload,
} from '@/types/assistance_directory';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: dashboard().url },
            { title: 'Directorio Asistencial', href: index().url },
        ],
    }),
});

type DirectoryLevel = 'no_branch' | 'specialties' | 'doctors';
type DirectoryQuery = Record<string, string | number>;

type Props = {
    directoryLevel: DirectoryLevel;
    branch: AssistanceDirectoryBranch | null;
    canSwitchBranch: boolean;
    availableBranches: AssistanceDirectoryBranch[];
    branchSelectionUrl: string;
    specialties: AssistanceDirectorySpecialty[];
    selectedSpecialty: AssistanceDirectorySpecialty | null;
    items: {
        data: AssistanceDirectoryDoctor[];
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
        from: number | null;
        to: number | null;
    } | null;
    clinicToday: string;
    selectedDate: string;
    filters: {
        ambulatory_id: number | null;
        medical_specialty_id: number | null;
        doctor_id: number | null;
        date: string;
        search: string;
        agenda_status: string;
        per_page: number;
    };
};

const props = defineProps<Props>();

const search = ref(props.filters.search);
const dateInput = ref(props.selectedDate);
const agendaStatus = ref(props.filters.agenda_status || 'all');
const perPage = ref(String(props.filters.per_page || 9));
const selectedBranchId = ref(
    props.branch ? String(props.branch.id) : '',
);
const isNavigating = ref(false);

const sheetOpen = ref(false);
const inspectedDoctor = ref<AssistanceDirectoryDoctor | null>(null);
const turnsPayload = ref<AssistanceDirectoryTurnsPayload | null>(null);
const turnsLoading = ref(false);
const turnsError = ref<string | null>(null);

let searchDebounce: ReturnType<typeof setTimeout> | null = null;
let skipNextFilterWatch = false;
let turnsAbortController: AbortController | null = null;

const doctors = computed<AssistanceDirectoryDoctor[]>(
    () => props.items?.data ?? [],
);

const isToday = computed<boolean>(() => props.selectedDate === props.clinicToday);

const formattedSelectedDate = computed<string>(() => {
    if (!props.selectedDate || !/^\d{4}-\d{2}-\d{2}$/.test(props.selectedDate)) {
        return props.selectedDate;
    }

    const parsed = new Date(`${props.selectedDate}T12:00:00`);

    if (Number.isNaN(parsed.getTime())) {
        return props.selectedDate;
    }

    const label = parsed.toLocaleDateString('es-VE', {
        weekday: 'short',
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });

    return label.charAt(0).toUpperCase() + label.slice(1);
});

const searchPlaceholder = computed<string>(() =>
    props.directoryLevel === 'doctors'
        ? 'Buscar médico, MPPS o paciente citado...'
        : 'Buscar especialidad médica...',
);

const sectionTitle = computed<string>(() => {
    if (props.directoryLevel === 'doctors') {
        return `Médicos de ${props.selectedSpecialty?.name ?? ''}`;
    }

    return `Especialidades en ${props.branch?.name ?? 'tu sucursal'}`;
});

const sectionSubtitle = computed<string>(() => {
    if (props.directoryLevel === 'doctors') {
        return 'Pulsa "Ver turnos del día" para revisar los pacientes citados y los cupos vacíos restantes.';
    }

    return 'Selecciona una especialidad para consultar los médicos asignados y la disponibilidad diaria.';
});

const hasActiveFilters = computed<boolean>(() => {
    if (search.value.trim() !== '') {
        return true;
    }

    if (props.directoryLevel === 'doctors' && agendaStatus.value !== 'all') {
        return true;
    }

    return false;
});

watch(
    () => [props.filters, props.selectedDate, props.branch?.id] as const,
    ([nextFilters, nextDate, nextBranchId]) => {
        skipNextFilterWatch = true;
        search.value = nextFilters.search ?? '';
        dateInput.value = nextDate;
        agendaStatus.value = nextFilters.agenda_status || 'all';
        perPage.value = String(nextFilters.per_page || 9);
        selectedBranchId.value = nextBranchId ? String(nextBranchId) : '';
        setTimeout(() => {
            skipNextFilterWatch = false;
        }, 0);
    },
    { deep: true },
);

function buildQuery(overrides: Partial<DirectoryQuery> = {}, page = 1): DirectoryQuery {
    const query: DirectoryQuery = {};

    if (props.canSwitchBranch && selectedBranchId.value !== '') {
        query.ambulatory_id = Number(selectedBranchId.value);
    }

    if (dateInput.value && dateInput.value !== props.clinicToday) {
        query.date = dateInput.value;
    }

    if (props.directoryLevel === 'doctors' && props.selectedSpecialty) {
        query.medical_specialty_id = props.selectedSpecialty.id;
    }

    const trimmedSearch = search.value.trim();

    if (trimmedSearch !== '') {
        query.search = trimmedSearch;
    }

    if (props.directoryLevel === 'doctors') {
        if (agendaStatus.value !== 'all') {
            query.agenda_status = agendaStatus.value;
        }

        if (perPage.value !== '9') {
            query.per_page = perPage.value;
        }

        if (page > 1) {
            query.page = page;
        }
    }

    Object.entries(overrides).forEach(([key, val]) => {
        if (val === '' || val === null || val === undefined) {
            delete query[key];
        } else {
            query[key] = val;
        }
    });

    return query;
}

function specialtyHref(specialtyId: number): string {
    const query: DirectoryQuery = {
        medical_specialty_id: specialtyId,
    };

    if (props.canSwitchBranch && props.branch) {
        query.ambulatory_id = props.branch.id;
    }

    if (props.selectedDate !== props.clinicToday) {
        query.date = props.selectedDate;
    }

    return index.url(undefined, { query });
}

const backToSpecialtiesHref = computed<string>(() => {
    const query: DirectoryQuery = {};

    if (props.canSwitchBranch && props.branch) {
        query.ambulatory_id = props.branch.id;
    }

    if (props.selectedDate !== props.clinicToday) {
        query.date = props.selectedDate;
    }

    return index.url(undefined, Object.keys(query).length > 0 ? { query } : undefined);
});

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
    visitDirectory(buildQuery({}, 1), replace);
}

function shiftDate(days: number): void {
    const base = new Date(`${dateInput.value || props.clinicToday}T12:00:00`);

    if (Number.isNaN(base.getTime())) {
        return;
    }

    base.setDate(base.getDate() + days);
    const yyyy = base.getFullYear();
    const mm = String(base.getMonth() + 1).padStart(2, '0');
    const dd = String(base.getDate()).padStart(2, '0');
    dateInput.value = `${yyyy}-${mm}-${dd}`;
}

function goToday(): void {
    dateInput.value = props.clinicToday;
}

function clearFilters(): void {
    skipNextFilterWatch = true;
    search.value = '';
    agendaStatus.value = 'all';
    perPage.value = '9';
    setTimeout(() => {
        skipNextFilterWatch = false;
    }, 0);

    visitDirectory(buildQuery({}, 1), true);
}

function onBranchChange(): void {
    const query: DirectoryQuery = {};

    if (selectedBranchId.value !== '') {
        query.ambulatory_id = Number(selectedBranchId.value);
    }

    if (dateInput.value && dateInput.value !== props.clinicToday) {
        query.date = dateInput.value;
    }

    visitDirectory(query, false);
}

function navigateToPage(page: number): void {
    visitDirectory(buildQuery({}, page), false);
}

function specialtyMetaRows(specialty: AssistanceDirectorySpecialty) {
    const doctorsLabel = `${specialty.doctors_count} ${specialty.doctors_count === 1 ? 'médico asignado' : 'médicos asignados'}`;
    const occupancyLabel =
        specialty.total_capacity > 0
            ? `${specialty.booked_count}/${specialty.total_capacity} citados · ${specialty.remaining_count} libres`
            : 'Sin agenda para esta fecha';

    return [
        { icon: 'users' as const, label: doctorsLabel },
        { icon: 'stethoscope' as const, label: occupancyLabel },
    ];
}

function specialtyStatusLabel(specialty: AssistanceDirectorySpecialty): string {
    if (!specialty.has_agenda_on_date) {
        return 'Sin agenda';
    }

    if (specialty.total_capacity > 0 && specialty.remaining_count === 0) {
        return 'Completa';
    }

    return `${specialty.remaining_count} libres`;
}

async function fetchDoctorTurns(doctor: AssistanceDirectoryDoctor): Promise<void> {
    if (turnsAbortController) {
        turnsAbortController.abort();
    }

    turnsAbortController = new AbortController();
    turnsLoading.value = true;
    turnsError.value = null;

    const query: Record<string, string | number> = {
        medical_specialty_id: doctor.specialtyId,
        date: props.selectedDate,
    };

    if (props.canSwitchBranch && props.branch) {
        query.ambulatory_id = props.branch.id;
    }

    const url = doctorTurnsRoute.url(
        { doctor: doctor.id },
        { query },
    );

    try {
        const response = await fetch(url, {
            method: 'GET',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
            signal: turnsAbortController.signal,
        });

        if (!response.ok) {
            if (response.status === 403) {
                throw new Error('No tienes permiso para consultar los turnos de esta sucursal.');
            }

            if (response.status === 404) {
                throw new Error('No se encontró el médico en la sucursal y especialidad seleccionada.');
            }

            throw new Error('Ocurrió un error al consultar los turnos del médico.');
        }

        turnsPayload.value = (await response.json()) as AssistanceDirectoryTurnsPayload;
    } catch (error: unknown) {
        if (error instanceof DOMException && error.name === 'AbortError') {
            return;
        }

        turnsPayload.value = null;
        turnsError.value =
            error instanceof Error
                ? error.message
                : 'No fue posible obtener la lista de turnos.';
    } finally {
        turnsLoading.value = false;
    }
}

function openDoctorTurns(doctor: AssistanceDirectoryDoctor): void {
    inspectedDoctor.value = doctor;
    turnsPayload.value = null;
    sheetOpen.value = true;
    void fetchDoctorTurns(doctor);
}

function refreshTurns(): void {
    if (inspectedDoctor.value) {
        void fetchDoctorTurns(inspectedDoctor.value);
    }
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

watch([dateInput, agendaStatus, perPage], () => {
    if (skipNextFilterWatch) {
        return;
    }

    applyFilters(true);
});

watch(sheetOpen, (open) => {
    if (!open && turnsAbortController) {
        turnsAbortController.abort();
        turnsAbortController = null;
    }
});

onMounted(() => {
    if (props.filters.doctor_id !== null && doctors.value.length > 0) {
        const match = doctors.value.find(
            (doc) => doc.id === props.filters.doctor_id,
        );

        if (match) {
            openDoctorTurns(match);
        }
    }
});

onBeforeUnmount(() => {
    if (searchDebounce) {
        clearTimeout(searchDebounce);
    }

    if (turnsAbortController) {
        turnsAbortController.abort();
    }
});
</script>

<template>
    <div class="container-xxl px-3 px-sm-4 py-3 py-xl-4 asst-dir-page">
        <Head title="Directorio Asistencial" />

        <div class="d-flex flex-column gap-3">
            <!-- Cabecera -->
            <div class="d-flex flex-column flex-md-row align-items-md-start justify-content-between gap-3">
                <div class="min-w-0">
                    <Heading
                        variant="page"
                        title="Directorio Asistencial"
                        description="Consulta las especialidades, médicos, pacientes citados y turnos vacíos de tu sucursal."
                    />

                    <div
                        v-if="branch"
                        class="d-flex flex-wrap align-items-center gap-2 mt-2"
                    >
                        <span class="asst-dir-branch-pill clinic-text-xs">
                            <Building2 :size="13" aria-hidden="true" />
                            <span>{{ branch.health_center_name }}</span>
                            <ChevronRight :size="12" aria-hidden="true" />
                            <strong class="fw-semibold">{{ branch.name }}</strong>
                        </span>

                        <span class="asst-dir-readonly-pill clinic-text-xs">
                            Solo consulta
                        </span>
                    </div>
                </div>

                <div class="d-flex flex-wrap align-items-center gap-2 flex-shrink-0">
                    <div
                        v-if="canSwitchBranch && availableBranches.length > 1"
                        class="asst-dir-branch-select-wrap"
                    >
                        <label
                            for="asst-dir-branch-select"
                            class="visually-hidden"
                        >
                            Seleccionar sucursal
                        </label>
                        <MapPin
                            :size="14"
                            class="asst-dir-select-icon"
                            aria-hidden="true"
                        />
                        <select
                            id="asst-dir-branch-select"
                            v-model="selectedBranchId"
                            class="form-select asst-dir-branch-select clinic-text-sm"
                            @change="onBranchChange"
                        >
                            <option
                                v-for="option in availableBranches"
                                :key="option.id"
                                :value="String(option.id)"
                            >
                                {{ option.name }}
                            </option>
                        </select>
                    </div>

                    <Link
                        v-if="directoryLevel === 'doctors'"
                        :href="backToSpecialtiesHref"
                        class="btn btn-outline-secondary asst-dir-back-btn clinic-text-sm"
                    >
                        <ChevronLeft :size="16" aria-hidden="true" />
                        <span>Volver a especialidades</span>
                    </Link>
                </div>
            </div>

            <!-- Estado sin sucursal activa -->
            <section
                v-if="directoryLevel === 'no_branch'"
                class="asst-dir-empty clinic-glass-surface"
            >
                <Building2
                    :size="40"
                    class="text-body-secondary mb-3"
                    aria-hidden="true"
                />
                <h2 class="clinic-text-section fw-bold mb-2">
                    Sin sucursal activa asignada
                </h2>
                <p class="clinic-text-sm text-body-secondary mb-3 asst-dir-empty-copy">
                    Para consultar las especialidades y turnos médicos necesitas tener una sucursal activa seleccionada.
                </p>
                <a
                    :href="branchSelectionUrl"
                    class="btn btn-primary clinic-text-sm d-inline-flex align-items-center gap-2"
                >
                    <MapPin :size="16" aria-hidden="true" />
                    <span>Seleccionar sucursal</span>
                </a>
            </section>

            <template v-else>
                <!-- Breadcrumb interno -->
                <nav
                    aria-label="Ruta del directorio asistencial"
                    class="asst-dir-breadcrumb clinic-text-sm"
                >
                    <Link
                        v-if="directoryLevel === 'doctors'"
                        :href="backToSpecialtiesHref"
                        class="asst-dir-crumb-link"
                    >
                        Especialidades en {{ branch?.name }}
                    </Link>
                    <span v-else class="asst-dir-crumb-current fw-semibold">
                        Especialidades en {{ branch?.name }}
                    </span>

                    <template v-if="directoryLevel === 'doctors' && selectedSpecialty">
                        <ChevronRight
                            :size="15"
                            class="text-body-secondary flex-shrink-0"
                            aria-hidden="true"
                        />
                        <span class="asst-dir-crumb-current fw-semibold">
                            {{ selectedSpecialty.name }}
                        </span>
                    </template>
                </nav>

                <!-- Barra de filtros y fecha -->
                <section
                    class="asst-dir-filter-bar clinic-glass-surface"
                    aria-label="Filtros del directorio asistencial"
                >
                    <div class="asst-dir-filter-grid">
                        <div class="asst-dir-search-field">
                            <Search
                                :size="16"
                                class="asst-dir-search-icon"
                                aria-hidden="true"
                            />
                            <input
                                id="assistance-directory-search"
                                v-model="search"
                                type="search"
                                class="form-control asst-dir-search-input clinic-text-sm"
                                :placeholder="searchPlaceholder"
                                :aria-label="searchPlaceholder"
                                @keydown.enter.prevent="applyFilters(false)"
                            />
                        </div>

                        <div class="asst-dir-date-group">
                            <button
                                type="button"
                                class="btn btn-outline-secondary asst-dir-date-step"
                                aria-label="Día anterior"
                                title="Día anterior"
                                @click="shiftDate(-1)"
                            >
                                <ChevronLeft :size="16" aria-hidden="true" />
                            </button>

                            <div class="asst-dir-date-input-wrap">
                                <Calendar
                                    :size="15"
                                    class="asst-dir-date-icon"
                                    aria-hidden="true"
                                />
                                <input
                                    id="assistance-directory-date"
                                    v-model="dateInput"
                                    type="date"
                                    class="form-control asst-dir-date-input clinic-text-sm clinic-tabular"
                                    aria-label="Fecha a consultar"
                                />
                            </div>

                            <button
                                type="button"
                                class="btn btn-outline-secondary asst-dir-date-step"
                                aria-label="Día siguiente"
                                title="Día siguiente"
                                @click="shiftDate(1)"
                            >
                                <ChevronRight :size="16" aria-hidden="true" />
                            </button>

                            <button
                                type="button"
                                class="btn asst-dir-today-btn clinic-text-sm"
                                :class="
                                    isToday
                                        ? 'btn-outline-secondary'
                                        : 'btn-primary'
                                "
                                :disabled="isToday"
                                @click="goToday"
                            >
                                <CalendarCheck :size="15" aria-hidden="true" />
                                <span>Hoy</span>
                            </button>
                        </div>

                        <div
                            v-if="directoryLevel === 'doctors'"
                            class="asst-dir-status-wrap"
                        >
                            <label
                                for="assistance-directory-agenda-status"
                                class="visually-hidden"
                            >
                                Estado de agenda
                            </label>
                            <select
                                id="assistance-directory-agenda-status"
                                v-model="agendaStatus"
                                class="form-select asst-dir-status-select clinic-text-sm"
                            >
                                <option value="all">Todos los médicos</option>
                                <option value="with_agenda">Con agenda / citados</option>
                                <option value="with_free_slots">Con cupos libres</option>
                                <option value="full">Agenda llena</option>
                                <option value="no_agenda">Sin agenda</option>
                            </select>
                        </div>

                        <button
                            v-if="hasActiveFilters"
                            type="button"
                            class="btn btn-outline-secondary asst-dir-clear-btn clinic-text-sm"
                            @click="clearFilters"
                        >
                            <X :size="15" aria-hidden="true" />
                            <span>Limpiar</span>
                        </button>
                    </div>
                </section>

                <!-- Encabezado de nivel -->
                <div class="d-flex flex-column flex-sm-row align-items-sm-end justify-content-between gap-2">
                    <div>
                        <h2 class="clinic-text-section fw-bold mb-1">
                            {{ sectionTitle }}
                        </h2>
                        <p class="clinic-text-sm text-body-secondary mb-0">
                            {{ sectionSubtitle }}
                        </p>
                    </div>

                    <span class="asst-dir-date-pill clinic-text-xs clinic-tabular flex-shrink-0">
                        <Calendar :size="13" aria-hidden="true" />
                        <span>{{ formattedSelectedDate }}</span>
                        <span v-if="isToday" class="asst-dir-today-tag">Hoy</span>
                    </span>
                </div>

                <!-- Skeleton durante navegación -->
                <div
                    v-if="isNavigating"
                    class="asst-dir-grid"
                    aria-busy="true"
                    aria-label="Cargando resultados"
                >
                    <div
                        v-for="idx in 6"
                        :key="idx"
                        class="asst-dir-skeleton clinic-glass-surface"
                        aria-hidden="true"
                    >
                        <div class="d-flex justify-content-center mb-3">
                            <span class="clinic-skeleton asst-dir-sk-avatar" />
                        </div>
                        <span class="clinic-skeleton asst-dir-sk-title mb-2" />
                        <span class="clinic-skeleton asst-dir-sk-pill mb-3" />
                        <span class="clinic-skeleton asst-dir-sk-line mb-2" />
                        <span class="clinic-skeleton asst-dir-sk-line mb-3" />
                        <span class="clinic-skeleton asst-dir-sk-btn" />
                    </div>
                </div>

                <!-- Nivel 1: Especialidades -->
                <template v-else-if="directoryLevel === 'specialties'">
                    <div v-if="specialties.length > 0" class="asst-dir-grid">
                        <DirectoryEntityCard
                            v-for="specialty in specialties"
                            :key="specialty.id"
                            :title="specialty.name"
                            :badge-label="specialty.parent_name || 'Especialidad médica'"
                            :badge-tone="specialty.parent_name ? 'info' : 'primary'"
                            :description="specialty.description"
                            :image="specialty.image"
                            fallback-icon="stethoscope"
                            :is-available="specialty.has_agenda_on_date && specialty.remaining_count > 0"
                            :status-label="specialtyStatusLabel(specialty)"
                            :meta-rows="specialtyMetaRows(specialty)"
                            primary-label="Ver médicos"
                            :primary-href="specialtyHref(specialty.id)"
                        />
                    </div>

                    <div
                        v-else
                        class="asst-dir-empty clinic-glass-surface"
                    >
                        <Stethoscope
                            :size="38"
                            class="text-body-secondary mb-3"
                            aria-hidden="true"
                        />
                        <h3 class="clinic-text-title fw-bold mb-2">
                            No se encontraron especialidades
                        </h3>
                        <p class="clinic-text-sm text-body-secondary mb-3 asst-dir-empty-copy">
                            {{
                                hasActiveFilters
                                    ? 'Ninguna especialidad de esta sucursal coincide con tu búsqueda.'
                                    : 'Esta sucursal aún no tiene especialidades médicas activas asociadas.'
                            }}
                        </p>
                        <button
                            v-if="hasActiveFilters"
                            type="button"
                            class="btn btn-outline-secondary clinic-text-sm d-inline-flex align-items-center gap-2"
                            @click="clearFilters"
                        >
                            <RotateCcw :size="15" aria-hidden="true" />
                            <span>Restablecer búsqueda</span>
                        </button>
                    </div>
                </template>

                <!-- Nivel 2: Médicos -->
                <template v-else-if="directoryLevel === 'doctors'">
                    <div v-if="doctors.length > 0" class="asst-dir-grid">
                        <AssistanceDoctorCard
                            v-for="doctor in doctors"
                            :key="doctor.id"
                            :item="doctor"
                            @inspect="openDoctorTurns"
                        />
                    </div>

                    <div
                        v-else
                        class="asst-dir-empty clinic-glass-surface"
                    >
                        <UserRoundX
                            :size="38"
                            class="text-body-secondary mb-3"
                            aria-hidden="true"
                        />
                        <h3 class="clinic-text-title fw-bold mb-2">
                            No se encontraron médicos
                        </h3>
                        <p class="clinic-text-sm text-body-secondary mb-3 asst-dir-empty-copy">
                            {{
                                hasActiveFilters
                                    ? 'Ningún médico coincide con los filtros o búsqueda aplicados.'
                                    : 'No hay médicos activos asignados a esta sucursal y especialidad.'
                            }}
                        </p>
                        <button
                            v-if="hasActiveFilters"
                            type="button"
                            class="btn btn-outline-secondary clinic-text-sm d-inline-flex align-items-center gap-2"
                            @click="clearFilters"
                        >
                            <RotateCcw :size="15" aria-hidden="true" />
                            <span>Limpiar filtros</span>
                        </button>
                    </div>

                    <!-- Paginación -->
                    <nav
                        v-if="items && items.last_page > 1"
                        aria-label="Paginación de médicos"
                        class="asst-dir-pagination clinic-glass-surface"
                    >
                        <span class="clinic-text-sm text-body-secondary clinic-tabular">
                            Mostrando {{ items.from ?? 0 }}–{{ items.to ?? 0 }} de {{ items.total }} médicos
                        </span>

                        <div class="d-flex align-items-center gap-2">
                            <button
                                type="button"
                                class="btn btn-outline-secondary asst-dir-page-btn clinic-text-sm"
                                :disabled="items.current_page <= 1"
                                @click="navigateToPage(items.current_page - 1)"
                            >
                                <ChevronLeft :size="15" aria-hidden="true" />
                                <span>Anterior</span>
                            </button>

                            <span class="clinic-text-sm fw-semibold clinic-tabular px-2">
                                {{ items.current_page }} / {{ items.last_page }}
                            </span>

                            <button
                                type="button"
                                class="btn btn-outline-secondary asst-dir-page-btn clinic-text-sm"
                                :disabled="items.current_page >= items.last_page"
                                @click="navigateToPage(items.current_page + 1)"
                            >
                                <span>Siguiente</span>
                                <ChevronRight :size="15" aria-hidden="true" />
                            </button>
                        </div>
                    </nav>
                </template>
            </template>
        </div>

        <AssistanceDoctorTurnsSheet
            v-model:open="sheetOpen"
            :doctor="inspectedDoctor"
            :payload="turnsPayload"
            :loading="turnsLoading"
            :error="turnsError"
            :selected-date="selectedDate"
            @refresh="refreshTurns"
        />
    </div>
</template>

<style scoped>
.asst-dir-page {
    overflow-x: clip;
}

.asst-dir-branch-pill {
    display: inline-flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.35rem;
    padding: 0.25rem 0.7rem;
    border-radius: 9999px;
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    border: 1px solid var(--bs-primary-border-subtle);
}

.asst-dir-readonly-pill {
    display: inline-flex;
    align-items: center;
    padding: 0.25rem 0.65rem;
    border-radius: 9999px;
    font-weight: 600;
    background-color: var(--bs-secondary-bg);
    color: var(--bs-secondary-color);
    border: 1px solid var(--bs-border-color);
}

.asst-dir-branch-select-wrap {
    position: relative;
    min-width: 12rem;
}

.asst-dir-select-icon {
    position: absolute;
    left: 0.75rem;
    top: 50%;
    transform: translateY(-50%);
    color: var(--bs-primary);
    pointer-events: none;
}

.asst-dir-branch-select {
    min-height: 2.75rem;
    padding-left: 2.15rem;
    border-radius: var(--bs-border-radius-lg);
}

.asst-dir-back-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    min-height: 2.75rem;
    border-radius: var(--bs-border-radius-lg);
}

.asst-dir-breadcrumb {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.35rem;
}

.asst-dir-crumb-link {
    color: var(--bs-primary);
    text-decoration: none;
    font-weight: 500;
}

.asst-dir-crumb-link:hover {
    text-decoration: underline;
}

.asst-dir-crumb-current {
    color: var(--bs-emphasis-color);
}

.asst-dir-filter-bar {
    padding: 0.9rem 1rem;
    border-radius: var(--bs-border-radius-xl);
    border: 1px solid var(--clinic-glass-surface-border);
}

.asst-dir-filter-grid {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.75rem;
}

.asst-dir-search-field {
    position: relative;
    flex: 1 1 16rem;
    min-width: 0;
}

.asst-dir-search-icon {
    position: absolute;
    left: 0.85rem;
    top: 50%;
    transform: translateY(-50%);
    color: var(--bs-secondary-color);
    pointer-events: none;
    transition: color var(--clinic-duration-fast) var(--clinic-ease-smooth);
}

.asst-dir-search-field:focus-within .asst-dir-search-icon {
    color: var(--bs-primary);
}

.asst-dir-search-input {
    min-height: 2.75rem;
    padding-left: 2.4rem;
    border-radius: var(--bs-border-radius-lg);
}

.asst-dir-date-group {
    display: flex;
    flex-wrap: nowrap;
    align-items: center;
    gap: 0.4rem;
}

.asst-dir-date-step {
    min-width: 2.75rem;
    min-height: 2.75rem;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 0;
    border-radius: var(--bs-border-radius-lg);
}

.asst-dir-date-input-wrap {
    position: relative;
}

.asst-dir-date-icon {
    position: absolute;
    left: 0.75rem;
    top: 50%;
    transform: translateY(-50%);
    color: var(--bs-primary);
    pointer-events: none;
}

.asst-dir-date-input {
    min-height: 2.75rem;
    padding-left: 2.2rem;
    border-radius: var(--bs-border-radius-lg);
    min-width: 10.5rem;
}

.asst-dir-today-btn {
    min-height: 2.75rem;
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    border-radius: var(--bs-border-radius-lg);
    white-space: nowrap;
}

.asst-dir-today-btn:disabled {
    opacity: 1;
    background-color: var(--bs-secondary-bg);
    color: var(--bs-secondary-color);
    border-color: var(--bs-border-color);
}

.asst-dir-status-wrap {
    flex: 0 1 13rem;
}

.asst-dir-status-select {
    min-height: 2.75rem;
    border-radius: var(--bs-border-radius-lg);
}

.asst-dir-clear-btn {
    min-height: 2.75rem;
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    border-radius: var(--bs-border-radius-lg);
}

.asst-dir-date-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    padding: 0.32rem 0.75rem;
    border-radius: 9999px;
    background-color: var(--bs-secondary-bg);
    color: var(--bs-body-color);
    border: 1px solid var(--bs-border-color);
}

.asst-dir-today-tag {
    padding: 0.08rem 0.45rem;
    border-radius: 9999px;
    font-weight: 700;
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
}

.asst-dir-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 1.15rem;
}

.asst-dir-skeleton {
    padding: 1.5rem 1.25rem;
    border-radius: var(--bs-border-radius-xl);
    border: 1px solid var(--clinic-glass-surface-border);
}

.asst-dir-sk-avatar {
    display: block;
    width: 5.5rem;
    height: 5.5rem;
    border-radius: 9999px;
}

.asst-dir-sk-title {
    display: block;
    height: 1.2rem;
    width: 70%;
    border-radius: var(--bs-border-radius-sm);
}

.asst-dir-sk-pill {
    display: block;
    height: 1.15rem;
    width: 45%;
    border-radius: 9999px;
}

.asst-dir-sk-line {
    display: block;
    height: 0.9rem;
    width: 85%;
    border-radius: var(--bs-border-radius-sm);
}

.asst-dir-sk-btn {
    display: block;
    height: 2.75rem;
    width: 100%;
    border-radius: var(--bs-border-radius-lg);
}

.asst-dir-empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    text-align: center;
    padding: 3rem 1.5rem;
    border-radius: var(--bs-border-radius-xl);
    border: 1px solid var(--clinic-glass-surface-border);
}

.asst-dir-empty-copy {
    max-width: 30rem;
}

.asst-dir-pagination {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    padding: 0.85rem 1rem;
    border-radius: var(--bs-border-radius-xl);
    border: 1px solid var(--clinic-glass-surface-border);
}

.asst-dir-page-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    min-height: 2.5rem;
    border-radius: var(--bs-border-radius-lg);
}

@media (max-width: 1199.98px) {
    .asst-dir-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 639.98px) {
    .asst-dir-grid {
        grid-template-columns: minmax(0, 1fr);
    }

    .asst-dir-date-group {
        width: 100%;
        flex-wrap: wrap;
    }

    .asst-dir-date-input-wrap {
        flex: 1 1 auto;
    }

    .asst-dir-date-input {
        width: 100%;
        min-width: 0;
    }

    .asst-dir-status-wrap {
        flex: 1 1 100%;
    }
}
</style>
