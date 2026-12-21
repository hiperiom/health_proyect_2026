<script setup lang="ts">
import { CalendarOff, Coffee, Globe, GripHorizontal, Lock } from '@lucide/vue';
import { computed, onBeforeUnmount, ref } from 'vue';
import type {
    AppointmentSlotModel,
    NonWorkingDayModel,
} from '@/types/appointment_organizer';

const props = defineProps<{
    rangeStart: string;
    rangeEnd: string;
    slots: AppointmentSlotModel[];
    nonWorkingDays: NonWorkingDayModel[];
    selectedSpecialtyId: number | null;
    selectedDoctorId: number | null;
}>();

const emit = defineEmits<{
    selectSlot: [slot: AppointmentSlotModel];
    createSlotAt: [payload: { date: string; startTime: string }];
    moveSlot: [
        payload: {
            slot: AppointmentSlotModel;
            slotDate: string;
            startTime: string;
            endTime: string;
        },
    ];
    resizeSlot: [
        payload: {
            slot: AppointmentSlotModel;
            endTime: string;
        },
    ];
    toggleVisibility: [slot: AppointmentSlotModel];
}>();

const START_HOUR = 7;
const END_HOUR = 20;
const HALF_HOUR_PX = 34;
const TOTAL_HALF_HOURS = (END_HOUR - START_HOUR) * 2;
const DAY_NAMES_SHORT = ['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb'];

const timeRows = computed<
    Array<{
        time: string;
        label: string;
        isHour: boolean;
        isStandardWorkHour: boolean;
    }>
>(() => {
    const rows = [];
    for (let h = START_HOUR; h < END_HOUR; h++) {
        for (const m of [0, 30]) {
            const hh = String(h).padStart(2, '0');
            const mm = String(m).padStart(2, '0');
            const time = `${hh}:${mm}`;
            const ampm = h >= 12 ? 'PM' : 'AM';
            const displayH = h % 12 === 0 ? 12 : h % 12;
            rows.push({
                time,
                label: m === 0 ? `${displayH}:00 ${ampm}` : '',
                isHour: m === 0,
                isStandardWorkHour: h >= 8 && h < 16,
            });
        }
    }

    return rows;
});

function parseIsoDate(iso: string): Date {
    const [y, m, d] = iso.split('-').map(Number);

    return new Date(y, m - 1, d);
}

function toIsoDate(date: Date): string {
    const y = date.getFullYear();
    const m = String(date.getMonth() + 1).padStart(2, '0');
    const d = String(date.getDate()).padStart(2, '0');

    return `${y}-${m}-${d}`;
}

function toMinutes(time: string): number {
    const [h, m] = time.split(':').map(Number);

    return h * 60 + m;
}

function fromMinutes(minutes: number): string {
    const clamped = Math.max(START_HOUR * 60, Math.min(END_HOUR * 60, minutes));
    const h = Math.floor(clamped / 60);
    const m = clamped % 60;

    return `${String(h).padStart(2, '0')}:${String(m).padStart(2, '0')}`;
}

function format12h(time: string): string {
    const [hStr, mStr] = time.split(':');
    const h = Number(hStr);
    const ampm = h >= 12 ? 'PM' : 'AM';
    const displayH = h % 12 === 0 ? 12 : h % 12;

    return `${displayH}:${mStr} ${ampm}`;
}

const todayIso = toIsoDate(new Date());

const days = computed<
    Array<{
        iso: string;
        dayName: string;
        dayNum: number;
        isToday: boolean;
        isWeekend: boolean;
        nonWorking: NonWorkingDayModel | null;
    }>
>(() => {
    const start = parseIsoDate(props.rangeStart);
    const end = parseIsoDate(props.rangeEnd);
    const list = [];
    const cursor = new Date(start);

    while (cursor <= end) {
        const iso = toIsoDate(cursor);
        const dow = cursor.getDay();
        const mmdd = iso.slice(5);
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

        list.push({
            iso,
            dayName: DAY_NAMES_SHORT[dow],
            dayNum: cursor.getDate(),
            isToday: iso === todayIso,
            isWeekend: dow === 0 || dow === 6,
            nonWorking,
        });

        cursor.setDate(cursor.getDate() + 1);
    }

    return list;
});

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

// Drag-and-drop move state
const draggingSlot = ref<AppointmentSlotModel | null>(null);
const dragOverKey = ref<string | null>(null);

function onDragStart(event: DragEvent, slot: AppointmentSlotModel): void {
    draggingSlot.value = slot;
    if (event.dataTransfer) {
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', String(slot.id));
    }
}

function onDragEnd(): void {
    draggingSlot.value = null;
    dragOverKey.value = null;
}

function onCellDragOver(
    event: DragEvent,
    dayIso: string,
    time: string,
    isBlocked: boolean,
): void {
    if (isBlocked || !draggingSlot.value) {
        return;
    }

    event.preventDefault();
    dragOverKey.value = `${dayIso}|${time}`;
}

function onCellDrop(
    event: DragEvent,
    dayIso: string,
    time: string,
    isBlocked: boolean,
): void {
    event.preventDefault();
    dragOverKey.value = null;

    const slot = draggingSlot.value;
    draggingSlot.value = null;

    if (isBlocked || !slot) {
        return;
    }

    const duration = Math.max(
        30,
        toMinutes(slot.endTime) - toMinutes(slot.startTime),
    );
    const newStartMin = toMinutes(time);
    const newEndMin = Math.min(END_HOUR * 60, newStartMin + duration);
    const newStartTime = fromMinutes(newStartMin);
    const newEndTime = fromMinutes(newEndMin);

    if (
        dayIso === slot.slotDate &&
        newStartTime === slot.startTime &&
        newEndTime === slot.endTime
    ) {
        return;
    }

    emit('moveSlot', {
        slot,
        slotDate: dayIso,
        startTime: newStartTime,
        endTime: newEndTime,
    });
}

// Dynamic vertical resize state (30-min steps)
const resizingSlot = ref<AppointmentSlotModel | null>(null);
const resizeStartY = ref(0);
const resizeOriginalEndMin = ref(0);
const resizePreviewEndMin = ref<number | null>(null);

function startResize(event: PointerEvent, slot: AppointmentSlotModel): void {
    event.stopPropagation();
    event.preventDefault();

    resizingSlot.value = slot;
    resizeStartY.value = event.clientY;
    resizeOriginalEndMin.value = toMinutes(slot.endTime);
    resizePreviewEndMin.value = resizeOriginalEndMin.value;

    window.addEventListener('pointermove', onResizeMove);
    window.addEventListener('pointerup', onResizeEnd);
}

function onResizeMove(event: PointerEvent): void {
    if (!resizingSlot.value) {
        return;
    }

    const deltaY = event.clientY - resizeStartY.value;
    const steps = Math.round(deltaY / HALF_HOUR_PX);
    const startMin = toMinutes(resizingSlot.value.startTime);
    const candidate = resizeOriginalEndMin.value + steps * 30;
    resizePreviewEndMin.value = Math.max(
        startMin + 30,
        Math.min(END_HOUR * 60, candidate),
    );
}

function onResizeEnd(): void {
    window.removeEventListener('pointermove', onResizeMove);
    window.removeEventListener('pointerup', onResizeEnd);

    const slot = resizingSlot.value;
    const finalEndMin = resizePreviewEndMin.value;

    resizingSlot.value = null;
    resizePreviewEndMin.value = null;

    if (!slot || finalEndMin === null) {
        return;
    }

    const newEndTime = fromMinutes(finalEndMin);
    if (newEndTime === slot.endTime) {
        return;
    }

    emit('resizeSlot', {
        slot,
        endTime: newEndTime,
    });
}

onBeforeUnmount(() => {
    window.removeEventListener('pointermove', onResizeMove);
    window.removeEventListener('pointerup', onResizeEnd);
});

function slotStyle(slot: AppointmentSlotModel): Record<string, string> {
    const startMin = toMinutes(slot.startTime);
    const endMin =
        resizingSlot.value?.id === slot.id && resizePreviewEndMin.value !== null
            ? resizePreviewEndMin.value
            : toMinutes(slot.endTime);

    const topPx = ((startMin - START_HOUR * 60) / 30) * HALF_HOUR_PX + 2;
    const heightPx = Math.max(
        HALF_HOUR_PX - 4,
        ((endMin - startMin) / 30) * HALF_HOUR_PX - 4,
    );

    return {
        top: `${topPx}px`,
        height: `${heightPx}px`,
    };
}

function slotDisplayEnd(slot: AppointmentSlotModel): string {
    if (
        resizingSlot.value?.id === slot.id &&
        resizePreviewEndMin.value !== null
    ) {
        return fromMinutes(resizePreviewEndMin.value);
    }

    return slot.endTime;
}

function slotVariantClass(slot: AppointmentSlotModel): string {
    if (slot.slotType === 'break') {
        return 'timeline-slot--break';
    }

    if (slot.status === 'booked') {
        return 'timeline-slot--booked';
    }

    if (slot.visibility === 'private') {
        return 'timeline-slot--private';
    }

    return 'timeline-slot--public';
}

const columnMinWidthClass = computed(() =>
    days.value.length > 7
        ? 'timeline-col--compact'
        : days.value.length === 1
          ? 'timeline-col--single'
          : 'timeline-col--standard',
);
</script>

<template>
    <div class="card clinic-glass-surface timeline-card">
        <div class="timeline-scroll">
            <div class="timeline-grid-inner">
                <!-- Encabezado de días sticky -->
                <div class="timeline-header">
                    <div class="timeline-axis-head">Hora</div>
                    <div
                        v-for="day in days"
                        :key="day.iso"
                        class="timeline-day-head"
                        :class="[
                            columnMinWidthClass,
                            {
                                'is-nonworking': Boolean(day.nonWorking),
                                'is-weekend': !day.nonWorking && day.isWeekend,
                            },
                        ]"
                    >
                        <p class="timeline-day-name mb-0">
                            {{ day.dayName }}
                        </p>
                        <div class="d-flex justify-content-center mt-1">
                            <span
                                class="timeline-day-num clinic-tabular"
                                :class="{ 'is-today': day.isToday }"
                            >
                                {{ day.dayNum }}
                            </span>
                        </div>
                        <p
                            v-if="day.nonWorking"
                            class="timeline-nwd-pill mb-0"
                            :title="day.nonWorking.title"
                        >
                            <CalendarOff :size="11" class="flex-shrink-0" aria-hidden="true" />
                            <span class="text-truncate">
                                {{ day.nonWorking.title }}
                            </span>
                        </p>
                    </div>
                </div>

                <!-- Cuerpo de línea de tiempo -->
                <div class="d-flex">
                    <!-- Columna de horas -->
                    <div class="timeline-axis-col">
                        <div
                            v-for="row in timeRows"
                            :key="row.time"
                            class="timeline-axis-cell clinic-tabular"
                            :class="row.isHour ? 'is-hour' : 'is-half'"
                            :style="{ height: `${HALF_HOUR_PX}px` }"
                        >
                            <span v-if="row.label">{{ row.label }}</span>
                        </div>
                    </div>

                    <!-- Columnas por día -->
                    <div
                        v-for="day in days"
                        :key="day.iso"
                        class="timeline-day-col"
                        :class="[
                            columnMinWidthClass,
                            {
                                'is-nonworking': Boolean(day.nonWorking),
                                'is-weekend': !day.nonWorking && day.isWeekend,
                            },
                        ]"
                        :style="{
                            height: `${TOTAL_HALF_HOURS * HALF_HOUR_PX}px`,
                        }"
                    >
                        <!-- Celdas clicables / drop zones de 30 min -->
                        <div
                            v-for="row in timeRows"
                            :key="row.time"
                            class="timeline-cell"
                            :class="{
                                'is-hour': row.isHour,
                                'is-half': !row.isHour,
                                'is-off-hour':
                                    !row.isStandardWorkHour && !day.nonWorking,
                                'is-blocked': Boolean(day.nonWorking),
                                'is-drag-over':
                                    dragOverKey === `${day.iso}|${row.time}`,
                            }"
                            :style="{ height: `${HALF_HOUR_PX}px` }"
                            @dragover="
                                onCellDragOver(
                                    $event,
                                    day.iso,
                                    row.time,
                                    Boolean(day.nonWorking),
                                )
                            "
                            @dragleave="dragOverKey = null"
                            @drop="
                                onCellDrop(
                                    $event,
                                    day.iso,
                                    row.time,
                                    Boolean(day.nonWorking),
                                )
                            "
                            @click="
                                !day.nonWorking &&
                                    emit('createSlotAt', {
                                        date: day.iso,
                                        startTime: row.time,
                                    })
                            "
                        />

                        <!-- Bloques de atención y descansos -->
                        <div
                            v-for="slot in slotsByDate[day.iso] ?? []"
                            :key="slot.id"
                            draggable="true"
                            tabindex="0"
                            role="button"
                            class="timeline-slot"
                            :class="slotVariantClass(slot)"
                            :style="slotStyle(slot)"
                            :aria-label="
                                slot.slotType === 'break'
                                    ? `Descanso ${format12h(slot.startTime)} a ${format12h(slotDisplayEnd(slot))}`
                                    : `${slot.patientName || slot.medicalSpecialtyName}, ${format12h(slot.startTime)} a ${format12h(slotDisplayEnd(slot))}, ${slot.visibility === 'public' ? 'Público' : 'Privado'}`
                            "
                            @dragstart="onDragStart($event, slot)"
                            @dragend="onDragEnd"
                            @click.stop="emit('selectSlot', slot)"
                            @keydown.enter.prevent="emit('selectSlot', slot)"
                            @keydown.space.prevent="emit('selectSlot', slot)"
                        >
                            <div class="timeline-slot-inner">
                                <div class="d-flex align-items-center justify-content-between gap-1">
                                    <span class="timeline-slot-title">
                                        <Coffee
                                            v-if="slot.slotType === 'break'"
                                            :size="12"
                                            class="flex-shrink-0 timeline-slot-icon-muted"
                                            aria-hidden="true"
                                        />
                                        <Lock
                                            v-else-if="
                                                slot.visibility === 'private'
                                            "
                                            :size="12"
                                            class="flex-shrink-0 timeline-slot-icon-private"
                                            aria-hidden="true"
                                        />
                                        <Globe
                                            v-else
                                            :size="12"
                                            class="flex-shrink-0 timeline-slot-icon-public"
                                            aria-hidden="true"
                                        />
                                        <span class="text-truncate">
                                            {{
                                                slot.slotType === 'break'
                                                    ? 'Descanso'
                                                    : slot.patientName ||
                                                      slot.medicalSpecialtyName
                                            }}
                                        </span>
                                    </span>

                                    <button
                                        v-if="slot.slotType === 'attention'"
                                        type="button"
                                        class="timeline-vis-btn flex-shrink-0"
                                        :class="
                                            slot.visibility === 'public'
                                                ? 'is-public'
                                                : 'is-private'
                                        "
                                        :aria-label="`Cambiar visibilidad de bloque ${slot.startTime}`"
                                        title="Clic para alternar Público / Privado"
                                        @click.stop="
                                            emit('toggleVisibility', slot)
                                        "
                                    >
                                        {{
                                            slot.visibility === 'public'
                                                ? 'Público'
                                                : 'Privado'
                                        }}
                                    </button>
                                </div>

                                <p class="timeline-slot-meta text-truncate clinic-tabular mb-0">
                                    {{ format12h(slot.startTime) }} –
                                    {{ format12h(slotDisplayEnd(slot)) }}
                                    <template
                                        v-if="
                                            slot.slotType === 'attention' &&
                                            slot.doctorName
                                        "
                                    >
                                        · {{ slot.doctorName }}
                                    </template>
                                </p>
                            </div>

                            <!-- Tirador de redimensionado (pasos de 30 min) -->
                            <div
                                class="timeline-resize-handle"
                                title="Arrastra para redimensionar en pasos de 30 min"
                                aria-hidden="true"
                                @pointerdown="startResize($event, slot)"
                            >
                                <GripHorizontal :size="12" />
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<style scoped>
.timeline-card {
    display: flex;
    flex-direction: column;
    min-height: 0;
    overflow: hidden;
    border: 1px solid var(--bs-border-color);
    border-radius: var(--bs-border-radius-xl, 0.75rem);
}

.timeline-scroll {
    overflow-x: auto;
    overflow-y: auto;
    max-height: 68vh;
}

.timeline-grid-inner {
    min-width: max-content;
}

.timeline-header {
    position: sticky;
    top: 0;
    z-index: 20;
    display: flex;
    border-bottom: 1px solid var(--bs-border-color);
    background-color: var(--clinic-glass-overlay-bg, var(--bs-tertiary-bg));
    backdrop-filter: blur(12px);
    -webkit-backdrop-filter: blur(12px);
}

.timeline-axis-head {
    width: 5rem;
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 0.65rem 0.5rem;
    border-right: 1px solid var(--bs-border-color);
    font-size: 0.7rem;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: var(--bs-secondary-color);
}

.timeline-day-head {
    flex: 1 1 0;
    padding: 0.5rem;
    text-align: center;
    border-right: 1px solid var(--bs-border-color);
}

.timeline-day-head:last-child {
    border-right: 0;
}

.timeline-day-head.is-nonworking {
    background-color: rgba(var(--bs-danger-rgb), 0.1);
}

.timeline-day-head.is-weekend {
    background-color: rgba(var(--bs-secondary-rgb), 0.08);
}

.timeline-col--compact {
    min-width: 8.75rem;
}

.timeline-col--standard {
    min-width: 9.5rem;
}

.timeline-col--single {
    min-width: 20rem;
}

.timeline-day-name {
    font-size: 0.7rem;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: var(--bs-secondary-color);
}

.timeline-day-num {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 1.85rem;
    height: 1.85rem;
    border-radius: 9999px;
    font-size: var(--clinic-text-sm);
    font-weight: 700;
    color: var(--bs-body-color);
}

.timeline-day-num.is-today {
    background-color: var(--bs-primary);
    color: var(--clinic-primary-fg, var(--bs-white));
}

.timeline-nwd-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    max-width: 100%;
    margin-top: 0.25rem;
    padding: 0.1rem 0.45rem;
    border-radius: 9999px;
    background-color: var(--bs-danger-bg-subtle);
    color: var(--bs-danger-text-emphasis);
    border: 1px solid var(--bs-danger-border-subtle);
    font-size: 0.68rem;
    font-weight: 600;
}

.timeline-axis-col {
    width: 5rem;
    flex-shrink: 0;
    border-right: 1px solid var(--bs-border-color);
    background-color: rgba(var(--bs-secondary-rgb), 0.04);
}

.timeline-axis-cell {
    display: flex;
    align-items: flex-start;
    justify-content: flex-end;
    padding: 0.2rem 0.5rem 0;
    font-size: 0.7rem;
    color: var(--bs-secondary-color);
    border-bottom: 1px solid var(--bs-border-color);
}

.timeline-axis-cell.is-hour {
    border-bottom-color: rgba(var(--bs-secondary-rgb), 0.22);
}

.timeline-day-col {
    position: relative;
    flex: 1 1 0;
    border-right: 1px solid var(--bs-border-color);
}

.timeline-day-col:last-child {
    border-right: 0;
}

.timeline-day-col.is-nonworking {
    background-color: rgba(var(--bs-danger-rgb), 0.04);
}

.timeline-day-col.is-weekend {
    background-color: rgba(var(--bs-secondary-rgb), 0.05);
}

.timeline-cell {
    border-bottom: 1px solid var(--bs-border-color);
    cursor: pointer;
    transition: background-color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out);
}

.timeline-cell.is-hour {
    border-bottom-color: rgba(var(--bs-secondary-rgb), 0.18);
}

.timeline-cell.is-off-hour {
    background-color: rgba(var(--bs-secondary-rgb), 0.04);
}

.timeline-cell:not(.is-blocked):hover {
    background-color: rgba(var(--bs-primary-rgb), 0.06);
}

.timeline-cell.is-blocked {
    cursor: not-allowed;
}

.timeline-cell.is-drag-over {
    background-color: rgba(var(--bs-primary-rgb), 0.15);
    outline: 2px dashed var(--bs-primary);
    outline-offset: -2px;
}

.timeline-slot {
    position: absolute;
    left: 0.25rem;
    right: 0.25rem;
    z-index: 10;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    overflow: hidden;
    padding: 0.25rem 0.45rem;
    border-radius: var(--bs-border-radius);
    border: 1px solid var(--bs-border-color);
    text-align: left;
    cursor: grab;
    user-select: none;
    transition:
        background-color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        border-color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        box-shadow var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out);
}

.timeline-slot:active {
    cursor: grabbing;
}

.timeline-slot:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width, 3px) var(--bs-focus-ring-color);
    z-index: 15;
}

.timeline-slot--public {
    border-color: var(--bs-primary-border-subtle);
    background-color: rgba(var(--bs-primary-rgb), 0.12);
    color: var(--bs-body-color);
}

.timeline-slot--public:hover {
    background-color: rgba(var(--bs-primary-rgb), 0.2);
}

.timeline-slot--private {
    border-color: var(--bs-warning-border-subtle);
    background-color: rgba(var(--bs-warning-rgb), 0.16);
    color: var(--bs-body-color);
}

.timeline-slot--private:hover {
    background-color: rgba(var(--bs-warning-rgb), 0.24);
}

.timeline-slot--booked {
    border-color: var(--bs-success-border-subtle);
    background-color: rgba(var(--bs-success-rgb), 0.16);
    color: var(--bs-body-color);
}

.timeline-slot--booked:hover {
    background-color: rgba(var(--bs-success-rgb), 0.24);
}

.timeline-slot--break {
    border-color: var(--bs-border-color);
    background-color: var(--bs-tertiary-bg);
    color: var(--bs-body-color);
}

.timeline-slot--break:hover {
    background-color: var(--bs-secondary-bg);
}

.timeline-slot-inner {
    min-width: 0;
}

.timeline-slot-title {
    display: flex;
    align-items: center;
    gap: 0.25rem;
    min-width: 0;
    font-size: 0.72rem;
    font-weight: 600;
    color: var(--bs-body-color);
}

.timeline-slot-icon-public {
    color: var(--bs-primary-text-emphasis);
}

.timeline-slot-icon-private {
    color: var(--bs-warning-text-emphasis);
}

.timeline-slot-icon-muted {
    color: var(--bs-secondary-color);
}

.timeline-slot-meta {
    font-size: 0.67rem;
    color: var(--bs-secondary-color);
}

.timeline-vis-btn {
    padding: 0.05rem 0.35rem;
    border: 0;
    border-radius: 0.25rem;
    font-size: 0.62rem;
    font-weight: 600;
    cursor: pointer;
    opacity: 0.92;
    transition:
        opacity var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out),
        background-color var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out);
}

.timeline-vis-btn:hover {
    opacity: 1;
}

.timeline-vis-btn:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 2px var(--bs-focus-ring-color);
}

.timeline-vis-btn.is-public {
    background-color: rgba(var(--bs-primary-rgb), 0.18);
    color: var(--bs-primary-text-emphasis);
}

.timeline-vis-btn.is-private {
    background-color: rgba(var(--bs-warning-rgb), 0.24);
    color: var(--bs-warning-text-emphasis);
}

.timeline-resize-handle {
    position: absolute;
    left: 0;
    right: 0;
    bottom: 0;
    height: 0.65rem;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: ns-resize;
    color: var(--bs-secondary-color);
    opacity: 0;
    transition: opacity var(--clinic-duration-fast, 150ms) var(--clinic-ease-out, ease-out);
}

.timeline-slot:hover .timeline-resize-handle,
.timeline-slot:focus-within .timeline-resize-handle {
    opacity: 1;
}

@media (prefers-reduced-motion: reduce) {
    .timeline-cell,
    .timeline-slot,
    .timeline-vis-btn,
    .timeline-resize-handle {
        transition: none;
    }
}
</style>
