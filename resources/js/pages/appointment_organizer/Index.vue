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
    Coffee,
    Globe,
    Layers,
    Lock,
    Plus,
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
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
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
    { value: 'biweekly', label: 'Quincena' },
    { value: 'monthly', label: 'Mes' },
];

const EXTENDED_VIEWS: Array<{ value: CalendarViewMode; label: string }> = [
    { value: 'bimonthly', label: 'Bimensual' },
    { value: 'quarterly', label: 'Trimestral' },
    { value: 'semiannual', label: 'Semestral' },
    { value: 'annual', label: 'Anual' },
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

const extendedViewModel = computed<string>({
    get: () =>
        EXTENDED_VIEWS.some((v) => v.value === currentView.value)
            ? currentView.value
            : 'more',
    set: (val: string) => {
        if (val !== 'more') {
            changeView(val as CalendarViewMode);
        }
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

    router.get(editDoctorRoute(props.focusedDoctor.id).url);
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
        updateSlotRoute(payload.slot.id).url,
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
        updateSlotRoute(payload.slot.id).url,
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
        updateSlotRoute(payload.slot.id).url,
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
        updateSlotRoute(slot.id).url,
        { visibility: nextVisibility },
        {
            preserveScroll: true,
            preserveState: true,
        },
    );
}

function deleteSchedule(id: number): void {
    router.delete(destroyScheduleRoute(id).url, {
        preserveScroll: true,
    });
}
</script>

<template>
    <div class="crud-page">
        <Head
            :title="
                isPersonalMode && focusedDoctor
                    ? `Agenda de ${focusedDoctor.name}`
                    : 'Organizador de Citas'
            "
        />

        <!-- Cabecera + KPIs compactos -->
        <div
            class="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between"
        >
            <Heading
                variant="page"
                :title="
                    isPersonalMode && focusedDoctor
                        ? `Organizador Personal · ${focusedDoctor.name}`
                        : 'Organizador de Citas'
                "
                :description="
                    isPersonalMode && focusedDoctor
                        ? 'Gestiona la agenda personal, horarios y descansos asignados a este médico, y consulta los días no laborables vigentes.'
                        : 'Planifica agendas por especialidad, mueve o redimensiona bloques y descansos en tiempo real y controla cupos públicos y privados.'
                "
            />

            <div class="flex flex-wrap items-center gap-2 text-xs tabular-nums">
                <span
                    class="inline-flex items-center gap-1.5 rounded-full border border-border bg-card px-3 py-1 font-medium text-foreground"
                >
                    <CalendarDays class="size-3.5 text-primary" />
                    {{ calendar.stats.totalAttention }} cupos
                </span>
                <span
                    class="inline-flex items-center gap-1.5 rounded-full bg-primary/10 px-3 py-1 font-medium text-primary"
                >
                    <Globe class="size-3.5" />
                    {{ calendar.stats.publicSlots }} públicos
                </span>
                <span
                    class="inline-flex items-center gap-1.5 rounded-full bg-amber-500/15 px-3 py-1 font-medium text-amber-800 dark:text-amber-300"
                >
                    <Lock class="size-3.5" />
                    {{ calendar.stats.privateSlots }} privados
                </span>
                <span
                    class="inline-flex items-center gap-1.5 rounded-full bg-muted px-3 py-1 font-medium text-muted-foreground"
                >
                    <Coffee class="size-3.5" />
                    {{ calendar.stats.breakBlocks }} descansos
                </span>
            </div>
        </div>

        <!-- Contexto personal del médico -->
        <div
            v-if="isPersonalMode && focusedDoctor"
            class="card clinic-glass-surface personal-doctor-banner border"
        >
            <div class="card-body d-flex flex-column gap-3 p-3">
                <div
                    class="d-flex flex-column flex-md-row align-items-start align-items-md-center justify-content-between gap-3"
                >
                    <div class="d-flex align-items-start gap-3">
                        <Avatar style="width: 3rem; height: 3rem">
                            <AvatarImage
                                v-if="focusedDoctor.photoUrl"
                                :src="focusedDoctor.photoUrl"
                                :alt="focusedDoctor.name"
                            />
                            <AvatarFallback>
                                {{ getInitials(focusedDoctor.name) }}
                            </AvatarFallback>
                        </Avatar>

                        <div class="d-flex flex-column gap-1">
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <h3 class="clinic-text-title fw-semibold mb-0">
                                    {{ focusedDoctor.name }}
                                </h3>
                                <span
                                    v-if="focusedDoctor.licenseNumber"
                                    class="badge rounded-pill border text-body-secondary clinic-text-xs"
                                >
                                    {{ focusedDoctor.licenseNumber }}
                                </span>
                                <span
                                    class="badge rounded-pill clinic-text-xs"
                                    :class="
                                        focusedDoctor.isActive
                                            ? 'text-bg-success'
                                            : 'text-bg-secondary'
                                    "
                                >
                                    {{
                                        focusedDoctor.isActive
                                            ? 'Activo'
                                            : 'Inactivo'
                                    }}
                                </span>
                            </div>

                            <div
                                class="d-flex flex-wrap align-items-center gap-3 clinic-text-xs text-body-secondary"
                            >
                                <span
                                    v-if="focusedDoctor.specialtyNames.length > 0"
                                    class="d-inline-flex align-items-center gap-1"
                                >
                                    <Stethoscope
                                        style="width: 0.9rem; height: 0.9rem"
                                    />
                                    {{ focusedDoctor.specialtyNames.join(' · ') }}
                                </span>
                                <span
                                    v-if="focusedDoctor.healthCenters.length > 0"
                                    class="d-inline-flex align-items-center gap-1"
                                >
                                    <Building2
                                        style="width: 0.9rem; height: 0.9rem"
                                    />
                                    {{
                                        focusedDoctor.healthCenters
                                            .map((center) => center.name)
                                            .join(', ')
                                    }}
                                    <template
                                        v-if="focusedDoctor.branches.length > 0"
                                    >
                                        ({{
                                            focusedDoctor.branches
                                                .map((branch) => branch.name)
                                                .join(', ')
                                        }})
                                    </template>
                                </span>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            @click="goBackToDoctors"
                        >
                            <ArrowLeft style="width: 1rem; height: 1rem" />
                            Volver a Doctores
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            @click="switchToGlobalOrganizer"
                        >
                            <Users style="width: 1rem; height: 1rem" />
                            Ver organizador general
                        </Button>
                    </div>
                </div>

                <div
                    v-if="
                        !focusedDoctor.isActive ||
                        !focusedDoctor.hasOperationalFacility
                    "
                    role="alert"
                    class="alert alert-warning d-flex flex-column flex-md-row align-items-start align-items-md-center justify-content-between gap-2 mb-0"
                >
                    <div class="d-flex align-items-center gap-2 clinic-text-sm">
                        <AlertTriangle style="width: 1.1rem; height: 1.1rem" />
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
                        @click="goToEditFocusedDoctor"
                    >
                        Configurar médico
                    </Button>
                </div>
            </div>
        </div>

        <!-- Barra de controles del calendario (inspirada en referencia visual) -->
        <div
            class="flex flex-col gap-3 rounded-xl border border-border bg-card p-3 shadow-xs xl:flex-row xl:items-center xl:justify-between"
        >
            <!-- Navegación temporal -->
            <div class="flex flex-wrap items-center gap-2">
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    class="bg-background"
                    @click="goToToday"
                >
                    Hoy
                </Button>
                <div class="flex items-center gap-1">
                    <Button
                        type="button"
                        variant="outline"
                        size="icon"
                        class="size-8 bg-background"
                        aria-label="Período anterior"
                        @click="stepPeriod(-1)"
                    >
                        <ChevronLeft class="size-4" />
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="icon"
                        class="size-8 bg-background"
                        aria-label="Siguiente período"
                        @click="stepPeriod(1)"
                    >
                        <ChevronRight class="size-4" />
                    </Button>
                </div>
                <h2
                    class="min-w-[170px] text-base font-bold tracking-tight text-foreground tabular-nums"
                >
                    {{ currentDateHeading }}
                </h2>
            </div>

            <!-- Selector de vistas (8 períodos) -->
            <div class="flex flex-wrap items-center gap-2">
                <div
                    class="inline-flex overflow-hidden rounded-lg border border-border bg-muted/40 p-0.5"
                >
                    <button
                        v-for="v in QUICK_VIEWS"
                        :key="v.value"
                        type="button"
                        class="rounded-md px-3 py-1.5 text-xs font-medium transition-colors"
                        :class="
                            currentView === v.value
                                ? 'bg-primary text-primary-foreground shadow-xs'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                        @click="changeView(v.value)"
                    >
                        {{ v.label }}
                    </button>
                </div>

                <Select v-model="extendedViewModel">
                    <SelectTrigger
                        class="h-8 w-36 bg-background text-xs"
                        aria-label="Períodos extendidos"
                    >
                        <SelectValue placeholder="Más períodos" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="more">Más períodos...</SelectItem>
                        <SelectItem
                            v-for="v in EXTENDED_VIEWS"
                            :key="v.value"
                            :value="v.value"
                        >
                            {{ v.label }}
                        </SelectItem>
                    </SelectContent>
                </Select>
            </div>

            <!-- Filtros y acciones -->
            <div class="flex flex-wrap items-center gap-2">
                <Select
                    v-model="specialtyFilter"
                    @update:model-value="() => fetchCalendar()"
                >
                    <SelectTrigger
                        class="h-8 w-40 bg-background text-xs"
                        aria-label="Filtrar por especialidad"
                    >
                        <SelectValue placeholder="Especialidad" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">
                            Todas las especialidades
                        </SelectItem>
                        <SelectItem
                            v-for="spec in visibleSpecialties"
                            :key="spec.id"
                            :value="String(spec.id)"
                        >
                            {{ spec.name }}
                        </SelectItem>
                    </SelectContent>
                </Select>

                <Select
                    v-if="!isPersonalMode"
                    v-model="doctorFilter"
                    @update:model-value="() => fetchCalendar()"
                >
                    <SelectTrigger
                        class="h-8 w-40 bg-background text-xs"
                        aria-label="Filtrar por doctor"
                    >
                        <SelectValue placeholder="Doctor" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">Todos los doctores</SelectItem>
                        <SelectItem
                            v-for="doc in availableDoctors"
                            :key="doc.id"
                            :value="String(doc.id)"
                        >
                            {{ doc.name }}
                        </SelectItem>
                    </SelectContent>
                </Select>

                <Select
                    v-model="visibilityFilter"
                    @update:model-value="() => fetchCalendar()"
                >
                    <SelectTrigger
                        class="h-8 w-32 bg-background text-xs"
                        aria-label="Filtrar por visibilidad"
                    >
                        <SelectValue placeholder="Visibilidad" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">Todos los cupos</SelectItem>
                        <SelectItem value="public">Solo Públicos</SelectItem>
                        <SelectItem value="private">Solo Privados</SelectItem>
                    </SelectContent>
                </Select>

                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    class="h-8 bg-background text-xs"
                    @click="schedulesDrawerOpen = true"
                >
                    <Layers class="size-3.5" />
                    Agendas ({{ calendar.schedules.length }})
                </Button>

                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    class="h-8 bg-background text-xs"
                    @click="nonWorkingSheetOpen = true"
                >
                    <CalendarOff class="size-3.5" />
                    No laborables ({{ calendar.nonWorkingDays.length }})
                </Button>

                <Button
                    type="button"
                    size="sm"
                    class="h-8"
                    :disabled="!canCreatePersonalSchedule"
                    :title="
                        canCreatePersonalSchedule
                            ? 'Crear nueva agenda médica'
                            : 'Asigna centro, sucursal y estado activo al médico para habilitar nuevas agendas'
                    "
                    @click="scheduleBuilderOpen = true"
                >
                    <Plus class="size-4" />
                    Nueva Agenda
                </Button>
            </div>
        </div>

        <!-- Leyenda interactiva rápida -->
        <div
            class="flex flex-wrap items-center justify-between gap-2 px-1 text-xs text-muted-foreground"
        >
            <div class="flex flex-wrap items-center gap-4">
                <span class="flex items-center gap-1.5">
                    <span class="size-2.5 rounded-sm bg-primary" />
                    Cupo Público
                </span>
                <span class="flex items-center gap-1.5">
                    <span class="size-2.5 rounded-sm bg-amber-500" />
                    Cupo Privado
                </span>
                <span class="flex items-center gap-1.5">
                    <span
                        class="size-2.5 rounded-sm bg-muted-foreground/60"
                    />
                    Descanso
                </span>
                <span class="flex items-center gap-1.5">
                    <span class="size-2.5 rounded-sm bg-destructive/60" />
                    Día no laborable
                </span>
            </div>
            <p v-if="isTimelineView" class="hidden sm:block">
                Arrastra bloques para moverlos · Arrastra el borde inferior para
                redimensionar (30 min) · Clic en una celda vacía para agregar.
            </p>
        </div>

        <!-- Vista activa del calendario -->
        <div :class="{ 'opacity-60 transition-opacity': isNavigating }">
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
            <SheetContent class="overflow-y-auto sm:max-w-lg">
                <SheetHeader>
                    <SheetTitle>Agendas Generadas</SheetTitle>
                    <SheetDescription>
                        Historial de agendas configuradas y total de bloques
                        activos por especialidad.
                    </SheetDescription>
                </SheetHeader>
                <div class="space-y-3 px-4 pt-4 pb-6">
                    <div
                        v-if="calendar.schedules.length === 0"
                        class="rounded-lg border border-dashed border-border p-6 text-center text-xs text-muted-foreground"
                    >
                        Aún no has creado ninguna agenda. Usa el botón «Nueva
                        Agenda» para generar disponibilidad automáticamente.
                    </div>
                    <div
                        v-for="sched in calendar.schedules"
                        :key="sched.id"
                        class="flex items-start justify-between gap-3 rounded-lg border border-border bg-card p-3.5"
                    >
                        <div class="min-w-0 space-y-1">
                            <p
                                class="truncate text-sm font-semibold text-foreground"
                            >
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
                            <p class="text-xs text-muted-foreground">
                                {{ sched.medicalSpecialtyName }}
                                <template v-if="sched.doctorName">
                                    · {{ sched.doctorName }}
                                </template>
                                <template v-if="sched.consultingRoom">
                                    · {{ sched.consultingRoom }}
                                </template>
                            </p>
                            <p
                                class="text-xs text-muted-foreground tabular-nums"
                            >
                                {{ sched.periodTypeLabel }} ({{ sched.startDate }}
                                → {{ sched.endDate }}) · {{ sched.startTime }}–{{
                                    sched.endTime
                                }}
                            </p>
                            <div
                                class="flex flex-wrap items-center gap-1.5 pt-1 text-[11px] font-medium tabular-nums"
                            >
                                <span
                                    class="rounded-full bg-primary/10 px-2 py-0.5 text-primary"
                                >
                                    {{ sched.patientsPerHour }} pac/h
                                </span>
                                <span
                                    class="rounded-full px-2 py-0.5"
                                    :class="
                                        sched.visibility === 'public'
                                            ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-400'
                                            : 'bg-amber-500/15 text-amber-800 dark:text-amber-300'
                                    "
                                >
                                    {{ sched.visibilityLabel }}
                                </span>
                                <span
                                    class="rounded-full bg-muted px-2 py-0.5 text-muted-foreground"
                                >
                                    {{ sched.attentionSlotsCount }} cupos ·
                                    {{ sched.breakSlotsCount }} descansos
                                </span>
                            </div>
                        </div>
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            class="size-8 shrink-0 text-destructive hover:text-destructive"
                            :aria-label="`Eliminar agenda ${sched.name}`"
                            @click="deleteSchedule(sched.id)"
                        >
                            <Trash class="size-4" />
                        </Button>
                    </div>
                </div>
            </SheetContent>
        </Sheet>
    </div>
</template>

<style scoped>
.personal-doctor-banner {
    border-color: var(--bs-border-color);
}
</style>
