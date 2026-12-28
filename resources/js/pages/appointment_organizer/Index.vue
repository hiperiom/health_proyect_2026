<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import {
    AlertTriangle,
    ArrowLeft,
    Building2,
    CalendarDays,
    CalendarOff,
    ChevronLeft,
    ChevronRight,
    Layers,
    MoreVertical,
    Plus,
    RotateCcw,
    SlidersHorizontal,
    Stethoscope,
    Trash,
    Users,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import CalendarMonthView from '@/components/appointment_organizer/CalendarMonthView.vue';
import CalendarMultiMonthView from '@/components/appointment_organizer/CalendarMultiMonthView.vue';
import CalendarTimelineView from '@/components/appointment_organizer/CalendarTimelineView.vue';
import NonWorkingDaysSheet from '@/components/appointment_organizer/NonWorkingDaysSheet.vue';
import ScheduleBuilderSheet from '@/components/appointment_organizer/ScheduleBuilderSheet.vue';
import SlotDetailSheet from '@/components/appointment_organizer/SlotDetailSheet.vue';
import Heading from '@/components/Heading.vue';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { getInitials } from '@/composables/useInitials';
import { dashboard } from '@/routes';
import { index as organizerIndexRoute } from '@/routes/appointment-organizer';
import { destroy as destroyScheduleRoute } from '@/routes/appointment-organizer/schedules';
import { update as updateSlotRoute } from '@/routes/appointment-organizer/slots';
import {
    edit as editDoctorRoute,
    index as doctorsIndexRoute,
} from '@/routes/doctors';
import type {
    AppointmentSlotModel,
    CalendarViewMode,
    OrganizerBranchOption,
    OrganizerCalendarPayload,
    OrganizerDoctorOption,
    OrganizerFocusedDoctor,
    OrganizerHealthCenterOption,
    OrganizerOption,
    OrganizerSpecialtyOption,
    ShiftPresetOption,
} from '@/types/appointment_organizer';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: dashboard().url },
            { title: 'Organizador de Citas', href: organizerIndexRoute().url },
        ],
    }),
});

type Props = {
    calendar: OrganizerCalendarPayload;
    filters: {
        view: CalendarViewMode;
        date: string;
        medical_specialty_id?: string;
        doctor_id?: string;
        visibility?: string;
        personal?: boolean;
    };
    focusedDoctor?: OrganizerFocusedDoctor | null;
    availableHealthCenters?: OrganizerHealthCenterOption[];
    availableBranches?: OrganizerBranchOption[];
    availableSpecialties?: OrganizerSpecialtyOption[];
    availableDoctors?: OrganizerDoctorOption[];
    availablePeriods?: OrganizerOption[];
    availableShiftPresets?: ShiftPresetOption[];
    availableVisibilities?: OrganizerOption[];
    availableStatuses?: OrganizerOption[];
    availableNonWorkingTypes?: OrganizerOption[];
};

const props = withDefaults(defineProps<Props>(), {
    focusedDoctor: null,
    availableHealthCenters: () => [],
    availableBranches: () => [],
    availableSpecialties: () => [],
    availableDoctors: () => [],
    availablePeriods: () => [],
    availableShiftPresets: () => [],
    availableVisibilities: () => [],
    availableStatuses: () => [],
    availableNonWorkingTypes: () => [],
});

const MONTH_NAMES = [
    'Enero',
    'Febrero',
    'Marzo',
    'Abril',
    'Mayo',
    'Junio',
    'Julio',
    'Agosto',
    'Septiembre',
    'Octubre',
    'Noviembre',
    'Diciembre',
];

const QUICK_VIEWS: Array<{ value: CalendarViewMode; label: string }> = [
    { value: 'daily', label: 'Día' },
    { value: 'weekly', label: 'Semana' },
    { value: 'monthly', label: 'Mes' },
];

const EXTENDED_VIEWS: Array<{ value: CalendarViewMode; label: string }> = [
    { value: 'biweekly', label: 'Quincena' },
    { value: 'bimonthly', label: 'Bimensual' },
    { value: 'quarterly', label: 'Trimestral' },
    { value: 'semiannual', label: 'Semestral' },
    { value: 'annual', label: 'Anual' },
];

const VISIBILITY_OPTIONS: Array<{ value: string; label: string }> = [
    { value: 'all', label: 'Todos' },
    { value: 'public', label: 'Públicos' },
    { value: 'private', label: 'Privados' },
];

const currentView = ref<CalendarViewMode>(props.filters.view || 'weekly');
const currentDate = ref<string>(
    props.filters.date || new Date().toISOString().slice(0, 10),
);
const specialtyFilter = ref<string>(
    props.filters.medical_specialty_id &&
        props.filters.medical_specialty_id !== ''
        ? String(props.filters.medical_specialty_id)
        : 'all',
);
const doctorFilter = ref<string>(
    props.filters.doctor_id && props.filters.doctor_id !== ''
        ? String(props.filters.doctor_id)
        : 'all',
);
const visibilityFilter = ref<string>(
    props.filters.visibility &&
        ['public', 'private'].includes(props.filters.visibility)
        ? props.filters.visibility
        : 'all',
);

const isNavigating = ref(false);
const filterMenuOpen = ref(false);
const moreMenuOpen = ref(false);
const scheduleBuilderOpen = ref(false);
const nonWorkingSheetOpen = ref(false);
const schedulesDrawerOpen = ref(false);
const slotSheetOpen = ref(false);
const activeSlot = ref<AppointmentSlotModel | null>(null);
const slotCreateDraft = ref<{ date: string; startTime: string } | null>(null);

const isTimelineView = computed(() =>
    ['daily', 'weekly', 'biweekly'].includes(currentView.value),
);

const isMultiMonthView = computed(() =>
    ['bimonthly', 'quarterly', 'semiannual', 'annual'].includes(
        currentView.value,
    ),
);

const activeExtendedViewOption = computed(
    () => EXTENDED_VIEWS.find((v) => v.value === currentView.value) ?? null,
);

const isExtendedView = computed(() => activeExtendedViewOption.value !== null);

const extendedViewModel = computed<string>({
    get: () =>
        activeExtendedViewOption.value ? currentView.value : 'standard',
    set: (val: string) => {
        if (val === 'standard') {
            if (isExtendedView.value) {
                changeView('weekly');
            }

            return;
        }

        changeView(val as CalendarViewMode);
    },
});

const selectedSpecialtyId = computed<number | null>(() =>
    specialtyFilter.value !== 'all' ? Number(specialtyFilter.value) : null,
);

const selectedDoctorId = computed<number | null>(() =>
    doctorFilter.value !== 'all' ? Number(doctorFilter.value) : null,
);

const isPersonalMode = computed<boolean>(() =>
    Boolean(props.filters.personal && props.focusedDoctor),
);

const activeFiltersCount = computed<number>(() => {
    let count = 0;

    if (specialtyFilter.value !== 'all') {
        count += 1;
    }

    if (!isPersonalMode.value && doctorFilter.value !== 'all') {
        count += 1;
    }

    if (visibilityFilter.value !== 'all') {
        count += 1;
    }

    if (isExtendedView.value) {
        count += 1;
    }

    return count;
});

const filterButtonAriaLabel = computed<string>(() =>
    activeFiltersCount.value > 0
        ? `Filtros (${activeFiltersCount.value} activos)`
        : 'Filtros',
);

const canCreatePersonalSchedule = computed<boolean>(
    () =>
        !isPersonalMode.value ||
        Boolean(
            props.focusedDoctor?.isActive &&
                props.focusedDoctor?.hasOperationalFacility,
        ),
);

const visibleSpecialties = computed<OrganizerSpecialtyOption[]>(() => {
    if (
        !isPersonalMode.value ||
        !props.focusedDoctor ||
        props.focusedDoctor.specialtyIds.length === 0
    ) {
        return props.availableSpecialties;
    }

    const specSet = new Set(props.focusedDoctor.specialtyIds);

    return props.availableSpecialties.filter((spec) => specSet.has(spec.id));
});

const defaultSlotBranchId = computed<number | null>(() => {
    if (isPersonalMode.value && props.focusedDoctor?.branches.length === 1) {
        return props.focusedDoctor.branches[0].id;
    }

    if (props.availableBranches.length === 1) {
        return props.availableBranches[0].id;
    }

    return null;
});

function parseIso(iso: string): Date {
    const [y, m, d] = iso.split('-').map(Number);

    return new Date(y, m - 1, d);
}

function toIso(date: Date): string {
    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
}

const currentDateHeading = computed<string>(() => {
    const anchor = parseIso(currentDate.value);
    const start = parseIso(props.calendar.rangeStart);
    const end = parseIso(props.calendar.rangeEnd);

    if (currentView.value === 'daily') {
        return `${anchor.getDate()} de ${MONTH_NAMES[anchor.getMonth()]} ${anchor.getFullYear()}`;
    }

    if (currentView.value === 'monthly') {
        return `${MONTH_NAMES[anchor.getMonth()]} ${anchor.getFullYear()}`;
    }

    if (currentView.value === 'annual') {
        return `Año ${anchor.getFullYear()}`;
    }

    if (start.getMonth() === end.getMonth()) {
        return `${start.getDate()} – ${end.getDate()} ${MONTH_NAMES[start.getMonth()]} ${start.getFullYear()}`;
    }

    return `${start.getDate()} ${MONTH_NAMES[start.getMonth()].slice(0, 3)} – ${end.getDate()} ${MONTH_NAMES[end.getMonth()].slice(0, 3)} ${end.getFullYear()}`;
});

function fetchCalendar(overrides?: {
    view?: CalendarViewMode;
    date?: string;
}): void {
    const nextView = overrides?.view ?? currentView.value;
    const nextDate = overrides?.date ?? currentDate.value;
    currentView.value = nextView;
    currentDate.value = nextDate;

    const query: Record<string, string> = {
        view: nextView,
        date: nextDate,
    };

    if (specialtyFilter.value !== 'all') {
        query.medical_specialty_id = specialtyFilter.value;
    }

    if (isPersonalMode.value && props.focusedDoctor) {
        query.doctor_id = String(props.focusedDoctor.id);
        query.personal = '1';
    } else if (doctorFilter.value !== 'all') {
        query.doctor_id = doctorFilter.value;
    }

    if (visibilityFilter.value !== 'all') {
        query.visibility = visibilityFilter.value;
    }

    router.get(organizerIndexRoute().url, query, {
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

function setVisibilityFilter(value: string): void {
    if (visibilityFilter.value === value) {
        return;
    }

    visibilityFilter.value = value;
    fetchCalendar();
}

function resetFilters(): void {
    specialtyFilter.value = 'all';
    if (!isPersonalMode.value) {
        doctorFilter.value = 'all';
    }
    visibilityFilter.value = 'all';

    const nextView: CalendarViewMode = isExtendedView.value
        ? 'weekly'
        : currentView.value;

    fetchCalendar({ view: nextView });
}

function goBackToDoctors(): void {
    router.get(doctorsIndexRoute().url);
}

function switchToGlobalOrganizer(): void {
    doctorFilter.value = 'all';
    router.get(organizerIndexRoute().url, {
        view: currentView.value,
        date: currentDate.value,
    });
}

function goToEditFocusedDoctor(): void {
    if (!props.focusedDoctor) {
        return;
    }

    router.get(editDoctorRoute({ doctor: props.focusedDoctor.id }).url);
}

function changeView(view: CalendarViewMode): void {
    fetchCalendar({ view });
}

function goToToday(): void {
    fetchCalendar({ date: toIso(new Date()) });
}

function stepPeriod(direction: -1 | 1): void {
    const d = parseIso(currentDate.value);

    switch (currentView.value) {
        case 'daily':
            d.setDate(d.getDate() + direction);
            break;
        case 'weekly':
            d.setDate(d.getDate() + direction * 7);
            break;
        case 'biweekly':
            d.setDate(d.getDate() + direction * 14);
            break;
        case 'monthly':
            d.setMonth(d.getMonth() + direction);
            break;
        case 'bimonthly':
            d.setMonth(d.getMonth() + direction * 2);
            break;
        case 'quarterly':
            d.setMonth(d.getMonth() + direction * 3);
            break;
        case 'semiannual':
            d.setMonth(d.getMonth() + direction * 6);
            break;
        case 'annual':
            d.setFullYear(d.getFullYear() + direction);
            break;
    }

    fetchCalendar({ date: toIso(d) });
}

function openDayInTimeline(dateIso: string): void {
    fetchCalendar({ view: 'daily', date: dateIso });
}

function openSlotDetail(slot: AppointmentSlotModel): void {
    activeSlot.value = slot;
    slotCreateDraft.value = null;
    slotSheetOpen.value = true;
}

function openCreateSlotAt(payload: { date: string; startTime: string }): void {
    activeSlot.value = null;
    slotCreateDraft.value = payload;
    slotSheetOpen.value = true;
}

function handleMoveSlot(payload: {
    slot: AppointmentSlotModel;
    slotDate: string;
    startTime: string;
    endTime: string;
}): void {
    router.patch(
        updateSlotRoute({ slot: payload.slot.id }).url,
        {
            slot_date: payload.slotDate,
            start_time: payload.startTime,
            end_time: payload.endTime,
        },
        {
            preserveScroll: true,
            preserveState: true,
        },
    );
}

function handleMoveSlotToDate(payload: {
    slot: AppointmentSlotModel;
    slotDate: string;
}): void {
    router.patch(
        updateSlotRoute({ slot: payload.slot.id }).url,
        {
            slot_date: payload.slotDate,
            start_time: payload.slot.startTime,
            end_time: payload.slot.endTime,
        },
        {
            preserveScroll: true,
            preserveState: true,
        },
    );
}

function handleResizeSlot(payload: {
    slot: AppointmentSlotModel;
    endTime: string;
}): void {
    router.patch(
        updateSlotRoute({ slot: payload.slot.id }).url,
        {
            slot_date: payload.slot.slotDate,
            start_time: payload.slot.startTime,
            end_time: payload.endTime,
        },
        {
            preserveScroll: true,
            preserveState: true,
        },
    );
}

function handleToggleVisibility(slot: AppointmentSlotModel): void {
    const nextVisibility = slot.visibility === 'public' ? 'private' : 'public';
    router.patch(
        updateSlotRoute({ slot: slot.id }).url,
        { visibility: nextVisibility },
        {
            preserveScroll: true,
            preserveState: true,
        },
    );
}

function deleteSchedule(id: number): void {
    router.delete(destroyScheduleRoute({ schedule: id }).url, {
        preserveScroll: true,
    });
}
</script>

<template>
    <div class="crud-page organizer-page">
        <Head
            :title="
                isPersonalMode && focusedDoctor
                    ? `Agenda de ${focusedDoctor.name}`
                    : 'Organizador de Citas'
            "
        />

        <!-- Cabecera unificada: modo personal -->
        <header
            v-if="isPersonalMode && focusedDoctor"
            class="organizer-personal-header d-flex flex-column gap-3"
        >
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                <button
                    type="button"
                    class="organizer-back-link"
                    @click="goBackToDoctors"
                >
                    <ArrowLeft :size="15" aria-hidden="true" />
                    <span>Doctores</span>
                </button>

                <p class="organizer-stats-inline clinic-tabular mb-0">
                    <span><strong>{{ calendar.stats.totalAttention }}</strong> cupos</span>
                    <span class="organizer-stats-sep" aria-hidden="true">·</span>
                    <span><strong>{{ calendar.stats.publicSlots }}</strong> púb.</span>
                    <span class="organizer-stats-sep" aria-hidden="true">·</span>
                    <span><strong>{{ calendar.stats.privateSlots }}</strong> priv.</span>
                    <span class="organizer-stats-sep" aria-hidden="true">·</span>
                    <span><strong>{{ calendar.stats.breakBlocks }}</strong> desc.</span>
                </p>
            </div>

            <div class="d-flex align-items-center gap-3 organizer-min-w-0">
                <Avatar class="organizer-doctor-avatar flex-shrink-0">
                    <AvatarImage
                        v-if="focusedDoctor.photoUrl"
                        :src="focusedDoctor.photoUrl"
                        :alt="focusedDoctor.name"
                    />
                    <AvatarFallback>
                        {{ getInitials(focusedDoctor.name) }}
                    </AvatarFallback>
                </Avatar>

                <div class="d-flex flex-column gap-1 organizer-min-w-0">
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <h1 class="clinic-text-page fw-semibold text-body mb-0 organizer-heading-title">
                            {{ focusedDoctor.name }}
                        </h1>
                        <span
                            class="badge rounded-pill clinic-text-xs organizer-status-badge"
                            :class="
                                focusedDoctor.isActive
                                    ? 'organizer-status-active'
                                    : 'organizer-status-inactive'
                            "
                        >
                            {{ focusedDoctor.isActive ? 'Activo' : 'Inactivo' }}
                        </span>
                        <span
                            v-if="focusedDoctor.licenseNumber"
                            class="badge rounded-pill clinic-text-xs organizer-license-badge"
                        >
                            {{ focusedDoctor.licenseNumber }}
                        </span>
                    </div>

                    <div class="d-flex flex-wrap align-items-center gap-3 clinic-text-xs text-body-secondary">
                        <span
                            v-if="focusedDoctor.specialtyNames.length > 0"
                            class="d-inline-flex align-items-center gap-1"
                        >
                            <Stethoscope :size="14" aria-hidden="true" />
                            <span>{{ focusedDoctor.specialtyNames.join(' · ') }}</span>
                        </span>
                        <span
                            v-if="focusedDoctor.healthCenters.length > 0"
                            class="d-inline-flex align-items-center gap-1"
                        >
                            <Building2 :size="14" aria-hidden="true" />
                            <span>
                                {{
                                    focusedDoctor.healthCenters
                                        .map((center) => center.name)
                                        .join(', ')
                                }}
                                <template v-if="focusedDoctor.branches.length > 0">
                                    ({{
                                        focusedDoctor.branches
                                            .map((branch) => branch.name)
                                            .join(', ')
                                    }})
                                </template>
                            </span>
                        </span>
                    </div>
                </div>
            </div>

            <Transition name="organizer-fade">
                <div
                    v-if="
                        !focusedDoctor.isActive ||
                        !focusedDoctor.hasOperationalFacility
                    "
                    role="alert"
                    class="alert alert-warning organizer-warning-alert d-flex flex-column flex-md-row align-items-start align-items-md-center justify-content-between gap-2 mb-0"
                >
                    <div class="d-flex align-items-center gap-2 clinic-text-sm">
                        <AlertTriangle :size="17" class="flex-shrink-0" aria-hidden="true" />
                        <span>
                            <template v-if="!focusedDoctor.isActive">
                                Este médico se encuentra inactivo y no puede recibir nuevas agendas hasta ser reactivado.
                            </template>
                            <template v-else>
                                Este médico aún no tiene un centro de salud y sucursal activos asignados; configúralos antes de crear nuevas agendas.
                            </template>
                        </span>
                    </div>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        class="flex-shrink-0"
                        @click="goToEditFocusedDoctor"
                    >
                        Configurar médico
                    </Button>
                </div>
            </Transition>
        </header>

        <!-- Cabecera compacta: modo general -->
        <header
            v-else
            class="d-flex flex-column flex-lg-row align-items-start align-items-lg-end justify-content-between gap-3"
        >
            <Heading
                variant="page"
                title="Organizador de Citas"
                description="Planifica agendas por especialidad, mueve o redimensiona bloques y controla cupos públicos y privados."
            />

            <p class="organizer-stats-inline clinic-tabular mb-0 flex-shrink-0">
                <span><strong>{{ calendar.stats.totalAttention }}</strong> cupos</span>
                <span class="organizer-stats-sep" aria-hidden="true">·</span>
                <span><strong>{{ calendar.stats.publicSlots }}</strong> púb.</span>
                <span class="organizer-stats-sep" aria-hidden="true">·</span>
                <span><strong>{{ calendar.stats.privateSlots }}</strong> priv.</span>
                <span class="organizer-stats-sep" aria-hidden="true">·</span>
                <span><strong>{{ calendar.stats.breakBlocks }}</strong> desc.</span>
            </p>
        </header>

        <!-- Barra simplificada de controles esenciales -->
        <div class="card clinic-glass-surface organizer-toolbar-card">
            <div class="card-body organizer-toolbar-body">
                <!-- Izquierda: Navegación temporal -->
                <div class="d-flex flex-wrap align-items-center gap-2 organizer-toolbar-nav">
                    <button
                        type="button"
                        class="organizer-btn organizer-btn-outline"
                        @click="goToToday"
                    >
                        Hoy
                    </button>

                    <div class="d-inline-flex align-items-center gap-1" role="group" aria-label="Navegar período">
                        <button
                            type="button"
                            class="organizer-icon-btn"
                            aria-label="Período anterior"
                            title="Período anterior"
                            @click="stepPeriod(-1)"
                        >
                            <ChevronLeft :size="16" aria-hidden="true" />
                        </button>
                        <button
                            type="button"
                            class="organizer-icon-btn"
                            aria-label="Siguiente período"
                            title="Siguiente período"
                            @click="stepPeriod(1)"
                        >
                            <ChevronRight :size="16" aria-hidden="true" />
                        </button>
                    </div>

                    <h2 class="organizer-date-heading clinic-tabular mb-0">
                        {{ currentDateHeading }}
                    </h2>
                </div>

                <!-- Centro: 3 vistas clave (+ indicador si hay período extendido activo) -->
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <div
                        class="organizer-segmented"
                        role="group"
                        aria-label="Vista del calendario"
                    >
                        <button
                            v-for="v in QUICK_VIEWS"
                            :key="v.value"
                            type="button"
                            class="organizer-segment-btn"
                            :class="{ 'is-active': currentView === v.value }"
                            :aria-pressed="currentView === v.value"
                            @click="changeView(v.value)"
                        >
                            {{ v.label }}
                        </button>
                    </div>

                    <span
                        v-if="activeExtendedViewOption"
                        class="organizer-extended-pill clinic-text-xs"
                    >
                        {{ activeExtendedViewOption.label }}
                    </span>
                </div>

                <!-- Derecha: Solo controles esenciales (Filtros, + Nueva Agenda, ⋮) -->
                <div class="d-flex flex-wrap align-items-center gap-2 organizer-toolbar-actions">
                    <DropdownMenu v-model:open="filterMenuOpen">
                        <DropdownMenuTrigger as-child>
                            <button
                                id="organizer-filters-btn"
                                type="button"
                                class="organizer-btn organizer-btn-outline organizer-filter-trigger"
                                :class="{ 'has-active': activeFiltersCount > 0 }"
                                :aria-label="filterButtonAriaLabel"
                                title="Filtros y período extendido"
                            >
                                <SlidersHorizontal :size="15" aria-hidden="true" />
                                <span>Filtros</span>
                                <span
                                    v-if="activeFiltersCount > 0"
                                    class="organizer-filter-count clinic-tabular"
                                >
                                    {{ activeFiltersCount }}
                                </span>
                            </button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent
                            align="end"
                            :side-offset="6"
                            class="organizer-filter-menu"
                        >
                            <div class="d-flex flex-column gap-3 p-3">
                                <div class="d-flex align-items-center justify-content-between gap-2">
                                    <span class="clinic-text-xs fw-semibold text-uppercase text-body-secondary">
                                        Filtros y período
                                    </span>
                                    <button
                                        v-if="activeFiltersCount > 0"
                                        type="button"
                                        class="organizer-filter-reset"
                                        @click="resetFilters"
                                    >
                                        <RotateCcw :size="12" aria-hidden="true" />
                                        <span>Limpiar</span>
                                    </button>
                                </div>

                                <div class="d-flex flex-column gap-1">
                                    <label
                                        for="organizer-specialty-filter"
                                        class="clinic-text-xs fw-medium text-body"
                                    >
                                        Especialidad
                                    </label>
                                    <select
                                        id="organizer-specialty-filter"
                                        v-model="specialtyFilter"
                                        class="form-select form-select-sm organizer-filter-select"
                                        aria-label="Filtrar por especialidad"
                                        @change="() => fetchCalendar()"
                                    >
                                        <option value="all">
                                            Todas las especialidades
                                        </option>
                                        <option
                                            v-for="spec in visibleSpecialties"
                                            :key="spec.id"
                                            :value="String(spec.id)"
                                        >
                                            {{ spec.name }}
                                        </option>
                                    </select>
                                </div>

                                <div
                                    v-if="!isPersonalMode"
                                    class="d-flex flex-column gap-1"
                                >
                                    <label
                                        for="organizer-doctor-filter"
                                        class="clinic-text-xs fw-medium text-body"
                                    >
                                        Doctor
                                    </label>
                                    <select
                                        id="organizer-doctor-filter"
                                        v-model="doctorFilter"
                                        class="form-select form-select-sm organizer-filter-select"
                                        aria-label="Filtrar por doctor"
                                        @change="() => fetchCalendar()"
                                    >
                                        <option value="all">
                                            Todos los doctores
                                        </option>
                                        <option
                                            v-for="doc in availableDoctors"
                                            :key="doc.id"
                                            :value="String(doc.id)"
                                        >
                                            {{ doc.name }}
                                        </option>
                                    </select>
                                </div>

                                <div class="d-flex flex-column gap-1">
                                    <span class="clinic-text-xs fw-medium text-body">
                                        Visibilidad
                                    </span>
                                    <div
                                        class="organizer-segmented-grid"
                                        role="group"
                                        aria-label="Filtrar por visibilidad"
                                    >
                                        <button
                                            v-for="opt in VISIBILITY_OPTIONS"
                                            :key="opt.value"
                                            type="button"
                                            class="organizer-segment-btn"
                                            :class="{
                                                'is-active': visibilityFilter === opt.value,
                                            }"
                                            :aria-pressed="visibilityFilter === opt.value"
                                            @click="setVisibilityFilter(opt.value)"
                                        >
                                            {{ opt.label }}
                                        </button>
                                    </div>
                                </div>

                                <div class="d-flex flex-column gap-1">
                                    <label
                                        for="organizer-extended-view"
                                        class="clinic-text-xs fw-medium text-body"
                                    >
                                        Período extendido
                                    </label>
                                    <select
                                        id="organizer-extended-view"
                                        v-model="extendedViewModel"
                                        class="form-select form-select-sm organizer-filter-select"
                                        aria-label="Período extendido"
                                    >
                                        <option value="standard">
                                            Vista rápida (Día / Semana / Mes)
                                        </option>
                                        <option
                                            v-for="v in EXTENDED_VIEWS"
                                            :key="v.value"
                                            :value="v.value"
                                        >
                                            {{ v.label }}
                                        </option>
                                    </select>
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

                    <button
                        type="button"
                        class="organizer-btn organizer-btn-primary"
                        :disabled="!canCreatePersonalSchedule"
                        :title="
                            canCreatePersonalSchedule
                                ? 'Crear nueva agenda médica'
                                : 'Asigna centro, sucursal y estado activo al médico para habilitar nuevas agendas'
                        "
                        @click="scheduleBuilderOpen = true"
                    >
                        <Plus :size="16" aria-hidden="true" />
                        <span>Nueva Agenda</span>
                    </button>

                    <DropdownMenu v-model:open="moreMenuOpen">
                        <DropdownMenuTrigger as-child>
                            <button
                                id="organizer-more-btn"
                                type="button"
                                class="organizer-icon-btn"
                                aria-label="Más opciones"
                                title="Más opciones"
                            >
                                <MoreVertical :size="16" aria-hidden="true" />
                            </button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent
                            align="end"
                            :side-offset="6"
                            class="organizer-more-menu"
                        >
                            <DropdownMenuItem
                                class="organizer-menu-item"
                                @select="schedulesDrawerOpen = true"
                            >
                                <Layers :size="15" aria-hidden="true" />
                                <span>Agendas generadas</span>
                                <span class="badge rounded-pill organizer-menu-badge clinic-tabular ms-auto">
                                    {{ calendar.schedules.length }}
                                </span>
                            </DropdownMenuItem>
                            <DropdownMenuItem
                                class="organizer-menu-item"
                                @select="nonWorkingSheetOpen = true"
                            >
                                <CalendarOff :size="15" aria-hidden="true" />
                                <span>Días no laborables</span>
                                <span class="badge rounded-pill organizer-menu-badge clinic-tabular ms-auto">
                                    {{ calendar.nonWorkingDays.length }}
                                </span>
                            </DropdownMenuItem>
                            <template v-if="isPersonalMode">
                                <DropdownMenuSeparator />
                                <DropdownMenuItem
                                    class="organizer-menu-item"
                                    @select="switchToGlobalOrganizer"
                                >
                                    <Users :size="15" aria-hidden="true" />
                                    <span>Ver organizador general</span>
                                </DropdownMenuItem>
                            </template>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </div>
            </div>

            <!-- Indicador sutil de recarga -->
            <div
                v-if="isNavigating"
                class="organizer-loading-bar"
                role="progressbar"
                aria-label="Actualizando calendario"
                aria-busy="true"
            />
        </div>

        <!-- Aviso de estado vacío no bloqueante -->
        <Transition name="organizer-fade">
            <div
                v-if="!isNavigating && calendar.slots.length === 0"
                role="status"
                class="organizer-empty-banner d-flex flex-wrap align-items-center justify-content-between gap-2"
            >
                <div class="d-flex align-items-center gap-2 clinic-text-sm text-body-secondary">
                    <CalendarDays :size="16" aria-hidden="true" />
                    <span>Sin bloques programados en este período.</span>
                </div>
                <button
                    v-if="canCreatePersonalSchedule"
                    type="button"
                    class="organizer-inline-action"
                    @click="scheduleBuilderOpen = true"
                >
                    <Plus :size="14" aria-hidden="true" />
                    <span>Nueva Agenda</span>
                </button>
            </div>
        </Transition>

        <!-- Vista activa del calendario -->
        <div
            class="organizer-calendar-stage"
            :class="{ 'is-loading': isNavigating }"
            :aria-busy="isNavigating"
        >
            <CalendarTimelineView
                v-if="isTimelineView"
                :range-start="calendar.rangeStart"
                :range-end="calendar.rangeEnd"
                :slots="calendar.slots"
                :non-working-days="calendar.nonWorkingDays"
                :selected-specialty-id="selectedSpecialtyId"
                :selected-doctor-id="selectedDoctorId"
                @select-slot="openSlotDetail"
                @create-slot-at="openCreateSlotAt"
                @move-slot="handleMoveSlot"
                @resize-slot="handleResizeSlot"
                @toggle-visibility="handleToggleVisibility"
            />

            <CalendarMonthView
                v-else-if="currentView === 'monthly'"
                :anchor-date="currentDate"
                :slots="calendar.slots"
                :non-working-days="calendar.nonWorkingDays"
                :selected-specialty-id="selectedSpecialtyId"
                :selected-doctor-id="selectedDoctorId"
                @select-slot="openSlotDetail"
                @open-day="openDayInTimeline"
                @move-slot-to-date="handleMoveSlotToDate"
            />

            <CalendarMultiMonthView
                v-else-if="isMultiMonthView"
                :range-start="calendar.rangeStart"
                :range-end="calendar.rangeEnd"
                :daily-summary="calendar.dailySummary"
                :non-working-days="calendar.nonWorkingDays"
                :selected-specialty-id="selectedSpecialtyId"
                :selected-doctor-id="selectedDoctorId"
                @open-day="openDayInTimeline"
            />
        </div>

        <!-- Leyenda compacta al pie del calendario -->
        <footer
            class="organizer-footer-legend d-flex flex-wrap align-items-center justify-content-between gap-2 clinic-text-xs text-body-secondary"
        >
            <div class="d-flex flex-wrap align-items-center gap-3">
                <span class="d-inline-flex align-items-center gap-2">
                    <span class="organizer-legend-dot is-public" aria-hidden="true" />
                    <span>Cupo Público</span>
                </span>
                <span class="d-inline-flex align-items-center gap-2">
                    <span class="organizer-legend-dot is-private" aria-hidden="true" />
                    <span>Cupo Privado</span>
                </span>
                <span class="d-inline-flex align-items-center gap-2">
                    <span class="organizer-legend-dot is-break" aria-hidden="true" />
                    <span>Descanso</span>
                </span>
                <span class="d-inline-flex align-items-center gap-2">
                    <span class="organizer-legend-dot is-nonworking" aria-hidden="true" />
                    <span>Día no laborable</span>
                </span>
            </div>

            <p v-if="isTimelineView" class="d-none d-sm-block mb-0">
                Arrastra bloques para mover · Borde inferior para redimensionar
                (30 min) · Clic en celda vacía para agregar.
            </p>
        </footer>

        <!-- Sheet: Nueva Agenda -->
        <ScheduleBuilderSheet
            v-model:open="scheduleBuilderOpen"
            :default-date="currentDate"
            :available-health-centers="availableHealthCenters"
            :available-branches="availableBranches"
            :available-specialties="availableSpecialties"
            :available-doctors="availableDoctors"
            :available-periods="availablePeriods"
            :available-shift-presets="availableShiftPresets"
            :locked-doctor-id="
                isPersonalMode && focusedDoctor ? focusedDoctor.id : null
            "
            @success="scheduleBuilderOpen = false"
        />

        <!-- Sheet: Crear / Editar Bloque Individual -->
        <SlotDetailSheet
            v-model:open="slotSheetOpen"
            :slot="activeSlot"
            :create-draft="slotCreateDraft"
            :available-specialties="visibleSpecialties"
            :available-doctors="availableDoctors"
            :available-statuses="availableStatuses"
            :default-doctor-id="
                isPersonalMode && focusedDoctor ? focusedDoctor.id : null
            "
            :locked-doctor-id="
                isPersonalMode && focusedDoctor ? focusedDoctor.id : null
            "
            :default-ambulatory-id="defaultSlotBranchId"
            @success="slotSheetOpen = false"
        />

        <!-- Sheet: Días No Laborables (Solo consulta) -->
        <NonWorkingDaysSheet
            v-model:open="nonWorkingSheetOpen"
            :non-working-days="calendar.nonWorkingDays"
            :available-types="availableNonWorkingTypes"
            :selected-specialty-id="selectedSpecialtyId"
            :selected-doctor-id="selectedDoctorId"
        />

        <!-- Sheet: Agendas Generadas -->
        <Sheet v-model:open="schedulesDrawerOpen">
            <SheetContent class="organizer-sheet-lg overflow-y-auto">
                <SheetHeader>
                    <SheetTitle>Agendas Generadas</SheetTitle>
                    <SheetDescription>
                        Historial de agendas configuradas y total de bloques
                        activos por especialidad.
                    </SheetDescription>
                </SheetHeader>

                <div class="d-flex flex-column gap-3 px-4 pt-3 pb-4">
                    <div
                        v-if="calendar.schedules.length === 0"
                        class="organizer-sheet-empty text-center p-4"
                    >
                        <Layers :size="20" class="text-body-secondary mb-2" aria-hidden="true" />
                        <p class="clinic-text-sm fw-medium text-body mb-1">
                            Sin agendas registradas
                        </p>
                        <p class="clinic-text-xs text-body-secondary mb-0">
                            Usa el botón «Nueva Agenda» para generar
                            disponibilidad automáticamente.
                        </p>
                    </div>

                    <div
                        v-for="sched in calendar.schedules"
                        :key="sched.id"
                        class="organizer-schedule-item d-flex align-items-start justify-content-between gap-3 p-3"
                    >
                        <div class="organizer-min-w-0 d-flex flex-column gap-1">
                            <p class="clinic-text-sm fw-semibold text-body mb-0 text-truncate">
                                {{ sched.name }}
                            </p>
                            <p
                                v-if="sched.healthCenterName || sched.ambulatoryName"
                                class="clinic-text-xs text-body-secondary mb-0"
                            >
                                <template v-if="sched.healthCenterName">
                                    {{ sched.healthCenterName }}
                                </template>
                                <template v-if="sched.ambulatoryName">
                                    <template v-if="sched.healthCenterName">
                                        ·
                                    </template>
                                    {{ sched.ambulatoryName }}
                                </template>
                            </p>
                            <p class="clinic-text-xs text-body-secondary mb-0">
                                {{ sched.medicalSpecialtyName }}
                                <template v-if="sched.doctorName">
                                    · {{ sched.doctorName }}
                                </template>
                                <template v-if="sched.consultingRoom">
                                    · {{ sched.consultingRoom }}
                                </template>
                            </p>
                            <p class="clinic-text-xs text-body-secondary clinic-tabular mb-0">
                                {{ sched.periodTypeLabel }} ({{ sched.startDate }}
                                → {{ sched.endDate }}) · {{ sched.startTime }}–{{
                                    sched.endTime
                                }}
                            </p>
                            <div class="d-flex flex-wrap align-items-center gap-1 pt-1 clinic-tabular">
                                <span class="badge rounded-pill organizer-pill-primary clinic-text-xs">
                                    {{ sched.patientsPerHour }} pac/h
                                </span>
                                <span
                                    class="badge rounded-pill clinic-text-xs"
                                    :class="
                                        sched.visibility === 'public'
                                            ? 'organizer-status-active'
                                            : 'organizer-pill-warning'
                                    "
                                >
                                    {{ sched.visibilityLabel }}
                                </span>
                                <span class="badge rounded-pill organizer-pill-neutral clinic-text-xs">
                                    {{ sched.attentionSlotsCount }} cupos ·
                                    {{ sched.breakSlotsCount }} descansos
                                </span>
                            </div>
                        </div>

                        <button
                            type="button"
                            class="organizer-delete-btn flex-shrink-0"
                            :aria-label="`Eliminar agenda ${sched.name}`"
                            title="Eliminar agenda"
                            @click="deleteSchedule(sched.id)"
                        >
                            <Trash :size="16" aria-hidden="true" />
                        </button>
                    </div>
                </div>
            </SheetContent>
        </Sheet>
    </div>
</template>

<style>
.organizer-sheet-lg {
    max-width: 34rem;
}

.organizer-filter-menu {
    width: min(20.5rem, calc(100vw - 1.5rem));
    padding: 0;
}

.organizer-more-menu {
    min-width: 15.5rem;
}
</style>

<style scoped>
.organizer-page {
    gap: 1rem;
}

.organizer-min-w-0 {
    min-width: 0;
}

.organizer-personal-header {
    padding-bottom: 0.25rem;
}

.organizer-back-link {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    padding: 0.25rem 0.55rem;
    margin-left: -0.55rem;
    border: 0;
    border-radius: var(--bs-border-radius);
    background-color: transparent;
    color: var(--bs-secondary-color);
    font-size: var(--clinic-text-sm);
    font-weight: 500;
    cursor: pointer;
    transition:
        background-color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out);
}

.organizer-back-link:hover {
    background-color: var(--bs-tertiary-bg);
    color: var(--bs-body-color);
}

.organizer-back-link:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width, 3px) var(--bs-focus-ring-color);
}

.organizer-back-link:active {
    transform: scale(0.985);
}

.organizer-doctor-avatar {
    width: 2.75rem;
    height: 2.75rem;
}

.organizer-heading-title {
    letter-spacing: -0.02em;
    line-height: 1.2;
}

.organizer-stats-inline {
    display: inline-flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.45rem;
    color: var(--bs-secondary-color);
    font-size: var(--clinic-text-xs);
}

.organizer-stats-inline strong {
    color: var(--bs-body-color);
    font-weight: 600;
}

.organizer-stats-sep {
    opacity: 0.55;
}

.organizer-status-badge {
    font-weight: 600;
}

.organizer-status-active {
    background-color: var(--bs-success-bg-subtle);
    color: var(--bs-success-text-emphasis);
    border: 1px solid var(--bs-success-border-subtle);
}

.organizer-status-inactive {
    background-color: var(--bs-secondary-bg);
    color: var(--bs-secondary-color);
    border: 1px solid var(--bs-border-color);
}

.organizer-license-badge {
    background-color: var(--bs-tertiary-bg);
    color: var(--bs-secondary-color);
    border: 1px solid var(--bs-border-color);
    font-weight: 500;
}

.organizer-warning-alert {
    border-color: var(--bs-warning-border-subtle);
    background-color: var(--bs-warning-bg-subtle);
    color: var(--bs-warning-text-emphasis);
}

.organizer-toolbar-card {
    border: 1px solid var(--bs-border-color);
    border-radius: var(--bs-border-radius-xl, 0.75rem);
    overflow: hidden;
}

.organizer-toolbar-body {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
    padding: 0.75rem 1rem;
}

@media (min-width: 1200px) {
    .organizer-toolbar-body {
        flex-direction: row;
        align-items: center;
        justify-content: space-between;
    }
}

.organizer-toolbar-nav {
    min-width: 0;
}

.organizer-toolbar-actions {
    flex-shrink: 0;
}

.organizer-date-heading {
    font-size: var(--clinic-text-title);
    font-weight: 600;
    color: var(--bs-body-color);
    letter-spacing: -0.015em;
    min-width: 10.5rem;
}

.organizer-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.4rem;
    min-height: 2.375rem;
    padding: 0 0.85rem;
    border-radius: var(--bs-border-radius);
    font-size: var(--clinic-text-sm);
    font-weight: 500;
    white-space: nowrap;
    cursor: pointer;
    transition:
        background-color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        border-color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        box-shadow var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        transform 120ms var(--clinic-ease-out, ease-out);
}

.organizer-btn:focus-visible,
.organizer-icon-btn:focus-visible,
.organizer-segment-btn:focus-visible,
.organizer-filter-reset:focus-visible,
.organizer-inline-action:focus-visible,
.organizer-delete-btn:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width, 3px) var(--bs-focus-ring-color);
}

.organizer-btn:active,
.organizer-icon-btn:active,
.organizer-segment-btn:active,
.organizer-inline-action:active,
.organizer-delete-btn:active {
    transform: scale(0.985);
}

.organizer-btn-outline {
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-input-bg, var(--bs-body-bg));
    color: var(--bs-body-color);
}

.organizer-btn-outline:hover {
    background-color: var(--bs-tertiary-bg);
    border-color: var(--bs-primary-border-subtle);
}

.organizer-btn-primary {
    border: 1px solid var(--bs-primary);
    background-color: var(--bs-primary);
    color: var(--clinic-primary-fg, var(--bs-white));
    font-weight: 600;
}

.organizer-btn-primary:hover:not(:disabled) {
    background-color: color-mix(in srgb, var(--bs-primary) 90%, var(--bs-body-color));
    border-color: color-mix(in srgb, var(--bs-primary) 90%, var(--bs-body-color));
}

.organizer-btn-primary:disabled {
    cursor: not-allowed;
    background-color: var(--bs-secondary-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-secondary-color);
}

.organizer-icon-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2.375rem;
    height: 2.375rem;
    padding: 0;
    border-radius: var(--bs-border-radius);
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-input-bg, var(--bs-body-bg));
    color: var(--bs-body-color);
    cursor: pointer;
    flex-shrink: 0;
    transition:
        background-color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        border-color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        box-shadow var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        transform 120ms var(--clinic-ease-out, ease-out);
}

.organizer-icon-btn:hover {
    background-color: var(--bs-tertiary-bg);
    border-color: var(--bs-primary-border-subtle);
}

.organizer-segmented {
    display: inline-flex;
    align-items: center;
    gap: 0.2rem;
    padding: 0.2rem;
    border-radius: var(--bs-border-radius);
    border: 1px solid var(--bs-border-color);
    background-color: var(--bs-tertiary-bg);
}

.organizer-segmented-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 0.2rem;
    padding: 0.2rem;
    border-radius: var(--bs-border-radius);
    border: 1px solid var(--bs-border-color);
    background-color: var(--bs-tertiary-bg);
}

.organizer-segment-btn {
    min-height: 1.95rem;
    padding: 0.25rem 0.7rem;
    border: 1px solid transparent;
    border-radius: calc(var(--bs-border-radius) - 0.15rem);
    background-color: transparent;
    color: var(--bs-secondary-color);
    font-size: var(--clinic-text-xs);
    font-weight: 500;
    white-space: nowrap;
    cursor: pointer;
    transition:
        background-color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        border-color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out);
}

.organizer-segment-btn:hover {
    color: var(--bs-body-color);
}

.organizer-segment-btn.is-active {
    background-color: var(--clinic-surface, var(--bs-body-bg));
    border-color: var(--bs-primary-border-subtle);
    color: var(--bs-primary-text-emphasis);
    font-weight: 600;
}

.organizer-extended-pill {
    display: inline-flex;
    align-items: center;
    padding: 0.25rem 0.65rem;
    border-radius: 9999px;
    border: 1px solid var(--bs-primary-border-subtle);
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    font-weight: 600;
}

.organizer-filter-trigger.has-active {
    background-color: var(--bs-primary-bg-subtle);
    border-color: var(--bs-primary-border-subtle);
    color: var(--bs-primary-text-emphasis);
    font-weight: 600;
}

.organizer-filter-count {
    min-width: 1.2rem;
    height: 1.2rem;
    padding: 0 0.3rem;
    border-radius: 9999px;
    background-color: var(--bs-primary);
    color: var(--clinic-primary-fg, var(--bs-white));
    font-size: 0.7rem;
    font-weight: 700;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    line-height: 1;
}

.organizer-filter-reset {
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

.organizer-filter-reset:hover {
    background-color: var(--bs-primary-bg-subtle);
}

.organizer-filter-select {
    background-color: var(--clinic-input-bg, var(--bs-body-bg));
    color: var(--bs-body-color);
    border-color: var(--bs-border-color);
}

.organizer-menu-item {
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.organizer-menu-badge {
    background-color: var(--bs-tertiary-bg);
    color: var(--bs-secondary-color);
    border: 1px solid var(--bs-border-color);
    font-size: 0.7rem;
    font-weight: 600;
}

.organizer-loading-bar {
    height: 2px;
    width: 100%;
    background: linear-gradient(
        90deg,
        transparent,
        var(--bs-primary),
        transparent
    );
    background-size: 200% 100%;
    animation: organizer-progress 1.1s ease-in-out infinite;
}

@keyframes organizer-progress {
    from {
        background-position: 200% 0;
    }

    to {
        background-position: -200% 0;
    }
}

.organizer-empty-banner {
    padding: 0.65rem 0.9rem;
    border-radius: var(--bs-border-radius-lg);
    border: 1px dashed var(--bs-border-color);
    background-color: var(--bs-tertiary-bg);
}

.organizer-inline-action {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    padding: 0.25rem 0.65rem;
    border: 1px solid var(--bs-primary-border-subtle);
    border-radius: 9999px;
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    font-size: var(--clinic-text-xs);
    font-weight: 600;
    cursor: pointer;
    transition:
        background-color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        transform 120ms var(--clinic-ease-out, ease-out);
}

.organizer-inline-action:hover {
    background-color: rgba(var(--bs-primary-rgb), 0.18);
}

.organizer-calendar-stage {
    transition: opacity 180ms var(--clinic-ease-smooth, ease);
}

.organizer-calendar-stage.is-loading {
    opacity: 0.65;
}

.organizer-footer-legend {
    padding: 0.15rem 0.25rem 0.5rem;
}

.organizer-legend-dot {
    width: 0.625rem;
    height: 0.625rem;
    border-radius: 0.2rem;
    display: inline-block;
    flex-shrink: 0;
}

.organizer-legend-dot.is-public {
    background-color: var(--bs-primary);
}

.organizer-legend-dot.is-private {
    background-color: var(--bs-warning);
}

.organizer-legend-dot.is-break {
    background-color: var(--bs-secondary-color);
}

.organizer-legend-dot.is-nonworking {
    background-color: var(--bs-danger);
}

.organizer-sheet-empty {
    border: 1px dashed var(--bs-border-color);
    border-radius: var(--bs-border-radius-lg);
    background-color: var(--bs-tertiary-bg);
}

.organizer-schedule-item {
    border: 1px solid var(--bs-border-color);
    border-radius: var(--bs-border-radius-lg);
    background-color: var(--clinic-surface, var(--bs-body-bg));
}

.organizer-pill-primary {
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    border: 1px solid var(--bs-primary-border-subtle);
}

.organizer-pill-warning {
    background-color: var(--bs-warning-bg-subtle);
    color: var(--bs-warning-text-emphasis);
    border: 1px solid var(--bs-warning-border-subtle);
}

.organizer-pill-neutral {
    background-color: var(--bs-tertiary-bg);
    color: var(--bs-secondary-color);
    border: 1px solid var(--bs-border-color);
}

.organizer-delete-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2.25rem;
    height: 2.25rem;
    padding: 0;
    border: 0;
    border-radius: var(--bs-border-radius);
    background-color: transparent;
    color: var(--bs-danger);
    cursor: pointer;
    transition:
        background-color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        transform 120ms var(--clinic-ease-out, ease-out);
}

.organizer-delete-btn:hover {
    background-color: rgba(var(--bs-danger-rgb), 0.12);
}

.organizer-fade-enter-active,
.organizer-fade-leave-active {
    transition:
        opacity 180ms var(--clinic-ease-out, ease-out),
        transform 180ms var(--clinic-ease-out, ease-out);
}

.organizer-fade-enter-from,
.organizer-fade-leave-to {
    opacity: 0;
    transform: translate3d(0, -4px, 0);
}

@media (max-width: 639.98px) {
    .organizer-btn,
    .organizer-icon-btn {
        min-height: 2.75rem;
    }

    .organizer-icon-btn {
        min-width: 2.75rem;
    }

    .organizer-segment-btn {
        min-height: 2.5rem;
    }
}

@media (prefers-reduced-motion: reduce) {
    .organizer-back-link,
    .organizer-btn,
    .organizer-icon-btn,
    .organizer-segment-btn,
    .organizer-filter-reset,
    .organizer-inline-action,
    .organizer-calendar-stage,
    .organizer-delete-btn,
    .organizer-fade-enter-active,
    .organizer-fade-leave-active {
        transition: none;
    }

    .organizer-back-link:active,
    .organizer-btn:active,
    .organizer-icon-btn:active,
    .organizer-segment-btn:active,
    .organizer-inline-action:active,
    .organizer-delete-btn:active {
        transform: none;
    }

    .organizer-loading-bar {
        animation: none;
        background: var(--bs-primary);
        opacity: 0.6;
    }
}
</style>
