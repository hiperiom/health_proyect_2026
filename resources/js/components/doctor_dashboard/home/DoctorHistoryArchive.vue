<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    AlertTriangle,
    CheckCircle2,
    Download,
    FileText,
    FlaskConical,
    Mars,
    PenLine,
    Plus,
    Printer,
    Venus,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import {
    print as printPrescriptionRoute,
} from '@/routes/clinical-timeline/prescriptions';
import {
    print as printSummaryRoute,
} from '@/routes/clinical-timeline/summary';
import type { DoctorHomeBookingItem } from '@/types/doctor_dashboard';

type HistorySubFilter = 'all' | 'signed' | 'draft_pending' | 'missed_or_cancelled';

const props = withDefaults(
    defineProps<{
        bookings: DoctorHomeBookingItem[];
        canAccessMedicalRecords?: boolean;
        canAccessClinicalTimeline?: boolean;
        canAccessMedicalConsultation?: boolean;
        encounterUrlResolver?: (booking: DoctorHomeBookingItem) => string | null;
        completeNoteUrlResolver?: (booking: DoctorHomeBookingItem) => string | null;
        addendumUrlResolver?: (booking: DoctorHomeBookingItem) => string | null;
    }>(),
    {
        canAccessMedicalRecords: false,
        canAccessClinicalTimeline: false,
        canAccessMedicalConsultation: false,
        encounterUrlResolver: undefined,
        completeNoteUrlResolver: undefined,
        addendumUrlResolver: undefined,
    },
);

const emit = defineEmits<{
    (e: 'view-details', booking: DoctorHomeBookingItem): void;
    (e: 'select-patient', booking: DoctorHomeBookingItem): void;
}>();

const subFilter = ref<HistorySubFilter>('all');

const counts = computed(() => {
    let signed = 0;
    let draftPending = 0;
    let missed = 0;

    for (const item of props.bookings) {
        if (item.historyFilterCategory === 'draft_pending') {
            draftPending++;
        } else if (item.historyFilterCategory === 'missed_or_cancelled') {
            missed++;
        } else {
            signed++;
        }
    }

    return {
        all: props.bookings.length,
        signed,
        draftPending,
        missed,
    };
});

const filteredBookings = computed<DoctorHomeBookingItem[]>(() => {
    if (subFilter.value === 'all') {
        return props.bookings;
    }

    return props.bookings.filter(
        (item) => item.historyFilterCategory === subFilter.value,
    );
});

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

function modalityBadgeLabel(booking: DoctorHomeBookingItem): string {
    if (booking.isVideo) {
        return 'Videollamada';
    }
    if (booking.slotVisibilityLabel) {
        return `${booking.modalityLabel} (${booking.slotVisibilityLabel})`;
    }

    return booking.modalityLabel;
}

function printHref(booking: DoctorHomeBookingItem): string | null {
    if (!props.canAccessClinicalTimeline || !booking.medicalRecordId) {
        return null;
    }

    if (booking.prescriptions.length > 0) {
        return printPrescriptionRoute.url({
            medicalRecord: booking.medicalRecordId,
            prescription: booking.prescriptions[0].id,
        });
    }

    return printSummaryRoute.url({
        medicalRecord: booking.medicalRecordId,
    });
}

function handlePrintSummary(): void {
    window.print();
}
</script>

<template>
    <section
        class="app-surface-card doc-history-card"
        aria-label="Consultas finalizadas e historial clínico"
    >
        <header class="doc-history-head">
            <div class="doc-history-head-left">
                <h2 class="doc-history-title clinic-text-section mb-0">
                    Consultas Finalizadas e Historial Clínico
                </h2>
                <p class="doc-history-sub clinic-text-xs mb-0">
                    Atenciones cerradas y registro histórico de encuentros, documentos emitidos y auditoría médico-legal (HCE)
                </p>
            </div>
        </header>

        <div class="doc-history-bar">
            <div
                class="doc-filter-chips"
                role="tablist"
                aria-label="Filtrar historial clínico"
            >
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
                    :class="{ 'is-active': subFilter === 'signed' }"
                    :aria-selected="subFilter === 'signed'"
                    @click="subFilter = 'signed'"
                >
                    Firmadas ({{ counts.signed }})
                </button>
                <button
                    type="button"
                    role="tab"
                    class="doc-chip clinic-text-xs"
                    :class="{ 'is-active': subFilter === 'draft_pending' }"
                    :aria-selected="subFilter === 'draft_pending'"
                    @click="subFilter = 'draft_pending'"
                >
                    Nota pendiente de cierre ({{ counts.draftPending }})
                </button>
                <button
                    type="button"
                    role="tab"
                    class="doc-chip clinic-text-xs"
                    :class="{ 'is-active': subFilter === 'missed_or_cancelled' }"
                    :aria-selected="subFilter === 'missed_or_cancelled'"
                    @click="subFilter = 'missed_or_cancelled'"
                >
                    No asistió / Canceladas ({{ counts.missed }})
                </button>
            </div>

            <button
                type="button"
                class="doc-print-btn clinic-text-xs"
                @click="handlePrintSummary"
            >
                <Download :size="14" aria-hidden="true" />
                <span>Resumen de jornada</span>
            </button>
        </div>

        <div v-if="filteredBookings.length > 0" class="doc-history-list">
            <article
                v-for="booking in filteredBookings"
                :key="booking.id"
                class="doc-history-item"
                :class="{
                    'is-draft': booking.historyFilterCategory === 'draft_pending',
                    'is-signed': booking.historyFilterCategory === 'signed',
                    'is-missed':
                        booking.historyFilterCategory === 'missed_or_cancelled',
                }"
                @click="emit('select-patient', booking)"
            >
                <div class="doc-history-row-top">
                    <div class="doc-history-patient">
                        <span class="doc-history-avatar" aria-hidden="true">
                            <img
                                v-if="booking.patientPhotoUrl"
                                :src="booking.patientPhotoUrl"
                                :alt="booking.patientName"
                                class="doc-avatar-img"
                            />
                            <span v-else>{{ getInitials(booking.patientName) }}</span>
                        </span>

                        <div class="doc-history-identity">
                            <h3 class="doc-history-name clinic-text-base mb-0">
                                {{ booking.patientName }}
                            </h3>
                            <p class="doc-history-meta clinic-text-xs clinic-tabular mb-0">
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

                    <div class="doc-history-badges">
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
                            v-if="booking.historyFilterCategory === 'draft_pending'"
                            class="doc-pill is-warning clinic-text-xs clinic-tabular"
                        >
                            <AlertTriangle :size="12" aria-hidden="true" />
                            <span>
                                Borrador pendiente de firma
                                <template v-if="booking.arrivalOrder">
                                    · #{{ booking.arrivalOrder }}
                                </template>
                            </span>
                        </span>
                        <span
                            v-else-if="booking.historyFilterCategory === 'signed'"
                            class="doc-pill is-signed clinic-text-xs clinic-tabular"
                        >
                            <CheckCircle2 :size="12" aria-hidden="true" />
                            <span>
                                {{
                                    booking.clinicalNote
                                        ? 'Historia firmada'
                                        : 'Finalizada'
                                }}
                                <template v-if="booking.arrivalOrder">
                                    · #{{ booking.arrivalOrder }}
                                </template>
                            </span>
                        </span>
                        <span
                            v-else
                            class="doc-pill is-danger clinic-text-xs"
                        >
                            {{ booking.statusLabel }}
                        </span>

                        <span class="doc-pill is-date clinic-text-xs clinic-tabular">
                            {{
                                booking.isToday
                                    ? `Hoy · ${booking.appointmentDateFormatted}`
                                    : booking.appointmentDateFormatted
                            }}
                        </span>
                    </div>
                </div>

                <div class="doc-history-row-bottom">
                    <div class="doc-history-clinical">
                        <p class="doc-history-diag clinic-text-sm mb-0">
                            <template v-if="booking.clinicalNote">
                                <strong>
                                    {{
                                        booking.clinicalNote.isDraft
                                            ? 'Diagnóstico preliminar'
                                            : `Diagnóstico (${booking.clinicalNote.codingSystem})`
                                    }}:
                                </strong>
                                <span
                                    v-if="booking.clinicalNote.diagnosisCode"
                                    class="clinic-tabular"
                                >
                                    {{ booking.clinicalNote.diagnosisCode }}
                                </span>
                                {{
                                    booking.clinicalNote.diagnosisName ||
                                    booking.clinicalNote.title
                                }}
                                <template
                                    v-if="booking.telemedicineDurationMinutes"
                                >
                                    · Videoconsulta OpenVidu ({{
                                        booking.telemedicineDurationMinutes
                                    }}
                                    min)
                                </template>
                                <template v-if="booking.clinicalNote.isDraft">
                                    — Falta cierre y firma médico-legal
                                </template>
                            </template>
                            <template v-else-if="booking.consultationReason">
                                <strong>Motivo:</strong>
                                {{ booking.consultationReason }}
                            </template>
                            <template v-else>
                                {{ booking.specialtyName }} ·
                                {{ booking.historyEventLabel || booking.statusLabel }}
                            </template>
                        </p>

                        <div
                            v-if="
                                booking.prescriptions.length > 0 ||
                                booking.diagnosticOrders.length > 0
                            "
                            class="doc-history-docs clinic-text-xs"
                        >
                            <span
                                v-for="rx in booking.prescriptions"
                                :key="rx.id"
                                class="doc-doc-meta clinic-tabular"
                            >
                                <FileText :size="13" aria-hidden="true" />
                                <span>Récipe #{{ rx.code }}</span>
                            </span>
                            <span
                                v-for="diag in booking.diagnosticOrders"
                                :key="diag.id"
                                class="doc-doc-meta"
                            >
                                <FlaskConical :size="13" aria-hidden="true" />
                                <span>Orden Lab ({{ diag.testName }})</span>
                            </span>
                        </div>
                    </div>

                    <div class="doc-history-actions" @click.stop>
                        <template
                            v-if="booking.historyFilterCategory === 'draft_pending'"
                        >
                            <Link
                                v-if="
                                    completeNoteUrlResolver &&
                                    completeNoteUrlResolver(booking)
                                "
                                :href="completeNoteUrlResolver(booking) || '#'"
                                class="doc-act-btn is-warning clinic-text-xs"
                            >
                                <PenLine :size="13" aria-hidden="true" />
                                <span>Completar y Firmar Nota</span>
                            </Link>
                            <Link
                                v-if="
                                    (canAccessMedicalRecords ||
                                        canAccessClinicalTimeline) &&
                                    encounterUrlResolver &&
                                    encounterUrlResolver(booking)
                                "
                                :href="encounterUrlResolver(booking) || '#'"
                                class="doc-link-btn clinic-text-xs"
                            >
                                Ver Historia (HCE)
                            </Link>
                        </template>

                        <template v-else>
                            <Link
                                v-if="
                                    (canAccessMedicalRecords ||
                                        canAccessClinicalTimeline) &&
                                    encounterUrlResolver &&
                                    encounterUrlResolver(booking)
                                "
                                :href="encounterUrlResolver(booking) || '#'"
                                class="doc-act-btn is-neutral clinic-text-xs"
                            >
                                Ver Encuentro / HCE
                            </Link>
                            <button
                                v-else
                                type="button"
                                class="doc-act-btn is-neutral clinic-text-xs"
                                @click="emit('view-details', booking)"
                            >
                                Ver Detalles
                            </button>

                            <a
                                v-if="printHref(booking)"
                                :href="printHref(booking) || '#'"
                                target="_blank"
                                rel="noopener"
                                class="doc-act-btn is-neutral clinic-text-xs"
                            >
                                <Printer :size="13" aria-hidden="true" />
                                <span>Reimprimir Récipe / Informe</span>
                            </a>

                            <Link
                                v-if="
                                    booking.historyFilterCategory === 'signed' &&
                                    canAccessClinicalTimeline &&
                                    addendumUrlResolver &&
                                    addendumUrlResolver(booking)
                                "
                                :href="addendumUrlResolver(booking) || '#'"
                                class="doc-act-btn is-ghost clinic-text-xs"
                            >
                                <Plus :size="13" aria-hidden="true" />
                                <span>Adenda</span>
                            </Link>
                        </template>
                    </div>
                </div>
            </article>
        </div>

        <div v-else class="doc-history-empty">
            <FileText :size="26" aria-hidden="true" />
            <p class="clinic-text-sm mb-0">
                No hay atenciones registradas en el periodo y filtro seleccionados.
            </p>
        </div>
    </section>
</template>

<style scoped>
.doc-history-card {
    display: flex;
    flex-direction: column;
    gap: 1rem;
    padding: 1.25rem;
    border-radius: var(--bs-border-radius-xl);
    border: 1px solid var(--clinic-glass-surface-border);
    background-color: var(--clinic-glass-surface-bg);
}

.doc-history-head {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-start;
    justify-content: space-between;
    gap: 0.75rem;
}

.doc-history-head-left {
    display: flex;
    flex-direction: column;
    gap: 0.2rem;
    min-width: 0;
}

.doc-history-title {
    font-weight: 700;
    color: var(--bs-emphasis-color);
}

.doc-history-sub {
    color: var(--bs-secondary-color);
}

.doc-history-bar {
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

.doc-print-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    min-height: 2.25rem;
    padding: 0.35rem 0.85rem;
    border-radius: var(--bs-border-radius-lg);
    border: 1px solid var(--bs-border-color);
    background-color: var(--bs-tertiary-bg);
    color: var(--bs-emphasis-color);
    font-weight: 600;
    cursor: pointer;
}

.doc-print-btn:hover {
    border-color: var(--bs-primary-border-subtle);
    color: var(--bs-primary-text-emphasis);
}

.doc-history-list {
    display: flex;
    flex-direction: column;
    gap: 0.85rem;
}

.doc-history-item {
    display: flex;
    flex-direction: column;
    gap: 0.8rem;
    padding: 1rem 1.05rem;
    border-radius: var(--bs-border-radius-xl);
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-glass-subtle-bg);
}

.doc-history-item.is-signed {
    box-shadow: inset 4px 0 0 var(--bs-primary);
}

.doc-history-item.is-draft {
    background-color: var(--bs-warning-bg-subtle);
    border-color: var(--bs-warning-border-subtle);
    box-shadow: inset 4px 0 0 var(--bs-warning);
}

.doc-history-item.is-missed {
    box-shadow: inset 4px 0 0 var(--bs-danger);
}

.doc-history-row-top {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-start;
    justify-content: space-between;
    gap: 0.75rem;
}

.doc-history-patient {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    min-width: 0;
}

.doc-history-avatar {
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

.doc-history-identity {
    display: flex;
    flex-direction: column;
    gap: 0.15rem;
    min-width: 0;
}

.doc-history-name {
    font-weight: 700;
    color: var(--bs-emphasis-color);
}

.doc-history-meta {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.25rem;
    color: var(--bs-secondary-color);
}

.doc-history-badges {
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

.doc-pill.is-private,
.doc-pill.is-warning {
    background-color: var(--bs-warning-bg-subtle);
    border-color: var(--bs-warning-border-subtle);
    color: var(--bs-warning-text-emphasis);
}

.doc-pill.is-signed {
    background-color: var(--bs-success-bg-subtle);
    border-color: var(--bs-success-border-subtle);
    color: var(--bs-success-text-emphasis);
}

.doc-pill.is-danger {
    background-color: var(--bs-danger-bg-subtle);
    border-color: var(--bs-danger-border-subtle);
    color: var(--bs-danger-text-emphasis);
}

.doc-pill.is-date {
    background-color: var(--bs-tertiary-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-secondary-color);
    font-weight: 600;
}

.doc-history-row-bottom {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-end;
    justify-content: space-between;
    gap: 0.75rem;
}

.doc-history-clinical {
    display: flex;
    flex-direction: column;
    gap: 0.4rem;
    min-width: 0;
    flex: 1 1 18rem;
}

.doc-history-diag {
    color: var(--bs-body-color);
    line-height: 1.45;
}

.doc-history-docs {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem 0.9rem;
    color: var(--bs-secondary-color);
}

.doc-doc-meta {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    font-weight: 600;
}

.doc-history-actions {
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
    min-height: 2.3rem;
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

.doc-act-btn.is-neutral {
    background-color: var(--bs-tertiary-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-emphasis-color);
}

.doc-act-btn.is-neutral:hover {
    border-color: var(--bs-primary-border-subtle);
    color: var(--bs-primary-text-emphasis);
}

.doc-act-btn.is-warning {
    background-color: var(--bs-warning);
    border-color: var(--bs-warning);
    color: var(--clinic-primary-fg);
}

.doc-act-btn.is-warning:hover {
    transform: translate3d(0, -1px, 0);
}

.doc-act-btn.is-ghost {
    background-color: transparent;
    border-color: var(--bs-border-color);
    color: var(--bs-secondary-color);
}

.doc-act-btn.is-ghost:hover {
    color: var(--bs-emphasis-color);
    border-color: var(--bs-primary-border-subtle);
}

.doc-link-btn {
    color: var(--bs-emphasis-color);
    font-weight: 600;
    text-decoration: none;
    padding: 0.25rem 0.4rem;
}

.doc-link-btn:hover {
    text-decoration: underline;
}

.doc-history-empty {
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
    .doc-act-btn {
        transition: none;
    }
}

@media print {
    .doc-history-bar,
    .doc-history-actions {
        display: none !important;
    }
}
</style>
