<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    ArrowRight,
    Calendar,
    ChevronLeft,
    ChevronRight,
    Clock,
    Video,
} from '@lucide/vue';
import { computed } from 'vue';
import type {
    DoctorCalendarMonth,
    DoctorUpcomingActivity,
} from '@/types/doctor_dashboard';

const props = withDefaults(
    defineProps<{
        calendarMonth: DoctorCalendarMonth;
        selectedDate: string;
        clinicToday: string;
        upcomingActivities: DoctorUpcomingActivity[];
        appointmentOrganizerUrl?: string | null;
        canAccessAppointmentOrganizer?: boolean;
        isLoadingCalendar?: boolean;
    }>(),
    {
        appointmentOrganizerUrl: null,
        canAccessAppointmentOrganizer: false,
        isLoadingCalendar: false,
    },
);

const emit = defineEmits<{
    (e: 'select-date', date: string): void;
    (e: 'change-month', yearMonth: string): void;
    (e: 'open-activity', activity: DoctorUpcomingActivity): void;
}>();

const WEEKDAYS = ['Lu', 'Ma', 'Mi', 'Ju', 'Vi', 'Sá', 'Do'];

type CalendarCell = {
    iso: string;
    day: number;
    inMonth: boolean;
    isSelected: boolean;
    isToday: boolean;
    bookingsCount: number;
    videoCount: number;
    slotsCount: number;
    hasActivity: boolean;
};

const calendarCells = computed<CalendarCell[]>(() => {
    const ym = props.calendarMonth?.yearMonth || props.selectedDate.slice(0, 7);
    const match = /^(\d{4})-(\d{2})$/.exec(ym);

    if (!match) {
        return [];
    }

    const year = Number(match[1]);
    const monthIndex = Number(match[2]) - 1;
    const firstDay = new Date(Date.UTC(year, monthIndex, 1));
    const daysInMonth = new Date(Date.UTC(year, monthIndex + 1, 0)).getUTCDate();

    // Convert JS Sunday=0..Saturday=6 to Monday=0..Sunday=6
    const startWeekday = (firstDay.getUTCDay() + 6) % 7;
    const cells: CalendarCell[] = [];

    for (let i = 0; i < startWeekday; i++) {
        cells.push({
            iso: `empty-start-${i}`,
            day: 0,
            inMonth: false,
            isSelected: false,
            isToday: false,
            bookingsCount: 0,
            videoCount: 0,
            slotsCount: 0,
            hasActivity: false,
        });
    }

    const map = props.calendarMonth?.daysWithActivity ?? {};

    for (let day = 1; day <= daysInMonth; day++) {
        const dd = String(day).padStart(2, '0');
        const mm = String(monthIndex + 1).padStart(2, '0');
        const iso = `${year}-${mm}-${dd}`;
        const activity = map[iso];
        const bookingsCount = activity?.bookingsCount ?? 0;
        const videoCount = activity?.videoCount ?? 0;
        const slotsCount = activity?.slotsCount ?? 0;

        cells.push({
            iso,
            day,
            inMonth: true,
            isSelected: iso === props.selectedDate,
            isToday: iso === props.clinicToday,
            bookingsCount,
            videoCount,
            slotsCount,
            hasActivity: bookingsCount > 0 || slotsCount > 0,
        });
    }

    return cells;
});

function shiftMonth(offset: number): void {
    const ym = props.calendarMonth?.yearMonth || props.selectedDate.slice(0, 7);
    const match = /^(\d{4})-(\d{2})$/.exec(ym);

    if (!match) {
        return;
    }

    const year = Number(match[1]);
    const monthIndex = Number(match[2]) - 1;
    const target = new Date(Date.UTC(year, monthIndex + offset, 1));
    const nextYm = `${target.getUTCFullYear()}-${String(target.getUTCMonth() + 1).padStart(2, '0')}`;
    emit('change-month', nextYm);
}

const isViewingToday = computed(
    () => !props.selectedDate || !props.clinicToday || props.selectedDate === props.clinicToday,
);

function dayTooltip(cell: CalendarCell): string {
    if (cell.bookingsCount > 0) {
        const bookingsText = `${cell.bookingsCount} ${
            cell.bookingsCount === 1 ? 'cita' : 'citas'
        }`;
        const videoText =
            cell.videoCount > 0
                ? ` (${cell.videoCount} ${
                      cell.videoCount === 1 ? 'videollamada' : 'videollamadas'
                  })`
                : '';
        const slotsText =
            cell.slotsCount > 0
                ? ` · ${cell.slotsCount} ${
                      cell.slotsCount === 1 ? 'cupo' : 'cupos'
                  }`
                : '';

        return `${cell.iso} · ${bookingsText}${videoText}${slotsText}`;
    }

    if (cell.slotsCount > 0) {
        return `${cell.iso} · Agenda abierta (${cell.slotsCount} ${
            cell.slotsCount === 1 ? 'cupo' : 'cupos'
        }, sin citas aún)`;
    }

    return `${cell.iso} · Sin citas ni agenda programada`;
}
</script>

<template>
    <aside
        class="doc-agenda-sidebar"
        aria-label="Agenda mensual y próximas actividades"
    >
        <!-- Widget 1: Calendario Mensual -->
        <section class="app-surface-card doc-side-card">
            <header class="doc-side-card-head is-split align-items-center">
                <h2 class="doc-side-title clinic-text-title mb-0">
                    Agenda
                </h2>
                <button
                    v-if="!isViewingToday && clinicToday"
                    type="button"
                    class="doc-cal-today-btn clinic-text-xs"
                    @click="emit('select-date', clinicToday)"
                >
                    Volver a hoy
                </button>
            </header>

            <div class="clinic-glass-subtle rounded-4 p-2 p-sm-3 d-flex flex-column gap-2">
                <div class="d-flex align-items-center justify-content-between gap-2">
                    <button
                        type="button"
                        class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center justify-content-center doc-cal-nav-btn"
                        :disabled="isLoadingCalendar"
                        :aria-disabled="isLoadingCalendar"
                        aria-label="Mes anterior"
                        @click="shiftMonth(-1)"
                    >
                        <ChevronLeft :size="16" aria-hidden="true" />
                    </button>

                    <div class="text-center min-w-0">
                        <p class="clinic-text-sm fw-semibold text-body mb-0">
                            {{ calendarMonth.shortLabel }}
                        </p>
                        <p
                            v-if="!isLoadingCalendar"
                            class="clinic-text-xs text-body-secondary clinic-tabular mb-0"
                        >
                            {{ calendarMonth.consultationDaysCount }}
                            {{
                                calendarMonth.consultationDaysCount === 1
                                    ? 'día con consulta'
                                    : 'días con consulta'
                            }}
                        </p>
                    </div>

                    <button
                        type="button"
                        class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center justify-content-center doc-cal-nav-btn"
                        :disabled="isLoadingCalendar"
                        :aria-disabled="isLoadingCalendar"
                        aria-label="Mes siguiente"
                        @click="shiftMonth(1)"
                    >
                        <ChevronRight :size="16" aria-hidden="true" />
                    </button>
                </div>

                <!-- Cabecera días de la semana -->
                <div class="doc-cal-week-grid text-center">
                    <span
                        v-for="weekday in WEEKDAYS"
                        :key="weekday"
                        class="clinic-text-xs fw-semibold text-body-secondary py-1"
                        aria-hidden="true"
                    >
                        {{ weekday }}
                    </span>
                </div>

                <!-- Skeleton nativo mientras carga -->
                <div
                    v-if="isLoadingCalendar"
                    class="doc-cal-week-grid placeholder-glow py-1"
                    aria-label="Cargando calendario de agenda"
                >
                    <span
                        v-for="n in 35"
                        :key="n"
                        class="placeholder rounded-3 doc-cal-day-skeleton"
                    />
                </div>

                <!-- Grilla de días -->
                <div
                    v-else
                    class="doc-cal-week-grid"
                    role="grid"
                    :aria-label="`Calendario de ${calendarMonth.shortLabel}`"
                >
                    <template v-for="cell in calendarCells" :key="cell.iso">
                        <div
                            v-if="!cell.inMonth"
                            class="doc-cal-day-spacer"
                            aria-hidden="true"
                        />
                        <button
                            v-else
                            type="button"
                            class="doc-cal-day-btn rounded-3 clinic-tabular"
                            :class="{
                                'is-selected': cell.isSelected,
                                'has-bookings':
                                    cell.bookingsCount > 0 && !cell.isSelected,
                                'has-open-slots':
                                    cell.bookingsCount === 0 &&
                                    cell.slotsCount > 0 &&
                                    !cell.isSelected,
                                'is-empty':
                                    !cell.hasActivity && !cell.isSelected,
                                'is-today': cell.isToday && !cell.isSelected,
                            }"
                            :aria-pressed="cell.isSelected"
                            :title="dayTooltip(cell)"
                            :aria-label="dayTooltip(cell)"
                            @click="emit('select-date', cell.iso)"
                        >
                            <span class="doc-cal-day-num clinic-text-xs fw-semibold lh-1">
                                {{ cell.day }}
                            </span>
                            <span
                                v-if="cell.bookingsCount > 0"
                                class="doc-cal-count-badge clinic-tabular"
                                :class="{
                                    'is-video':
                                        cell.videoCount > 0 && !cell.isSelected,
                                    'is-selected': cell.isSelected,
                                }"
                                aria-hidden="true"
                            >
                                {{ cell.bookingsCount }}
                            </span>
                        </button>
                    </template>
                </div>

                <!-- Leyenda compacta -->
                <div
                    class="d-flex flex-wrap align-items-center gap-2 pt-2 border-top border-secondary-subtle clinic-text-xs text-body-secondary"
                >
                    <span class="doc-cal-legend-item">
                        <span
                            class="doc-cal-legend-badge is-bookings clinic-tabular"
                            aria-hidden="true"
                        >4</span>
                        <span>Citas</span>
                    </span>
                    <span class="doc-cal-legend-item">
                        <span
                            class="doc-cal-legend-badge is-video clinic-tabular"
                            aria-hidden="true"
                        >2</span>
                        <span>Videollamada</span>
                    </span>
                    <span class="doc-cal-legend-item">
                        <span class="doc-cal-legend-open" aria-hidden="true" />
                        <span>Agenda abierta</span>
                    </span>
                    <span class="doc-cal-legend-item">
                        <span
                            class="doc-cal-legend-dot is-empty"
                            aria-hidden="true"
                        />
                        <span>Sin agenda</span>
                    </span>
                </div>
            </div>
        </section>

        <!-- Widget 2: Próximas Actividades y Videollamadas -->
        <section class="app-surface-card doc-side-card">
            <header class="doc-side-card-head is-split">
                <h2 class="doc-side-title clinic-text-title mb-0">
                    Próximas Actividades y Videollamadas
                </h2>
                <Link
                    v-if="canAccessAppointmentOrganizer && appointmentOrganizerUrl"
                    :href="appointmentOrganizerUrl"
                    class="doc-side-link clinic-text-xs"
                >
                    <span>Ver agenda</span>
                    <ArrowRight :size="13" aria-hidden="true" />
                </Link>
            </header>

            <div v-if="upcomingActivities.length > 0" class="doc-activity-list">
                <button
                    v-for="item in upcomingActivities"
                    :key="item.bookingId"
                    type="button"
                    class="doc-activity-item"
                    @click="emit('open-activity', item)"
                >
                    <span
                        class="doc-activity-icon"
                        :class="item.type === 'video' ? 'is-video' : 'is-in-person'"
                        aria-hidden="true"
                    >
                        <Video v-if="item.type === 'video'" :size="16" />
                        <Calendar v-else :size="16" />
                    </span>
                    <span class="doc-activity-copy">
                        <span class="doc-activity-title clinic-text-sm">
                            {{ item.title }}
                        </span>
                        <span class="doc-activity-sub clinic-text-xs">
                            {{ item.subtitle }}
                        </span>
                    </span>
                </button>
            </div>

            <div v-else class="doc-side-empty clinic-text-xs">
                <Clock :size="16" aria-hidden="true" />
                <span>Sin actividades próximas registradas para los próximos 7 días.</span>
            </div>
        </section>
    </aside>
</template>

<style scoped>
.doc-agenda-sidebar {
    display: flex;
    flex-direction: column;
    gap: 1rem;
    min-width: 0;
}

@media (min-width: 1200px) {
    .doc-agenda-sidebar {
        position: sticky;
        top: calc(var(--clinic-header-height, 3.5rem) + 1rem);
        align-self: start;
    }
}

.doc-side-card {
    display: flex;
    flex-direction: column;
    gap: 0.85rem;
    padding: 1rem 1.05rem;
    border-radius: var(--bs-border-radius-xl);
    border: 1px solid var(--clinic-glass-surface-border);
    background-color: var(--clinic-glass-surface-bg);
}

.doc-side-card-head {
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
}

.doc-side-card-head.is-split {
    flex-direction: row;
    align-items: flex-start;
    justify-content: space-between;
    gap: 0.5rem;
}

.doc-side-title {
    font-weight: 700;
    color: var(--bs-emphasis-color);
    line-height: 1.25;
}

.doc-side-link {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    font-weight: 600;
    color: var(--bs-primary-text-emphasis);
    text-decoration: none;
    white-space: nowrap;
    flex-shrink: 0;
    padding-top: 0.1rem;
    transition: color 150ms var(--clinic-ease-smooth);
}

.doc-side-link:hover {
    color: var(--bs-primary);
    text-decoration: underline;
}

.doc-cal-nav-btn {
    width: 2rem;
    height: 2rem;
    padding: 0;
    flex-shrink: 0;
}

.doc-cal-week-grid {
    display: grid;
    grid-template-columns: repeat(7, minmax(0, 1fr));
    gap: 0.3rem;
}

.doc-cal-day-skeleton,
.doc-cal-day-spacer {
    min-height: 2.65rem;
}

.doc-cal-day-btn {
    position: relative;
    min-height: 2.65rem;
    padding: 0.4rem 0.15rem 0.2rem;
    display: flex;
    align-items: center;
    justify-content: center;
    border: 1px solid transparent;
    background-color: transparent;
    color: var(--bs-secondary-color);
    cursor: pointer;
    transition:
        background-color var(--clinic-duration-fast, 150ms)
            var(--clinic-ease-out, cubic-bezier(0.16, 1, 0.3, 1)),
        border-color var(--clinic-duration-fast, 150ms)
            var(--clinic-ease-out, cubic-bezier(0.16, 1, 0.3, 1)),
        color var(--clinic-duration-fast, 150ms)
            var(--clinic-ease-out, cubic-bezier(0.16, 1, 0.3, 1)),
        transform 120ms var(--clinic-ease-out, cubic-bezier(0.16, 1, 0.3, 1));
}

.doc-cal-day-btn.is-empty .doc-cal-day-num {
    opacity: 0.5;
    text-decoration: line-through;
}

.doc-cal-day-btn.is-empty:hover {
    background-color: var(--bs-tertiary-bg);
    border-color: var(--bs-border-color-translucent);
    color: var(--bs-emphasis-color);
}

.doc-cal-day-btn.has-bookings {
    background-color: var(--bs-body-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-body-color);
}

.doc-cal-day-btn.has-open-slots {
    background-color: var(--bs-body-bg);
    border-color: var(--bs-border-color-translucent);
    color: var(--bs-body-color);
}

.doc-cal-day-btn.has-bookings:hover,
.doc-cal-day-btn.has-open-slots:hover {
    background-color: var(--bs-primary-bg-subtle);
    border-color: rgba(var(--bs-primary-rgb), 0.45);
    color: var(--bs-primary-text-emphasis);
}

.doc-cal-day-btn.is-today {
    border-color: rgba(var(--bs-primary-rgb), 0.6);
}

.doc-cal-day-btn.is-selected {
    background-color: var(--bs-primary);
    border-color: var(--bs-primary);
    color: var(--clinic-primary-fg, var(--bs-white));
}

.doc-cal-day-btn:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.doc-cal-day-btn:active {
    transform: scale(0.95);
}

.doc-cal-day-num {
    display: inline-block;
}

.doc-cal-count-badge {
    position: absolute;
    top: 0.1rem;
    right: 0.1rem;
    min-width: 1.05rem;
    height: 1.05rem;
    padding: 0 0.22rem;
    border-radius: 9999px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 0.6rem;
    font-weight: 700;
    line-height: 1;
    pointer-events: none;
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    border: 1px solid var(--bs-primary-border-subtle);
}

.doc-cal-count-badge.is-video {
    background-color: var(--bs-info-bg-subtle);
    color: var(--bs-info-text-emphasis);
    border-color: var(--bs-info-border-subtle);
}

.doc-cal-count-badge.is-selected {
    background-color: var(--clinic-primary-fg, var(--bs-white));
    color: var(--bs-primary-text-emphasis);
    border-color: transparent;
}

.doc-cal-legend-item {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
}

.doc-cal-legend-badge {
    min-width: 1.05rem;
    height: 1.05rem;
    padding: 0 0.25rem;
    border-radius: 9999px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 0.6rem;
    font-weight: 700;
    line-height: 1;
    border: 1px solid transparent;
    flex-shrink: 0;
}

.doc-cal-legend-badge.is-bookings {
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    border-color: var(--bs-primary-border-subtle);
}

.doc-cal-legend-badge.is-video {
    background-color: var(--bs-info-bg-subtle);
    color: var(--bs-info-text-emphasis);
    border-color: var(--bs-info-border-subtle);
}

.doc-cal-legend-open {
    width: 0.85rem;
    height: 0.85rem;
    border-radius: var(--bs-border-radius-sm);
    background-color: var(--bs-body-bg);
    border: 1px solid var(--bs-border-color-translucent);
    flex-shrink: 0;
}

.doc-cal-legend-dot {
    width: 0.5rem;
    height: 0.5rem;
    border-radius: 9999px;
    display: inline-block;
    flex-shrink: 0;
}

.doc-cal-legend-dot.is-empty {
    background-color: var(--bs-secondary-color);
    opacity: 0.4;
}

.doc-cal-today-btn {
    border: 1px solid var(--bs-primary-border-subtle);
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    border-radius: 9999px;
    padding: 0.2rem 0.65rem;
    font-weight: 600;
    white-space: nowrap;
    flex-shrink: 0;
    cursor: pointer;
    transition: background-color 150ms var(--clinic-ease-smooth);
}

.doc-cal-today-btn:hover {
    background-color: color-mix(in srgb, var(--bs-primary) 18%, transparent);
}

.doc-cal-today-btn:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.doc-activity-list {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
}

.doc-activity-item {
    display: flex;
    align-items: center;
    gap: 0.65rem;
    width: 100%;
    text-align: left;
    padding: 0.6rem 0.7rem;
    border-radius: var(--bs-border-radius-lg);
    border: 1px solid var(--bs-border-color-translucent);
    background-color: var(--clinic-glass-subtle-bg);
    color: var(--bs-body-color);
    cursor: pointer;
    transition:
        border-color 150ms var(--clinic-ease-smooth),
        background-color 150ms var(--clinic-ease-smooth),
        transform 140ms var(--clinic-ease-out);
}

.doc-activity-item:hover {
    border-color: var(--bs-primary-border-subtle);
    background-color: var(--bs-primary-bg-subtle);
    transform: translate3d(0, -1px, 0);
}

.doc-activity-item:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.doc-activity-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2.25rem;
    height: 2.25rem;
    border-radius: var(--bs-border-radius);
    flex-shrink: 0;
}

.doc-activity-icon.is-video {
    background-color: var(--bs-info-bg-subtle);
    color: var(--bs-info-text-emphasis);
}

.doc-activity-icon.is-in-person {
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
}

.doc-activity-copy {
    display: flex;
    flex-direction: column;
    gap: 0.1rem;
    min-width: 0;
}

.doc-activity-title {
    font-weight: 700;
    color: var(--bs-emphasis-color);
    line-height: 1.25;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.doc-activity-sub {
    color: var(--bs-secondary-color);
    line-height: 1.25;
}

.doc-side-empty {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    padding: 0.75rem;
    border-radius: var(--bs-border-radius-lg);
    border: 1px dashed var(--bs-border-color);
    color: var(--bs-secondary-color);
}

@media (prefers-reduced-motion: reduce) {
    .doc-cal-day-btn,
    .doc-cal-today-btn,
    .doc-activity-item {
        transition: none;
    }
}
</style>
