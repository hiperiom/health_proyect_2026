<script setup lang="ts">
import { CalendarDays, ChevronLeft, ChevronRight } from '@lucide/vue';
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';

const props = defineProps<{
    eventDays: number[];
    selectedDay: number | null;
}>();

const emit = defineEmits<{
    'select-day': [day: number];
}>();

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

const DAY_LABELS = ['Lu', 'Ma', 'Mi', 'Ju', 'Vi', 'Sá', 'Do'];

const today = new Date();
const displayYear = ref(today.getFullYear());
const displayMonth = ref(today.getMonth());

const isCurrentMonth = computed(
    () =>
        displayYear.value === today.getFullYear() &&
        displayMonth.value === today.getMonth(),
);

const monthTitle = computed(
    () => `${MONTH_NAMES[displayMonth.value]} ${displayYear.value}`,
);

type CalendarCell = {
    key: string;
    day: number;
    inCurrentMonth: boolean;
    isToday: boolean;
    hasEvent: boolean;
    isSelected: boolean;
};

const cells = computed<CalendarCell[]>(() => {
    const year = displayYear.value;
    const month = displayMonth.value;

    const firstDay = new Date(year, month, 1);
    const lastDay = new Date(year, month + 1, 0);
    let startOffset = firstDay.getDay() - 1;

    if (startOffset < 0) {
        startOffset = 6;
    }

    const prevMonthDays = new Date(year, month, 0).getDate();
    const list: CalendarCell[] = [];

    for (let i = startOffset - 1; i >= 0; i--) {
        const day = prevMonthDays - i;
        list.push({
            key: `prev-${day}`,
            day,
            inCurrentMonth: false,
            isToday: false,
            hasEvent: false,
            isSelected: false,
        });
    }

    for (let day = 1; day <= lastDay.getDate(); day++) {
        list.push({
            key: `curr-${year}-${month}-${day}`,
            day,
            inCurrentMonth: true,
            isToday: isCurrentMonth.value && day === today.getDate(),
            hasEvent: props.eventDays.includes(day),
            isSelected: props.selectedDay === day,
        });
    }

    const remaining = 42 - list.length;

    for (let day = 1; day <= remaining; day++) {
        list.push({
            key: `next-${day}`,
            day,
            inCurrentMonth: false,
            isToday: false,
            hasEvent: false,
            isSelected: false,
        });
    }

    return list;
});

function prevMonth(): void {
    if (displayMonth.value === 0) {
        displayMonth.value = 11;
        displayYear.value -= 1;
    } else {
        displayMonth.value -= 1;
    }
}

function nextMonth(): void {
    if (displayMonth.value === 11) {
        displayMonth.value = 0;
        displayYear.value += 1;
    } else {
        displayMonth.value += 1;
    }
}

function goToday(): void {
    displayYear.value = today.getFullYear();
    displayMonth.value = today.getMonth();
    emit('select-day', today.getDate());
}
</script>

<template>
    <section class="card overflow-hidden">
        <div
            class="card-header d-flex align-items-center justify-content-between gap-2 bg-transparent border-bottom border-secondary-subtle px-4 py-3"
        >
            <div class="d-flex align-items-center gap-2">
                <CalendarDays
                    :size="16"
                    class="text-primary"
                    aria-hidden="true"
                />
                <h2 class="clinic-text-title fw-semibold text-body mb-0">
                    Calendario
                </h2>
            </div>

            <Button
                v-if="!isCurrentMonth"
                type="button"
                variant="ghost"
                size="sm"
                class="text-primary"
                @click="goToday"
            >
                Hoy
            </Button>
        </div>

        <div class="card-body p-4">
            <div class="d-flex align-items-center justify-content-between mb-3">
                <span class="clinic-text-sm fw-semibold text-body">
                    {{ monthTitle }}
                </span>

                <div class="d-flex align-items-center gap-1">
                    <Button
                        type="button"
                        variant="outline"
                        size="icon-sm"
                        aria-label="Mes anterior"
                        @click="prevMonth"
                    >
                        <ChevronLeft :size="16" aria-hidden="true" />
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="icon-sm"
                        aria-label="Mes siguiente"
                        @click="nextMonth"
                    >
                        <ChevronRight :size="16" aria-hidden="true" />
                    </Button>
                </div>
            </div>

            <div class="clinic-calendar-grid text-center">
                <div
                    v-for="label in DAY_LABELS"
                    :key="label"
                    class="py-1 text-body-secondary fw-semibold clinic-text-xs"
                >
                    {{ label }}
                </div>

                <button
                    v-for="cell in cells"
                    :key="cell.key"
                    type="button"
                    :disabled="!cell.inCurrentMonth"
                    class="clinic-calendar-day clinic-tabular"
                    :class="{
                        'is-outside': !cell.inCurrentMonth,
                        'is-today': cell.inCurrentMonth && cell.isToday,
                        'is-selected':
                            cell.inCurrentMonth &&
                            !cell.isToday &&
                            cell.isSelected,
                    }"
                    @click="cell.inCurrentMonth && emit('select-day', cell.day)"
                >
                    <span>{{ cell.day }}</span>
                    <span
                        v-if="cell.hasEvent"
                        class="clinic-calendar-dot"
                        :class="cell.isToday ? 'is-on-primary' : ''"
                    />
                </button>
            </div>

            <div
                class="d-flex align-items-center justify-content-between border-top border-secondary-subtle mt-3 pt-3 text-body-secondary clinic-text-xs"
            >
                <div class="d-flex align-items-center gap-3">
                    <span class="d-inline-flex align-items-center gap-1">
                        <span class="clinic-legend-dot bg-primary" />
                        Hoy
                    </span>
                    <span class="d-inline-flex align-items-center gap-1">
                        <span class="clinic-legend-dot bg-warning" />
                        Con cita o control
                    </span>
                </div>
                <span v-if="selectedDay" class="fw-semibold text-body">
                    Día {{ selectedDay }}
                </span>
            </div>
        </div>
    </section>
</template>

<style scoped>
.clinic-calendar-grid {
    display: grid;
    grid-template-columns: repeat(7, minmax(0, 1fr));
    gap: 0.25rem;
}

.clinic-calendar-day {
    position: relative;
    margin: 0 auto;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2.25rem;
    height: 2.25rem;
    border: 1px solid transparent;
    border-radius: var(--bs-border-radius);
    background-color: transparent;
    color: var(--bs-body-color);
    font-size: var(--clinic-text-xs);
    font-weight: 500;
    cursor: pointer;
    transition:
        color var(--clinic-duration-fast) var(--clinic-ease-out),
        background-color var(--clinic-duration-fast) var(--clinic-ease-out),
        border-color var(--clinic-duration-fast) var(--clinic-ease-out),
        transform var(--clinic-duration-fast) var(--clinic-ease-out);
}

.clinic-calendar-day:hover:not(:disabled) {
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
}

.clinic-calendar-day:active:not(:disabled) {
    transform: scale(0.96);
}

.clinic-calendar-day:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.clinic-calendar-day.is-outside {
    cursor: default;
    color: var(--bs-secondary-color);
    opacity: 0.45;
}

.clinic-calendar-day.is-today {
    background-color: var(--bs-primary);
    color: #ffffff;
    font-weight: 700;
    box-shadow: var(--clinic-shadow-xs);
}

[data-bs-theme='dark'] .clinic-calendar-day.is-today,
.dark .clinic-calendar-day.is-today {
    color: #0f172a;
}

.clinic-calendar-day.is-selected {
    border-color: var(--bs-primary);
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    font-weight: 700;
}

.clinic-calendar-dot {
    position: absolute;
    bottom: 0.25rem;
    width: 0.25rem;
    height: 0.25rem;
    border-radius: 9999px;
    background-color: var(--bs-warning);
}

.clinic-calendar-dot.is-on-primary {
    background-color: currentColor;
}

.clinic-legend-dot {
    display: inline-block;
    width: 0.5rem;
    height: 0.5rem;
    border-radius: 9999px;
}

@media (prefers-reduced-motion: reduce) {
    .clinic-calendar-day {
        transition: none;
    }

    .clinic-calendar-day:active:not(:disabled) {
        transform: none;
    }
}
</style>
