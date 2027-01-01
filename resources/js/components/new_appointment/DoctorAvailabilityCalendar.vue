<script setup lang="ts">
import {
    Building2,
    CalendarCheck2,
    CalendarDays,
    ChevronLeft,
    ChevronRight,
    Users,
} from '@lucide/vue';
import { computed } from 'vue';
import type {
    DoctorAvailabilityResponse,
    DoctorAvailableSlot,
    DoctorDayAvailabilitySummary,
} from '@/types/new_appointment';

const props = withDefaults(
    defineProps<{
        availability: DoctorAvailabilityResponse | null;
        loading: boolean;
        activeMonth: string;
        selectedDate: string;
        selectedSlot: DoctorAvailableSlot | null;
        today: string;
        mode?: 'booking' | 'reschedule';
        modalityLabel?: string | null;
        branchOpeningTimeLabel?: string | null;
    }>(),
    {
        mode: 'booking',
        modalityLabel: null,
        branchOpeningTimeLabel: null,
    },
);

const emit = defineEmits<{
    'change-month': [month: string];
    'select-date': [date: string];
}>();

const WEEKDAYS = ['Lu', 'Ma', 'Mi', 'Ju', 'Vi', 'Sá', 'Do'];

interface CalendarCell {
    key: string;
    date: string | null;
    dayNumber: number | null;
    availableSpots: number;
    maxPatients: number;
    isAvailable: boolean;
    isSelected: boolean;
    isToday: boolean;
}

const currentMonthParts = computed(() => {
    const match = /^(\d{4})-(\d{2})$/.exec(props.activeMonth);

    if (!match) {
        const now = new Date();

        return { year: now.getFullYear(), monthIndex: now.getMonth() };
    }

    return {
        year: Number(match[1]),
        monthIndex: Number(match[2]) - 1,
    };
});

const monthTitle = computed(() => {
    const { year, monthIndex } = currentMonthParts.value;
    const date = new Date(year, monthIndex, 1);
    const label = date.toLocaleDateString('es-ES', {
        month: 'long',
        year: 'numeric',
    });

    return label.charAt(0).toUpperCase() + label.slice(1);
});

const minMonthKey = computed(() => props.today.slice(0, 7));

const canGoPrevMonth = computed(() => props.activeMonth > minMonthKey.value);

const calendarCells = computed<CalendarCell[]>(() => {
    const { year, monthIndex } = currentMonthParts.value;
    const firstDay = new Date(year, monthIndex, 1);
    const daysInMonth = new Date(year, monthIndex + 1, 0).getDate();

    // ISO Monday-first offset (Mon=0 .. Sun=6)
    const startOffset = (firstDay.getDay() + 6) % 7;
    const daysMap = props.availability?.days ?? {};
    const summariesMap = props.availability?.day_summaries ?? {};

    const cells: CalendarCell[] = [];

    for (let i = 0; i < startOffset; i += 1) {
        cells.push({
            key: `pad-start-${i}`,
            date: null,
            dayNumber: null,
            availableSpots: 0,
            maxPatients: 0,
            isAvailable: false,
            isSelected: false,
            isToday: false,
        });
    }

    for (let day = 1; day <= daysInMonth; day += 1) {
        const yyyy = String(year);
        const mm = String(monthIndex + 1).padStart(2, '0');
        const dd = String(day).padStart(2, '0');
        const dateStr = `${yyyy}-${mm}-${dd}`;
        const slots = daysMap[dateStr] ?? [];
        const summary = summariesMap[dateStr];
        const availableSpots = summary?.available_spots ?? slots.length;
        const maxPatients = summary?.max_patients ?? slots.length;
        const isAvailable = availableSpots > 0 && slots.length > 0;

        cells.push({
            key: dateStr,
            date: dateStr,
            dayNumber: day,
            availableSpots,
            maxPatients,
            isAvailable,
            isSelected: props.selectedDate === dateStr,
            isToday: props.today === dateStr,
        });
    }

    return cells;
});

const slotsForSelectedDate = computed<DoctorAvailableSlot[]>(() => {
    if (!props.selectedDate || !props.availability) {
        return [];
    }

    return props.availability.days[props.selectedDate] ?? [];
});

const resolvedSlot = computed<DoctorAvailableSlot | null>(
    () => props.selectedSlot ?? slotsForSelectedDate.value[0] ?? null,
);

const selectedDaySummary = computed<DoctorDayAvailabilitySummary | null>(() => {
    if (!props.selectedDate || !props.availability) {
        return null;
    }

    const fromBackend = props.availability.day_summaries?.[props.selectedDate];

    if (fromBackend) {
        return fromBackend;
    }

    const openSlots = slotsForSelectedDate.value;

    if (openSlots.length === 0) {
        return null;
    }

    return {
        date: props.selectedDate,
        max_patients: openSlots.length,
        booked_count: 0,
        available_spots: openSlots.length,
        next_queue_number: openSlots[0].queue_number,
        shift_label: openSlots[0].shift_label,
        consulting_room: openSlots[0].consulting_room,
    };
});

const occupancyPercent = computed(() => {
    const summary = selectedDaySummary.value;

    if (!summary || summary.max_patients <= 0) {
        return 0;
    }

    return Math.min(
        100,
        Math.max(0, Math.round((summary.booked_count / summary.max_patients) * 100)),
    );
});

const availableDaysInMonthCount = computed(
    () =>
        Object.keys(props.availability?.days ?? {}).filter((dateStr) => {
            const slots = props.availability?.days[dateStr] ?? [];
            const availableSpots =
                props.availability?.day_summaries?.[dateStr]?.available_spots ??
                slots.length;

            return availableSpots > 0 && slots.length > 0;
        }).length,
);

const formattedSelectedDate = computed(() => {
    if (!props.selectedDate) {
        return '';
    }

    const parsed = new Date(`${props.selectedDate}T00:00:00`);

    if (Number.isNaN(parsed.getTime())) {
        return props.selectedDate;
    }

    const formatted = parsed.toLocaleDateString('es-ES', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
    });

    return formatted.charAt(0).toUpperCase() + formatted.slice(1);
});

function isLowAvailability(cell: CalendarCell): boolean {
    return (
        cell.isAvailable &&
        cell.availableSpots > 0 &&
        cell.availableSpots <= 2
    );
}

function dayTitle(cell: CalendarCell): string {
    if (!cell.isAvailable || !cell.date) {
        return `${cell.date ?? ''} · Sin cupos disponibles`;
    }

    const base = `${cell.availableSpots} de ${cell.maxPatients} cupos disponibles`;

    return cell.availableSpots <= 2 ? `${base} (últimos cupos)` : base;
}

function shiftMonth(delta: number): void {
    const { year, monthIndex } = currentMonthParts.value;
    const next = new Date(year, monthIndex + delta, 1);
    const yyyy = String(next.getFullYear());
    const mm = String(next.getMonth() + 1).padStart(2, '0');

    emit('change-month', `${yyyy}-${mm}`);
}

function handleDayClick(cell: CalendarCell): void {
    if (!cell.isAvailable || !cell.date) {
        return;
    }

    emit('select-date', cell.date);
}
</script>

<template>
    <div class="row g-3">
        <!-- Panel izquierdo: Calendario mensual solo con días que tienen cupos -->
        <div :class="mode === 'reschedule' ? 'col-12 col-lg-7' : 'col-12'">
            <div class="clinic-glass-subtle rounded-4 p-3 h-100 d-flex flex-column gap-2">
                <div class="d-flex align-items-center justify-content-between gap-2">
                    <button
                        type="button"
                        class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center justify-content-center calendar-nav-btn"
                        :disabled="!canGoPrevMonth || loading"
                        :aria-disabled="!canGoPrevMonth || loading"
                        aria-label="Mes anterior"
                        @click="shiftMonth(-1)"
                    >
                        <ChevronLeft :size="16" aria-hidden="true" />
                    </button>

                    <div class="text-center">
                        <p class="clinic-text-base fw-semibold text-body mb-0">
                            {{ monthTitle }}
                        </p>
                        <p
                            v-if="!loading"
                            class="clinic-text-xs text-body-secondary clinic-tabular mb-0"
                        >
                            {{ availableDaysInMonthCount }}
                            {{
                                availableDaysInMonthCount === 1
                                    ? 'día con cupos disponibles'
                                    : 'días con cupos disponibles'
                            }}
                        </p>
                    </div>

                    <button
                        type="button"
                        class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center justify-content-center calendar-nav-btn"
                        :disabled="loading"
                        :aria-disabled="loading"
                        aria-label="Mes siguiente"
                        @click="shiftMonth(1)"
                    >
                        <ChevronRight :size="16" aria-hidden="true" />
                    </button>
                </div>

                <!-- Cabecera días de la semana -->
                <div class="calendar-week-grid text-center">
                    <span
                        v-for="weekday in WEEKDAYS"
                        :key="weekday"
                        class="clinic-text-xs fw-semibold text-body-secondary py-1"
                    >
                        {{ weekday }}
                    </span>
                </div>

                <!-- Skeleton nativo mientras carga -->
                <div
                    v-if="loading"
                    class="calendar-week-grid placeholder-glow py-1"
                    aria-label="Cargando calendario de disponibilidad"
                >
                    <span
                        v-for="n in 35"
                        :key="n"
                        class="placeholder rounded-3 calendar-day-skeleton"
                    />
                </div>

                <!-- Grilla de días -->
                <div v-else class="calendar-week-grid">
                    <template v-for="cell in calendarCells" :key="cell.key">
                        <div v-if="cell.dayNumber === null" class="calendar-day-spacer" />
                        <button
                            v-else
                            type="button"
                            :disabled="!cell.isAvailable"
                            :aria-disabled="!cell.isAvailable"
                            :aria-pressed="cell.isSelected"
                            :title="dayTitle(cell)"
                            :aria-label="
                                cell.isAvailable
                                    ? `${cell.date}: ${dayTitle(cell)}`
                                    : `${cell.date} sin cupos disponibles`
                            "
                            class="calendar-day-btn rounded-3 clinic-tabular"
                            :class="{
                                'is-selected': cell.isSelected,
                                'is-available': cell.isAvailable && !cell.isSelected,
                                'is-today': cell.isToday && !cell.isSelected,
                            }"
                            @click="handleDayClick(cell)"
                        >
                            <span class="calendar-day-num clinic-text-sm fw-semibold lh-1">
                                {{ cell.dayNumber }}
                            </span>
                            <span
                                v-if="cell.isAvailable && cell.availableSpots > 0"
                                class="calendar-spots-badge clinic-tabular"
                                :class="{
                                    'is-low':
                                        isLowAvailability(cell) &&
                                        !cell.isSelected,
                                    'is-selected': cell.isSelected,
                                }"
                                aria-hidden="true"
                            >
                                {{ cell.availableSpots }}
                            </span>
                        </button>
                    </template>
                </div>

                <!-- Leyenda compacta -->
                <div
                    class="d-flex flex-wrap align-items-center gap-3 pt-2 border-top border-secondary-subtle clinic-text-xs text-body-secondary mt-auto"
                >
                    <span class="d-inline-flex align-items-center gap-2">
                        <span class="calendar-legend-badge is-plenty clinic-tabular" aria-hidden="true">4</span>
                        <span>Cupos disponibles</span>
                    </span>
                    <span class="d-inline-flex align-items-center gap-2">
                        <span class="calendar-legend-badge is-low clinic-tabular" aria-hidden="true">2</span>
                        <span>Últimos cupos (≤ 2)</span>
                    </span>
                    <span class="d-inline-flex align-items-center gap-2">
                        <span class="calendar-legend-dot is-unavailable" aria-hidden="true" />
                        <span>Sin cupos, feriado o sin agenda</span>
                    </span>
                </div>
            </div>
        </div>

        <!-- Franja horizontal inferior para nueva cita (booking) -->
        <div v-if="mode !== 'reschedule'" class="col-12">
            <div
                v-if="!loading && availableDaysInMonthCount === 0"
                class="rounded-3 border border-secondary-subtle bg-body-tertiary px-3 py-2 d-flex align-items-center justify-content-center gap-2 text-center clinic-text-sm text-body-secondary"
            >
                <CalendarDays
                    :size="16"
                    class="opacity-75 flex-shrink-0"
                    aria-hidden="true"
                />
                <span>
                    Este médico ya alcanzó su máximo de pacientes o no tiene
                    cupos disponibles en {{ monthTitle }}. Prueba cambiar de
                    mes.
                </span>
            </div>
            <div
                v-else
                class="rounded-3 border border-primary-subtle bg-primary-subtle px-3 py-2 d-flex align-items-center justify-content-center text-center"
            >
                <span class="clinic-text-sm text-primary-emphasis">
                    <template v-if="modalityLabel">
                        Solo están habilitados los días con números disponibles
                        para <strong>{{ modalityLabel }}</strong>. La atención
                        es por orden de llegada a partir de la hora de apertura
                        del ambulatorio<template v-if="branchOpeningTimeLabel">
                            ({{ branchOpeningTimeLabel }})</template
                        >.
                    </template>
                    <template v-else-if="branchOpeningTimeLabel">
                        La atención es por orden de llegada a partir de la hora
                        de apertura del ambulatorio ({{
                            branchOpeningTimeLabel
                        }}).
                    </template>
                    <template v-else>
                        La atención es por orden de llegada el día de la cita.
                    </template>
                </span>
            </div>
        </div>

        <!-- Panel derecho: Resumen de cupos y turno asignado del día (solo reprogramación) -->
        <div v-if="mode === 'reschedule'" class="col-12 col-lg-5">
            <div class="clinic-glass-subtle rounded-4 p-3 h-100 d-flex flex-column gap-2">
                <div class="d-flex align-items-start gap-2 pb-2 border-bottom border-secondary-subtle">
                    <CalendarCheck2
                        :size="18"
                        class="text-primary flex-shrink-0 mt-1"
                        aria-hidden="true"
                    />
                    <div class="min-w-0">
                        <p class="clinic-text-base fw-semibold text-body mb-0">
                            Disponibilidad de la fecha
                        </p>
                        <p class="clinic-text-sm text-body-secondary text-truncate mb-0">
                            {{
                                formattedSelectedDate ||
                                'Selecciona un día disponible'
                            }}
                        </p>
                    </div>
                </div>

                <!-- Skeleton nativo de carga -->
                <div
                    v-if="loading"
                    class="d-flex flex-column gap-2 placeholder-glow my-auto py-2"
                >
                    <span class="placeholder col-7 rounded" />
                    <span class="placeholder col-12 rounded py-3" />
                    <span class="placeholder col-10 rounded py-3" />
                </div>

                <!-- Detalle del día seleccionado -->
                <div
                    v-else-if="selectedDate && selectedDaySummary && resolvedSlot"
                    class="d-flex flex-column gap-2"
                >
                    <!-- Capacidad del día frente al máximo planificado -->
                    <div class="rounded-3 border border-secondary-subtle bg-body-tertiary p-3 d-flex flex-column gap-2">
                        <div class="d-flex align-items-center justify-content-between gap-2">
                            <span class="d-inline-flex align-items-center gap-1 clinic-text-sm fw-semibold text-body">
                                <Users :size="15" class="text-primary" aria-hidden="true" />
                                <span>Cupos del día</span>
                            </span>
                            <span
                                class="badge rounded-pill bg-primary-subtle text-primary-emphasis border border-primary-subtle clinic-tabular"
                            >
                                {{ selectedDaySummary.available_spots }} de
                                {{ selectedDaySummary.max_patients }} cupos libres
                            </span>
                        </div>

                        <div
                            class="progress calendar-capacity-progress"
                            role="progressbar"
                            :aria-valuenow="occupancyPercent"
                            aria-valuemin="0"
                            aria-valuemax="100"
                            :aria-label="`Ocupación del día: ${selectedDaySummary.booked_count} de ${selectedDaySummary.max_patients} citas solicitadas`"
                        >
                            <div
                                class="progress-bar bg-primary"
                                :style="{ width: `${occupancyPercent}%` }"
                            />
                        </div>

                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 clinic-text-sm text-body-secondary clinic-tabular">
                            <span>
                                Citas solicitadas:
                                <strong class="text-body">
                                    {{ selectedDaySummary.booked_count }}
                                </strong>
                            </span>
                            <span>
                                Máximo planificado:
                                <strong class="text-body">
                                    {{ selectedDaySummary.max_patients }}
                                </strong>
                            </span>
                        </div>
                    </div>

                    <!-- Cupo disponible (reprogramación) -->
                    <div class="rounded-3 border border-primary-subtle bg-primary-subtle p-3 d-flex flex-column gap-1">
                        <span class="clinic-text-xs fw-semibold text-primary-emphasis">
                            Cupo disponible
                        </span>
                        <span class="clinic-text-base fw-bold text-primary-emphasis">
                            {{ resolvedSlot.shift_label }}
                        </span>
                        <span class="clinic-text-sm text-primary-emphasis opacity-75">
                            El número de turno se asigna en recepción al llegar.
                        </span>
                        <span
                            v-if="resolvedSlot.consulting_room"
                            class="d-inline-flex align-items-center gap-1 clinic-text-xs text-primary-emphasis opacity-75 mt-1"
                        >
                            <Building2 :size="13" aria-hidden="true" />
                            <span>{{ resolvedSlot.consulting_room }}</span>
                        </span>
                    </div>
                </div>

                <!-- Estado vacío: sin días con cupos en el mes -->
                <div
                    v-else-if="availableDaysInMonthCount === 0"
                    class="text-center py-3 text-body-secondary my-auto"
                >
                    <CalendarDays
                        :size="24"
                        class="opacity-50 mb-2"
                        aria-hidden="true"
                    />
                    <p class="clinic-text-sm mb-0">
                        Este médico ya alcanzó su máximo de pacientes o no tiene
                        cupos disponibles en {{ monthTitle }}. Prueba cambiar
                        de mes.
                    </p>
                </div>

                <!-- Estado inicial: esperar selección de día -->
                <div
                    v-else
                    class="text-center py-3 text-body-secondary my-auto"
                >
                    <CalendarDays
                        :size="24"
                        class="opacity-50 mb-2"
                        aria-hidden="true"
                    />
                    <p class="clinic-text-sm mb-0">
                        Elige un día habilitado en el calendario para ver los
                        cupos disponibles.
                    </p>
                </div>
            </div>
        </div>
    </div>
</template>

<style scoped>
.calendar-nav-btn {
    width: 2rem;
    height: 2rem;
    padding: 0;
}

.calendar-week-grid {
    display: grid;
    grid-template-columns: repeat(7, minmax(0, 1fr));
    gap: 0.375rem;
}

.calendar-day-skeleton,
.calendar-day-spacer {
    min-height: 2.875rem;
}

.calendar-day-btn {
    position: relative;
    min-height: 2.875rem;
    padding: 0.35rem 0.25rem;
    display: flex;
    align-items: center;
    justify-content: center;
    border: 1px solid transparent;
    background-color: transparent;
    color: var(--bs-secondary-color);
    cursor: not-allowed;
    transition:
        background-color var(--clinic-duration-fast, 150ms)
            var(--clinic-ease-out, cubic-bezier(0.16, 1, 0.3, 1)),
        border-color var(--clinic-duration-fast, 150ms)
            var(--clinic-ease-out, cubic-bezier(0.16, 1, 0.3, 1)),
        color var(--clinic-duration-fast, 150ms)
            var(--clinic-ease-out, cubic-bezier(0.16, 1, 0.3, 1));
}

.calendar-day-btn:disabled {
    opacity: 0.45;
    text-decoration: line-through;
}

.calendar-day-btn.is-available {
    cursor: pointer;
    background-color: var(--bs-body-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-body-color);
}

.calendar-day-btn.is-available:hover {
    background-color: var(--bs-primary-bg-subtle);
    border-color: rgba(var(--bs-primary-rgb), 0.45);
    color: var(--bs-primary-text-emphasis);
}

.calendar-day-btn.is-today {
    border-color: rgba(var(--bs-primary-rgb), 0.6);
}

.calendar-day-btn.is-selected {
    cursor: pointer;
    background-color: var(--bs-primary);
    border-color: var(--bs-primary);
    color: var(--clinic-primary-fg, var(--bs-white));
}

.calendar-day-btn:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.calendar-day-num {
    display: inline-block;
}

.calendar-spots-badge {
    position: absolute;
    top: 0.18rem;
    right: 0.18rem;
    min-width: 1.15rem;
    height: 1.15rem;
    padding: 0 0.28rem;
    border-radius: 9999px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 0.65rem;
    font-weight: 700;
    line-height: 1;
    pointer-events: none;
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    border: 1px solid var(--bs-primary-border-subtle);
}

.calendar-spots-badge.is-low {
    background-color: var(--bs-warning-bg-subtle);
    color: var(--bs-warning-text-emphasis);
    border-color: var(--bs-warning-border-subtle);
}

.calendar-spots-badge.is-selected {
    background-color: var(--clinic-primary-fg, var(--bs-white));
    color: var(--bs-primary-text-emphasis);
    border-color: transparent;
}

.calendar-legend-badge {
    min-width: 1.15rem;
    height: 1.15rem;
    padding: 0 0.3rem;
    border-radius: 9999px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 0.65rem;
    font-weight: 700;
    line-height: 1;
    border: 1px solid transparent;
    flex-shrink: 0;
}

.calendar-legend-badge.is-plenty {
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    border-color: var(--bs-primary-border-subtle);
}

.calendar-legend-badge.is-low {
    background-color: var(--bs-warning-bg-subtle);
    color: var(--bs-warning-text-emphasis);
    border-color: var(--bs-warning-border-subtle);
}

.calendar-legend-dot {
    width: 0.5rem;
    height: 0.5rem;
    border-radius: 9999px;
    display: inline-block;
    flex-shrink: 0;
}

.calendar-legend-dot.is-unavailable {
    background-color: var(--bs-secondary-color);
    opacity: 0.4;
}

@media (max-width: 419.98px) {
    .calendar-spots-badge {
        top: 0.12rem;
        right: 0.12rem;
        min-width: 1rem;
        height: 1rem;
        padding: 0 0.2rem;
        font-size: 0.6rem;
    }
}

.calendar-capacity-progress {
    height: 0.4rem;
}

@media (prefers-reduced-motion: reduce) {
    .calendar-day-btn {
        transition: none;
    }
}
</style>
