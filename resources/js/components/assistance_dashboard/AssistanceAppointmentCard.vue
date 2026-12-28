<script setup lang="ts">
import {
    Cake,
    Calendar,
    CalendarSync,
    Check,
    CheckCircle2,
    Clock,
    DoorOpen,
    FileText,
    History,
    IdCard,
    Mars,
    Megaphone,
    MoreVertical,
    SkipForward,
    Sun,
    Sunset,
    Venus,
    XCircle,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import type {
    AssistanceBookingBadgeTone,
    AssistanceBookingItem,
    AssistanceStageKey,
} from '@/types/assistance_dashboard';

const props = withDefaults(
    defineProps<{
        booking: AssistanceBookingItem;
        isBusy?: boolean;
        canViewAudit?: boolean;
        activeStage?: AssistanceStageKey | null;
    }>(),
    {
        isBusy: false,
        canViewAudit: false,
        activeStage: null,
    },
);

const emit = defineEmits<{
    (e: 'request-assign-turno', booking: AssistanceBookingItem, value: number): void;
    (e: 'toggle-check-in', booking: AssistanceBookingItem): void;
    (e: 'view-details', booking: AssistanceBookingItem): void;
    (e: 'view-audit', booking: AssistanceBookingItem): void;
    (e: 'call-patient', booking: AssistanceBookingItem): void;
    (e: 'mark-deferred', booking: AssistanceBookingItem): void;
    (e: 'confirm', booking: AssistanceBookingItem): void;
    (e: 'reschedule', booking: AssistanceBookingItem): void;
    (e: 'cancel', booking: AssistanceBookingItem): void;
    (e: 'send-preconsultation', booking: AssistanceBookingItem): void;
}>();

const patientImageFailed = ref(false);
const doctorImageFailed = ref(false);

watch(
    () => props.booking.patientPhotoUrl,
    () => {
        patientImageFailed.value = false;
    },
);

watch(
    () => props.booking.doctorPhotoUrl,
    () => {
        doctorImageFailed.value = false;
    },
);

function getInitials(name: string): string {
    const parts = name
        .replace(/^(?:dr\.?|dra\.?|lic\.?|licda\.?|od\.?|bioan\.?|t\.?\s*s\.?\s*u\.?|msc\.?|esp\.?)\s+/i, '')
        .trim()
        .split(/\s+/)
        .filter(Boolean);

    if (parts.length === 0) {
        return '?';
    }

    if (parts.length === 1) {
        return parts[0].slice(0, 2).toUpperCase();
    }

    return `${parts[0][0] ?? ''}${parts[1][0] ?? ''}`.toUpperCase();
}

const showPatientPhoto = computed(
    () => Boolean(props.booking.patientPhotoUrl) && !patientImageFailed.value,
);

const showDoctorPhoto = computed(
    () => Boolean(props.booking.doctorPhotoUrl) && !doctorImageFailed.value,
);

const availableOrderOptions = computed<number[]>(() => {
    const capacity = Math.max(1, props.booking.dailyCapacity || 1);
    const taken = new Set(props.booking.takenArrivalOrders ?? []);
    const options: number[] = [];

    for (let num = 1; num <= capacity; num++) {
        if (num === props.booking.arrivalOrder || !taken.has(num)) {
            options.push(num);
        }
    }

    return options;
});

function badgeClass(tone: AssistanceBookingBadgeTone): string {
    switch (tone) {
        case 'primary':
            return 'assist-badge--primary';
        case 'warning':
            return 'assist-badge--warning';
        case 'success':
            return 'assist-badge--success';
        case 'danger':
            return 'assist-badge--danger';
        default:
            return 'assist-badge--neutral';
    }
}

function handleOrderChange(event: Event): void {
    const target = event.target as HTMLSelectElement;
    const raw = target.value;

    if (raw === '') {
        return;
    }

    const parsed = Number.parseInt(raw, 10);
    // Reset select immediately so it remains unassigned until confirmed in the modal.
    target.value = '';

    if (!Number.isNaN(parsed) && parsed >= 1) {
        emit('request-assign-turno', props.booking, parsed);
    }
}

const resolvedShiftPeriod = computed<'morning' | 'afternoon'>(() => {
    if (
        props.booking.shiftPeriod === 'morning' ||
        props.booking.shiftPeriod === 'afternoon'
    ) {
        return props.booking.shiftPeriod;
    }

    const hour = Number.parseInt(
        (props.booking.appointmentTime ?? '').slice(0, 2),
        10,
    );

    return !Number.isNaN(hour) && hour >= 12 ? 'afternoon' : 'morning';
});

const resolvedShiftLabel = computed<string>(() => {
    if (props.booking.shiftLabel && props.booking.shiftLabel.trim() !== '') {
        return props.booking.shiftLabel;
    }

    return resolvedShiftPeriod.value === 'afternoon'
        ? 'Jornada Tarde'
        : 'Jornada Mañana';
});

const isRescheduledStage = computed<boolean>(
    () => props.activeStage === 'rescheduled',
);

const isCancelledView = computed<boolean>(
    () =>
        props.activeStage === 'cancelled' ||
        props.booking.status === 'cancelled',
);

const isPendingConfirmationBooking = computed<boolean>(
    () =>
        props.booking.status === 'pending_confirmation' ||
        props.booking.status === 'pending',
);

const showPreconsultationButton = computed<boolean>(
    () =>
        !isRescheduledStage.value &&
        (props.booking.canToggleCheckIn ||
            props.booking.canSendToPreconsultation),
);

const hasFooterActions = computed<boolean>(
    () =>
        !isRescheduledStage.value &&
        (props.booking.canToggleCheckIn || showPreconsultationButton.value),
);

const formattedAppointmentDate = computed<string | null>(() => {
    if (
        props.booking.appointmentDateFormatted &&
        props.booking.appointmentDateFormatted.trim() !== ''
    ) {
        return props.booking.appointmentDateFormatted;
    }

    const raw = props.booking.appointmentDate?.trim() ?? '';
    const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(raw);

    if (match) {
        return `${match[3]}/${match[2]}/${match[1]}`;
    }

    return raw !== '' ? raw : null;
});

const formattedCancelledDate = computed<string | null>(() => {
    if (
        props.booking.cancelledDateFormatted &&
        props.booking.cancelledDateFormatted.trim() !== ''
    ) {
        return props.booking.cancelledDateFormatted;
    }

    const raw = props.booking.cancelledAt?.trim() ?? '';
    const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(raw);

    if (match) {
        return `${match[3]}/${match[2]}/${match[1]}`;
    }

    return null;
});

const formattedConfirmedDate = computed<string | null>(() => {
    if (
        props.booking.confirmedDateFormatted &&
        props.booking.confirmedDateFormatted.trim() !== ''
    ) {
        return props.booking.confirmedDateFormatted;
    }

    const raw = props.booking.confirmedAt?.trim() ?? '';
    const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(raw);

    if (match) {
        return `${match[3]}/${match[2]}/${match[1]}`;
    }

    return null;
});

const formattedRescheduledDate = computed<string | null>(() => {
    if (
        props.booking.rescheduledDateFormatted &&
        props.booking.rescheduledDateFormatted.trim() !== ''
    ) {
        return props.booking.rescheduledDateFormatted;
    }

    const raw = props.booking.rescheduledAt?.trim() ?? '';
    const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(raw);

    if (match) {
        return `${match[3]}/${match[2]}/${match[1]}`;
    }

    return null;
});

const preconsultationTooltip = computed<string | undefined>(() => {
    if (props.booking.canSendToPreconsultation) {
        return undefined;
    }

    if (!props.booking.isCheckedIn && props.booking.canToggleCheckIn) {
        return 'Marca primero la cita como Chequeada para pasarla a Preconsulta';
    }

    return 'Esta cita no está disponible para pasar a Preconsulta';
});
</script>

<template>
    <article
        class="assist-appt-card"
        :class="{ 'is-busy': isBusy }"
        :data-booking-id="booking.id"
        :aria-busy="isBusy"
    >
        <!-- Cabecera de tarjeta: jornada, badge, orden y menú -->
        <header class="assist-appt-card-head">
            <div class="assist-appt-meta">
                <span
                    class="assist-shift-badge clinic-text-xs"
                    :class="
                        resolvedShiftPeriod === 'afternoon'
                            ? 'is-afternoon'
                            : 'is-morning'
                    "
                >
                    <Sunset
                        v-if="resolvedShiftPeriod === 'afternoon'"
                        :size="12"
                        aria-hidden="true"
                    />
                    <Sun v-else :size="12" aria-hidden="true" />
                    <span>{{ resolvedShiftLabel }}</span>
                </span>
                <span
                    class="assist-badge clinic-text-xs"
                    :class="badgeClass(booking.statusBadge.tone)"
                >
                    <span class="assist-status-dot" aria-hidden="true" />
                    <span>{{ booking.statusBadge.label }}</span>
                </span>
                <span
                    v-if="booking.isCalled"
                    class="assist-badge assist-badge--primary assist-badge--icon clinic-text-xs"
                >
                    <Megaphone :size="11" aria-hidden="true" />
                    <span>Llamado</span>
                </span>
                <span
                    v-if="booking.isDeferred"
                    class="assist-badge assist-badge--warning clinic-text-xs"
                >
                    {{
                        booking.deferredCount > 1
                            ? `Rezagado ×${booking.deferredCount}`
                            : 'Rezagado'
                    }}
                </span>
                <span
                    v-if="booking.isRescheduled"
                    class="assist-badge assist-badge--neutral clinic-text-xs"
                >
                    Reprogramada
                </span>
            </div>

            <div class="assist-appt-controls">
                <span
                    v-if="booking.arrivalOrder !== null"
                    class="assist-turno-pill clinic-tabular clinic-text-xs"
                    :class="{
                        'is-called': booking.isCalled,
                        'is-deferred': booking.isDeferred,
                    }"
                    :aria-label="`Turno asignado: #${booking.arrivalOrder}`"
                >
                    TURNO #{{ booking.arrivalOrder }}
                </span>

                <div
                    v-else-if="
                        booking.canAssignArrivalOrder && !isRescheduledStage
                    "
                    class="assist-order-wrap"
                >
                    <label
                        :for="`arrival-order-${booking.id}`"
                        class="visually-hidden"
                    >
                        Turno para {{ booking.patientName }}
                    </label>
                    <select
                        :id="`arrival-order-${booking.id}`"
                        class="form-select assist-order-select clinic-tabular"
                        value=""
                        :disabled="isBusy"
                        :aria-label="`Turno para ${booking.patientName}`"
                        @change="handleOrderChange"
                    >
                        <option value="">Turno: —</option>
                        <option
                            v-for="num in availableOrderOptions"
                            :key="num"
                            :value="String(num)"
                        >
                            Turno: #{{ num }}
                        </option>
                    </select>
                </div>

                <DropdownMenu>
                    <DropdownMenuTrigger as-child>
                        <button
                            type="button"
                            class="assist-menu-trigger"
                            :aria-label="`Acciones para ${booking.patientName}`"
                            :disabled="isBusy"
                        >
                            <MoreVertical :size="16" aria-hidden="true" />
                        </button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent
                        align="end"
                        class="assist-card-dropdown"
                    >
                        <template v-if="isCancelledView" />
                        <template v-else-if="isRescheduledStage">
                            <DropdownMenuItem
                                :disabled="!booking.canReschedule"
                                class="assist-dropdown-item"
                                @select="emit('reschedule', booking)"
                            >
                                <CalendarSync :size="15" aria-hidden="true" />
                                <span>Reprogramar</span>
                            </DropdownMenuItem>
                            <DropdownMenuItem
                                :disabled="!booking.canCancel"
                                class="assist-dropdown-item assist-dropdown-item--danger"
                                @select="emit('cancel', booking)"
                            >
                                <XCircle :size="15" aria-hidden="true" />
                                <span>Cancelar</span>
                            </DropdownMenuItem>
                        </template>
                        <template v-else-if="isPendingConfirmationBooking">
                            <DropdownMenuItem
                                :disabled="!booking.canConfirm"
                                class="assist-dropdown-item"
                                @select="emit('confirm', booking)"
                            >
                                <Check :size="15" aria-hidden="true" />
                                <span>Confirmar</span>
                            </DropdownMenuItem>
                            <DropdownMenuItem
                                :disabled="!booking.canReschedule"
                                class="assist-dropdown-item"
                                @select="emit('reschedule', booking)"
                            >
                                <CalendarSync :size="15" aria-hidden="true" />
                                <span>Reprogramar</span>
                            </DropdownMenuItem>
                            <DropdownMenuItem
                                :disabled="!booking.canCancel"
                                class="assist-dropdown-item assist-dropdown-item--danger"
                                @select="emit('cancel', booking)"
                            >
                                <XCircle :size="15" aria-hidden="true" />
                                <span>Cancelar</span>
                            </DropdownMenuItem>
                        </template>
                        <template v-else>
                            <DropdownMenuItem
                                :disabled="!booking.canCallPatient"
                                class="assist-dropdown-item"
                                @select="emit('call-patient', booking)"
                            >
                                <Megaphone :size="15" aria-hidden="true" />
                                <span>{{
                                    booking.isCalled
                                        ? 'Volver a llamar'
                                        : 'Llamar paciente'
                                }}</span>
                            </DropdownMenuItem>
                            <DropdownMenuItem
                                :disabled="!booking.canMarkDeferred"
                                class="assist-dropdown-item assist-dropdown-item--warning"
                                @select="emit('mark-deferred', booking)"
                            >
                                <SkipForward :size="15" aria-hidden="true" />
                                <span>Marcar como rezagado</span>
                            </DropdownMenuItem>
                            <DropdownMenuSeparator />
                            <DropdownMenuItem
                                :disabled="!booking.canConfirm"
                                class="assist-dropdown-item"
                                @select="emit('confirm', booking)"
                            >
                                <Check :size="15" aria-hidden="true" />
                                <span>Confirmar</span>
                            </DropdownMenuItem>
                            <DropdownMenuItem
                                :disabled="!booking.canReschedule"
                                class="assist-dropdown-item"
                                @select="emit('reschedule', booking)"
                            >
                                <CalendarSync :size="15" aria-hidden="true" />
                                <span>Reprogramar</span>
                            </DropdownMenuItem>
                            <DropdownMenuSeparator />
                            <DropdownMenuItem
                                :disabled="!booking.canCancel"
                                class="assist-dropdown-item assist-dropdown-item--danger"
                                @select="emit('cancel', booking)"
                            >
                                <XCircle :size="15" aria-hidden="true" />
                                <span>Cancelar</span>
                            </DropdownMenuItem>
                        </template>
                        <DropdownMenuItem
                            class="assist-dropdown-item"
                            @select="emit('view-details', booking)"
                        >
                            <FileText :size="15" aria-hidden="true" />
                            <span>Consultar solicitud</span>
                        </DropdownMenuItem>
                        <template v-if="canViewAudit">
                            <DropdownMenuSeparator />
                            <DropdownMenuLabel
                                class="assist-dropdown-section-label clinic-text-xs"
                            >
                                Superadministrador
                            </DropdownMenuLabel>
                            <DropdownMenuItem
                                class="assist-dropdown-item"
                                @select="emit('view-audit', booking)"
                            >
                                <History :size="15" aria-hidden="true" />
                                <span>Ver auditoría</span>
                            </DropdownMenuItem>
                        </template>
                    </DropdownMenuContent>
                </DropdownMenu>
            </div>
        </header>

        <!-- Cuerpo de tarjeta: paciente (con Llamar/Re-llamar a la derecha) + médico y consultorio -->
        <div class="assist-appt-body">
            <div class="assist-patient-block">
                <div class="assist-patient-identity">
                    <div class="assist-avatar assist-avatar--person">
                        <img
                            v-if="showPatientPhoto"
                            :src="booking.patientPhotoUrl!"
                            :alt="`Foto de ${booking.patientName}`"
                            class="assist-avatar-img"
                            loading="lazy"
                            decoding="async"
                            @error="patientImageFailed = true"
                        />
                        <span
                            v-else
                            class="assist-avatar-fallback assist-avatar-fallback--patient clinic-text-sm"
                            aria-hidden="true"
                        >
                            {{ getInitials(booking.patientName) }}
                        </span>
                    </div>

                    <div class="assist-patient-info">
                        <h3 class="assist-patient-name clinic-text-title mb-0">
                            {{ booking.patientName }}
                        </h3>

                        <div class="assist-patient-meta clinic-text-xs">
                            <span class="assist-meta-item clinic-tabular">
                                <IdCard :size="13" aria-hidden="true" />
                                <span>{{ booking.documentId }}</span>
                            </span>

                            <span
                                v-if="booking.patientGenderLabel"
                                class="assist-meta-item"
                            >
                                <Venus
                                    v-if="booking.patientGender === 'F'"
                                    :size="13"
                                    class="assist-gender-icon is-female"
                                    aria-hidden="true"
                                />
                                <Mars
                                    v-else
                                    :size="13"
                                    class="assist-gender-icon is-male"
                                    aria-hidden="true"
                                />
                                <span>{{ booking.patientGenderLabel }}</span>
                            </span>

                            <span
                                v-if="booking.patientAgeLabel"
                                class="assist-meta-item clinic-tabular"
                            >
                                <Cake :size="13" aria-hidden="true" />
                                <span>{{ booking.patientAgeLabel }}</span>
                            </span>
                        </div>
                    </div>
                </div>

                <button
                    v-if="
                        booking.arrivalOrder !== null &&
                        booking.canCallPatient &&
                        !isRescheduledStage
                    "
                    type="button"
                    class="assist-call-btn clinic-text-xs"
                    :class="{ 'is-called': booking.isCalled }"
                    :disabled="isBusy"
                    :aria-label="
                        booking.isCalled
                            ? `Re-llamar Turno #${booking.arrivalOrder}`
                            : `Llamar Turno #${booking.arrivalOrder}`
                    "
                    @click="emit('call-patient', booking)"
                >
                    <Megaphone :size="14" aria-hidden="true" />
                    <span>{{ booking.isCalled ? 'Re-llamar' : 'Llamar' }}</span>
                </button>
            </div>

            <div class="assist-doctor-block">
                <div class="assist-avatar assist-avatar--person">
                    <img
                        v-if="showDoctorPhoto"
                        :src="booking.doctorPhotoUrl!"
                        :alt="`Foto de ${booking.doctorName}`"
                        class="assist-avatar-img"
                        loading="lazy"
                        decoding="async"
                        @error="doctorImageFailed = true"
                    />
                    <span
                        v-else
                        class="assist-avatar-fallback assist-avatar-fallback--doctor clinic-text-sm"
                        aria-hidden="true"
                    >
                        {{ getInitials(booking.doctorName) }}
                    </span>
                </div>

                <div class="assist-doctor-info">
                    <p class="assist-specialty-line clinic-text-xs mb-0">
                        {{ booking.specialtyName }}
                    </p>
                    <p class="assist-doctor-name clinic-text-sm mb-0">
                        {{ booking.doctorName }}
                    </p>
                    <p class="assist-room-line clinic-text-xs mb-0">
                        <DoorOpen :size="13" aria-hidden="true" />
                        <span>{{ booking.roomLabel }}</span>
                    </p>
                    <p
                        v-if="formattedAppointmentDate"
                        class="assist-date-line clinic-text-xs clinic-tabular mb-0"
                    >
                        <Calendar :size="13" aria-hidden="true" />
                        <span>
                            Día de la cita: {{ formattedAppointmentDate }}
                        </span>
                    </p>
                    <p
                        v-if="isCancelledView && formattedCancelledDate"
                        class="assist-cancelled-date-line clinic-text-xs clinic-tabular mb-0"
                    >
                        <XCircle :size="13" aria-hidden="true" />
                        <span>
                            Cancelada el: {{ formattedCancelledDate }}
                        </span>
                    </p>
                    <template v-else-if="!isCancelledView">
                        <p
                            v-if="formattedConfirmedDate"
                            class="assist-confirmed-date-line clinic-text-xs clinic-tabular mb-0"
                        >
                            <CheckCircle2 :size="13" aria-hidden="true" />
                            <span>
                                Confirmada el: {{ formattedConfirmedDate }}
                            </span>
                        </p>
                        <p
                            v-if="
                                booking.isRescheduled && formattedRescheduledDate
                            "
                            class="assist-rescheduled-date-line clinic-text-xs clinic-tabular mb-0"
                        >
                            <CalendarSync :size="13" aria-hidden="true" />
                            <span>
                                Reprogramada el: {{ formattedRescheduledDate }}
                            </span>
                        </p>
                    </template>
                </div>
            </div>
        </div>

        <!-- Pie de tarjeta: Chequeo + Pasar a Preconsulta -->
        <footer v-if="hasFooterActions" class="assist-appt-footer">
            <button
                v-if="booking.canToggleCheckIn"
                type="button"
                class="assist-checkin-toggle clinic-text-xs"
                :class="
                    booking.isCheckedIn
                        ? 'is-checked'
                        : 'is-pending'
                "
                :aria-pressed="booking.isCheckedIn"
                :disabled="isBusy"
                @click="emit('toggle-check-in', booking)"
            >
                <Check
                    v-if="booking.isCheckedIn"
                    :size="14"
                    aria-hidden="true"
                />
                <Clock v-else :size="14" aria-hidden="true" />
                <span>
                    {{ booking.isCheckedIn ? 'Chequeado' : 'Por Chequear' }}
                </span>
            </button>

            <Button
                v-if="showPreconsultationButton"
                type="button"
                size="sm"
                class="assist-preconsult-btn"
                :disabled="isBusy || !booking.canSendToPreconsultation"
                :title="preconsultationTooltip"
                @click="emit('send-preconsultation', booking)"
            >
                Pasar a Preconsulta
            </Button>
        </footer>
    </article>
</template>

<style scoped>
.assist-appt-card {
    display: flex;
    min-width: 0;
    flex-direction: column;
    justify-content: space-between;
    gap: 0.875rem;
    padding: 1rem 1.125rem;
    border-radius: var(--bs-border-radius-xl);
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-glass-subtle-bg);
    box-shadow: var(--clinic-shadow-xs);
    transition:
        border-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        background-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        box-shadow var(--clinic-duration-fast) var(--clinic-ease-smooth),
        transform var(--clinic-duration-fast) var(--clinic-ease-out);
}

.assist-appt-card:hover {
    border-color: var(--bs-primary-border-subtle);
    box-shadow: var(--clinic-shadow-sm);
    transform: translate3d(0, -1px, 0);
}

.assist-appt-card.is-busy {
    opacity: 0.72;
}

.assist-appt-card-head {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 0.5rem;
}

.assist-appt-meta {
    display: flex;
    min-width: 0;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.4rem;
}

.assist-shift-badge {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    padding: 0.2rem 0.55rem;
    border-radius: 9999px;
    border: 1px solid transparent;
    font-weight: 600;
    line-height: 1.2;
    white-space: nowrap;
}

.assist-shift-badge.is-morning {
    background-color: var(--bs-warning-bg-subtle);
    border-color: var(--bs-warning-border-subtle);
    color: var(--bs-warning-text-emphasis);
}

.assist-shift-badge.is-afternoon {
    background-color: var(--bs-secondary-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-emphasis-color);
}

.assist-appt-controls {
    display: flex;
    flex-shrink: 0;
    align-items: center;
    gap: 0.25rem;
}

.assist-order-wrap {
    min-width: 0;
}

.assist-order-select {
    min-height: 2.25rem;
    padding: 0.2rem 1.85rem 0.2rem 0.6rem;
    font-size: var(--clinic-text-xs);
    font-weight: 600;
    border-radius: var(--bs-border-radius);
    background-color: var(--clinic-input-bg);
    color: var(--bs-body-color);
    border-color: var(--bs-border-color);
    cursor: pointer;
    transition:
        border-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        box-shadow var(--clinic-duration-fast) var(--clinic-ease-smooth),
        background-color var(--clinic-duration-fast) var(--clinic-ease-smooth);
}

.assist-order-select:hover:not(:disabled) {
    border-color: var(--bs-primary-border-subtle);
}

.assist-order-select:focus-visible {
    outline: 0;
    border-color: var(--bs-primary);
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.assist-order-select:disabled {
    background-color: var(--bs-secondary-bg);
    color: var(--bs-secondary-color);
    cursor: not-allowed;
    opacity: 1;
}

.assist-order-display {
    display: inline-flex;
    align-items: baseline;
    gap: 0.35rem;
    padding: 0.25rem 0.65rem;
    border-radius: var(--bs-border-radius-lg);
    border: 1px solid var(--bs-primary-border-subtle);
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    line-height: 1;
    white-space: nowrap;
}

.assist-order-display.is-deferred {
    border-color: var(--bs-warning-border-subtle);
    background-color: var(--bs-warning-bg-subtle);
    color: var(--bs-warning-text-emphasis);
}

.assist-order-display-label {
    font-size: var(--clinic-text-xs);
    font-weight: 600;
    letter-spacing: 0.04em;
    text-transform: uppercase;
    opacity: 0.85;
}

.assist-order-display-number {
    font-size: var(--clinic-text-title);
    font-weight: 800;
    letter-spacing: -0.02em;
}

.assist-menu-trigger {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 2.25rem;
    min-height: 2.25rem;
    padding: 0;
    border: 1px solid transparent;
    border-radius: var(--bs-border-radius);
    background-color: transparent;
    color: var(--bs-secondary-color);
    cursor: pointer;
    transition:
        background-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        border-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        transform 120ms var(--clinic-ease-out);
}

.assist-menu-trigger:hover:not(:disabled) {
    background-color: var(--bs-secondary-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-emphasis-color);
}

.assist-menu-trigger:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.assist-menu-trigger:active:not(:disabled) {
    transform: scale(0.95);
}

.assist-menu-trigger:disabled {
    color: var(--bs-secondary-color);
    background-color: transparent;
    cursor: not-allowed;
    opacity: 0.65;
}

@media (max-width: 639px) {
    .assist-order-select {
        min-height: 2.75rem;
    }

    .assist-menu-trigger {
        min-width: 2.75rem;
        min-height: 2.75rem;
    }
}

.assist-card-dropdown {
    min-width: 11rem;
}

.assist-dropdown-item {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    font-size: var(--clinic-text-sm);
    cursor: pointer;
}

.assist-dropdown-item--danger {
    color: var(--bs-danger-text-emphasis);
}

.assist-dropdown-item--warning {
    color: var(--bs-warning-text-emphasis);
}

.assist-dropdown-section-label {
    color: var(--bs-secondary-color);
    font-weight: 600;
    letter-spacing: 0.04em;
    text-transform: uppercase;
    padding-top: 0.35rem;
    padding-bottom: 0.2rem;
}

/* Badges */
.assist-badge {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    border-radius: 9999px;
    border: 1px solid transparent;
    padding: 0.175rem 0.6rem;
    font-weight: 600;
    line-height: 1.25;
    white-space: nowrap;
}

.assist-status-dot {
    width: 0.425rem;
    height: 0.425rem;
    border-radius: 9999px;
    background-color: currentColor;
    flex-shrink: 0;
}

.assist-badge--icon {
    gap: 0.25rem;
}

.assist-badge--primary {
    background-color: var(--bs-primary-bg-subtle);
    border-color: var(--bs-primary-border-subtle);
    color: var(--bs-primary-text-emphasis);
}

.assist-badge--warning {
    background-color: var(--bs-warning-bg-subtle);
    border-color: var(--bs-warning-border-subtle);
    color: var(--bs-warning-text-emphasis);
}

.assist-badge--success {
    background-color: var(--bs-success-bg-subtle);
    border-color: var(--bs-success-border-subtle);
    color: var(--bs-success-text-emphasis);
}

.assist-badge--danger {
    background-color: var(--bs-danger-bg-subtle);
    border-color: var(--bs-danger-border-subtle);
    color: var(--bs-danger-text-emphasis);
}

.assist-badge--neutral {
    background-color: var(--bs-secondary-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-body-color);
}

.assist-turno-pill {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 0.2rem 0.65rem;
    border-radius: 9999px;
    border: 1px solid var(--bs-primary-border-subtle);
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    font-weight: 700;
    letter-spacing: 0.03em;
    line-height: 1.25;
    white-space: nowrap;
}

.assist-turno-pill.is-called {
    border-color: var(--bs-primary);
}

.assist-turno-pill.is-deferred {
    border-color: var(--bs-warning-border-subtle);
    background-color: var(--bs-warning-bg-subtle);
    color: var(--bs-warning-text-emphasis);
}

/* Body */
.assist-appt-body {
    display: flex;
    min-width: 0;
    flex-direction: column;
    gap: 0.9rem;
}

.assist-patient-block {
    display: flex;
    min-width: 0;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
}

.assist-patient-identity {
    display: flex;
    min-width: 0;
    flex: 1 1 12rem;
    align-items: center;
    gap: 0.75rem;
}

.assist-patient-info {
    display: flex;
    min-width: 0;
    flex: 1 1 0%;
    flex-direction: column;
    gap: 0.2rem;
}

.assist-patient-name {
    font-weight: 700;
    line-height: 1.2;
    color: var(--bs-emphasis-color);
    overflow-wrap: anywhere;
}

.assist-patient-meta {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.25rem 0.75rem;
    color: var(--bs-secondary-color);
}

.assist-meta-item {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    white-space: nowrap;
}

.assist-gender-icon.is-female {
    color: var(--clinic-gender-female);
}

.assist-gender-icon.is-male {
    color: var(--clinic-gender-male);
}

.assist-call-btn {
    display: inline-flex;
    flex-shrink: 0;
    align-items: center;
    justify-content: center;
    gap: 0.375rem;
    min-height: 2.25rem;
    padding: 0.35rem 0.85rem;
    border-radius: var(--bs-border-radius);
    border: 1px solid var(--bs-primary);
    background-color: var(--bs-primary);
    color: var(--clinic-primary-fg);
    font-weight: 600;
    line-height: 1.2;
    cursor: pointer;
    white-space: nowrap;
    transition:
        background-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        border-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        box-shadow var(--clinic-duration-fast) var(--clinic-ease-smooth),
        transform 120ms var(--clinic-ease-out);
}

.assist-call-btn.is-called {
    background-color: var(--clinic-surface);
    color: var(--bs-primary-text-emphasis);
}

.assist-call-btn:hover:not(:disabled) {
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    box-shadow: var(--clinic-shadow-2xs);
}

.assist-call-btn:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.assist-call-btn:active:not(:disabled) {
    transform: scale(0.97);
}

.assist-call-btn:disabled {
    cursor: not-allowed;
    background-color: var(--bs-secondary-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-secondary-color);
    box-shadow: none;
}

.assist-doctor-block {
    display: flex;
    min-width: 0;
    align-items: flex-start;
    gap: 0.75rem;
}

.assist-doctor-info {
    display: flex;
    min-width: 0;
    flex: 1 1 0%;
    flex-direction: column;
    gap: 0.15rem;
}

.assist-avatar {
    display: inline-flex;
    flex-shrink: 0;
    align-items: center;
    justify-content: center;
    overflow: hidden;
    border-radius: 9999px;
    border: 1px solid var(--bs-border-color);
    background-color: var(--bs-secondary-bg);
}

.assist-avatar--person {
    width: 2.75rem;
    height: 2.75rem;
}

.assist-avatar-img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
}

.assist-avatar-fallback {
    display: inline-flex;
    width: 100%;
    height: 100%;
    align-items: center;
    justify-content: center;
    font-weight: 700;
    line-height: 1;
    user-select: none;
}

.assist-avatar-fallback--patient {
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
}

.assist-avatar-fallback--doctor {
    background-color: var(--bs-secondary-bg);
    color: var(--bs-emphasis-color);
}

.assist-specialty-line {
    font-weight: 600;
    color: var(--bs-primary-text-emphasis);
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.assist-doctor-name {
    font-weight: 700;
    color: var(--bs-emphasis-color);
    overflow-wrap: anywhere;
}

.assist-room-line,
.assist-date-line {
    display: inline-flex;
    align-items: center;
    gap: 0.325rem;
    color: var(--bs-secondary-color);
    overflow-wrap: anywhere;
}

.assist-room-line {
    font-weight: 500;
    color: var(--bs-body-color);
}

.assist-date-line {
    margin-top: 0.05rem;
}

.assist-confirmed-date-line {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    color: var(--bs-success-text-emphasis);
    font-weight: 500;
}

.assist-rescheduled-date-line {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    color: var(--bs-primary-text-emphasis);
    font-weight: 500;
}

.assist-cancelled-date-line {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    color: var(--bs-danger-text-emphasis);
    font-weight: 500;
}

/* Footer */
.assist-appt-footer {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.625rem;
    padding-top: 0.75rem;
    border-top: 1px solid var(--bs-border-color);
}

.assist-checkin-toggle {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.35rem;
    min-height: 2.375rem;
    padding: 0.35rem 0.75rem;
    border-radius: var(--bs-border-radius);
    border: 1px solid var(--bs-border-color);
    font-weight: 600;
    cursor: pointer;
    transition:
        background-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        border-color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        color var(--clinic-duration-fast) var(--clinic-ease-smooth),
        transform 120ms var(--clinic-ease-out);
}

.assist-checkin-toggle.is-pending {
    background-color: var(--bs-warning-bg-subtle);
    border-color: var(--bs-warning-border-subtle);
    color: var(--bs-warning-text-emphasis);
}

.assist-checkin-toggle.is-checked {
    background-color: var(--bs-success-bg-subtle);
    border-color: var(--bs-success-border-subtle);
    color: var(--bs-success-text-emphasis);
}

.assist-checkin-toggle:hover:not(:disabled) {
    filter: brightness(0.97);
}

.assist-checkin-toggle:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.assist-checkin-toggle:active:not(:disabled) {
    transform: scale(0.985);
}

.assist-checkin-toggle:disabled {
    background-color: var(--bs-secondary-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-secondary-color);
    cursor: not-allowed;
    opacity: 1;
}

.assist-preconsult-btn {
    min-height: 2.375rem;
    margin-inline-start: auto;
    white-space: nowrap;
}

@media (max-width: 639px) {
    .assist-call-btn,
    .assist-checkin-toggle,
    .assist-preconsult-btn {
        min-height: 2.75rem;
    }

    .assist-checkin-toggle,
    .assist-preconsult-btn {
        margin-inline-start: 0;
        flex: 1 1 auto;
    }
}

@media (prefers-reduced-motion: reduce) {
    .assist-appt-card,
    .assist-order-select,
    .assist-menu-trigger,
    .assist-call-btn,
    .assist-checkin-toggle {
        transition: none !important;
    }

    .assist-appt-card:hover,
    .assist-menu-trigger:active:not(:disabled),
    .assist-call-btn:active:not(:disabled),
    .assist-checkin-toggle:active:not(:disabled) {
        transform: none;
    }
}
</style>
