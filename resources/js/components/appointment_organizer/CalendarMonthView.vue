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
    <div
        class="flex min-h-0 flex-1 flex-col overflow-hidden rounded-xl border border-border bg-card shadow-xs"
    >
        <div
            class="grid grid-cols-7 border-b border-border bg-muted/40 text-center"
        >
            <div
                v-for="label in HEADERS"
                :key="label"
                class="py-2.5 text-xs font-semibold uppercase text-muted-foreground"
            >
                {{ label }}
            </div>
        </div>

        <div class="grid flex-1 grid-cols-7">
            <div
                v-for="cell in calendarCells"
                :key="cell.iso"
                class="flex min-h-[118px] cursor-pointer flex-col border-r border-b border-border p-2 transition-colors hover:bg-primary/5"
                :class="[
                    !cell.inCurrentMonth ? 'bg-muted/25 text-muted-foreground' : '',
                    cell.isToday ? 'bg-primary/8' : '',
                    cell.nonWorking ? 'bg-destructive/5' : '',
                    dragOverIso === cell.iso
                        ? 'bg-primary/15 outline-2 -outline-offset-2 outline-dashed outline-primary'
                        : '',
                ]"
                @click="emit('openDay', cell.iso)"
                @dragover="
                    !cell.nonWorking &&
                        draggedSlot &&
                        ($event.preventDefault(), (dragOverIso = cell.iso))
                "
                @dragleave="dragOverIso = null"
                @drop="onDrop($event, cell.iso, Boolean(cell.nonWorking))"
            >
                <div class="mb-1.5 flex items-center justify-between gap-1">
                    <span
                        class="inline-flex size-6 items-center justify-center rounded-full text-xs font-semibold tabular-nums"
                        :class="
                            cell.isToday
                                ? 'bg-primary text-primary-foreground'
                                : cell.inCurrentMonth
                                  ? 'text-foreground'
                                  : 'text-muted-foreground'
                        "
                    >
                        {{ cell.dayNum }}
                    </span>

                    <div
                        v-if="cell.publicCount > 0 || cell.privateCount > 0"
                        class="flex items-center gap-1 text-[10px] font-medium tabular-nums"
                    >
                        <span
                            v-if="cell.publicCount > 0"
                            class="rounded bg-primary/15 px-1 text-primary"
                            title="Cupos públicos"
                        >
                            {{ cell.publicCount }}P
                        </span>
                        <span
                            v-if="cell.privateCount > 0"
                            class="rounded bg-amber-500/15 px-1 text-amber-700 dark:text-amber-400"
                            title="Cupos privados"
                        >
                            {{ cell.privateCount }}Pr
                        </span>
                    </div>
                </div>

                <div
                    v-if="cell.nonWorking"
                    class="mb-1 inline-flex items-center gap-1 rounded bg-destructive/15 px-1.5 py-0.5 text-[10px] font-medium text-destructive"
                >
                    <CalendarOff class="size-2.5 shrink-0" />
                    <span class="truncate">{{ cell.nonWorking.title }}</span>
                </div>

                <div class="space-y-1">
                    <div
                        v-for="slot in cell.slots.slice(0, 3)"
                        :key="slot.id"
                        draggable="true"
                        class="flex cursor-grab items-center gap-1 truncate rounded px-1.5 py-0.5 text-[11px] font-medium"
                        :class="
                            slot.slotType === 'break'
                                ? 'border-l-2 border-muted-foreground bg-muted text-muted-foreground'
                                : slot.visibility === 'private'
                                  ? 'border-l-2 border-amber-500 bg-amber-500/15 text-foreground'
                                  : 'border-l-2 border-primary bg-primary/12 text-foreground'
                        "
                        @dragstart="onDragStart($event, slot)"
                        @dragend="draggedSlot = null"
                        @click.stop="emit('selectSlot', slot)"
                    >
                        <Coffee
                            v-if="slot.slotType === 'break'"
                            class="size-2.5 shrink-0"
                        />
                        <Lock
                            v-else-if="slot.visibility === 'private'"
                            class="size-2.5 shrink-0 text-amber-600 dark:text-amber-400"
                        />
                        <Globe v-else class="size-2.5 shrink-0 text-primary" />
                        <span class="truncate tabular-nums">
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
                        class="px-1 text-[10px] font-medium text-muted-foreground tabular-nums"
                    >
                        +{{ cell.slots.length - 3 }} bloque(s) más
                    </p>
                </div>
            </div>
        </div>
    </div>
</template>
