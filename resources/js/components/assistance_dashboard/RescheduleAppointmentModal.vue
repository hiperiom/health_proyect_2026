<script setup lang="ts">
import { AlertCircle, CalendarDays, Clock, Lock } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    rescheduleAvailability as rescheduleAvailabilityRoute,
    rescheduleOptions as rescheduleOptionsRoute,
} from '@/routes/assistance-dashboard/bookings';
import type {
    AssistanceBookingItem,
    RescheduleDayOption,
    RescheduleDoctorOption,
    RescheduleOptionsPayload,
    RescheduleSlotOption,
} from '@/types/assistance_dashboard';

const props = withDefaults(
    defineProps<{
        open: boolean;
        booking: AssistanceBookingItem | null;
        isSubmitting?: boolean;
        serverError?: string | null;
    }>(),
    {
        isSubmitting: false,
        serverError: null,
    },
);

const emit = defineEmits<{
    (e: 'update:open', value: boolean): void;
    (
        e: 'submit',
        payload: {
            ambulatory_id: number;
            doctor_id: number;
            appointment_date: string;
            appointment_slot_id: number;
            appointment_time: string;
        },
    ): void;
}>();

const isLoadingOptions = ref(false);
const isLoadingAvailability = ref(false);
const loadError = ref<string | null>(null);
const optionsData = ref<RescheduleOptionsPayload | null>(null);

const selectedBranchId = ref<string>('');
const selectedDoctorId = ref<string>('');
const selectedDateIso = ref<string>('');
const selectedSlotId = ref<number | null>(null);

const availabilityDays = ref<RescheduleDayOption[]>([]);

const selectedBranch = computed(() => {
    const id = Number.parseInt(selectedBranchId.value, 10);

    return (
        optionsData.value?.branches.find((branch) => branch.id === id) ?? null
    );
});

const availableDoctors = computed<RescheduleDoctorOption[]>(
    () => selectedBranch.value?.doctors ?? [],
);

const selectedDay = computed<RescheduleDayOption | null>(
    () =>
        availabilityDays.value.find(
            (day) => day.dateIso === selectedDateIso.value,
        ) ?? null,
);

const selectedSlot = computed<RescheduleSlotOption | null>(
    () =>
        selectedDay.value?.slots.find(
            (slot) => slot.slotId === selectedSlotId.value,
        ) ?? null,
);

const canSubmit = computed(
    () =>
        Boolean(optionsData.value?.canReschedule) &&
        selectedBranchId.value !== '' &&
        selectedDoctorId.value !== '' &&
        selectedDateIso.value !== '' &&
        selectedSlot.value !== null &&
        !props.isSubmitting,
);

async function fetchOptions(bookingId: number): Promise<void> {
    isLoadingOptions.value = true;
    loadError.value = null;
    optionsData.value = null;
    availabilityDays.value = [];
    selectedBranchId.value = '';
    selectedDoctorId.value = '';
    selectedDateIso.value = '';
    selectedSlotId.value = null;

    try {
        const response = await fetch(
            rescheduleOptionsRoute.url({ booking: bookingId }),
            {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            },
        );

        if (!response.ok) {
            throw new Error(
                'No se pudieron cargar las sucursales disponibles para reprogramar.',
            );
        }

        const data = (await response.json()) as RescheduleOptionsPayload;
        optionsData.value = data;

        if (!data.canReschedule) {
            return;
        }

        const currentBranch = data.branches.find(
            (b) => b.id === data.booking.ambulatoryId,
        );
        const defaultBranch = currentBranch ?? data.branches[0] ?? null;

        if (defaultBranch) {
            selectedBranchId.value = String(defaultBranch.id);
            const currentDoc = defaultBranch.doctors.find(
                (d) => d.id === data.booking.doctorId,
            );
            const defaultDoc = currentDoc ?? defaultBranch.doctors[0] ?? null;

            if (defaultDoc) {
                selectedDoctorId.value = String(defaultDoc.id);
            }
        }
    } catch (error) {
        loadError.value =
            error instanceof Error
                ? error.message
                : 'Ocurrió un error al consultar las opciones de reprogramación.';
    } finally {
        isLoadingOptions.value = false;
    }
}

async function fetchAvailability(
    bookingId: number,
    ambulatoryId: number,
    doctorId: number,
): Promise<void> {
    isLoadingAvailability.value = true;
    loadError.value = null;
    availabilityDays.value = [];
    selectedDateIso.value = '';
    selectedSlotId.value = null;

    try {
        const url = rescheduleAvailabilityRoute.url(
            { booking: bookingId },
            {
                query: {
                    ambulatory_id: ambulatoryId,
                    doctor_id: doctorId,
                },
            },
        );

        const response = await fetch(url, {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });

        if (!response.ok) {
            throw new Error(
                'No se pudo obtener la disponibilidad para la sucursal y médico seleccionados.',
            );
        }

        const data = (await response.json()) as {
            days: RescheduleDayOption[];
        };
        availabilityDays.value = data.days ?? [];

        if (availabilityDays.value.length > 0) {
            selectedDateIso.value = availabilityDays.value[0].dateIso;
            selectedSlotId.value =
                availabilityDays.value[0].slots[0]?.slotId ?? null;
        }
    } catch (error) {
        loadError.value =
            error instanceof Error
                ? error.message
                : 'Ocurrió un error al consultar la disponibilidad.';
    } finally {
        isLoadingAvailability.value = false;
    }
}

watch(
    () => [props.open, props.booking?.id] as const,
    ([isOpen, bookingId]) => {
        if (isOpen && typeof bookingId === 'number') {
            void fetchOptions(bookingId);
        }
    },
);

watch(selectedBranchId, (nextBranchId) => {
    const branchIdNum = Number.parseInt(nextBranchId, 10);
    const branch = optionsData.value?.branches.find(
        (item) => item.id === branchIdNum,
    );

    if (!branch) {
        selectedDoctorId.value = '';
        availabilityDays.value = [];
        selectedDateIso.value = '';
        selectedSlotId.value = null;

        return;
    }

    const exists = branch.doctors.some(
        (doc) => String(doc.id) === selectedDoctorId.value,
    );
    if (!exists) {
        selectedDoctorId.value = branch.doctors[0]
            ? String(branch.doctors[0].id)
            : '';
    }
});

watch(
    () => [selectedBranchId.value, selectedDoctorId.value] as const,
    ([branchId, doctorId]) => {
        if (
            !props.open ||
            !props.booking ||
            !branchId ||
            !doctorId ||
            !optionsData.value?.canReschedule
        ) {
            availabilityDays.value = [];
            selectedDateIso.value = '';
            selectedSlotId.value = null;

            return;
        }

        const branchNum = Number.parseInt(branchId, 10);
        const doctorNum = Number.parseInt(doctorId, 10);

        if (!Number.isNaN(branchNum) && !Number.isNaN(doctorNum)) {
            void fetchAvailability(props.booking.id, branchNum, doctorNum);
        }
    },
);

function selectDay(day: RescheduleDayOption): void {
    selectedDateIso.value = day.dateIso;
    selectedSlotId.value = day.slots[0]?.slotId ?? null;
}

function handleSubmit(): void {
    if (!canSubmit.value || !selectedSlot.value) {
        return;
    }

    emit('submit', {
        ambulatory_id: Number.parseInt(selectedBranchId.value, 10),
        doctor_id: Number.parseInt(selectedDoctorId.value, 10),
        appointment_date: selectedDateIso.value,
        appointment_slot_id: selectedSlot.value.slotId,
        appointment_time: selectedSlot.value.startTime,
    });
}
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="assist-resched-dialog">
            <DialogHeader>
                <DialogTitle class="clinic-text-title">
                    Nueva cita · Reprogramar
                </DialogTitle>
                <DialogDescription class="clinic-text-sm">
                    El centro de salud y la especialidad permanecen bloqueados a
                    los de la cita original. Puedes elegir otra sucursal del
                    mismo centro, fecha y horario disponible.
                </DialogDescription>
            </DialogHeader>

            <div v-if="isLoadingOptions" class="assist-resched-skel">
                <span class="clinic-skeleton assist-skel-block"></span>
                <span class="clinic-skeleton assist-skel-block"></span>
                <span class="clinic-skeleton assist-skel-block-lg"></span>
            </div>

            <div
                v-else-if="optionsData && !optionsData.canReschedule"
                role="alert"
                class="assist-modal-alert clinic-text-sm"
            >
                <AlertCircle :size="16" aria-hidden="true" />
                <span>
                    {{
                        optionsData.reason ||
                        'Esta cita no puede ser reprogramada.'
                    }}
                </span>
            </div>

            <form
                v-else-if="optionsData"
                class="assist-resched-form"
                @submit.prevent="handleSubmit"
            >
                <!-- Campos bloqueados -->
                <div class="assist-locked-grid">
                    <div class="assist-field-group">
                        <label
                            for="resched-health-center"
                            class="form-label clinic-text-xs assist-field-label"
                        >
                            <span>Centro de salud</span>
                            <span class="assist-lock-pill">
                                <Lock :size="11" aria-hidden="true" />
                                <span>Bloqueado</span>
                            </span>
                        </label>
                        <input
                            id="resched-health-center"
                            type="text"
                            class="form-control assist-locked-input"
                            :value="
                                optionsData.booking.healthCenterName ||
                                'No asignado'
                            "
                            disabled
                            readonly
                        />
                    </div>

                    <div class="assist-field-group">
                        <label
                            for="resched-specialty"
                            class="form-label clinic-text-xs assist-field-label"
                        >
                            <span>Especialidad</span>
                            <span class="assist-lock-pill">
                                <Lock :size="11" aria-hidden="true" />
                                <span>Bloqueado</span>
                            </span>
                        </label>
                        <input
                            id="resched-specialty"
                            type="text"
                            class="form-control assist-locked-input"
                            :value="
                                optionsData.booking.specialtyName ||
                                'No asignada'
                            "
                            disabled
                            readonly
                        />
                    </div>
                </div>

                <!-- Sucursal y médico disponibles -->
                <div class="assist-select-grid">
                    <div class="assist-field-group">
                        <label
                            for="resched-branch"
                            class="form-label clinic-text-xs assist-field-label"
                        >
                            Sucursal (mismo centro)
                        </label>
                        <select
                            id="resched-branch"
                            v-model="selectedBranchId"
                            class="form-select assist-input"
                            :disabled="isSubmitting"
                        >
                            <option
                                v-for="branch in optionsData.branches"
                                :key="branch.id"
                                :value="String(branch.id)"
                            >
                                {{ branch.name }}
                            </option>
                        </select>
                    </div>

                    <div class="assist-field-group">
                        <label
                            for="resched-doctor"
                            class="form-label clinic-text-xs assist-field-label"
                        >
                            Médico disponible
                        </label>
                        <select
                            id="resched-doctor"
                            v-model="selectedDoctorId"
                            class="form-select assist-input"
                            :disabled="
                                isSubmitting || availableDoctors.length === 0
                            "
                        >
                            <option
                                v-if="availableDoctors.length === 0"
                                value=""
                            >
                                Sin médicos para esta especialidad
                            </option>
                            <option
                                v-for="doc in availableDoctors"
                                :key="doc.id"
                                :value="String(doc.id)"
                            >
                                {{ doc.name }}
                            </option>
                        </select>
                    </div>
                </div>

                <!-- Fechas y horarios -->
                <div v-if="isLoadingAvailability" class="assist-resched-skel">
                    <span class="clinic-skeleton assist-skel-block-lg"></span>
                </div>

                <div
                    v-else-if="availabilityDays.length === 0"
                    class="assist-empty-slots clinic-text-xs"
                >
                    <CalendarDays :size="18" aria-hidden="true" />
                    <span>
                        No hay fechas ni turnos disponibles para la sucursal y
                        médico seleccionados.
                    </span>
                </div>

                <template v-else>
                    <div class="assist-field-group">
                        <span class="clinic-text-xs assist-field-label">
                            Fecha disponible
                        </span>
                        <div class="assist-days-grid">
                            <button
                                v-for="day in availabilityDays"
                                :key="day.dateIso"
                                type="button"
                                class="assist-day-btn"
                                :class="{
                                    'is-selected':
                                        selectedDateIso === day.dateIso,
                                }"
                                @click="selectDay(day)"
                            >
                                <span class="clinic-text-xs assist-day-short">
                                    {{ day.dayShort }}
                                </span>
                                <span
                                    class="clinic-text-base assist-day-num clinic-tabular"
                                >
                                    {{ day.dayNumber }}
                                </span>
                                <span class="clinic-text-xs assist-day-month">
                                    {{ day.monthShort }}
                                </span>
                            </button>
                        </div>
                    </div>

                    <div v-if="selectedDay" class="assist-field-group">
                        <span class="clinic-text-xs assist-field-label">
                            <Clock :size="13" aria-hidden="true" />
                            <span>
                                Horarios disponibles ·
                                {{ selectedDay.fullLabel }}
                            </span>
                        </span>
                        <div class="assist-slots-grid">
                            <button
                                v-for="slot in selectedDay.slots"
                                :key="slot.slotId"
                                type="button"
                                class="assist-slot-btn clinic-tabular"
                                :class="{
                                    'is-selected':
                                        selectedSlotId === slot.slotId,
                                }"
                                @click="selectedSlotId = slot.slotId"
                            >
                                {{ slot.formattedTime }}
                            </button>
                        </div>
                    </div>
                </template>

                <Transition name="assist-alert">
                    <div
                        v-if="loadError || serverError"
                        role="alert"
                        class="assist-modal-alert clinic-text-xs"
                    >
                        <AlertCircle :size="15" aria-hidden="true" />
                        <span>{{ loadError || serverError }}</span>
                    </div>
                </Transition>

                <DialogFooter class="assist-modal-actions">
                    <Button
                        type="button"
                        variant="outline"
                        class="assist-modal-btn"
                        :disabled="isSubmitting"
                        @click="emit('update:open', false)"
                    >
                        Cerrar
                    </Button>
                    <Button
                        type="submit"
                        class="assist-modal-btn"
                        :disabled="!canSubmit"
                    >
                        {{
                            isSubmitting
                                ? 'Guardando...'
                                : 'Confirmar reprogramación'
                        }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>

<style scoped>
.assist-resched-dialog {
    max-width: 40rem;
}

.assist-resched-form {
    display: flex;
    flex-direction: column;
    gap: 1rem;
}

.assist-locked-grid,
.assist-select-grid {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 0.75rem;
}

@media (min-width: 640px) {
    .assist-locked-grid,
    .assist-select-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

.assist-field-group {
    display: flex;
    min-width: 0;
    flex-direction: column;
    gap: 0.35rem;
}

.assist-field-label {
    display: inline-flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.4rem;
    margin-bottom: 0;
    font-weight: 600;
    color: var(--bs-emphasis-color);
}

.assist-lock-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    padding: 0.1rem 0.45rem;
    border-radius: 9999px;
    border: 1px solid var(--bs-border-color);
    background-color: var(--bs-secondary-bg);
    color: var(--bs-secondary-color);
    font-weight: 500;
}

.assist-locked-input {
    min-height: 2.5rem;
    background-color: var(--bs-secondary-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-secondary-color);
    font-size: var(--clinic-text-sm);
    cursor: not-allowed;
    opacity: 1;
}

.assist-input {
    min-height: 2.5rem;
    background-color: var(--clinic-input-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-body-color);
    font-size: var(--clinic-text-sm);
}

.assist-input:focus-visible {
    outline: 0;
    border-color: var(--bs-primary);
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.assist-days-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(4.25rem, 1fr));
    gap: 0.5rem;
}

.assist-day-btn {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 0.1rem;
    min-height: 4rem;
    padding: 0.4rem;
    border-radius: var(--bs-border-radius);
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-input-bg);
    color: var(--bs-body-color);
    cursor: pointer;
    transition:
        border-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        background-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        transform 120ms var(--clinic-ease-out);
}

.assist-day-btn:hover {
    border-color: var(--bs-primary-border-subtle);
    background-color: var(--bs-primary-bg-subtle);
}

.assist-day-btn:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.assist-day-btn:active {
    transform: scale(0.97);
}

.assist-day-btn.is-selected {
    background-color: var(--bs-primary);
    border-color: var(--bs-primary);
    color: var(--bs-white);
}

.assist-day-short,
.assist-day-month {
    opacity: 0.85;
}

.assist-day-num {
    font-weight: 700;
}

.assist-slots-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(6rem, 1fr));
    gap: 0.5rem;
}

.assist-slot-btn {
    min-height: 2.5rem;
    padding: 0.35rem 0.65rem;
    border-radius: var(--bs-border-radius);
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-input-bg);
    color: var(--bs-body-color);
    font-size: var(--clinic-text-xs);
    font-weight: 600;
    cursor: pointer;
    transition:
        border-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        background-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        transform 120ms var(--clinic-ease-out);
}

.assist-slot-btn:hover {
    border-color: var(--bs-primary-border-subtle);
    background-color: var(--bs-primary-bg-subtle);
}

.assist-slot-btn:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.assist-slot-btn:active {
    transform: scale(0.97);
}

.assist-slot-btn.is-selected {
    background-color: var(--bs-primary);
    border-color: var(--bs-primary);
    color: var(--bs-white);
}

.assist-empty-slots {
    display: flex;
    align-items: center;
    gap: 0.6rem;
    padding: 1rem;
    border-radius: var(--bs-border-radius);
    border: 1px dashed var(--bs-border-color);
    background-color: var(--bs-secondary-bg);
    color: var(--bs-secondary-color);
}

.assist-resched-skel {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
}

.assist-skel-block {
    width: 100%;
    height: 2.5rem;
}

.assist-skel-block-lg {
    width: 100%;
    height: 5rem;
}

.assist-modal-alert {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    padding: 0.65rem 0.75rem;
    border-radius: var(--bs-border-radius);
    border: 1px dashed var(--bs-danger-border-subtle);
    background-color: var(--bs-danger-bg-subtle);
    color: var(--bs-danger-text-emphasis);
}

.assist-modal-actions {
    display: flex;
    flex-wrap: wrap;
    justify-content: flex-end;
    gap: 0.5rem;
}

.assist-modal-btn {
    min-height: 2.5rem;
}

.assist-alert-enter-active,
.assist-alert-leave-active {
    transition:
        opacity 180ms var(--clinic-ease-out),
        transform 180ms var(--clinic-ease-out);
}

.assist-alert-enter-from,
.assist-alert-leave-to {
    opacity: 0;
    transform: translate3d(0, -4px, 0);
}

@media (prefers-reduced-motion: reduce) {
    .assist-day-btn,
    .assist-slot-btn,
    .assist-alert-enter-active,
    .assist-alert-leave-active {
        transition: none !important;
    }

    .assist-day-btn:active,
    .assist-slot-btn:active {
        transform: none;
    }

    .clinic-skeleton {
        animation: none !important;
        opacity: 0.72;
    }
}
</style>
