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

const timeRows = computed<Array<{ time: string; label: string; isHour: boolean; isStandardWorkHour: boolean }>>(() => {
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
                if (!matchesDate) return false;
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

    const duration = Math.max(30, toMinutes(slot.endTime) - toMinutes(slot.startTime));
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
    if (resizingSlot.value?.id === slot.id && resizePreviewEndMin.value !== null) {
        return fromMinutes(resizePreviewEndMin.value);
    }

    return slot.endTime;
}

function slotClasses(slot: AppointmentSlotModel): string {
    if (slot.slotType === 'break') {
        return 'border-l-4 border-muted-foreground/60 bg-muted/90 text-foreground hover:bg-muted';
    }

    if (slot.status === 'booked') {
        return 'border-l-4 border-emerald-600 bg-emerald-500/15 text-foreground hover:bg-emerald-500/20';
    }

    if (slot.visibility === 'private') {
        return 'border-l-4 border-amber-500 bg-amber-500/15 text-foreground hover:bg-amber-500/20';
    }

    return 'border-l-4 border-primary bg-primary/12 text-foreground hover:bg-primary/20';
}

const columnMinWidthClass = computed(() =>
    days.value.length > 7 ? 'min-w-[140px]' : days.value.length === 1 ? 'min-w-[320px]' : 'min-w-[150px]',
);
</script>

<template>
    <div
        class="flex min-h-0 flex-1 flex-col overflow-hidden rounded-xl border border-border bg-card shadow-xs"
    >
        <div class="overflow-x-auto overflow-y-auto" style="max-height: 68vh">
            <div class="min-w-max">
                <!-- Encabezado de días sticky -->
                <div
                    class="sticky top-0 z-20 flex border-b border-border bg-muted/40 backdrop-blur-xs"
                >
                    <div
                        class="flex w-20 shrink-0 items-center justify-center border-r border-border px-2 py-2.5 text-[11px] font-semibold uppercase text-muted-foreground"
                    >
                        Hora
                    </div>
                    <div
                        v-for="day in days"
                        :key="day.iso"
                        class="flex-1 border-r border-border px-2 py-2 text-center last:border-r-0"
                        :class="[
                            columnMinWidthClass,
                            day.nonWorking
                                ? 'bg-destructive/10'
                                : day.isWeekend
                                  ? 'bg-muted/35'
                                  : '',
                        ]"
                    >
                        <p
                            class="text-[11px] font-semibold uppercase text-muted-foreground"
                        >
                            {{ day.dayName }}
                        </p>
                        <div class="mt-0.5 flex items-center justify-center">
                            <span
                                class="inline-flex size-7 items-center justify-center rounded-full text-sm font-bold tabular-nums"
                                :class="
                                    day.isToday
                                        ? 'bg-primary text-primary-foreground'
                                        : 'text-foreground'
                                "
                            >
                                {{ day.dayNum }}
                            </span>
                        </div>
                        <p
                            v-if="day.nonWorking"
                            class="mt-1 inline-flex max-w-full items-center gap-1 truncate rounded-full bg-destructive/15 px-2 py-0.5 text-[10px] font-medium text-destructive"
                            :title="day.nonWorking.title"
                        >
                            <CalendarOff class="size-2.5 shrink-0" />
                            <span class="truncate">
                                {{ day.nonWorking.title }}
                            </span>
                        </p>
                    </div>
                </div>

                <!-- Cuerpo de línea de tiempo -->
                <div class="flex">
                    <!-- Columna de horas -->
                    <div class="w-20 shrink-0 border-r border-border bg-muted/15">
                        <div
                            v-for="row in timeRows"
                            :key="row.time"
                            class="flex items-start justify-end border-b px-2 pt-1 text-[11px] text-muted-foreground tabular-nums"
                            :class="
                                row.isHour
                                    ? 'border-border/50'
                                    : 'border-border/90'
                            "
                            :style="{ height: `${HALF_HOUR_PX}px` }"
                        >
                            <span v-if="row.label">{{ row.label }}</span>
                        </div>
                    </div>

                    <!-- Columnas por día -->
                    <div
                        v-for="day in days"
                        :key="day.iso"
                        class="relative flex-1 border-r border-border last:border-r-0"
                        :class="[
                            columnMinWidthClass,
                            day.nonWorking
                                ? 'bg-destructive/5'
                                : day.isWeekend
                                  ? 'bg-muted/20'
                                  : '',
                        ]"
                        :style="{ height: `${TOTAL_HALF_HOURS * HALF_HOUR_PX}px` }"
                    >
                        <!-- Celdas clicables / drop zones de 30 min -->
                        <div
                            v-for="row in timeRows"
                            :key="row.time"
                            class="border-b transition-colors"
                            :class="[
                                row.isHour
                                    ? 'border-border/40'
                                    : 'border-border/80',
                                !row.isStandardWorkHour && !day.nonWorking
                                    ? 'bg-muted/20'
                                    : '',
                                day.nonWorking
                                    ? 'cursor-not-allowed'
                                    : 'cursor-pointer hover:bg-primary/5',
                                dragOverKey === `${day.iso}|${row.time}`
                                    ? 'bg-primary/15 outline-2 -outline-offset-2 outline-dashed outline-primary'
                                    : '',
                            ]"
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

                        <!-- Bloques de atención y descansos (arrastrables y redimensionables) -->
                        <div
                            v-for="slot in slotsByDate[day.iso] ?? []"
                            :key="slot.id"
                            draggable="true"
                            class="group absolute right-1 left-1 z-10 flex cursor-grab flex-col justify-between overflow-hidden rounded-md px-2 py-1 text-left shadow-xs select-none active:cursor-grabbing"
                            :class="slotClasses(slot)"
                            :style="slotStyle(slot)"
                            @dragstart="onDragStart($event, slot)"
                            @dragend="onDragEnd"
                            @click.stop="emit('selectSlot', slot)"
                        >
                            <div class="min-w-0">
                                <div
                                    class="flex items-center justify-between gap-1"
                                >
                                    <span
                                        class="flex min-w-0 items-center gap-1 truncate text-[11px] font-semibold"
                                    >
                                        <Coffee
                                            v-if="slot.slotType === 'break'"
                                            class="size-3 shrink-0 text-muted-foreground"
                                        />
                                        <Lock
                                            v-else-if="
                                                slot.visibility === 'private'
                                            "
                                            class="size-3 shrink-0 text-amber-600 dark:text-amber-400"
                                        />
                                        <Globe
                                            v-else
                                            class="size-3 shrink-0 text-primary"
                                        />
                                        <span class="truncate">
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
                                        class="shrink-0 rounded px-1 py-0.5 text-[9px] font-semibold opacity-80 hover:opacity-100"
                                        :class="
                                            slot.visibility === 'public'
                                                ? 'bg-primary/15 text-primary'
                                                : 'bg-amber-500/20 text-amber-800 dark:text-amber-300'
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

                                <p
                                    class="truncate text-[10px] text-muted-foreground tabular-nums"
                                >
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
                                class="absolute right-0 bottom-0 left-0 flex h-2.5 cursor-ns-resize items-center justify-center opacity-0 transition-opacity group-hover:opacity-100"
                                title="Arrastra para redimensionar en pasos de 30 min"
                                @pointerdown="startResize($event, slot)"
                            >
                                <GripHorizontal
                                    class="size-3 text-muted-foreground"
                                />
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
