<script setup lang="ts">
import { AlertCircle, CalendarDays, Lock } from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import DoctorAvailabilityCalendar from '@/components/new_appointment/DoctorAvailabilityCalendar.vue';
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
    RescheduleAvailabilityPayload,
    RescheduleDoctorOption,
    RescheduleOptionsPayload,
} from '@/types/assistance_dashboard';
import type { DoctorAvailableSlot } from '@/types/new_appointment';

const props = withDefaults(
    defineProps<{
        open: boolean;
        booking: AssistanceBookingItem | null;
        isSubmitting?: boolean;
        serverError?: string | null;
        optionsUrlResolver?: (bookingId: number) => string;
        availabilityUrlResolver?: (
            bookingId: number,
            query: { ambulatory_id: number; doctor_id: number; month?: string },
        ) => string;
    }>(),
    {
        isSubmitting: false,
        serverError: null,
        optionsUrlResolver: undefined,
        availabilityUrlResolver: undefined,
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
const availability = ref<RescheduleAvailabilityPayload | null>(null);
const activeMonth = ref<string>('');
const clinicToday = ref<string>(new Date().toISOString().slice(0, 10));

let availabilityAbort: AbortController | null = null;

onBeforeUnmount(() => {
    if (availabilityAbort) {
        availabilityAbort.abort();
        availabilityAbort = null;
    }
});

const selectedBranch = computed(() => {
    const id = Number.parseInt(selectedBranchId.value, 10);

    return (
        optionsData.value?.branches.find((branch) => branch.id === id) ?? null
    );
});

const availableDoctors = computed<RescheduleDoctorOption[]>(
    () => selectedBranch.value?.doctors ?? [],
);

const resolvedSelectedSlot = computed<DoctorAvailableSlot | null>(() => {
    if (!selectedDateIso.value || !availability.value) {
        return null;
    }

    return availability.value.days[selectedDateIso.value]?.[0] ?? null;
});

const currentDateFormatted = computed<string | null>(() => {
    const raw = optionsData.value?.booking.appointmentDate ?? '';
    const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(raw);

    if (match) {
        return `${match[3]}/${match[2]}/${match[1]}`;
    }

    return raw !== '' ? raw : null;
});

const canSubmit = computed(
    () =>
        Boolean(optionsData.value?.canReschedule) &&
        selectedBranchId.value !== '' &&
        selectedDoctorId.value !== '' &&
        selectedDateIso.value !== '' &&
        resolvedSelectedSlot.value !== null &&
        !isLoadingAvailability.value &&
        !props.isSubmitting,
);

function resetAvailability(): void {
    if (availabilityAbort) {
        availabilityAbort.abort();
        availabilityAbort = null;
    }

    availability.value = null;
    selectedDateIso.value = '';
}

async function fetchOptions(bookingId: number): Promise<void> {
    isLoadingOptions.value = true;
    loadError.value = null;
    optionsData.value = null;
    selectedBranchId.value = '';
    selectedDoctorId.value = '';
    resetAvailability();

    try {
        const optionsUrl = props.optionsUrlResolver
            ? props.optionsUrlResolver(bookingId)
            : rescheduleOptionsRoute.url({ booking: bookingId });

        const response = await fetch(optionsUrl, {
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

        if (data.today && /^\d{4}-\d{2}-\d{2}$/.test(data.today)) {
            clinicToday.value = data.today;
            activeMonth.value = data.today.slice(0, 7);
        } else {
            activeMonth.value = clinicToday.value.slice(0, 7);
        }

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
    month?: string,
): Promise<void> {
    if (availabilityAbort) {
        availabilityAbort.abort();
    }

    const controller = new AbortController();
    availabilityAbort = controller;
    isLoadingAvailability.value = true;
    loadError.value = null;
    selectedDateIso.value = '';

    try {
        const query: {
            ambulatory_id: number;
            doctor_id: number;
            month?: string;
        } = {
            ambulatory_id: ambulatoryId,
            doctor_id: doctorId,
        };

        if (month && /^\d{4}-\d{2}$/.test(month)) {
            query.month = month;
        }

        const url = props.availabilityUrlResolver
            ? props.availabilityUrlResolver(bookingId, query)
            : rescheduleAvailabilityRoute.url(
                  { booking: bookingId },
                  { query },
              );

        const response = await fetch(url, {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            signal: controller.signal,
        });

        if (!response.ok) {
            throw new Error(
                'No se pudo obtener la disponibilidad para la sucursal y médico seleccionados.',
            );
        }

        const data = (await response.json()) as RescheduleAvailabilityPayload;

        if (availabilityAbort !== controller) {
            return;
        }

        availability.value = data;

        if (data.today && /^\d{4}-\d{2}-\d{2}$/.test(data.today)) {
            clinicToday.value = data.today;
        }

        if (data.month && /^\d{4}-\d{2}$/.test(data.month)) {
            activeMonth.value = data.month;
        }

        const monthDates = Object.keys(data.days ?? {}).sort();
        if (
            data.first_available_date &&
            data.days?.[data.first_available_date]?.length
        ) {
            selectedDateIso.value = data.first_available_date;
        } else if (monthDates.length > 0) {
            selectedDateIso.value = monthDates[0];
        } else {
            selectedDateIso.value = '';
        }
    } catch (error) {
        if (error instanceof DOMException && error.name === 'AbortError') {
            return;
        }

        availability.value = null;
        loadError.value =
            error instanceof Error
                ? error.message
                : 'Ocurrió un error al consultar la disponibilidad.';
    } finally {
        if (availabilityAbort === controller) {
            isLoadingAvailability.value = false;
        }
    }
}

watch(
    () => [props.open, props.booking?.id] as const,
    ([isOpen, bookingId]) => {
        if (isOpen && typeof bookingId === 'number') {
            void fetchOptions(bookingId);
        } else if (!isOpen) {
            resetAvailability();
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
        resetAvailability();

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
            resetAvailability();

            return;
        }

        const branchNum = Number.parseInt(branchId, 10);
        const doctorNum = Number.parseInt(doctorId, 10);

        if (!Number.isNaN(branchNum) && !Number.isNaN(doctorNum)) {
            void fetchAvailability(props.booking.id, branchNum, doctorNum);
        }
    },
);

function handleMonthChange(nextMonth: string): void {
    activeMonth.value = nextMonth;

    if (!props.booking || !selectedBranchId.value || !selectedDoctorId.value) {
        return;
    }

    const branchNum = Number.parseInt(selectedBranchId.value, 10);
    const doctorNum = Number.parseInt(selectedDoctorId.value, 10);

    if (!Number.isNaN(branchNum) && !Number.isNaN(doctorNum)) {
        void fetchAvailability(
            props.booking.id,
            branchNum,
            doctorNum,
            nextMonth,
        );
    }
}

function handleDateSelect(dateIso: string): void {
    selectedDateIso.value = dateIso;
}

function handleSubmit(): void {
    if (!canSubmit.value) {
        return;
    }

    emit('submit', {
        ambulatory_id: Number.parseInt(selectedBranchId.value, 10),
        doctor_id: Number.parseInt(selectedDoctorId.value, 10),
        appointment_date: selectedDateIso.value,
    });
}
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent
            class="clinic-dialog-panel--wide clinic-dialog-panel--sticky-layout assist-resched-dialog"
        >
            <DialogHeader class="assist-resched-header">
                <DialogTitle class="clinic-text-title">
                    Reprogramar cita
                </DialogTitle>
                <DialogDescription class="clinic-text-sm">
                    El centro de salud y la especialidad permanecen bloqueados a
                    los de la cita original. Elige una nueva sucursal, médico o
                    fecha con cupos disponibles.
                </DialogDescription>
            </DialogHeader>

            <div v-if="isLoadingOptions" class="assist-resched-body">
                <div class="assist-resched-skel">
                    <span class="clinic-skeleton assist-skel-block"></span>
                    <span class="clinic-skeleton assist-skel-block"></span>
                    <span class="clinic-skeleton assist-skel-block-lg"></span>
                </div>
            </div>

            <template v-else-if="optionsData && !optionsData.canReschedule">
                <div class="assist-resched-body">
                    <div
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
                </div>
                <DialogFooter class="assist-resched-footer assist-modal-actions">
                    <Button
                        type="button"
                        variant="outline"
                        class="assist-modal-btn"
                        @click="emit('update:open', false)"
                    >
                        Cerrar
                    </Button>
                </DialogFooter>
            </template>

            <form
                v-else-if="optionsData"
                class="assist-resched-form"
                @submit.prevent="handleSubmit"
            >
                <div class="assist-resched-body">
                    <!-- Resumen de la cita actual -->
                <div class="assist-current-summary clinic-text-xs">
                    <CalendarDays
                        :size="15"
                        class="assist-current-icon"
                        aria-hidden="true"
                    />
                    <div class="assist-current-text">
                        <span class="assist-current-label">Cita actual:</span>
                        <span class="assist-current-value">
                            {{ optionsData.booking.branchName || 'Sin sede' }}
                            ·
                            {{
                                optionsData.booking.doctorName ||
                                'Médico por asignar'
                            }}
                            <template v-if="currentDateFormatted">
                                ·
                                <span class="clinic-tabular">
                                    {{ currentDateFormatted }}
                                </span>
                            </template>
                        </span>
                    </div>
                </div>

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

                <!-- Calendario mensual de días y cupos disponibles -->
                    <div class="assist-resched-calendar-wrap">
                        <DoctorAvailabilityCalendar
                            v-if="selectedBranchId && selectedDoctorId"
                            :availability="availability"
                            :loading="isLoadingAvailability"
                            :active-month="activeMonth"
                            :selected-date="selectedDateIso"
                            :selected-slot="resolvedSelectedSlot"
                            :today="clinicToday"
                            mode="reschedule"
                            @change-month="handleMonthChange"
                            @select-date="handleDateSelect"
                        />
                    </div>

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
                </div>

                <DialogFooter class="assist-resched-footer assist-modal-actions">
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
.assist-resched-header {
    flex: 0 0 auto;
    flex-shrink: 0;
    padding: 1rem 2.75rem 0.85rem 1rem;
    border-bottom: 1px solid var(--bs-border-color);
}

@media (min-width: 576px) {
    .assist-resched-header {
        padding: 1.25rem 3rem 1rem 1.5rem;
    }
}

.assist-resched-form {
    display: flex;
    flex-direction: column;
    flex: 1 1 auto;
    min-height: 0;
    overflow: hidden;
}

.assist-resched-body {
    display: flex;
    flex-direction: column;
    gap: 1rem;
    flex: 1 1 auto;
    min-height: 0;
    overflow-y: auto;
    overflow-x: hidden;
    overscroll-behavior: contain;
    padding: 1rem;
}

@media (min-width: 576px) {
    .assist-resched-body {
        padding: 1.25rem 1.5rem;
    }
}

.assist-resched-calendar-wrap {
    min-width: 0;
    width: 100%;
}

.assist-resched-footer {
    flex: 0 0 auto;
    flex-shrink: 0;
    padding: 0.85rem 1rem;
    border-top: 1px solid var(--bs-border-color);
    background-color: var(--clinic-glass-overlay-bg);
}

@media (min-width: 576px) {
    .assist-resched-footer {
        padding: 1rem 1.5rem;
    }
}

.assist-current-summary {
    display: flex;
    align-items: center;
    gap: 0.55rem;
    padding: 0.65rem 0.85rem;
    border-radius: var(--bs-border-radius-lg);
    border: 1px solid var(--bs-primary-border-subtle);
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
}

.assist-current-icon {
    flex-shrink: 0;
}

.assist-current-text {
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    gap: 0.3rem;
    min-width: 0;
}

.assist-current-label {
    font-weight: 700;
}

.assist-current-value {
    font-weight: 500;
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
    .assist-alert-enter-active,
    .assist-alert-leave-active {
        transition: none !important;
    }

    .clinic-skeleton {
        animation: none !important;
        opacity: 0.72;
    }
}
</style>
