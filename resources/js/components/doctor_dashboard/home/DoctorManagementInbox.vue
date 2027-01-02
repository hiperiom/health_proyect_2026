<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    ArrowRight,
    CalendarClock,
    Check,
    CheckCircle2,
    Mars,
    Paperclip,
    RefreshCw,
    Venus,
    X,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import type {
    DoctorAssignableStatus,
    DoctorHomeBookingItem,
    DoctorModalityFilter,
} from '@/types/doctor_dashboard';

type ManagementSubFilter = 'all' | 'pending_online' | 'preconsultation' | 'confirmed_waiting';
type PeriodFilter = 'all' | 'today' | 'upcoming';

const props = withDefaults(
    defineProps<{
        bookings: DoctorHomeBookingItem[];
        periodFilter?: PeriodFilter;
        modalityFilter?: DoctorModalityFilter;
        busyBookingIds?: number[];
        appointmentOrganizerUrl?: string | null;
        canAccessAppointmentOrganizer?: boolean;
        canAccessMedicalRecords?: boolean;
        canAccessClinicalTimeline?: boolean;
        medicalRecordUrlResolver?: (booking: DoctorHomeBookingItem) => string | null;
    }>(),
    {
        periodFilter: 'all',
        modalityFilter: 'all',
        busyBookingIds: () => [],
        appointmentOrganizerUrl: null,
        canAccessAppointmentOrganizer: false,
        canAccessMedicalRecords: false,
        canAccessClinicalTimeline: false,
        medicalRecordUrlResolver: undefined,
    },
);

const emit = defineEmits<{
    (
        e: 'assign-status',
        booking: DoctorHomeBookingItem,
        status: DoctorAssignableStatus,
    ): void;
    (e: 'reschedule', booking: DoctorHomeBookingItem): void;
    (e: 'cancel', booking: DoctorHomeBookingItem): void;
    (e: 'view-details', booking: DoctorHomeBookingItem): void;
    (e: 'select-patient', booking: DoctorHomeBookingItem): void;
}>();

const subFilter = ref<ManagementSubFilter>('all');

const counts = computed(() => {
    let pendingOnline = 0;
    let preconsultation = 0;
    let confirmedWaiting = 0;

    for (const item of props.bookings) {
        if (item.status === 'pending_confirmation') {
            pendingOnline++;
        } else if (item.status === 'preconsultation') {
            preconsultation++;
        } else {
            confirmedWaiting++;
        }
    }

    return {
        all: props.bookings.length,
        pendingOnline,
        preconsultation,
        confirmedWaiting,
    };
});

const filteredBookings = computed<DoctorHomeBookingItem[]>(() =>
    props.bookings.filter((item) => {
        if (props.periodFilter === 'today' && !item.isToday) {
            return false;
        }
        if (props.periodFilter === 'upcoming' && !item.isFuture) {
            return false;
        }
        if (props.modalityFilter !== 'all' && item.modality !== props.modalityFilter) {
            return false;
        }
        if (subFilter.value === 'pending_online' && item.status !== 'pending_confirmation') {
            return false;
        }
        if (subFilter.value === 'preconsultation' && item.status !== 'preconsultation') {
            return false;
        }
        if (
            subFilter.value === 'confirmed_waiting' &&
            (item.status === 'pending_confirmation' || item.status === 'preconsultation')
        ) {
            return false;
        }

        return true;
    }),
);

function getInitials(name: string): string {
    const parts = name.trim().split(/\s+/).filter(Boolean);
    if (parts.length === 0) {
        return '?';
    }
    if (parts.length === 1) {
        return parts[0].slice(0, 2).toUpperCase();
    }

    return `${parts[0][0] ?? ''}${parts[1][0] ?? ''}`.toUpperCase();
}

function isBusy(bookingId: number): boolean {
    return props.busyBookingIds.includes(bookingId);
}

function modalityBadgeLabel(booking: DoctorHomeBookingItem): string {
    if (booking.isVideo) {
        return 'Videollamada';
    }
    if (booking.slotVisibilityLabel) {
        return `${booking.modalityLabel} (${booking.slotVisibilityLabel})`;
    }

    return booking.modalityLabel;
}

function statusPillInfo(booking: DoctorHomeBookingItem): {
    label: string;
    tone: string;
} {
    if (booking.status === 'pending_confirmation') {
        return {
            label: booking.isVideo ? 'Por confirmar online' : 'Por confirmar cupo',
            tone: 'is-warning',
        };
    }
    if (booking.status === 'preconsultation') {
        return { label: 'Preconsulta lista (Enfermería)', tone: 'is-ready' };
    }

    return { label: booking.statusLabel, tone: 'is-neutral' };
}

function datePillLabel(booking: DoctorHomeBookingItem): string {
    if (booking.isToday) {
        return booking.arrivalOrder !== null
            ? `Hoy · Turno #${booking.arrivalOrder}`
            : `Hoy · ${booking.formattedTime}`;
    }

    return booking.appointmentDateFormatted || booking.formattedTime;
}

function rowAccentClass(booking: DoctorHomeBookingItem): string {
    if (booking.status === 'pending_confirmation') {
        return 'is-amber';
    }
    if (booking.status === 'preconsultation') {
        return 'is-teal';
    }

    return 'is-blue';
}
</script>

<template>
    <section
        class="app-surface-card doc-inbox-card"
        aria-label="Bandeja de gestión de citas y preconsulta"
    >
        <header class="doc-inbox-head">
            <div class="doc-inbox-head-left">
                <h2 class="doc-inbox-title clinic-text-section mb-0">
                    Bandeja de Gestión de Citas y Preconsulta
                </h2>
                <p class="doc-inbox-sub clinic-text-xs mb-0">
                    Solicitudes pendientes de validación médica, revisión previa de estudios y cambios de fecha
                </p>
            </div>
        </header>

        <!-- Sub-filtros + Enlace Reprogramar Bloque -->
        <div class="doc-inbox-bar">
            <div class="doc-filter-chips" role="tablist" aria-label="Filtrar bandeja de citas">
                <button
                    type="button"
                    role="tab"
                    class="doc-chip clinic-text-xs"
                    :class="{ 'is-active': subFilter === 'all' }"
                    :aria-selected="subFilter === 'all'"
                    @click="subFilter = 'all'"
                >
                    Todas ({{ counts.all }})
                </button>
                <button
                    type="button"
                    role="tab"
                    class="doc-chip clinic-text-xs"
                    :class="{ 'is-active': subFilter === 'pending_online' }"
                    :aria-selected="subFilter === 'pending_online'"
                    @click="subFilter = 'pending_online'"
                >
                    Por confirmar ({{ counts.pendingOnline }})
                </button>
                <button
                    type="button"
                    role="tab"
                    class="doc-chip clinic-text-xs"
                    :class="{ 'is-active': subFilter === 'preconsultation' }"
                    :aria-selected="subFilter === 'preconsultation'"
                    @click="subFilter = 'preconsultation'"
                >
                    En preconsulta / Triaje ({{ counts.preconsultation }})
                </button>
                <button
                    type="button"
                    role="tab"
                    class="doc-chip clinic-text-xs"
                    :class="{ 'is-active': subFilter === 'confirmed_waiting' }"
                    :aria-selected="subFilter === 'confirmed_waiting'"
                    @click="subFilter = 'confirmed_waiting'"
                >
                    Confirmadas / Espera ({{ counts.confirmedWaiting }})
                </button>
            </div>

            <Link
                v-if="canAccessAppointmentOrganizer && appointmentOrganizerUrl"
                :href="appointmentOrganizerUrl"
                class="doc-block-btn clinic-text-xs"
            >
                <RefreshCw :size="13" aria-hidden="true" />
                <span>Reprogramar bloque / Ausencia</span>
            </Link>
        </div>

        <!-- Lista de tarjetas -->
        <div v-if="filteredBookings.length > 0" class="doc-inbox-list">
            <article
                v-for="booking in filteredBookings"
                :key="booking.id"
                class="doc-inbox-item"
                :class="[rowAccentClass(booking), { 'is-busy': isBusy(booking.id) }]"
                @click="emit('select-patient', booking)"
            >
                <div class="doc-inbox-row-top">
                    <div class="doc-inbox-patient">
                        <span class="doc-inbox-avatar" aria-hidden="true">
                            <img
                                v-if="booking.patientPhotoUrl"
                                :src="booking.patientPhotoUrl"
                                :alt="booking.patientName"
                                class="doc-avatar-img"
                            />
                            <span v-else>{{ getInitials(booking.patientName) }}</span>
                        </span>

                        <div class="doc-inbox-identity">
                            <h3 class="doc-inbox-name clinic-text-base mb-0">
                                {{ booking.patientName }}
                            </h3>
                            <p class="doc-inbox-meta clinic-text-xs clinic-tabular mb-0">
                                <Venus
                                    v-if="booking.patientGender === 'F'"
                                    :size="12"
                                    aria-hidden="true"
                                />
                                <Mars
                                    v-else-if="booking.patientGender === 'M'"
                                    :size="12"
                                    aria-hidden="true"
                                />
                                <span v-if="booking.patientGenderLabel">
                                    {{ booking.patientGenderLabel }}
                                </span>
                                <span v-if="booking.isMinor">· Pediátrico</span>
                                <span v-if="booking.patientAgeLabel">
                                    ({{ booking.patientAgeLabel }})
                                </span>
                                <span
                                    v-if="
                                        booking.isMinor &&
                                        booking.representativeName
                                    "
                                >
                                    · Rep.: {{ booking.representativeName }}
                                </span>
                                <span v-else>· CI: {{ booking.documentId }}</span>
                                <span v-if="booking.mrn">
                                    · NHC #{{ booking.mrn }}
                                </span>
                            </p>
                        </div>
                    </div>

                    <div class="doc-inbox-badges">
                        <span
                            class="doc-pill clinic-text-xs"
                            :class="
                                booking.isVideo
                                    ? 'is-video'
                                    : booking.slotVisibility === 'private'
                                      ? 'is-private'
                                      : 'is-in-person'
                            "
                        >
                            {{ modalityBadgeLabel(booking) }}
                        </span>
                        <span
                            class="doc-pill clinic-text-xs"
                            :class="statusPillInfo(booking).tone"
                        >
                            <CheckCircle2
                                v-if="booking.status === 'preconsultation'"
                                :size="12"
                                aria-hidden="true"
                            />
                            <span>{{ statusPillInfo(booking).label }}</span>
                        </span>
                        <span class="doc-pill is-date clinic-text-xs clinic-tabular">
                            {{ datePillLabel(booking) }}
                        </span>
                    </div>
                </div>

                <div class="doc-inbox-row-bottom">
                    <div class="doc-inbox-clinical">
                        <p class="doc-inbox-reason clinic-text-sm mb-0">
                            <template
                                v-if="
                                    booking.status === 'preconsultation' &&
                                    booking.preconsultationVitalsSummary
                                "
                            >
                                <strong>Triaje Enfermería:</strong>
                                {{ booking.preconsultationVitalsSummary }}
                                <span v-if="booking.consultationReason">
                                    · {{ booking.consultationReason }}
                                </span>
                            </template>
                            <template v-else>
                                <strong>Motivo declarado:</strong>
                                {{
                                    booking.consultationReason ||
                                    'Sin motivo detallado en la solicitud.'
                                }}
                            </template>
                        </p>

                        <div
                            v-if="booking.attachedDocuments.length > 0"
                            class="doc-inbox-docs"
                        >
                            <span
                                v-for="doc in booking.attachedDocuments"
                                :key="doc.id"
                                class="doc-doc-chip clinic-text-xs"
                            >
                                <Paperclip :size="12" aria-hidden="true" />
                                <span>{{ doc.originalName }}</span>
                            </span>
                        </div>
                    </div>

                    <div class="doc-inbox-actions" @click.stop>
                        <template v-if="booking.status === 'pending_confirmation'">
                            <button
                                type="button"
                                class="doc-act-btn is-primary clinic-text-xs"
                                :disabled="isBusy(booking.id)"
                                @click="
                                    emit('assign-status', booking, 'confirmed')
                                "
                            >
                                <Check :size="14" aria-hidden="true" />
                                <span>Confirmar cita</span>
                            </button>
                            <button
                                v-if="booking.canReschedule"
                                type="button"
                                class="doc-act-btn is-neutral clinic-text-xs"
                                :disabled="isBusy(booking.id)"
                                @click="emit('reschedule', booking)"
                            >
                                <RefreshCw :size="13" aria-hidden="true" />
                                <span>Reprogramar</span>
                            </button>
                            <button
                                v-if="booking.canCancel"
                                type="button"
                                class="doc-act-btn is-danger clinic-text-xs"
                                :disabled="isBusy(booking.id)"
                                @click="emit('cancel', booking)"
                            >
                                <X :size="14" aria-hidden="true" />
                                <span>Rechazar</span>
                            </button>
                        </template>

                        <template v-else>
                            <button
                                v-if="booking.canPassToReady"
                                type="button"
                                class="doc-act-btn is-primary clinic-text-xs"
                                :disabled="isBusy(booking.id)"
                                @click="
                                    emit(
                                        'assign-status',
                                        booking,
                                        'ready_for_consultation',
                                    )
                                "
                            >
                                <span>Pasar a Lista de Atención</span>
                                <ArrowRight :size="13" aria-hidden="true" />
                            </button>
                            <Link
                                v-if="
                                    (canAccessMedicalRecords ||
                                        canAccessClinicalTimeline) &&
                                    medicalRecordUrlResolver &&
                                    medicalRecordUrlResolver(booking)
                                "
                                :href="medicalRecordUrlResolver(booking) || '#'"
                                class="doc-act-btn is-neutral clinic-text-xs"
                            >
                                Ver Historia (HCE)
                            </Link>
                            <button
                                v-if="booking.canReschedule"
                                type="button"
                                class="doc-act-btn is-neutral clinic-text-xs"
                                :disabled="isBusy(booking.id)"
                                @click="emit('reschedule', booking)"
                            >
                                <RefreshCw :size="13" aria-hidden="true" />
                                <span>Reprogramar</span>
                            </button>
                        </template>
                    </div>
                </div>
            </article>
        </div>

        <div v-else class="doc-inbox-empty">
            <CalendarClock :size="26" aria-hidden="true" />
            <p class="clinic-text-sm mb-0">
                No hay citas en la bandeja de gestión con los filtros seleccionados.
            </p>
        </div>
    </section>
</template>

<style scoped>
.doc-inbox-card {
    display: flex;
    flex-direction: column;
    gap: 1rem;
    padding: 1.25rem;
    border-radius: var(--bs-border-radius-xl);
    border: 1px solid var(--clinic-glass-surface-border);
    background-color: var(--clinic-glass-surface-bg);
}

.doc-inbox-head {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-start;
    justify-content: space-between;
    gap: 0.75rem;
}

.doc-inbox-head-left {
    display: flex;
    flex-direction: column;
    gap: 0.2rem;
    min-width: 0;
}

.doc-inbox-title {
    font-weight: 700;
    color: var(--bs-emphasis-color);
}

.doc-inbox-sub {
    color: var(--bs-secondary-color);
}

.doc-inbox-bar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.65rem;
}

.doc-filter-chips {
    display: flex;
    flex-wrap: wrap;
    gap: 0.45rem;
}

.doc-chip {
    min-height: 2.2rem;
    padding: 0.3rem 0.8rem;
    border-radius: 9999px;
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-glass-subtle-bg);
    color: var(--bs-secondary-color);
    font-weight: 600;
    cursor: pointer;
    transition:
        background-color 150ms var(--clinic-ease-smooth),
        border-color 150ms var(--clinic-ease-smooth),
        color 150ms var(--clinic-ease-smooth);
}

.doc-chip:hover {
    color: var(--bs-emphasis-color);
    border-color: var(--bs-primary-border-subtle);
}

.doc-chip.is-active {
    background-color: var(--bs-primary-bg-subtle);
    border-color: var(--bs-primary-border-subtle);
    color: var(--bs-primary-text-emphasis);
}

.doc-block-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    min-height: 2.25rem;
    padding: 0.35rem 0.85rem;
    border-radius: var(--bs-border-radius-lg);
    border: 1px solid var(--bs-warning-border-subtle);
    background-color: var(--bs-warning-bg-subtle);
    color: var(--bs-warning-text-emphasis);
    font-weight: 600;
    text-decoration: none;
    transition: transform 140ms var(--clinic-ease-out);
}

.doc-block-btn:hover {
    transform: translate3d(0, -1px, 0);
}

.doc-inbox-list {
    display: flex;
    flex-direction: column;
    gap: 0.85rem;
}

.doc-inbox-item {
    display: flex;
    flex-direction: column;
    gap: 0.8rem;
    padding: 1rem 1.05rem;
    border-radius: var(--bs-border-radius-xl);
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-glass-subtle-bg);
    transition:
        border-color 160ms var(--clinic-ease-smooth),
        box-shadow 160ms var(--clinic-ease-smooth);
}

.doc-inbox-item.is-amber {
    box-shadow: inset 4px 0 0 var(--bs-warning);
}

.doc-inbox-item.is-teal {
    box-shadow: inset 4px 0 0 var(--bs-primary);
}

.doc-inbox-item.is-blue {
    box-shadow: inset 4px 0 0 var(--bs-info);
}

.doc-inbox-item.is-busy {
    opacity: 0.65;
    pointer-events: none;
}

.doc-inbox-row-top {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-start;
    justify-content: space-between;
    gap: 0.75rem;
}

.doc-inbox-patient {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    min-width: 0;
}

.doc-inbox-avatar {
    width: 2.75rem;
    height: 2.75rem;
    border-radius: 9999px;
    overflow: hidden;
    flex-shrink: 0;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background-color: var(--bs-tertiary-bg);
    border: 1px solid var(--bs-border-color);
    color: var(--bs-emphasis-color);
    font-weight: 700;
    font-size: var(--clinic-text-xs);
}

.doc-avatar-img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.doc-inbox-identity {
    display: flex;
    flex-direction: column;
    gap: 0.15rem;
    min-width: 0;
}

.doc-inbox-name {
    font-weight: 700;
    color: var(--bs-emphasis-color);
}

.doc-inbox-meta {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.25rem;
    color: var(--bs-secondary-color);
}

.doc-inbox-badges {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.4rem;
}

.doc-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    padding: 0.22rem 0.65rem;
    border-radius: 9999px;
    font-weight: 700;
    border: 1px solid transparent;
    white-space: nowrap;
}

.doc-pill.is-video {
    background-color: var(--bs-info-bg-subtle);
    border-color: var(--bs-info-border-subtle);
    color: var(--bs-info-text-emphasis);
}

.doc-pill.is-in-person {
    background-color: var(--bs-primary-bg-subtle);
    border-color: var(--bs-primary-border-subtle);
    color: var(--bs-primary-text-emphasis);
}

.doc-pill.is-private {
    background-color: var(--bs-warning-bg-subtle);
    border-color: var(--bs-warning-border-subtle);
    color: var(--bs-warning-text-emphasis);
}

.doc-pill.is-warning {
    background-color: var(--bs-warning-bg-subtle);
    border-color: var(--bs-warning-border-subtle);
    color: var(--bs-warning-text-emphasis);
}

.doc-pill.is-ready {
    background-color: var(--bs-success-bg-subtle);
    border-color: var(--bs-success-border-subtle);
    color: var(--bs-success-text-emphasis);
}

.doc-pill.is-neutral,
.doc-pill.is-date {
    background-color: var(--bs-tertiary-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-secondary-color);
    font-weight: 600;
}

.doc-inbox-row-bottom {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-end;
    justify-content: space-between;
    gap: 0.75rem;
}

.doc-inbox-clinical {
    display: flex;
    flex-direction: column;
    gap: 0.4rem;
    min-width: 0;
    flex: 1 1 18rem;
}

.doc-inbox-reason {
    color: var(--bs-body-color);
    line-height: 1.45;
}

.doc-inbox-docs {
    display: flex;
    flex-wrap: wrap;
    gap: 0.4rem;
}

.doc-doc-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    padding: 0.2rem 0.55rem;
    border-radius: var(--bs-border-radius);
    border: 1px solid var(--bs-border-color);
    background-color: var(--bs-tertiary-bg);
    color: var(--bs-emphasis-color);
    font-weight: 600;
}

.doc-inbox-actions {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.45rem;
}

.doc-act-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.35rem;
    min-height: 2.35rem;
    padding: 0.35rem 0.85rem;
    border-radius: var(--bs-border-radius-lg);
    border: 1px solid transparent;
    font-weight: 600;
    text-decoration: none;
    cursor: pointer;
    white-space: nowrap;
    transition:
        background-color 150ms var(--clinic-ease-smooth),
        border-color 150ms var(--clinic-ease-smooth),
        color 150ms var(--clinic-ease-smooth),
        transform 140ms var(--clinic-ease-out);
}

.doc-act-btn:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.doc-act-btn.is-primary {
    background-color: var(--bs-primary);
    border-color: var(--bs-primary);
    color: var(--clinic-primary-fg);
}

.doc-act-btn.is-primary:hover:not(:disabled) {
    background-color: color-mix(in srgb, var(--bs-primary) 88%, var(--bs-emphasis-color));
    transform: translate3d(0, -1px, 0);
}

.doc-act-btn.is-neutral {
    background-color: var(--bs-tertiary-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-emphasis-color);
}

.doc-act-btn.is-neutral:hover:not(:disabled) {
    border-color: var(--bs-primary-border-subtle);
    color: var(--bs-primary-text-emphasis);
}

.doc-act-btn.is-danger {
    background-color: var(--bs-danger-bg-subtle);
    border-color: var(--bs-danger-border-subtle);
    color: var(--bs-danger-text-emphasis);
}

.doc-act-btn.is-danger:hover:not(:disabled) {
    background-color: var(--bs-danger);
    color: var(--clinic-primary-fg);
}

.doc-inbox-empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 0.5rem;
    padding: 2rem 1rem;
    text-align: center;
    border-radius: var(--bs-border-radius-lg);
    border: 1px dashed var(--bs-border-color);
    color: var(--bs-secondary-color);
}

@media (prefers-reduced-motion: reduce) {
    .doc-chip,
    .doc-block-btn,
    .doc-inbox-item,
    .doc-act-btn {
        transition: none;
    }
}
</style>
