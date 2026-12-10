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
    <section
        class="flex flex-col overflow-hidden rounded-2xl border border-border bg-card shadow-xs"
    >
        <div
            class="flex items-center justify-between gap-2 border-b border-border px-5 py-4"
        >
            <div class="flex items-center gap-2">
                <CalendarDays class="h-4 w-4 text-primary" />
                <h2 class="text-sm font-bold text-foreground">Calendario</h2>
            </div>

            <Button
                v-if="!isCurrentMonth"
                type="button"
                variant="ghost"
                size="sm"
                class="h-7 px-2 text-xs text-primary"
                @click="goToday"
            >
                Hoy
            </Button>
        </div>

        <div class="p-5">
            <div class="mb-4 flex items-center justify-between">
                <span class="text-sm font-bold text-foreground">
                    {{ monthTitle }}
                </span>

                <div class="flex items-center gap-1.5">
                    <Button
                        type="button"
                        variant="outline"
                        size="icon"
                        class="h-8 w-8"
                        aria-label="Mes anterior"
                        @click="prevMonth"
                    >
                        <ChevronLeft class="h-4 w-4" />
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="icon"
                        class="h-8 w-8"
                        aria-label="Mes siguiente"
                        @click="nextMonth"
                    >
                        <ChevronRight class="h-4 w-4" />
                    </Button>
                </div>
            </div>

            <div class="grid grid-cols-7 gap-1 text-center">
                <div
                    v-for="label in DAY_LABELS"
                    :key="label"
                    class="py-1.5 text-[11px] font-semibold text-muted-foreground"
                >
                    {{ label }}
                </div>

                <button
                    v-for="cell in cells"
                    :key="cell.key"
                    type="button"
                    :disabled="!cell.inCurrentMonth"
                    class="relative mx-auto flex h-9 w-9 items-center justify-center rounded-lg text-xs font-medium transition-colors"
                    :class="[
                        !cell.inCurrentMonth
                            ? 'cursor-default text-muted-foreground/35'
                            : cell.isToday
                              ? 'bg-primary font-bold text-primary-foreground shadow-xs'
                              : cell.isSelected
                                ? 'border border-primary bg-primary/15 font-bold text-primary'
                                : 'text-foreground/85 hover:bg-primary/10 hover:text-primary',
                    ]"
                    @click="cell.inCurrentMonth && emit('select-day', cell.day)"
                >
                    <span>{{ cell.day }}</span>
                    <span
                        v-if="cell.hasEvent"
                        class="absolute bottom-1 h-1 w-1 rounded-full"
                        :class="
                            cell.isToday
                                ? 'bg-primary-foreground'
                                : 'bg-amber-500'
                        "
                    />
                </button>
            </div>

            <div
                class="mt-4 flex items-center justify-between border-t border-border pt-3 text-[11px] text-muted-foreground"
            >
                <div class="flex items-center gap-3">
                    <span class="inline-flex items-center gap-1.5">
                        <span class="h-2 w-2 rounded-full bg-primary" />
                        Hoy
                    </span>
                    <span class="inline-flex items-center gap-1.5">
                        <span class="h-2 w-2 rounded-full bg-amber-500" />
                        Con cita o control
                    </span>
                </div>
                <span v-if="selectedDay" class="font-semibold text-foreground">
                    Día {{ selectedDay }}
                </span>
            </div>
        </div>
    </section>
</template>
