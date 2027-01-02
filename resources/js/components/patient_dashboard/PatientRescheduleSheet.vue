<script setup lang="ts">
import {
    ArrowDown,
    ArrowRight,
    Building2,
    Calendar,
    CalendarSync,
    FlaskConical,
    Stethoscope,
    Video,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import DoctorAvailabilityCalendar from '@/components/new_appointment/DoctorAvailabilityCalendar.vue';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import type {
    DoctorAvailabilityResponse,
    DoctorAvailableSlot,
} from '@/types/new_appointment';
import type { PatientDashboardAppointment } from '@/types/patient_dashboard';

const SHORT_WEEKDAYS = ['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb'];
const SHORT_MONTHS = [
    'Ene',
    'Feb',
    'Mar',
    'Abr',
    'May',
    'Jun',
    'Jul',
    'Ago',
    'Sep',
    'Oct',
    'Nov',
    'Dic',
];
const ISO_DATE_PATTERN = /^\d{4}-\d{2}-\d{2}$/;

const props = defineProps<{
    open: boolean;
    appointment: PatientDashboardAppointment | null;
    availability: DoctorAvailabilityResponse | null;
    loading: boolean;
    activeMonth: string;
    selectedDate: string;
    selectedSlot: DoctorAvailableSlot | null;
    today: string;
    submitting: boolean;
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
    changeMonth: [month: string];
    selectDate: [date: string];
    confirm: [];
}>();

const photoFailed = ref(false);

watch(
    () => props.appointment?.providerPhoto,
    () => {
        photoFailed.value = false;
    },
);

function formatShortSpanishDate(dateIso: string): string {
    const parsed = new Date(`${dateIso}T00:00:00`);

    if (Number.isNaN(parsed.getTime())) {
        return dateIso;
    }

    const weekday = SHORT_WEEKDAYS[parsed.getDay()] ?? '';
    const day = parsed.getDate();
    const month = SHORT_MONTHS[parsed.getMonth()] ?? '';
    const year = parsed.getFullYear();

    return `${weekday} ${day} ${month} ${year}`;
}

const modalityKey = computed(() => props.appointment?.modality ?? 'presencial');

const isLaboratory = computed(() => modalityKey.value === 'laboratorio');

const currentDateDisplay = computed(() => {
    const appointmentDate = props.appointment?.appointmentDate?.trim() ?? '';

    if (ISO_DATE_PATTERN.test(appointmentDate)) {
        return formatShortSpanishDate(appointmentDate);
    }

    const explicitLabel = props.appointment?.dateLabel?.trim();

    if (explicitLabel) {
        return explicitLabel;
    }

    return props.appointment?.dateTime?.trim() || 'Por confirmar';
});

const hasSelectedNewDate = computed(() =>
    Boolean(props.selectedDate && props.selectedSlot),
);

const selectedDateDisplay = computed(() => {
    if (!props.selectedDate) {
        return '';
    }

    return formatShortSpanishDate(props.selectedDate);
});

const selectedDateAvailableSpots = computed(() => {
    if (!props.selectedDate || !props.availability) {
        return 0;
    }

    const summarySpots =
        props.availability.day_summaries?.[props.selectedDate]?.available_spots;

    if (typeof summarySpots === 'number') {
        return summarySpots;
    }

    return props.availability.days?.[props.selectedDate]?.length ?? 0;
});

const isLowSpots = computed(
    () =>
        selectedDateAvailableSpots.value > 0 &&
        selectedDateAvailableSpots.value <= 2,
);

const spotsLabel = computed(() => {
    const count = selectedDateAvailableSpots.value;

    return `${count} ${count === 1 ? 'cupo' : 'cupos'}`;
});

const formattedServiceSubtitle = computed(() => {
    const title = props.appointment?.title?.trim() ?? '';

    if (title) {
        return title.replace(/\s+-\s+/g, ' · ');
    }

    return props.appointment?.providerRole?.trim() ?? '';
});

const showProviderPhoto = computed(() =>
    Boolean(props.appointment?.providerPhoto && !photoFailed.value),
);

const providerName = computed(
    () => props.appointment?.provider?.trim() || 'Especialista asignado',
);
</script>

<template>
    <Sheet :open="open" @update:open="emit('update:open', $event)">
        <SheetContent side="right" class="p-0 reschedule-sheet-content">
            <div class="d-flex flex-column h-100">
                <SheetHeader
                    class="reschedule-sheet-header border-bottom border-secondary-subtle text-start"
                >
                    <div class="d-flex align-items-center gap-3 pe-5">
                        <span
                            class="reschedule-header-icon"
                            aria-hidden="true"
                        >
                            <CalendarSync :size="19" />
                        </span>
                        <SheetTitle
                            class="clinic-text-title fw-semibold text-body mb-0"
                        >
                            Reprogramar día de la cita
                        </SheetTitle>
                        <SheetDescription class="visually-hidden">
                            {{ formattedServiceSubtitle }} · {{ providerName }}
                        </SheetDescription>
                    </div>

                    <div class="reschedule-doctor-card mt-3">
                        <div class="reschedule-provider-avatar">
                            <img
                                v-if="showProviderPhoto"
                                :src="appointment?.providerPhoto ?? ''"
                                :alt="`Foto de ${providerName}`"
                                class="reschedule-provider-img"
                                @error="photoFailed = true"
                            />
                            <Building2
                                v-else-if="isLaboratory"
                                :size="20"
                                aria-hidden="true"
                            />
                            <Stethoscope
                                v-else
                                :size="20"
                                aria-hidden="true"
                            />
                        </div>

                        <div class="min-w-0 flex-grow-1">
                            <div
                                class="d-flex flex-wrap align-items-center gap-2"
                            >
                                <span
                                    class="clinic-text-base fw-semibold text-body text-break"
                                >
                                    {{ providerName }}
                                </span>
                                <span
                                    v-if="appointment?.badgeLabel"
                                    class="reschedule-modality-pill"
                                    :class="`is-${modalityKey}`"
                                >
                                    <Video
                                        v-if="modalityKey === 'video'"
                                        :size="13"
                                        aria-hidden="true"
                                    />
                                    <FlaskConical
                                        v-else-if="
                                            modalityKey === 'laboratorio'
                                        "
                                        :size="13"
                                        aria-hidden="true"
                                    />
                                    <Stethoscope
                                        v-else
                                        :size="13"
                                        aria-hidden="true"
                                    />
                                    <span>{{ appointment.badgeLabel }}</span>
                                </span>
                            </div>

                            <div
                                v-if="formattedServiceSubtitle"
                                class="d-flex align-items-center gap-1 mt-1 clinic-text-sm text-body-secondary"
                            >
                                <Video
                                    v-if="modalityKey === 'video'"
                                    :size="14"
                                    class="flex-shrink-0 opacity-75"
                                    aria-hidden="true"
                                />
                                <FlaskConical
                                    v-else-if="modalityKey === 'laboratorio'"
                                    :size="14"
                                    class="flex-shrink-0 opacity-75"
                                    aria-hidden="true"
                                />
                                <Stethoscope
                                    v-else
                                    :size="14"
                                    class="flex-shrink-0 opacity-75"
                                    aria-hidden="true"
                                />
                                <span class="text-truncate">{{
                                    formattedServiceSubtitle
                                }}</span>
                            </div>
                        </div>
                    </div>
                </SheetHeader>

                <div
                    class="p-4 d-flex flex-column gap-4 flex-grow-1 overflow-y-auto reschedule-sheet-body"
                >
                    <section aria-labelledby="reschedule-diff-heading">
                        <h3
                            id="reschedule-diff-heading"
                            class="clinic-text-base fw-semibold text-body mb-2"
                        >
                            Cambio de fecha
                        </h3>

                        <div class="reschedule-diff-shell">
                            <div class="reschedule-date-box is-current">
                                <div class="reschedule-date-kicker">
                                    FECHA ACTUAL
                                </div>
                                <div
                                    class="d-flex flex-wrap align-items-center gap-2 mt-1"
                                >
                                    <span
                                        class="clinic-text-base fw-semibold clinic-tabular reschedule-date-value"
                                        :class="{
                                            'is-struck': hasSelectedNewDate,
                                        }"
                                    >
                                        {{ currentDateDisplay }}
                                    </span>
                                    <span
                                        class="reschedule-meta-pill is-previous"
                                    >
                                        <Calendar
                                            :size="12"
                                            aria-hidden="true"
                                        />
                                        <span>Anterior</span>
                                    </span>
                                </div>
                            </div>

                            <div
                                class="reschedule-arrow-badge"
                                :class="{ 'is-active': hasSelectedNewDate }"
                                aria-hidden="true"
                            >
                                <ArrowRight
                                    :size="16"
                                    class="d-none d-sm-block"
                                />
                                <ArrowDown :size="16" class="d-sm-none" />
                            </div>

                            <div
                                class="reschedule-date-box is-target"
                                :class="
                                    hasSelectedNewDate
                                        ? 'is-selected'
                                        : 'is-empty'
                                "
                            >
                                <div
                                    class="reschedule-date-kicker"
                                    :class="
                                        hasSelectedNewDate
                                            ? 'text-primary'
                                            : 'text-body-secondary'
                                    "
                                >
                                    NUEVA FECHA SELECCIONADA
                                </div>

                                <Transition
                                    name="reschedule-swap"
                                    mode="out-in"
                                >
                                    <div
                                        v-if="hasSelectedNewDate"
                                        :key="selectedDate"
                                        class="d-flex flex-wrap align-items-center gap-2 mt-1"
                                    >
                                        <span
                                            class="clinic-text-base fw-bold text-body clinic-tabular"
                                        >
                                            {{ selectedDateDisplay }}
                                        </span>
                                        <span
                                            v-if="
                                                selectedDateAvailableSpots > 0
                                            "
                                            class="reschedule-meta-pill clinic-tabular"
                                            :class="
                                                isLowSpots
                                                    ? 'is-spots-low'
                                                    : 'is-spots'
                                            "
                                        >
                                            {{ spotsLabel }}
                                        </span>
                                    </div>
                                    <div
                                        v-else
                                        key="empty"
                                        class="clinic-text-sm text-body-secondary mt-1"
                                    >
                                        Selecciona un día en el calendario
                                    </div>
                                </Transition>
                            </div>
                        </div>
                    </section>

                    <section aria-labelledby="reschedule-calendar-heading">
                        <h3
                            id="reschedule-calendar-heading"
                            class="clinic-text-base fw-semibold text-body mb-2"
                        >
                            Elige un nuevo día con cupos disponibles
                        </h3>

                        <DoctorAvailabilityCalendar
                            :availability="availability"
                            :loading="loading"
                            :active-month="activeMonth"
                            :selected-date="selectedDate"
                            :selected-slot="selectedSlot"
                            :today="today"
                            :modality-label="appointment?.badgeLabel ?? null"
                            :branch-opening-time-label="
                                appointment?.branchOpeningTimeLabel ?? null
                            "
                            @change-month="emit('changeMonth', $event)"
                            @select-date="emit('selectDate', $event)"
                        />
                    </section>
                </div>

                <div class="crud-sheet-footer">
                    <Button
                        type="button"
                        variant="outline"
                        @click="emit('update:open', false)"
                    >
                        Cerrar
                    </Button>
                    <Button
                        type="button"
                        :disabled="
                            !selectedDate || !selectedSlot || submitting
                        "
                        @click="emit('confirm')"
                    >
                        {{
                            submitting
                                ? 'Reprogramando...'
                                : 'Confirmar nuevo día'
                        }}
                    </Button>
                </div>
            </div>
        </SheetContent>
    </Sheet>
</template>

<style scoped>
.reschedule-sheet-header {
    padding: 1.25rem 1.5rem 1.125rem;
    background: linear-gradient(
        180deg,
        color-mix(in srgb, var(--bs-primary) 9%, var(--bs-body-bg)) 0%,
        color-mix(in srgb, var(--bs-primary) 4%, var(--bs-body-bg)) 100%
    );
}

.reschedule-header-icon {
    width: 2.5rem;
    height: 2.5rem;
    border-radius: 0.75rem;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    background-color: rgba(var(--bs-primary-rgb), 0.14);
    color: var(--bs-primary-text-emphasis);
    border: 1px solid rgba(var(--bs-primary-rgb), 0.22);
}

.reschedule-doctor-card {
    display: flex;
    align-items: center;
    gap: 0.875rem;
    padding: 0.875rem 1rem;
    border-radius: 0.875rem;
    background-color: var(--bs-body-bg);
    border: 1px solid var(--bs-border-color);
    box-shadow: 0 2px 10px rgba(var(--bs-emphasis-color-rgb), 0.04);
}

.reschedule-provider-avatar {
    width: 3rem;
    height: 3rem;
    border-radius: 9999px;
    overflow: hidden;
    flex-shrink: 0;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    border: 1px solid var(--bs-primary-border-subtle);
}

.reschedule-provider-img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
}

.reschedule-modality-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    padding: 0.15rem 0.55rem;
    border-radius: 9999px;
    font-size: var(--clinic-text-xs);
    font-weight: 600;
    line-height: 1.3;
    white-space: nowrap;
    border: 1px solid var(--bs-primary-border-subtle);
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
}

.reschedule-modality-pill.is-video {
    border-color: var(--bs-info-border-subtle);
    background-color: var(--bs-info-bg-subtle);
    color: var(--bs-info-text-emphasis);
}

.reschedule-modality-pill.is-laboratorio {
    border-color: var(--bs-warning-border-subtle);
    background-color: var(--bs-warning-bg-subtle);
    color: var(--bs-warning-text-emphasis);
}

.reschedule-diff-shell {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 0.625rem;
    padding: 0.75rem;
    border-radius: 0.875rem;
    border: 1px solid var(--bs-border-color);
    background-color: var(--bs-tertiary-bg);
}

@media (min-width: 576px) {
    .reschedule-diff-shell {
        grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr);
        align-items: stretch;
        gap: 0.75rem;
    }
}

.reschedule-date-box {
    min-width: 0;
    border-radius: 0.75rem;
    padding: 0.75rem 0.875rem;
    display: flex;
    flex-direction: column;
    justify-content: center;
    border: 1px solid var(--bs-border-color);
    background-color: var(--bs-body-bg);
    transition:
        background-color var(--clinic-duration-fast, 180ms)
            var(--clinic-ease-out, cubic-bezier(0.16, 1, 0.3, 1)),
        border-color var(--clinic-duration-fast, 180ms)
            var(--clinic-ease-out, cubic-bezier(0.16, 1, 0.3, 1)),
        box-shadow var(--clinic-duration-fast, 180ms)
            var(--clinic-ease-out, cubic-bezier(0.16, 1, 0.3, 1));
}

.reschedule-date-box.is-target.is-empty {
    border-style: dashed;
    background-color: var(--bs-secondary-bg);
}

.reschedule-date-box.is-target.is-selected {
    border-color: rgba(var(--bs-primary-rgb), 0.55);
    background-color: color-mix(
        in srgb,
        var(--bs-primary) 7%,
        var(--bs-body-bg)
    );
    box-shadow: inset 0 1px 0 rgba(var(--bs-primary-rgb), 0.14);
}

.reschedule-date-kicker {
    font-size: var(--clinic-text-xs);
    font-weight: 700;
    letter-spacing: 0.04em;
    color: var(--bs-secondary-color);
    line-height: 1.25;
}

.reschedule-date-value {
    color: var(--bs-body-color);
    transition:
        color var(--clinic-duration-fast, 180ms)
            var(--clinic-ease-out, cubic-bezier(0.16, 1, 0.3, 1)),
        opacity var(--clinic-duration-fast, 180ms)
            var(--clinic-ease-out, cubic-bezier(0.16, 1, 0.3, 1));
}

.reschedule-date-value.is-struck {
    text-decoration: line-through;
    color: var(--bs-secondary-color);
    opacity: 0.8;
}

.reschedule-arrow-badge {
    width: 2.25rem;
    height: 2.25rem;
    border-radius: 9999px;
    align-self: center;
    justify-self: center;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background-color: var(--bs-secondary-bg);
    color: var(--bs-secondary-color);
    border: 1px solid var(--bs-border-color);
    transition:
        background-color var(--clinic-duration-fast, 180ms)
            var(--clinic-ease-out, cubic-bezier(0.16, 1, 0.3, 1)),
        color var(--clinic-duration-fast, 180ms)
            var(--clinic-ease-out, cubic-bezier(0.16, 1, 0.3, 1)),
        border-color var(--clinic-duration-fast, 180ms)
            var(--clinic-ease-out, cubic-bezier(0.16, 1, 0.3, 1)),
        box-shadow var(--clinic-duration-fast, 180ms)
            var(--clinic-ease-out, cubic-bezier(0.16, 1, 0.3, 1)),
        transform var(--clinic-duration-fast, 180ms)
            var(--clinic-ease-out, cubic-bezier(0.16, 1, 0.3, 1));
}

.reschedule-arrow-badge.is-active {
    background-color: var(--bs-primary);
    color: var(--bs-white);
    border-color: var(--bs-primary);
    box-shadow: 0 4px 12px rgba(var(--bs-primary-rgb), 0.28);
}

.reschedule-meta-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.28rem;
    padding: 0.14rem 0.55rem;
    border-radius: 9999px;
    font-size: var(--clinic-text-xs);
    font-weight: 600;
    line-height: 1.3;
    white-space: nowrap;
}

.reschedule-meta-pill.is-previous {
    background-color: var(--bs-secondary-bg);
    color: var(--bs-secondary-color);
    border: 1px solid var(--bs-border-color);
}

.reschedule-meta-pill.is-spots {
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    border: 1px solid var(--bs-primary-border-subtle);
}

.reschedule-meta-pill.is-spots-low {
    background-color: var(--bs-warning-bg-subtle);
    color: var(--bs-warning-text-emphasis);
    border: 1px solid var(--bs-warning-border-subtle);
}

.reschedule-swap-enter-active,
.reschedule-swap-leave-active {
    transition:
        opacity 180ms var(--clinic-ease-out, cubic-bezier(0.16, 1, 0.3, 1)),
        transform 180ms var(--clinic-ease-out, cubic-bezier(0.16, 1, 0.3, 1));
}

.reschedule-swap-enter-from,
.reschedule-swap-leave-to {
    opacity: 0;
    transform: translate3d(0, -4px, 0);
}

@media (prefers-reduced-motion: reduce) {
    .reschedule-date-box,
    .reschedule-date-value,
    .reschedule-arrow-badge,
    .reschedule-swap-enter-active,
    .reschedule-swap-leave-active {
        transition: none;
    }

    .reschedule-swap-enter-from,
    .reschedule-swap-leave-to {
        transform: none;
    }
}
</style>
