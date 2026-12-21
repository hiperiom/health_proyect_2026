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
                if (!matchesDate) {
                    return false;
                }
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
    <div class="multimonth-grid">
        <div
            v-for="month in months"
            :key="month.key"
            class="card clinic-glass-surface multimonth-card"
        >
            <div class="d-flex align-items-center justify-content-between gap-2 mb-3">
                <h3 class="clinic-text-sm fw-semibold text-body mb-0">
                    {{ month.title }}
                </h3>
                <div class="d-flex align-items-center gap-1 clinic-tabular">
                    <span class="badge rounded-pill multimonth-pill-public">
                        {{ month.monthPublic }} púb.
                    </span>
                    <span
                        v-if="month.monthPrivate > 0"
                        class="badge rounded-pill multimonth-pill-private"
                    >
                        {{ month.monthPrivate }} priv.
                    </span>
                </div>
            </div>

            <div class="multimonth-weekdays mb-1">
                <span
                    v-for="label in SHORT_DAYS"
                    :key="label"
                    class="multimonth-weekday"
                >
                    {{ label }}
                </span>
            </div>

            <div class="multimonth-days">
                <span
                    v-for="blank in month.leadingBlanks"
                    :key="`b-${blank}`"
                />

                <button
                    v-for="day in month.days"
                    :key="day.iso"
                    type="button"
                    class="multimonth-day-btn clinic-tabular"
                    :class="{
                        'is-today': day.isToday,
                        'is-nonworking': !day.isToday && Boolean(day.nonWorkingTitle),
                        'has-slots':
                            !day.isToday &&
                            !day.nonWorkingTitle &&
                            day.publicCount + day.privateCount > 0,
                    }"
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
                        class="multimonth-dots"
                        aria-hidden="true"
                    >
                        <span
                            v-if="day.publicCount > 0"
                            class="multimonth-dot"
                            :class="day.isToday ? 'is-today' : 'is-public'"
                        />
                        <span
                            v-if="day.privateCount > 0"
                            class="multimonth-dot is-private"
                        />
                    </span>
                </button>
            </div>
        </div>
    </div>
</template>

<style scoped>
.multimonth-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(17.5rem, 1fr));
    gap: 1rem;
}

.multimonth-card {
    padding: 1rem;
    border: 1px solid var(--bs-border-color);
    border-radius: var(--bs-border-radius-xl, 0.75rem);
}

.multimonth-pill-public {
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    border: 1px solid var(--bs-primary-border-subtle);
    font-size: 0.68rem;
    font-weight: 600;
}

.multimonth-pill-private {
    background-color: var(--bs-warning-bg-subtle);
    color: var(--bs-warning-text-emphasis);
    border: 1px solid var(--bs-warning-border-subtle);
    font-size: 0.68rem;
    font-weight: 600;
}

.multimonth-weekdays,
.multimonth-days {
    display: grid;
    grid-template-columns: repeat(7, minmax(0, 1fr));
    gap: 0.25rem;
    text-align: center;
}

.multimonth-weekday {
    font-size: 0.68rem;
    font-weight: 600;
    color: var(--bs-secondary-color);
}

.multimonth-day-btn {
    position: relative;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    min-height: 2.35rem;
    padding: 0.15rem;
    border: 1px solid transparent;
    border-radius: var(--bs-border-radius);
    background-color: transparent;
    color: var(--bs-secondary-color);
    font-size: var(--clinic-text-xs);
    font-weight: 500;
    cursor: pointer;
    transition:
        background-color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        border-color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        transform 120ms var(--clinic-ease-out, ease-out);
}

.multimonth-day-btn:hover {
    background-color: var(--bs-tertiary-bg);
    color: var(--bs-body-color);
}

.multimonth-day-btn:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width, 3px) var(--bs-focus-ring-color);
}

.multimonth-day-btn:active {
    transform: scale(0.96);
}

.multimonth-day-btn:disabled {
    cursor: not-allowed;
    opacity: 0.5;
}

.multimonth-day-btn.has-slots {
    background-color: rgba(var(--bs-primary-rgb), 0.12);
    color: var(--bs-body-color);
    font-weight: 600;
}

.multimonth-day-btn.has-slots:hover {
    background-color: rgba(var(--bs-primary-rgb), 0.2);
}

.multimonth-day-btn.is-nonworking {
    background-color: var(--bs-danger-bg-subtle);
    color: var(--bs-danger-text-emphasis);
}

.multimonth-day-btn.is-nonworking:hover {
    background-color: rgba(var(--bs-danger-rgb), 0.22);
}

.multimonth-day-btn.is-today {
    background-color: var(--bs-primary);
    color: var(--clinic-primary-fg, var(--bs-white));
    font-weight: 700;
}

.multimonth-dots {
    display: inline-flex;
    align-items: center;
    gap: 0.18rem;
    margin-top: 0.15rem;
}

.multimonth-dot {
    width: 0.28rem;
    height: 0.28rem;
    border-radius: 9999px;
}

.multimonth-dot.is-public {
    background-color: var(--bs-primary);
}

.multimonth-dot.is-private {
    background-color: var(--bs-warning);
}

.multimonth-dot.is-today {
    background-color: var(--clinic-primary-fg, var(--bs-white));
}

@media (prefers-reduced-motion: reduce) {
    .multimonth-day-btn {
        transition: none;
    }

    .multimonth-day-btn:active {
        transform: none;
    }
}
</style>
