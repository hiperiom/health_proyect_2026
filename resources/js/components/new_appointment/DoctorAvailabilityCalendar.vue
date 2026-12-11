<script setup lang="ts">
import {
    Building2,
    CalendarDays,
    ChevronLeft,
    ChevronRight,
    Clock,
    Loader2,
} from '@lucide/vue';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import type {
    DoctorAvailabilityResponse,
    DoctorAvailableSlot,
} from '@/types/new_appointment';

const props = defineProps<{
    availability: DoctorAvailabilityResponse | null;
    loading: boolean;
    activeMonth: string;
    selectedDate: string;
    selectedSlotId: number | null;
    today: string;
}>();

const emit = defineEmits<{
    'change-month': [month: string];
    'select-date': [date: string];
    'select-slot': [slot: DoctorAvailableSlot];
}>();

const WEEKDAYS = ['Lu', 'Ma', 'Mi', 'Ju', 'Vi', 'Sá', 'Do'];

interface CalendarCell {
    key: string;
    date: string | null;
    dayNumber: number | null;
    slotsCount: number;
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

    const cells: CalendarCell[] = [];

    for (let i = 0; i < startOffset; i += 1) {
        cells.push({
            key: `pad-start-${i}`,
            date: null,
            dayNumber: null,
            slotsCount: 0,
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

        cells.push({
            key: dateStr,
            date: dateStr,
            dayNumber: day,
            slotsCount: slots.length,
            isAvailable: slots.length > 0,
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

const availableDaysInMonthCount = computed(
    () => Object.keys(props.availability?.days ?? {}).length,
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
    <div class="grid grid-cols-1 gap-5 lg:grid-cols-12">
        <!-- Panel izquierdo: Calendario mensual con días disponibles -->
        <div class="space-y-3 rounded-xl bg-muted/30 p-4 lg:col-span-7">
            <div class="flex items-center justify-between gap-2">
                <Button
                    type="button"
                    variant="outline"
                    size="icon"
                    class="size-8 bg-card"
                    :disabled="!canGoPrevMonth || loading"
                    aria-label="Mes anterior"
                    @click="shiftMonth(-1)"
                >
                    <ChevronLeft class="size-4" />
                </Button>

                <div class="text-center">
                    <p class="text-sm font-semibold text-foreground">
                        {{ monthTitle }}
                    </p>
                    <p
                        v-if="!loading"
                        class="text-[11px] text-muted-foreground tabular-nums"
                    >
                        {{ availableDaysInMonthCount }}
                        {{
                            availableDaysInMonthCount === 1
                                ? 'día con cupos'
                                : 'días con cupos'
                        }}
                    </p>
                </div>

                <Button
                    type="button"
                    variant="outline"
                    size="icon"
                    class="size-8 bg-card"
                    :disabled="loading"
                    aria-label="Mes siguiente"
                    @click="shiftMonth(1)"
                >
                    <ChevronRight class="size-4" />
                </Button>
            </div>

            <!-- Cabecera días de la semana -->
            <div class="grid grid-cols-7 gap-1 text-center">
                <span
                    v-for="weekday in WEEKDAYS"
                    :key="weekday"
                    class="py-1 text-[11px] font-semibold text-muted-foreground"
                >
                    {{ weekday }}
                </span>
            </div>

            <!-- Grilla de días -->
            <div v-if="loading" class="grid grid-cols-7 gap-1.5 py-2">
                <div
                    v-for="n in 35"
                    :key="n"
                    class="h-10 animate-pulse rounded-lg bg-muted"
                />
            </div>

            <div v-else class="grid grid-cols-7 gap-1.5">
                <template v-for="cell in calendarCells" :key="cell.key">
                    <div v-if="cell.dayNumber === null" class="h-10" />
                    <button
                        v-else
                        type="button"
                        :disabled="!cell.isAvailable"
                        :aria-pressed="cell.isSelected"
                        :aria-label="
                            cell.isAvailable
                                ? `${cell.date} (${cell.slotsCount} horarios disponibles)`
                                : `${cell.date} no disponible`
                        "
                        class="relative flex h-10 flex-col items-center justify-center rounded-lg text-xs font-medium tabular-nums transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        :class="[
                            cell.isSelected
                                ? 'bg-primary font-semibold text-primary-foreground shadow-xs'
                                : cell.isAvailable
                                  ? 'cursor-pointer bg-card text-foreground ring-1 ring-border hover:bg-primary/10 hover:text-primary hover:ring-primary/40'
                                  : 'cursor-not-allowed text-muted-foreground/40 line-through',
                            cell.isToday && !cell.isSelected
                                ? 'ring-1 ring-primary/60'
                                : '',
                        ]"
                        @click="handleDayClick(cell)"
                    >
                        <span>{{ cell.dayNumber }}</span>
                        <span
                            v-if="cell.isAvailable"
                            class="mt-0.5 size-1 rounded-full"
                            :class="
                                cell.isSelected
                                    ? 'bg-primary-foreground'
                                    : 'bg-primary'
                            "
                        />
                    </button>
                </template>
            </div>

            <!-- Leyenda compacta -->
            <div
                class="flex flex-wrap items-center gap-x-4 gap-y-1 border-t border-border/70 pt-2.5 text-[11px] text-muted-foreground"
            >
                <span class="inline-flex items-center gap-1.5">
                    <span class="size-2 rounded-full bg-primary" />
                    Día disponible
                </span>
                <span class="inline-flex items-center gap-1.5">
                    <span
                        class="size-2 rounded-full bg-muted-foreground/30"
                    />
                    Feriado, copado o sin agenda
                </span>
            </div>
        </div>

        <!-- Panel derecho: Horas disponibles del día seleccionado -->
        <div
            class="flex flex-col rounded-xl bg-muted/30 p-4 lg:col-span-5"
        >
            <div class="flex items-center gap-2 border-b border-border/70 pb-3">
                <Clock class="size-4 shrink-0 text-primary" />
                <div class="min-w-0">
                    <p class="text-xs font-semibold text-foreground">
                        Horarios disponibles
                    </p>
                    <p class="truncate text-[11px] text-muted-foreground">
                        {{
                            formattedSelectedDate ||
                            'Selecciona un día disponible'
                        }}
                    </p>
                </div>
            </div>

            <div
                v-if="loading"
                class="flex flex-1 items-center justify-center gap-2 py-10 text-xs text-muted-foreground"
            >
                <Loader2 class="size-4 animate-spin text-primary" />
                <span>Consultando agenda del médico...</span>
            </div>

            <div
                v-else-if="selectedDate && slotsForSelectedDate.length > 0"
                class="mt-3 grid grid-cols-2 gap-2"
            >
                <button
                    v-for="slot in slotsForSelectedDate"
                    :key="slot.slot_id"
                    type="button"
                    :aria-pressed="selectedSlotId === slot.slot_id"
                    class="flex flex-col items-start rounded-lg px-3 py-2 text-left transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    :class="
                        selectedSlotId === slot.slot_id
                            ? 'bg-primary text-primary-foreground shadow-xs'
                            : 'bg-card text-foreground ring-1 ring-border hover:bg-primary/10 hover:text-primary hover:ring-primary/40'
                    "
                    @click="emit('select-slot', slot)"
                >
                    <span class="text-xs font-semibold tabular-nums">
                        {{ slot.label }}
                    </span>
                    <span
                        v-if="slot.consulting_room"
                        class="mt-0.5 flex max-w-full items-center gap-1 truncate text-[10px]"
                        :class="
                            selectedSlotId === slot.slot_id
                                ? 'text-primary-foreground/85'
                                : 'text-muted-foreground'
                        "
                    >
                        <Building2 class="size-2.5 shrink-0" />
                        <span class="truncate">{{ slot.consulting_room }}</span>
                    </span>
                </button>
            </div>

            <div
                v-else-if="availableDaysInMonthCount === 0"
                class="flex flex-1 flex-col items-center justify-center gap-2 py-8 text-center text-xs text-muted-foreground"
            >
                <CalendarDays class="size-6 opacity-50" />
                <p class="max-w-[220px]">
                    Este médico no tiene cupos libres en {{ monthTitle }}.
                    Prueba avanzar al mes siguiente.
                </p>
            </div>

            <div
                v-else
                class="flex flex-1 flex-col items-center justify-center gap-2 py-8 text-center text-xs text-muted-foreground"
            >
                <CalendarDays class="size-6 opacity-50" />
                <p class="max-w-[220px]">
                    Haz clic en uno de los días habilitados del calendario para
                    ver sus horas disponibles.
                </p>
            </div>
        </div>
    </div>
</template>
