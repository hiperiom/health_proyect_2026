<script setup lang="ts">
import { computed } from 'vue';
import type {
    DailySlotSummary,
    NonWorkingDayModel,
} from '@/types/appointment_organizer';

const props = defineProps<{
    rangeStart: string;
    rangeEnd: string;
    dailySummary: Record<string, DailySlotSummary>;
    nonWorkingDays: NonWorkingDayModel[];
    selectedSpecialtyId: number | null;
    selectedDoctorId: number | null;
}>();

const emit = defineEmits<{
    openDay: [date: string];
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

const SHORT_DAYS = ['L', 'M', 'X', 'J', 'V', 'S', 'D'];

function parseIso(iso: string): Date {
    const [y, m, d] = iso.split('-').map(Number);

    return new Date(y, m - 1, d);
}

function toIso(date: Date): string {
    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
}

const todayIso = toIso(new Date());

const months = computed(() => {
    const start = parseIso(props.rangeStart);
    const end = parseIso(props.rangeEnd);
    const result = [];

    let y = start.getFullYear();
    let m = start.getMonth();
    const endKey = end.getFullYear() * 12 + end.getMonth();

    while (y * 12 + m <= endKey) {
        const first = new Date(y, m, 1);
        const last = new Date(y, m + 1, 0);
        const leadingBlanks = (first.getDay() + 6) % 7;

        const days: Array<{
            iso: string;
            dayNum: number;
            isToday: boolean;
            publicCount: number;
            privateCount: number;
            nonWorkingTitle: string | null;
        }> = [];

        let monthPublic = 0;
        let monthPrivate = 0;

        for (let d = 1; d <= last.getDate(); d++) {
            const iso = toIso(new Date(y, m, d));
            const mmdd = iso.slice(5);
            const summary = props.dailySummary[iso];
            const pub = summary?.publicCount ?? 0;
            const priv = summary?.privateCount ?? 0;
            monthPublic += pub;
            monthPrivate += priv;

            const nwd = props.nonWorkingDays.find((item) => {
                const matchesDate =
                    item.date === iso ||
                    (item.isRecurring && item.date.slice(5) === mmdd);
                if (!matchesDate) return false;
                const matchesSpec =
                    item.medicalSpecialtyId === null ||
                    (props.selectedSpecialtyId !== null &&
                        item.medicalSpecialtyId === props.selectedSpecialtyId);
                const matchesDoc =
                    item.doctorId === null ||
                    (props.selectedDoctorId !== null &&
                        item.doctorId === props.selectedDoctorId);

                return matchesSpec && matchesDoc;
            });

            days.push({
                iso,
                dayNum: d,
                isToday: iso === todayIso,
                publicCount: pub,
                privateCount: priv,
                nonWorkingTitle: nwd?.title ?? null,
            });
        }

        result.push({
            key: `${y}-${m}`,
            title: `${MONTH_NAMES[m]} ${y}`,
            leadingBlanks,
            days,
            monthPublic,
            monthPrivate,
        });

        m += 1;
        if (m > 11) {
            m = 0;
            y += 1;
        }
    }

    return result;
});
</script>

<template>
    <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
        <div
            v-for="month in months"
            :key="month.key"
            class="rounded-xl border border-border bg-card p-4 shadow-xs"
        >
            <div class="mb-3 flex items-center justify-between gap-2">
                <h3 class="text-sm font-semibold text-foreground">
                    {{ month.title }}
                </h3>
                <div
                    class="flex items-center gap-1.5 text-[11px] font-medium tabular-nums"
                >
                    <span
                        class="rounded-full bg-primary/10 px-2 py-0.5 text-primary"
                    >
                        {{ month.monthPublic }} púb.
                    </span>
                    <span
                        v-if="month.monthPrivate > 0"
                        class="rounded-full bg-amber-500/15 px-2 py-0.5 text-amber-700 dark:text-amber-400"
                    >
                        {{ month.monthPrivate }} priv.
                    </span>
                </div>
            </div>

            <div class="mb-1 grid grid-cols-7 text-center">
                <span
                    v-for="label in SHORT_DAYS"
                    :key="label"
                    class="text-[10px] font-semibold text-muted-foreground"
                >
                    {{ label }}
                </span>
            </div>

            <div class="grid grid-cols-7 gap-1">
                <span
                    v-for="blank in month.leadingBlanks"
                    :key="`b-${blank}`"
                />

                <button
                    v-for="day in month.days"
                    :key="day.iso"
                    type="button"
                    class="relative flex h-9 flex-col items-center justify-center rounded-md text-xs font-medium transition-colors tabular-nums"
                    :class="[
                        day.isToday
                            ? 'bg-primary text-primary-foreground'
                            : day.nonWorkingTitle
                              ? 'bg-destructive/15 text-destructive hover:bg-destructive/20'
                              : day.publicCount + day.privateCount > 0
                                ? 'bg-primary/10 text-foreground hover:bg-primary/20'
                                : 'text-muted-foreground hover:bg-muted/60',
                    ]"
                    :title="
                        day.nonWorkingTitle
                            ? `No laborable: ${day.nonWorkingTitle}`
                            : `${day.iso}: ${day.publicCount} públicos, ${day.privateCount} privados`
                    "
                    @click="emit('openDay', day.iso)"
                >
                    <span>{{ day.dayNum }}</span>
                    <span
                        v-if="
                            !day.nonWorkingTitle &&
                            (day.publicCount > 0 || day.privateCount > 0)
                        "
                        class="mt-0.5 flex items-center gap-0.5"
                    >
                        <span
                            v-if="day.publicCount > 0"
                            class="size-1 rounded-full"
                            :class="
                                day.isToday
                                    ? 'bg-primary-foreground'
                                    : 'bg-primary'
                            "
                        />
                        <span
                            v-if="day.privateCount > 0"
                            class="size-1 rounded-full bg-amber-500"
                        />
                    </span>
                </button>
            </div>
        </div>
    </div>
</template>
