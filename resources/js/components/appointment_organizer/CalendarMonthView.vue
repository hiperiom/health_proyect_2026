<script setup lang="ts">
import { CalendarOff, Coffee, Globe, Lock } from '@lucide/vue';
import { computed, ref } from 'vue';
import type {
    AppointmentSlotModel,
    NonWorkingDayModel,
} from '@/types/appointment_organizer';

const props = defineProps<{
    anchorDate: string;
    slots: AppointmentSlotModel[];
    nonWorkingDays: NonWorkingDayModel[];
    selectedSpecialtyId: number | null;
    selectedDoctorId: number | null;
}>();

const emit = defineEmits<{
    selectSlot: [slot: AppointmentSlotModel];
    openDay: [date: string];
    moveSlotToDate: [payload: { slot: AppointmentSlotModel; slotDate: string }];
}>();

const HEADERS = ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'];

function parseIso(iso: string): Date {
    const [y, m, d] = iso.split('-').map(Number);

    return new Date(y, m - 1, d);
}

function toIso(date: Date): string {
    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
}

function format12h(time: string): string {
    const [hStr, mStr] = time.split(':');
    const h = Number(hStr);
    const ampm = h >= 12 ? 'PM' : 'AM';
    const displayH = h % 12 === 0 ? 12 : h % 12;

    return `${displayH}:${mStr} ${ampm}`;
}

const todayIso = toIso(new Date());

const slotsByDate = computed<Record<string, AppointmentSlotModel[]>>(() => {
    const map: Record<string, AppointmentSlotModel[]> = {};
    for (const slot of props.slots) {
        if (!map[slot.slotDate]) {
            map[slot.slotDate] = [];
        }
        map[slot.slotDate].push(slot);
    }

    return map;
});

const calendarCells = computed<
    Array<{
        iso: string;
        dayNum: number;
        inCurrentMonth: boolean;
        isToday: boolean;
        nonWorking: NonWorkingDayModel | null;
        slots: AppointmentSlotModel[];
        publicCount: number;
        privateCount: number;
    }>
>(() => {
    const anchor = parseIso(props.anchorDate);
    const month = anchor.getMonth();
    const firstOfMonth = new Date(anchor.getFullYear(), month, 1);
    const lastOfMonth = new Date(anchor.getFullYear(), month + 1, 0);

    // Start grid on Monday (ISO week)
    const startOffset = (firstOfMonth.getDay() + 6) % 7;
    const gridStart = new Date(firstOfMonth);
    gridStart.setDate(firstOfMonth.getDate() - startOffset);

    const endOffset = (7 - ((lastOfMonth.getDay() + 6) % 7) - 1) % 7;
    const gridEnd = new Date(lastOfMonth);
    gridEnd.setDate(lastOfMonth.getDate() + endOffset);

    const cells = [];
    const cursor = new Date(gridStart);
    while (cursor <= gridEnd) {
        const iso = toIso(cursor);
        const mmdd = iso.slice(5);
        const daySlots = slotsByDate.value[iso] ?? [];
        const nonWorking =
            props.nonWorkingDays.find((nwd) => {
                const matchesDate =
                    nwd.date === iso ||
                    (nwd.isRecurring && nwd.date.slice(5) === mmdd);
                if (!matchesDate) {
                    return false;
                }
                const matchesSpec =
                    nwd.medicalSpecialtyId === null ||
                    (props.selectedSpecialtyId !== null &&
                        nwd.medicalSpecialtyId === props.selectedSpecialtyId);
                const matchesDoc =
                    nwd.doctorId === null ||
                    (props.selectedDoctorId !== null &&
                        nwd.doctorId === props.selectedDoctorId);

                return matchesSpec && matchesDoc;
            }) ?? null;

        cells.push({
            iso,
            dayNum: cursor.getDate(),
            inCurrentMonth: cursor.getMonth() === month,
            isToday: iso === todayIso,
            nonWorking,
            slots: daySlots,
            publicCount: daySlots.filter(
                (s) => s.slotType === 'attention' && s.visibility === 'public',
            ).length,
            privateCount: daySlots.filter(
                (s) => s.slotType === 'attention' && s.visibility === 'private',
            ).length,
        });

        cursor.setDate(cursor.getDate() + 1);
    }

    return cells;
});

const draggedSlot = ref<AppointmentSlotModel | null>(null);
const dragOverIso = ref<string | null>(null);

function onDragStart(event: DragEvent, slot: AppointmentSlotModel): void {
    draggedSlot.value = slot;
    if (event.dataTransfer) {
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', String(slot.id));
    }
}

function onDrop(event: DragEvent, iso: string, blocked: boolean): void {
    event.preventDefault();
    dragOverIso.value = null;

    const slot = draggedSlot.value;
    draggedSlot.value = null;

    if (blocked || !slot || slot.slotDate === iso) {
        return;
    }

    emit('moveSlotToDate', { slot, slotDate: iso });
}
</script>

<template>
    <div class="card clinic-glass-surface month-card">
        <div class="month-scroll">
            <div class="month-inner">
                <div class="month-header-grid">
                    <div
                        v-for="label in HEADERS"
                        :key="label"
                        class="month-header-cell"
                    >
                        {{ label }}
                    </div>
                </div>

                <div class="month-body-grid">
                    <div
                        v-for="cell in calendarCells"
                        :key="cell.iso"
                        class="month-cell"
                        :class="{
                            'is-outside': !cell.inCurrentMonth,
                            'is-today': cell.isToday,
                            'is-nonworking': Boolean(cell.nonWorking),
                            'is-drag-over': dragOverIso === cell.iso,
                        }"
                        role="button"
                        tabindex="0"
                        :aria-label="`Abrir día ${cell.iso}`"
                        @click="emit('openDay', cell.iso)"
                        @keydown.enter.prevent="emit('openDay', cell.iso)"
                        @dragover="
                            !cell.nonWorking &&
                                draggedSlot &&
                                ($event.preventDefault(),
                                (dragOverIso = cell.iso))
                        "
                        @dragleave="dragOverIso = null"
                        @drop="
                            onDrop($event, cell.iso, Boolean(cell.nonWorking))
                        "
                    >
                        <div class="d-flex align-items-center justify-content-between gap-1 mb-2">
                            <span
                                class="month-day-num clinic-tabular"
                                :class="{
                                    'is-today': cell.isToday,
                                    'is-outside':
                                        !cell.isToday && !cell.inCurrentMonth,
                                }"
                            >
                                {{ cell.dayNum }}
                            </span>

                            <div
                                v-if="
                                    cell.publicCount > 0 ||
                                    cell.privateCount > 0
                                "
                                class="d-flex align-items-center gap-1 clinic-tabular"
                            >
                                <span
                                    v-if="cell.publicCount > 0"
                                    class="month-count-pill is-public"
                                    title="Cupos públicos"
                                >
                                    {{ cell.publicCount }}P
                                </span>
                                <span
                                    v-if="cell.privateCount > 0"
                                    class="month-count-pill is-private"
                                    title="Cupos privados"
                                >
                                    {{ cell.privateCount }}Pr
                                </span>
                            </div>
                        </div>

                        <div
                            v-if="cell.nonWorking"
                            class="month-nwd-chip mb-1"
                            :title="cell.nonWorking.title"
                        >
                            <CalendarOff :size="11" class="flex-shrink-0" aria-hidden="true" />
                            <span class="text-truncate">{{
                                cell.nonWorking.title
                            }}</span>
                        </div>

                        <div class="d-flex flex-column gap-1">
                            <div
                                v-for="slot in cell.slots.slice(0, 3)"
                                :key="slot.id"
                                draggable="true"
                                class="month-slot-chip"
                                :class="
                                    slot.slotType === 'break'
                                        ? 'is-break'
                                        : slot.visibility === 'private'
                                          ? 'is-private'
                                          : 'is-public'
                                "
                                @dragstart="onDragStart($event, slot)"
                                @dragend="draggedSlot = null"
                                @click.stop="emit('selectSlot', slot)"
                            >
                                <Coffee
                                    v-if="slot.slotType === 'break'"
                                    :size="11"
                                    class="flex-shrink-0"
                                    aria-hidden="true"
                                />
                                <Lock
                                    v-else-if="slot.visibility === 'private'"
                                    :size="11"
                                    class="flex-shrink-0 month-icon-private"
                                    aria-hidden="true"
                                />
                                <Globe
                                    v-else
                                    :size="11"
                                    class="flex-shrink-0 month-icon-public"
                                    aria-hidden="true"
                                />
                                <span class="text-truncate clinic-tabular">
                                    {{ format12h(slot.startTime) }}
                                    {{
                                        slot.slotType === 'break'
                                            ? 'Descanso'
                                            : slot.medicalSpecialtyName
                                    }}
                                </span>
                            </div>

                            <p
                                v-if="cell.slots.length > 3"
                                class="month-more-label clinic-tabular mb-0"
                            >
                                +{{ cell.slots.length - 3 }} bloque(s) más
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<style scoped>
.month-card {
    display: flex;
    flex-direction: column;
    min-height: 0;
    overflow: hidden;
    border: 1px solid var(--bs-border-color);
    border-radius: var(--bs-border-radius-xl, 0.75rem);
}

.month-scroll {
    overflow-x: auto;
}

.month-inner {
    min-width: 48rem;
}

.month-header-grid {
    display: grid;
    grid-template-columns: repeat(7, minmax(0, 1fr));
    border-bottom: 1px solid var(--bs-border-color);
    background-color: var(--bs-tertiary-bg);
    text-align: center;
}

.month-header-cell {
    padding: 0.65rem 0.25rem;
    font-size: var(--clinic-text-xs);
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: var(--bs-secondary-color);
}

.month-body-grid {
    display: grid;
    grid-template-columns: repeat(7, minmax(0, 1fr));
}

.month-cell {
    display: flex;
    flex-direction: column;
    min-height: 7.5rem;
    padding: 0.5rem;
    border-right: 1px solid var(--bs-border-color);
    border-bottom: 1px solid var(--bs-border-color);
    cursor: pointer;
    transition: background-color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out);
}

.month-cell:nth-child(7n) {
    border-right: 0;
}

.month-cell:hover {
    background-color: rgba(var(--bs-primary-rgb), 0.06);
}

.month-cell:focus-visible {
    outline: 0;
    box-shadow: inset 0 0 0 2px var(--bs-primary);
}

.month-cell.is-outside {
    background-color: rgba(var(--bs-secondary-rgb), 0.05);
    color: var(--bs-secondary-color);
}

.month-cell.is-today {
    background-color: rgba(var(--bs-primary-rgb), 0.07);
}

.month-cell.is-nonworking {
    background-color: rgba(var(--bs-danger-rgb), 0.05);
}

.month-cell.is-drag-over {
    background-color: rgba(var(--bs-primary-rgb), 0.14);
    outline: 2px dashed var(--bs-primary);
    outline-offset: -2px;
}

.month-day-num {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 1.65rem;
    height: 1.65rem;
    border-radius: 9999px;
    font-size: var(--clinic-text-xs);
    font-weight: 600;
    color: var(--bs-body-color);
}

.month-day-num.is-today {
    background-color: var(--bs-primary);
    color: var(--clinic-primary-fg, var(--bs-white));
}

.month-day-num.is-outside {
    color: var(--bs-secondary-color);
}

.month-count-pill {
    padding: 0.05rem 0.35rem;
    border-radius: 0.25rem;
    font-size: 0.65rem;
    font-weight: 600;
}

.month-count-pill.is-public {
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
}

.month-count-pill.is-private {
    background-color: var(--bs-warning-bg-subtle);
    color: var(--bs-warning-text-emphasis);
}

.month-nwd-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    padding: 0.15rem 0.4rem;
    border-radius: 0.3rem;
    background-color: var(--bs-danger-bg-subtle);
    color: var(--bs-danger-text-emphasis);
    border: 1px solid var(--bs-danger-border-subtle);
    font-size: 0.65rem;
    font-weight: 600;
}

.month-slot-chip {
    display: flex;
    align-items: center;
    gap: 0.3rem;
    min-width: 0;
    padding: 0.18rem 0.4rem;
    border-radius: 0.3rem;
    border: 1px solid transparent;
    font-size: 0.69rem;
    font-weight: 500;
    cursor: grab;
    color: var(--bs-body-color);
}

.month-slot-chip.is-public {
    background-color: rgba(var(--bs-primary-rgb), 0.12);
    border-color: var(--bs-primary-border-subtle);
}

.month-slot-chip.is-private {
    background-color: rgba(var(--bs-warning-rgb), 0.16);
    border-color: var(--bs-warning-border-subtle);
}

.month-slot-chip.is-break {
    background-color: var(--bs-tertiary-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-secondary-color);
}

.month-icon-public {
    color: var(--bs-primary-text-emphasis);
}

.month-icon-private {
    color: var(--bs-warning-text-emphasis);
}

.month-more-label {
    padding: 0 0.25rem;
    font-size: 0.65rem;
    font-weight: 600;
    color: var(--bs-secondary-color);
}

@media (prefers-reduced-motion: reduce) {
    .month-cell {
        transition: none;
    }
}
</style>
