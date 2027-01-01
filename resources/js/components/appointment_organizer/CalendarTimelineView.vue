<script setup lang="ts">
import { Baby, Coffee, Lock, LockOpen, User } from '@lucide/vue';
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    watch,
} from 'vue';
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
    moveSlotToDate: [payload: { slot: AppointmentSlotModel; slotDate: string }];
    toggleVisibility: [slot: AppointmentSlotModel];
}>();

const DAY_NAMES_UPPER = ['DOM', 'LUN', 'MAR', 'MIÉ', 'JUE', 'VIE', 'SÁB'];

type CalendarDayColumn = {
    iso: string;
    dayName: string;
    dayNum: number;
    isToday: boolean;
    isWeekend: boolean;
    nonWorking: NonWorkingDayModel | null;
    nonWorkingLabel: string | null;
    isDisabled: boolean;
};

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

function extractFirstAndPrimarySurname(fullName: string): string {
    const tokens = fullName.trim().split(/\s+/).filter(Boolean);

    if (tokens.length === 0) {
        return '';
    }

    if (tokens.length === 1) {
        return tokens[0];
    }

    if (tokens.length === 2) {
        return `${tokens[0]} ${tokens[1]}`;
    }

    return `${tokens[0]} ${tokens[2]}`;
}

function resolveDoctorShortName(slot: AppointmentSlotModel): string {
    if (slot.doctorShortName && slot.doctorShortName.trim() !== '') {
        return slot.doctorShortName.trim();
    }

    const raw = (slot.doctorName ?? '').trim();

    if (raw === '') {
        return 'Médico asignado';
    }

    const prefixMatch = raw.match(/^(Dr\.?|Dra\.?)\s+/i);
    const prefix = prefixMatch ? prefixMatch[1] : 'Dr.';
    const withoutPrefix = prefixMatch
        ? raw.slice(prefixMatch[0].length).trim()
        : raw;
    const short = extractFirstAndPrimarySurname(withoutPrefix);

    return short !== '' ? `${prefix} ${short}` : raw;
}

function resolvePatientShortName(slot: AppointmentSlotModel): string {
    if (slot.patientShortName && slot.patientShortName.trim() !== '') {
        return slot.patientShortName.trim();
    }

    const raw = (slot.patientName ?? '').trim();

    if (raw === '') {
        return 'Paciente asignado';
    }

    return extractFirstAndPrimarySurname(raw) || raw;
}

function formatNonWorkingLabel(nwd: NonWorkingDayModel): string {
    const title = nwd.title.trim();

    if (nwd.type === 'holiday' && !/^feriado\b/i.test(title)) {
        return `Feriado: ${title}`;
    }

    return title;
}

const todayIso = toIsoDate(new Date());

const slotsByDate = computed<Record<string, AppointmentSlotModel[]>>(() => {
    const map: Record<string, AppointmentSlotModel[]> = {};

    for (const slot of props.slots) {
        if (!map[slot.slotDate]) {
            map[slot.slotDate] = [];
        }

        map[slot.slotDate].push(slot);
    }

    for (const dateKey of Object.keys(map)) {
        map[dateKey].sort((a, b) => {
            const timeCmp = a.startTime.localeCompare(b.startTime);

            if (timeCmp !== 0) {
                return timeCmp;
            }

            const qA = a.queueNumber ?? 9999;
            const qB = b.queueNumber ?? 9999;

            if (qA !== qB) {
                return qA - qB;
            }

            return a.id - b.id;
        });
    }

    return map;
});

const days = computed<CalendarDayColumn[]>(() => {
    const start = parseIsoDate(props.rangeStart);
    const end = parseIsoDate(props.rangeEnd);
    const list: CalendarDayColumn[] = [];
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

        const isWeekend = dow === 0 || dow === 6;
        const daySlots = slotsByDate.value[iso] ?? [];
        const isDisabled =
            Boolean(nonWorking) || (isWeekend && daySlots.length === 0);

        list.push({
            iso,
            dayName: DAY_NAMES_UPPER[dow],
            dayNum: cursor.getDate(),
            isToday: iso === todayIso,
            isWeekend,
            nonWorking,
            nonWorkingLabel: nonWorking
                ? formatNonWorkingLabel(nonWorking)
                : null,
            isDisabled,
        });

        cursor.setDate(cursor.getDate() + 1);
    }

    return list;
});

const gridVariantClass = computed<string>(() => {
    if (days.value.length === 1) {
        return 'weekly-grid--single';
    }

    if (days.value.length === 7) {
        return 'weekly-grid--week';
    }

    return 'weekly-grid--multi';
});

function hasArrivalTurn(slot: AppointmentSlotModel): boolean {
    return slot.arrivalTurn !== null && slot.arrivalTurn !== undefined;
}

function slotCardClass(slot: AppointmentSlotModel): string {
    if (slot.slotType === 'break') {
        return 'slot-card--break';
    }

    if (slot.status === 'booked') {
        return slot.visibility === 'private'
            ? 'slot-card--booked-private'
            : 'slot-card--booked-public';
    }

    if (slot.status === 'blocked') {
        return 'slot-card--blocked';
    }

    return slot.visibility === 'private'
        ? 'slot-card--available-private'
        : 'slot-card--available-public';
}

function buildCardAriaLabel(
    slot: AppointmentSlotModel,
    day: CalendarDayColumn,
): string {
    const dayText = `${day.dayName} ${day.dayNum}`;

    if (slot.slotType === 'break') {
        return `Descanso, pausa médica, ${dayText}`;
    }

    const doctorShort = resolveDoctorShortName(slot);
    const specialty = slot.medicalSpecialtyName || 'Especialidad general';
    const modalityText = slot.visibility === 'private' ? 'Privada' : 'Pública';

    if (slot.status === 'booked') {
        const patientShort = resolvePatientShortName(slot);
        const turnText = hasArrivalTurn(slot)
            ? `, turno de llegada ${slot.arrivalTurn}`
            : '';
        const sexText =
            slot.patientSex === 'F'
                ? ', femenino'
                : slot.patientSex === 'M'
                  ? ', masculino'
                  : '';
        const ageText =
            slot.patientAgeGroup === 'pediatric'
                ? ', pediátrico'
                : slot.patientAgeGroup === 'adult'
                  ? ', adulto'
                  : '';

        return `Cita ${modalityText} ocupada por ${patientShort}${turnText}${sexText}${ageText}, ${doctorShort}, ${specialty}, ${dayText}`;
    }

    if (slot.status === 'blocked') {
        return `Cupo bloqueado, ${doctorShort}, ${specialty}, ${dayText}`;
    }

    return `Cupo disponible ${modalityText}, ${doctorShort}, ${specialty}, ${dayText}`;
}

// Drag-and-drop between working day columns
const draggingSlot = ref<AppointmentSlotModel | null>(null);
const dragOverDate = ref<string | null>(null);

function onDragStart(event: DragEvent, slot: AppointmentSlotModel): void {
    draggingSlot.value = slot;

    if (event.dataTransfer) {
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', String(slot.id));
    }
}

function onDragEnd(): void {
    draggingSlot.value = null;
    dragOverDate.value = null;
}

function onColumnDragOver(event: DragEvent, day: CalendarDayColumn): void {
    if (day.isDisabled || !draggingSlot.value) {
        return;
    }

    event.preventDefault();
    dragOverDate.value = day.iso;
}

function onColumnDragLeave(dayIso: string): void {
    if (dragOverDate.value === dayIso) {
        dragOverDate.value = null;
    }
}

function onColumnDrop(event: DragEvent, day: CalendarDayColumn): void {
    event.preventDefault();
    dragOverDate.value = null;

    const slot = draggingSlot.value;
    draggingSlot.value = null;

    if (day.isDisabled || !slot || day.iso === slot.slotDate) {
        return;
    }

    emit('moveSlotToDate', {
        slot,
        slotDate: day.iso,
    });
}

// Bootstrap 5 Tooltip lifecycle (SSR-safe)
const gridRootRef = ref<HTMLElement | null>(null);
let tooltipInstances: Array<{ dispose: () => void }> = [];

function disposeTooltips(): void {
    for (const instance of tooltipInstances) {
        instance.dispose();
    }

    tooltipInstances = [];
}

async function syncBootstrapTooltips(): Promise<void> {
    if (typeof window === 'undefined') {
        return;
    }

    await nextTick();
    disposeTooltips();

    const root = gridRootRef.value;

    if (!root) {
        return;
    }

    const targets = root.querySelectorAll('[data-bs-toggle="tooltip"]');

    if (targets.length === 0) {
        return;
    }

    const { default: Tooltip } = await import('bootstrap/js/dist/tooltip');

    for (const el of Array.from(targets)) {
        const title = el.getAttribute('data-bs-title') ?? '';

        const instance = new Tooltip(el, {
            trigger: 'hover focus',
            placement: 'top',
            title,
            customClass: 'organizer-arrival-tooltip',
        });
        tooltipInstances.push(instance);
    }
}

onMounted(() => {
    void syncBootstrapTooltips();
});

watch(
    () => [props.slots, props.rangeStart, props.rangeEnd],
    () => {
        void syncBootstrapTooltips();
    },
    { deep: false },
);

onBeforeUnmount(() => {
    disposeTooltips();
});
</script>

<template>
    <div ref="gridRootRef" class="weekly-grid-card">
        <div class="weekly-grid-scroll">
            <div
                class="weekly-grid"
                :class="gridVariantClass"
                :style="{ '--weekly-cols': String(days.length) }"
                role="region"
                aria-label="Agenda médica por orden de llegada"
            >
                <section
                    v-for="day in days"
                    :key="day.iso"
                    class="weekly-day-column"
                    :class="{
                        'is-disabled-col': day.isDisabled,
                        'is-today-col': day.isToday,
                        'is-drag-over':
                            dragOverDate === day.iso && !day.isDisabled,
                    }"
                    :aria-disabled="day.isDisabled ? 'true' : undefined"
                    :aria-label="`${day.dayName} ${day.dayNum}${day.isToday ? ', Hoy' : ''}${day.nonWorkingLabel ? `, ${day.nonWorkingLabel}` : ''}`"
                    @dragover="onColumnDragOver($event, day)"
                    @dragleave="onColumnDragLeave(day.iso)"
                    @drop="onColumnDrop($event, day)"
                >
                    <!-- Cabecera del día -->
                    <header
                        class="weekly-day-head"
                        :class="{ 'is-today': day.isToday }"
                    >
                        <p class="weekly-day-name mb-0">
                            {{ day.dayName }}
                        </p>

                        <div class="weekly-day-num-row">
                            <span
                                class="weekly-day-num clinic-tabular"
                                :class="{ 'is-today': day.isToday }"
                            >
                                {{ day.dayNum }}
                            </span>
                            <span v-if="day.isToday" class="weekly-today-label">
                                HOY
                            </span>
                        </div>

                        <p
                            v-if="day.nonWorkingLabel"
                            class="weekly-holiday-badge mb-0"
                            :title="day.nonWorkingLabel"
                        >
                            {{ day.nonWorkingLabel }}
                        </p>
                    </header>

                    <!-- Bloques apilados verticalmente (sin horas) -->
                    <div class="weekly-day-body">
                        <div
                            v-for="slot in slotsByDate[day.iso] ?? []"
                            :key="slot.id"
                            draggable="true"
                            tabindex="0"
                            role="button"
                            class="slot-card"
                            :class="slotCardClass(slot)"
                            :aria-label="buildCardAriaLabel(slot, day)"
                            @dragstart="onDragStart($event, slot)"
                            @dragend="onDragEnd"
                            @click="emit('selectSlot', slot)"
                            @keydown.enter.prevent="emit('selectSlot', slot)"
                            @keydown.space.prevent="emit('selectSlot', slot)"
                        >
                            <!-- C. Bloque de Descanso -->
                            <template v-if="slot.slotType === 'break'">
                                <div class="d-flex align-items-center gap-2">
                                    <Coffee
                                        :size="15"
                                        class="slot-break-icon flex-shrink-0"
                                        aria-hidden="true"
                                    />
                                    <span class="slot-break-title">
                                        Descanso
                                    </span>
                                </div>
                                <p class="slot-break-subtitle mb-0">
                                    Pausa médica
                                </p>
                            </template>

                            <!-- B. Bloque Ocupado (Con paciente asignado) -->
                            <template v-else-if="slot.status === 'booked'">
                                <div class="d-flex justify-content-between align-items-start gap-2">
                                    <span class="slot-patient-name">
                                        {{ resolvePatientShortName(slot) }}
                                    </span>

                                    <span
                                        v-if="hasArrivalTurn(slot)"
                                        class="slot-turn-pill clinic-tabular flex-shrink-0"
                                        :class="
                                            slot.visibility === 'private'
                                                ? 'is-private'
                                                : 'is-public'
                                        "
                                        data-bs-toggle="tooltip"
                                        data-bs-placement="top"
                                        data-bs-title="Turno de llegada"
                                        data-bs-custom-class="organizer-arrival-tooltip"
                                        tabindex="0"
                                        :aria-label="`Turno de llegada ${slot.arrivalTurn}`"
                                        @click.stop
                                        @keydown.enter.stop
                                        @keydown.space.stop
                                    >#{{ slot.arrivalTurn }}</span>
                                </div>

                                <div
                                    v-if="
                                        slot.patientSex || slot.patientAgeGroup
                                    "
                                    class="d-flex flex-wrap align-items-center gap-1"
                                >
                                    <span
                                        v-if="slot.patientSex === 'M'"
                                        class="slot-demo-chip is-male"
                                    >
                                        <span aria-hidden="true">♂</span>
                                        <span>M</span>
                                    </span>
                                    <span
                                        v-else-if="slot.patientSex === 'F'"
                                        class="slot-demo-chip is-female"
                                    >
                                        <span aria-hidden="true">♀</span>
                                        <span>F</span>
                                    </span>

                                    <span
                                        v-if="
                                            slot.patientAgeGroup === 'adult'
                                        "
                                        class="slot-demo-chip slot-demo-chip--stage"
                                        :class="
                                            slot.visibility === 'private'
                                                ? 'is-private'
                                                : 'is-public'
                                        "
                                    >
                                        <User
                                            :size="12"
                                            aria-hidden="true"
                                        />
                                        <span>Adulto</span>
                                    </span>
                                    <span
                                        v-else-if="
                                            slot.patientAgeGroup === 'pediatric'
                                        "
                                        class="slot-demo-chip slot-demo-chip--stage"
                                        :class="
                                            slot.visibility === 'private'
                                                ? 'is-private'
                                                : 'is-public'
                                        "
                                    >
                                        <Baby
                                            :size="12"
                                            aria-hidden="true"
                                        />
                                        <span>Pediátrico</span>
                                    </span>
                                </div>

                                <p class="slot-doctor-name mb-0">
                                    {{ resolveDoctorShortName(slot) }}
                                </p>
                                <p class="slot-specialty-name mb-0">
                                    {{ slot.medicalSpecialtyName }}
                                </p>
                            </template>

                            <!-- D. Bloque Bloqueado -->
                            <template v-else-if="slot.status === 'blocked'">
                                <div class="d-flex justify-content-between align-items-center gap-2">
                                    <span class="slot-state-badge is-blocked">
                                        Bloqueado
                                    </span>
                                </div>
                                <p class="slot-doctor-name mb-0">
                                    {{ resolveDoctorShortName(slot) }}
                                </p>
                                <p class="slot-specialty-name mb-0">
                                    {{ slot.medicalSpecialtyName }}
                                </p>
                            </template>

                            <!-- A. Bloque Disponible (Sin paciente asignado) -->
                            <template v-else>
                                <div class="d-flex justify-content-between align-items-center gap-2">
                                    <span class="slot-state-badge is-available">
                                        Disponible
                                    </span>

                                    <button
                                        type="button"
                                        class="slot-visibility-btn flex-shrink-0"
                                        :class="
                                            slot.visibility === 'private'
                                                ? 'is-private'
                                                : 'is-public'
                                        "
                                        data-bs-toggle="tooltip"
                                        data-bs-placement="top"
                                        :data-bs-title="
                                            slot.visibility === 'private'
                                                ? 'Cupo Privado (clic para cambiar a Público)'
                                                : 'Cupo Público (clic para cambiar a Privado)'
                                        "
                                        data-bs-custom-class="organizer-arrival-tooltip"
                                        :aria-label="`Cambiar visibilidad de cupo ${slot.visibility === 'private' ? 'Privado' : 'Público'} del ${day.dayName} ${day.dayNum}`"
                                        @click.stop="
                                            emit('toggleVisibility', slot)
                                        "
                                    >
                                        <Lock
                                            v-if="slot.visibility === 'private'"
                                            :size="14"
                                            aria-hidden="true"
                                        />
                                        <LockOpen
                                            v-else
                                            :size="14"
                                            aria-hidden="true"
                                        />
                                    </button>
                                </div>

                                <p class="slot-doctor-name mb-0">
                                    {{ resolveDoctorShortName(slot) }}
                                </p>
                                <p class="slot-specialty-name mb-0">
                                    {{ slot.medicalSpecialtyName }}
                                </p>
                            </template>
                        </div>
                    </div>
                </section>
            </div>
        </div>
    </div>
</template>

<style scoped>
.weekly-grid-card {
    border: 1px solid var(--organizer-border);
    border-radius: 0.75rem;
    background-color: var(--organizer-surface);
    overflow: hidden;
}

.weekly-grid-scroll {
    overflow-x: auto;
}

.weekly-grid {
    display: grid;
    width: 100%;
    min-width: 0;
}

.weekly-grid--single {
    grid-template-columns: minmax(0, 1fr);
}

.weekly-grid--week {
    grid-template-columns: repeat(7, minmax(11.75rem, 1fr));
}

.weekly-grid--multi {
    grid-template-columns: repeat(var(--weekly-cols, 7), minmax(11.75rem, 1fr));
}

@media (min-width: 1200px) {
    .weekly-grid--week {
        grid-template-columns: repeat(7, minmax(0, 1fr));
    }
}

.weekly-day-column {
    display: flex;
    flex-direction: column;
    min-width: 0;
    min-height: 22rem;
    border-right: 1px solid var(--organizer-border);
    background-color: var(--organizer-surface);
    transition: background-color 150ms var(--clinic-ease-out, ease-out);
}

.weekly-day-column:last-child {
    border-right: 0;
}

.weekly-day-column.is-disabled-col {
    background-color: var(--organizer-hatch-a);
}

.weekly-day-column.is-disabled-col .weekly-day-body {
    background-image: repeating-linear-gradient(
        -45deg,
        var(--organizer-hatch-a),
        var(--organizer-hatch-a) 8px,
        var(--organizer-hatch-b) 8px,
        var(--organizer-hatch-b) 16px
    );
}

.weekly-day-column.is-drag-over {
    background-color: rgba(var(--bs-primary-rgb), 0.08);
    outline: 2px dashed var(--organizer-focus-ring);
    outline-offset: -2px;
}

.weekly-day-head {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 0.3rem;
    min-height: 5.5rem;
    padding: 0.8rem 0.5rem 0.7rem;
    border-bottom: 1px solid var(--organizer-border);
    background-color: var(--organizer-surface);
    text-align: center;
}

.weekly-day-head.is-today {
    background-color: var(--organizer-header-bg);
}

.weekly-day-name {
    font-size: var(--clinic-text-xs);
    font-weight: 700;
    letter-spacing: 0.04em;
    color: var(--organizer-text-secondary);
}

.weekly-day-num-row {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.35rem;
}

.weekly-day-num {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 2rem;
    height: 2rem;
    padding: 0 0.35rem;
    border-radius: 9999px;
    font-size: var(--clinic-text-title);
    font-weight: 700;
    color: var(--organizer-text-primary);
    line-height: 1;
}

.weekly-day-num.is-today {
    background-color: var(--organizer-accent);
    color: var(--organizer-accent-fg);
    font-size: var(--clinic-text-sm);
}

.weekly-today-label {
    font-size: var(--clinic-text-xs);
    font-weight: 700;
    letter-spacing: 0.03em;
    color: var(--organizer-accent);
}

.weekly-holiday-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    max-width: 100%;
    padding: 0.15rem 0.55rem;
    border-radius: 9999px;
    background-color: var(--organizer-holiday-bg);
    color: var(--organizer-holiday-text);
    border: 1px solid var(--organizer-holiday-border);
    font-size: 0.72rem;
    font-weight: 700;
    line-height: 1.25;
}

.weekly-day-body {
    flex: 1 1 auto;
    display: flex;
    flex-direction: column;
    gap: 0.65rem;
    padding: 0.75rem 0.55rem;
}

.slot-card {
    display: flex;
    flex-direction: column;
    gap: 0.3rem;
    padding: 0.65rem 0.7rem;
    border-radius: 0.6rem;
    text-align: left;
    cursor: pointer;
    user-select: none;
    transition:
        transform 140ms var(--clinic-ease-out, ease-out),
        border-color 140ms var(--clinic-ease-out, ease-out),
        background-color 140ms var(--clinic-ease-out, ease-out);
}

.slot-card:hover {
    transform: translate3d(0, -1px, 0);
}

.slot-card:active {
    transform: scale(0.985);
}

.slot-card:focus-visible {
    outline: 3px solid var(--organizer-focus-ring);
    outline-offset: 2px;
}

/* A. Bloques Disponibles */
.slot-card--available-public {
    background-color: var(--organizer-avail-public-bg);
    border: 1.5px dashed var(--organizer-avail-public-border);
    color: var(--organizer-text-primary);
}

.slot-card--available-private {
    background-color: var(--organizer-avail-private-bg);
    border: 1.5px dashed var(--organizer-avail-private-border);
    color: var(--organizer-text-primary);
}

/* B. Bloques Ocupados */
.slot-card--booked-public {
    background-color: var(--organizer-booked-public-bg);
    border: 1px solid var(--organizer-booked-public-chip-bg);
    border-left: 5px solid var(--organizer-booked-public-accent);
    color: var(--organizer-text-primary);
}

.slot-card--booked-private {
    background-color: var(--organizer-booked-private-bg);
    border: 1px solid var(--organizer-booked-private-chip-bg);
    border-left: 5px solid var(--organizer-booked-private-accent);
    color: var(--organizer-text-primary);
}

/* C. Bloque de Descanso */
.slot-card--break {
    background-image: repeating-linear-gradient(
        -45deg,
        var(--organizer-hatch-a),
        var(--organizer-hatch-a) 8px,
        var(--organizer-hatch-b) 8px,
        var(--organizer-hatch-b) 16px
    );
    border: 1px solid var(--organizer-break-card-border);
    color: var(--organizer-text-secondary);
}

/* D. Bloque Bloqueado */
.slot-card--blocked {
    background-color: var(--organizer-kpi-break-bg);
    border: 1.5px dashed var(--organizer-kpi-break-border);
    color: var(--organizer-text-secondary);
}

.slot-state-badge {
    font-size: var(--clinic-text-xs);
    font-weight: 700;
    line-height: 1.25;
}

.slot-state-badge.is-available {
    color: var(--organizer-text-primary);
}

.slot-state-badge.is-blocked {
    color: var(--organizer-text-secondary);
}

.slot-visibility-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 1.75rem;
    height: 1.75rem;
    padding: 0;
    border-radius: 9999px;
    border: 1px solid transparent;
    line-height: 1;
    cursor: pointer;
    transition:
        background-color 140ms var(--clinic-ease-out, ease-out),
        border-color 140ms var(--clinic-ease-out, ease-out),
        transform 120ms var(--clinic-ease-out, ease-out);
}

.slot-visibility-btn:hover {
    transform: scale(1.06);
}

.slot-visibility-btn:active {
    transform: scale(0.95);
}

.slot-visibility-btn.is-public {
    background-color: var(--organizer-kpi-public-bg);
    border-color: var(--organizer-kpi-public-border);
    color: var(--organizer-kpi-public-text);
}

.slot-visibility-btn.is-private {
    background-color: var(--organizer-kpi-private-bg);
    border-color: var(--organizer-kpi-private-border);
    color: var(--organizer-kpi-private-text);
}

.slot-visibility-btn:focus-visible {
    outline: 3px solid var(--organizer-focus-ring);
    outline-offset: 2px;
}

.slot-patient-name {
    font-size: var(--clinic-text-sm);
    font-weight: 700;
    color: var(--organizer-text-primary);
    line-height: 1.25;
    min-width: 0;
    overflow-wrap: anywhere;
}

.slot-turn-pill {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 0.12rem 0.5rem;
    border-radius: 9999px;
    color: var(--organizer-accent-fg);
    font-size: 0.75rem;
    font-weight: 700;
    line-height: 1.25;
    cursor: help;
}

.slot-turn-pill.is-public {
    background-color: var(--organizer-booked-public-accent);
}

.slot-turn-pill.is-private {
    background-color: var(--organizer-booked-private-accent);
}

.slot-turn-pill:focus-visible {
    outline: 3px solid var(--organizer-focus-ring);
    outline-offset: 2px;
}

.slot-demo-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    padding: 0.1rem 0.45rem;
    border-radius: 9999px;
    font-size: 0.72rem;
    font-weight: 700;
    line-height: 1.25;
}

.slot-demo-chip.is-male {
    background-color: var(--organizer-sex-m-bg);
    color: var(--organizer-sex-m-text);
}

.slot-demo-chip.is-female {
    background-color: var(--organizer-sex-f-bg);
    color: var(--organizer-sex-f-text);
}

.slot-demo-chip--stage.is-public {
    background-color: var(--organizer-booked-public-chip-bg);
    color: var(--organizer-booked-public-chip-text);
}

.slot-demo-chip--stage.is-private {
    background-color: var(--organizer-booked-private-chip-bg);
    color: var(--organizer-booked-private-chip-text);
}

.slot-doctor-name {
    font-size: var(--clinic-text-xs);
    font-weight: 700;
    color: var(--organizer-text-primary);
    line-height: 1.3;
    overflow-wrap: anywhere;
}

.slot-specialty-name {
    font-size: var(--clinic-text-xs);
    font-weight: 400;
    color: var(--organizer-text-secondary);
    line-height: 1.3;
    overflow-wrap: anywhere;
}

.slot-break-icon {
    color: var(--organizer-text-secondary);
}

.slot-break-title {
    font-size: var(--clinic-text-sm);
    font-weight: 700;
    color: var(--organizer-text-primary);
    line-height: 1.25;
}

.slot-break-subtitle {
    font-size: var(--clinic-text-xs);
    font-weight: 400;
    color: var(--organizer-text-secondary);
    line-height: 1.25;
}

@media (prefers-reduced-motion: reduce) {
    .weekly-day-column,
    .slot-card,
    .slot-visibility-btn {
        transition: none;
    }

    .slot-card:hover,
    .slot-card:active,
    .slot-visibility-btn:hover,
    .slot-visibility-btn:active {
        transform: none;
    }
}
</style>
