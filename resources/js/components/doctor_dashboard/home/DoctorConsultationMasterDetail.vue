<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    Activity,
    AlertTriangle,
    ArrowRight,
    CheckCircle2,
    FileText,
    HeartPulse,
    Mars,
    Pill,
    Stethoscope,
    Thermometer,
    Venus,
    Video,
} from '@lucide/vue';
import { computed } from 'vue';
import type {
    DoctorAssignableStatus,
    DoctorHomeBookingItem,
} from '@/types/doctor_dashboard';

const props = withDefaults(
    defineProps<{
        bookings: DoctorHomeBookingItem[];
        selectedBookingId: number | null;
        hasActiveFilters?: boolean;
        busyBookingIds?: number[];
        canAccessMedicalRecords?: boolean;
        canAccessClinicalTimeline?: boolean;
        medicalRecordUrlResolver?: (booking: DoctorHomeBookingItem) => string | null;
    }>(),
    {
        hasActiveFilters: false,
        busyBookingIds: () => [],
        canAccessMedicalRecords: false,
        canAccessClinicalTimeline: false,
        medicalRecordUrlResolver: undefined,
    },
);

const emit = defineEmits<{
    (e: 'update:selectedBookingId', id: number): void;
    (e: 'clear-filters'): void;
    (e: 'open-consultation', booking: DoctorHomeBookingItem): void;
    (e: 'open-video', booking: DoctorHomeBookingItem): void;
    (
        e: 'assign-status',
        booking: DoctorHomeBookingItem,
        status: DoctorAssignableStatus,
    ): void;
    (e: 'view-details', booking: DoctorHomeBookingItem): void;
}>();

const selectedBooking = computed<DoctorHomeBookingItem | null>(() => {
    if (props.bookings.length === 0) {
        return null;
    }

    return (
        props.bookings.find((item) => item.id === props.selectedBookingId) ??
        props.bookings[0]
    );
});

const selectedHceUrl = computed<string | null>(() => {
    if (!selectedBooking.value || !props.medicalRecordUrlResolver) {
        return null;
    }

    return props.medicalRecordUrlResolver(selectedBooking.value);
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

function isBusy(bookingId: number): boolean {
    return props.busyBookingIds.includes(bookingId);
}

function resolveModalityChip(booking: DoctorHomeBookingItem): {
    label: string;
    tone: string;
} {
    if (booking.isVideo) {
        return { label: 'Videollamada', tone: 'is-video' };
    }
    if (booking.slotVisibility === 'private') {
        return { label: 'Privado', tone: 'is-private' };
    }

    return { label: booking.modalityLabel || 'Presencial', tone: 'is-in-person' };
}

function resolveQueueBadgeText(
    booking: DoctorHomeBookingItem,
    index: number,
): string {
    const num = booking.arrivalOrder ?? booking.queueNumber ?? index + 1;
    const statusLabel =
        booking.status === 'in_consultation'
            ? 'En consulta'
            : booking.status === 'ready_for_consultation'
              ? 'Listo en sala'
              : booking.status === 'confirmed' && booking.isVideo
                ? 'En espera'
                : booking.statusLabel;

    return `#${num} · ${statusLabel}`;
}

function primaryCtaLabel(booking: DoctorHomeBookingItem): string {
    if (booking.isVideo) {
        return booking.status === 'in_consultation'
            ? 'Volver a Videollamada'
            : 'Iniciar Videollamada';
    }

    return booking.status === 'in_consultation'
        ? 'Continuar Consulta'
        : 'Iniciar Consulta';
}
</script>

<template>
    <section class="doc-md-wrap" aria-label="Cola de pacientes y ficha de atención">
        <!-- Estado vacío -->
        <div
            v-if="bookings.length === 0"
            class="app-surface-card doc-md-empty"
        >
            <Stethoscope :size="28" class="doc-md-empty-icon" aria-hidden="true" />
            <h3 class="doc-md-empty-title clinic-text-title mb-0">
                No hay pacientes en cola en este momento
            </h3>
            <p class="doc-md-empty-desc clinic-text-sm mb-0">
                {{
                    hasActiveFilters
                        ? 'Ninguna cita coincide con los filtros aplicados.'
                        : 'Los pacientes listos para atención, en consulta o videollamadas confirmadas aparecerán aquí.'
                }}
            </p>
            <button
                v-if="hasActiveFilters"
                type="button"
                class="doc-btn is-secondary clinic-text-xs"
                @click="emit('clear-filters')"
            >
                Restablecer filtros
            </button>
        </div>

        <!-- Panel Maestro-Detalle -->
        <div v-else class="app-surface-card doc-md-card">
            <!-- Columna izquierda: Cola de Pacientes -->
            <div class="doc-queue-col">
                <header class="doc-panel-head">
                    <h2 class="doc-panel-title clinic-text-title mb-0">
                        Cola de Pacientes (Orden de llegada)
                    </h2>
                </header>

                <div
                    class="doc-queue-list"
                    role="listbox"
                    aria-label="Cola de pacientes del día"
                >
                    <button
                        v-for="(booking, index) in bookings"
                        :key="booking.id"
                        type="button"
                        class="doc-queue-item"
                        :class="{
                            'is-selected': selectedBooking?.id === booking.id,
                            'is-active-consult':
                                booking.status === 'in_consultation',
                        }"
                        :aria-selected="selectedBooking?.id === booking.id"
                        @click="emit('update:selectedBookingId', booking.id)"
                    >
                        <span class="doc-queue-avatar" aria-hidden="true">
                            <img
                                v-if="booking.patientPhotoUrl"
                                :src="booking.patientPhotoUrl"
                                :alt="booking.patientName"
                                class="doc-avatar-img"
                            />
                            <span v-else>{{ getInitials(booking.patientName) }}</span>
                        </span>

                        <span class="doc-queue-info">
                            <span class="doc-queue-name clinic-text-sm">
                                {{ booking.patientName }}
                            </span>
                            <span class="doc-queue-meta clinic-text-xs">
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
                                <span v-if="booking.patientGender">
                                    {{ booking.patientGender }}
                                </span>
                                <span
                                    v-if="booking.patientAgeLabel || booking.isMinor"
                                    class="doc-meta-sep"
                                >
                                    ·
                                    {{
                                        booking.isMinor
                                            ? 'Pediátrico'
                                            : booking.patientAgeLabel
                                    }}
                                </span>
                            </span>
                        </span>

                        <span class="doc-queue-badges">
                            <span
                                class="doc-mini-pill clinic-text-xs"
                                :class="resolveModalityChip(booking).tone"
                            >
                                {{ resolveModalityChip(booking).label }}
                            </span>
                            <span
                                class="doc-queue-state clinic-text-xs clinic-tabular"
                                :class="{
                                    'is-in-consultation':
                                        booking.status === 'in_consultation',
                                }"
                            >
                                {{ resolveQueueBadgeText(booking, index) }}
                            </span>
                        </span>
                    </button>
                </div>
            </div>

            <!-- Columna derecha: Ficha de Preconsulta y Atención -->
            <div v-if="selectedBooking" class="doc-inspector-col">
                <header class="doc-panel-head">
                    <h2 class="doc-panel-title clinic-text-title mb-0">
                        Ficha de Preconsulta y Atención
                    </h2>
                </header>

                <div class="doc-inspector-body">
                    <!-- Encabezado del paciente -->
                    <div class="doc-inspector-hero">
                        <div class="doc-inspector-patient">
                            <span
                                class="doc-inspector-avatar"
                                aria-hidden="true"
                            >
                                <img
                                    v-if="selectedBooking.patientPhotoUrl"
                                    :src="selectedBooking.patientPhotoUrl"
                                    :alt="selectedBooking.patientName"
                                    class="doc-avatar-img"
                                />
                                <span v-else>
                                    {{ getInitials(selectedBooking.patientName) }}
                                </span>
                            </span>

                            <div class="doc-inspector-identity">
                                <h3
                                    class="doc-inspector-name clinic-text-section mb-0"
                                >
                                    {{ selectedBooking.patientName }}
                                </h3>
                                <p
                                    class="doc-inspector-meta clinic-text-xs clinic-tabular mb-0"
                                >
                                    <span>CI: {{ selectedBooking.documentId }}</span>
                                    <span v-if="selectedBooking.mrn">
                                        · NHC #{{ selectedBooking.mrn }}
                                    </span>
                                    <span v-if="selectedBooking.patientGenderLabel">
                                        · {{ selectedBooking.patientGenderLabel }}
                                    </span>
                                    <span v-if="selectedBooking.patientAgeLabel">
                                        · {{ selectedBooking.patientAgeLabel }}
                                    </span>
                                </p>
                                <p
                                    v-if="
                                        selectedBooking.isMinor &&
                                        selectedBooking.representativeName
                                    "
                                    class="doc-inspector-rep clinic-text-xs mb-0"
                                >
                                    Representante:
                                    {{ selectedBooking.representativeName }}
                                    <span
                                        v-if="
                                            selectedBooking.representativeDocument
                                        "
                                        class="clinic-tabular"
                                    >
                                        ({{
                                            selectedBooking.representativeDocument
                                        }})
                                    </span>
                                </p>
                            </div>
                        </div>

                        <div class="doc-inspector-ctas">
                            <button
                                v-if="selectedBooking.isVideo"
                                type="button"
                                class="doc-btn is-video"
                                :disabled="
                                    isBusy(selectedBooking.id) ||
                                    !selectedBooking.canOpenVideoRoom
                                "
                                @click="emit('open-video', selectedBooking)"
                            >
                                <Video :size="15" aria-hidden="true" />
                                <span>{{ primaryCtaLabel(selectedBooking) }}</span>
                                <ArrowRight :size="15" aria-hidden="true" />
                            </button>
                            <button
                                v-else
                                type="button"
                                class="doc-btn is-primary"
                                :disabled="
                                    isBusy(selectedBooking.id) ||
                                    !selectedBooking.canOpenConsultation
                                "
                                @click="
                                    emit('open-consultation', selectedBooking)
                                "
                            >
                                <span>{{ primaryCtaLabel(selectedBooking) }}</span>
                                <ArrowRight :size="15" aria-hidden="true" />
                            </button>

                            <Link
                                v-if="
                                    (canAccessMedicalRecords ||
                                        canAccessClinicalTimeline) &&
                                    selectedHceUrl
                                "
                                :href="selectedHceUrl"
                                class="doc-btn is-secondary"
                            >
                                <span>Ver Historia (HCE)</span>
                            </Link>
                            <button
                                v-else
                                type="button"
                                class="doc-btn is-secondary"
                                @click="emit('view-details', selectedBooking)"
                            >
                                <FileText :size="14" aria-hidden="true" />
                                <span>Ver Detalles</span>
                            </button>
                        </div>
                    </div>

                    <!-- Tira de Signos Vitales y Alergias -->
                    <div class="doc-vitals-strip">
                        <template v-if="selectedBooking.clinicalSnapshot.vitals">
                            <span
                                v-if="selectedBooking.clinicalSnapshot.vitals.bp"
                                class="doc-vital-chip clinic-text-xs clinic-tabular"
                            >
                                <HeartPulse :size="14" aria-hidden="true" />
                                <span>
                                    TA:
                                    {{
                                        selectedBooking.clinicalSnapshot.vitals
                                            .bp
                                    }}
                                </span>
                            </span>
                            <span
                                v-if="selectedBooking.clinicalSnapshot.vitals.hr"
                                class="doc-vital-chip clinic-text-xs clinic-tabular"
                            >
                                <Activity :size="14" aria-hidden="true" />
                                <span>
                                    FC:
                                    {{
                                        selectedBooking.clinicalSnapshot.vitals
                                            .hr
                                    }}
                                </span>
                            </span>
                            <span
                                v-if="selectedBooking.clinicalSnapshot.vitals.temp"
                                class="doc-vital-chip clinic-text-xs clinic-tabular"
                            >
                                <Thermometer :size="14" aria-hidden="true" />
                                <span>
                                    Temp.
                                    {{
                                        selectedBooking.clinicalSnapshot.vitals
                                            .temp
                                    }}
                                </span>
                            </span>
                            <span
                                v-if="selectedBooking.clinicalSnapshot.vitals.spo2"
                                class="doc-vital-chip clinic-text-xs clinic-tabular"
                            >
                                <span>
                                    SpO2:
                                    {{
                                        selectedBooking.clinicalSnapshot.vitals
                                            .spo2
                                    }}
                                </span>
                            </span>
                        </template>
                        <span
                            v-else
                            class="doc-vital-chip is-muted clinic-text-xs"
                        >
                            <HeartPulse :size="14" aria-hidden="true" />
                            <span>Sin signos vitales registrados</span>
                        </span>

                        <span
                            v-for="allergy in selectedBooking.clinicalSnapshot
                                .allergies"
                            :key="allergy.substance"
                            class="doc-allergy-badge clinic-text-xs"
                        >
                            <AlertTriangle :size="13" aria-hidden="true" />
                            <span>
                                Alergia: {{ allergy.substance }}
                                <template v-if="allergy.isPatientReported">
                                    (Paciente)
                                </template>
                            </span>
                        </span>
                    </div>

                    <!-- Resumen Clínico Estructurado -->
                    <dl class="doc-clinical-dl">
                        <div class="doc-clinical-block">
                            <dt class="doc-clinical-dt clinic-text-xs">
                                Último control:
                            </dt>
                            <dd class="doc-clinical-dd clinic-text-sm mb-0">
                                <template
                                    v-if="
                                        selectedBooking.clinicalSnapshot
                                            .lastControl
                                    "
                                >
                                    <span>
                                        {{
                                            selectedBooking.clinicalSnapshot
                                                .lastControl.doctorName ||
                                            'Médico tratante'
                                        }}
                                    </span>
                                    <span
                                        v-if="
                                            selectedBooking.clinicalSnapshot
                                                .lastControl.dateFormatted
                                        "
                                    >
                                        ·
                                        {{
                                            selectedBooking.clinicalSnapshot
                                                .lastControl.dateFormatted
                                        }}
                                    </span>
                                    <span class="clinic-tabular">
                                        · Orden #{{
                                            selectedBooking.clinicalSnapshot
                                                .lastControl.referenceCode
                                        }}
                                    </span>
                                </template>
                                <span v-else class="doc-muted-text">
                                    Sin controles previos registrados en HCE
                                </span>
                            </dd>
                        </div>

                        <div class="doc-clinical-block">
                            <dt class="doc-clinical-dt clinic-text-xs">
                                Motivo / Triaje Enfermería:
                            </dt>
                            <dd class="doc-clinical-dd clinic-text-sm mb-0">
                                {{
                                    selectedBooking.consultationReason ||
                                    selectedBooking.clinicalSnapshot.vitals
                                        ?.notes ||
                                    'Sin motivo detallado en la cita.'
                                }}
                                <span
                                    v-if="
                                        selectedBooking.clinicalSnapshot.vitals
                                            ?.notes &&
                                        selectedBooking.consultationReason
                                    "
                                    class="doc-triage-extra clinic-text-xs"
                                >
                                    Triaje:
                                    {{
                                        selectedBooking.clinicalSnapshot.vitals
                                            .notes
                                    }}
                                </span>
                            </dd>
                        </div>

                        <div
                            v-if="
                                (
                                    selectedBooking.clinicalSnapshot
                                        .conditions ?? []
                                ).length > 0
                            "
                            class="doc-clinical-block"
                        >
                            <dt class="doc-clinical-dt clinic-text-xs">
                                <HeartPulse :size="13" aria-hidden="true" />
                                <span>Condiciones preexistentes:</span>
                            </dt>
                            <dd class="doc-clinical-dd clinic-text-sm mb-0">
                                {{
                                    (
                                        selectedBooking.clinicalSnapshot
                                            .conditions ?? []
                                    )
                                        .map((c) =>
                                            c.isPatientReported
                                                ? `${c.name} (Paciente)`
                                                : c.name,
                                        )
                                        .join(' · ')
                                }}
                            </dd>
                        </div>

                        <div
                            v-if="
                                (
                                    selectedBooking.clinicalSnapshot
                                        .surgeries ?? []
                                ).length > 0 ||
                                (
                                    selectedBooking.clinicalSnapshot
                                        .hospitalizations ?? []
                                ).length > 0
                            "
                            class="doc-clinical-block"
                        >
                            <dt class="doc-clinical-dt clinic-text-xs">
                                <Activity :size="13" aria-hidden="true" />
                                <span>Cirugías / Hospitalizaciones:</span>
                            </dt>
                            <dd class="doc-clinical-dd clinic-text-sm mb-0">
                                {{
                                    [
                                        ...(
                                            selectedBooking.clinicalSnapshot
                                                .surgeries ?? []
                                        ).map((s) =>
                                            `Qx: ${s.title}${s.year ? ` (${s.year})` : ''}${s.isPatientReported ? ' · Paciente' : ''}`,
                                        ),
                                        ...(
                                            selectedBooking.clinicalSnapshot
                                                .hospitalizations ?? []
                                        ).map((h) =>
                                            `Hosp: ${h.title}${h.year ? ` (${h.year})` : ''}${h.isPatientReported ? ' · Paciente' : ''}`,
                                        ),
                                    ].join(' · ')
                                }}
                            </dd>
                        </div>

                        <div class="doc-clinical-block">
                            <dt class="doc-clinical-dt clinic-text-xs">
                                <Pill :size="13" aria-hidden="true" />
                                <span>Medicación actual:</span>
                            </dt>
                            <dd class="doc-clinical-dd clinic-text-sm mb-0">
                                <template
                                    v-if="
                                        selectedBooking.clinicalSnapshot
                                            .currentMedications.length > 0
                                    "
                                >
                                    {{
                                        selectedBooking.clinicalSnapshot.currentMedications.join(
                                            ' · ',
                                        )
                                    }}
                                </template>
                                <span v-else class="doc-muted-text">
                                    Sin medicación activa registrada
                                </span>
                            </dd>
                        </div>
                    </dl>

                    <!-- Acciones secundarias de flujo -->
                    <div class="doc-inspector-foot">
                        <button
                            type="button"
                            class="doc-link-btn clinic-text-xs"
                            @click="emit('view-details', selectedBooking)"
                        >
                            <FileText :size="14" aria-hidden="true" />
                            <span>Ver detalle completo de la cita</span>
                        </button>

                        <button
                            v-if="selectedBooking.canComplete"
                            type="button"
                            class="doc-btn is-outline-success clinic-text-xs"
                            :disabled="isBusy(selectedBooking.id)"
                            @click="
                                emit(
                                    'assign-status',
                                    selectedBooking,
                                    'completed',
                                )
                            "
                        >
                            <CheckCircle2 :size="15" aria-hidden="true" />
                            <span>Finalizar consulta</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </section>
</template>

<style scoped>
.doc-md-wrap {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
    min-width: 0;
}

.doc-md-empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    text-align: center;
    gap: 0.6rem;
    padding: 2.5rem 1.5rem;
    border-radius: var(--bs-border-radius-xl);
    border: 1px dashed var(--bs-border-color);
    background-color: var(--clinic-glass-surface-bg);
}

.doc-md-empty-icon {
    color: var(--bs-primary);
    opacity: 0.7;
}

.doc-md-empty-title {
    font-weight: 700;
    color: var(--bs-emphasis-color);
}

.doc-md-empty-desc {
    max-width: 30rem;
    color: var(--bs-secondary-color);
}

.doc-md-card {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    border-radius: var(--bs-border-radius-xl);
    border: 1px solid var(--clinic-glass-surface-border);
    background-color: var(--clinic-glass-surface-bg);
    overflow: hidden;
}

@media (min-width: 992px) {
    .doc-md-card {
        grid-template-columns: minmax(17.5rem, 0.92fr) minmax(0, 1.38fr);
    }
}

.doc-queue-col {
    display: flex;
    flex-direction: column;
    min-width: 0;
    border-bottom: 1px solid var(--bs-border-color);
}

@media (min-width: 992px) {
    .doc-queue-col {
        border-bottom: 0;
        border-right: 1px solid var(--bs-border-color);
    }
}

.doc-inspector-col {
    display: flex;
    flex-direction: column;
    min-width: 0;
}

.doc-panel-head {
    padding: 0.9rem 1.15rem;
    border-bottom: 1px solid var(--bs-border-color-translucent);
}

.doc-panel-title {
    font-weight: 700;
    color: var(--bs-emphasis-color);
}

.doc-queue-list {
    display: flex;
    flex-direction: column;
    gap: 0.55rem;
    padding: 0.85rem;
    max-height: 30rem;
    overflow-y: auto;
}

.doc-queue-item {
    display: flex;
    align-items: center;
    gap: 0.7rem;
    width: 100%;
    text-align: left;
    padding: 0.75rem 0.8rem;
    border-radius: var(--bs-border-radius-lg);
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-glass-subtle-bg);
    color: var(--bs-body-color);
    cursor: pointer;
    transition:
        border-color 160ms var(--clinic-ease-smooth),
        background-color 160ms var(--clinic-ease-smooth),
        transform 140ms var(--clinic-ease-out);
}

.doc-queue-item:hover {
    border-color: var(--bs-primary-border-subtle);
    transform: translate3d(0, -1px, 0);
}

.doc-queue-item:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.doc-queue-item.is-selected {
    border-color: var(--bs-primary);
    background-color: var(--bs-primary-bg-subtle);
    box-shadow: inset 3px 0 0 var(--bs-primary);
}

.doc-queue-avatar {
    width: 2.5rem;
    height: 2.5rem;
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

.doc-queue-item.is-selected .doc-queue-avatar {
    border-color: var(--bs-primary-border-subtle);
    color: var(--bs-primary-text-emphasis);
}

.doc-avatar-img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.doc-queue-info {
    display: flex;
    flex-direction: column;
    gap: 0.15rem;
    min-width: 0;
    flex: 1 1 auto;
}

.doc-queue-name {
    font-weight: 700;
    color: var(--bs-emphasis-color);
    line-height: 1.25;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.doc-queue-meta {
    display: inline-flex;
    align-items: center;
    gap: 0.2rem;
    color: var(--bs-secondary-color);
}

.doc-queue-badges {
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    gap: 0.3rem;
    flex-shrink: 0;
}

.doc-mini-pill {
    display: inline-flex;
    align-items: center;
    padding: 0.15rem 0.55rem;
    border-radius: 9999px;
    font-weight: 700;
    border: 1px solid transparent;
    white-space: nowrap;
}

.doc-mini-pill.is-in-person {
    background-color: var(--bs-primary-bg-subtle);
    border-color: var(--bs-primary-border-subtle);
    color: var(--bs-primary-text-emphasis);
}

.doc-mini-pill.is-private {
    background-color: var(--bs-warning-bg-subtle);
    border-color: var(--bs-warning-border-subtle);
    color: var(--bs-warning-text-emphasis);
}

.doc-mini-pill.is-video {
    background-color: var(--bs-info-bg-subtle);
    border-color: var(--bs-info-border-subtle);
    color: var(--bs-info-text-emphasis);
}

.doc-queue-state {
    display: inline-flex;
    align-items: center;
    padding: 0.18rem 0.55rem;
    border-radius: 9999px;
    font-weight: 600;
    border: 1px solid var(--bs-border-color);
    background-color: var(--bs-tertiary-bg);
    color: var(--bs-body-color);
    white-space: nowrap;
}

.doc-queue-state.is-in-consultation {
    background-color: var(--bs-primary);
    border-color: var(--bs-primary);
    color: var(--clinic-primary-fg);
}

.doc-inspector-body {
    display: flex;
    flex-direction: column;
    gap: 1.05rem;
    padding: 1.15rem;
    flex: 1 1 auto;
}

.doc-inspector-hero {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-start;
    justify-content: space-between;
    gap: 1rem;
}

.doc-inspector-patient {
    display: flex;
    align-items: center;
    gap: 0.85rem;
    min-width: 0;
    flex: 1 1 16rem;
}

.doc-inspector-avatar {
    width: 3.5rem;
    height: 3.5rem;
    border-radius: 9999px;
    overflow: hidden;
    flex-shrink: 0;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background-color: var(--bs-primary-bg-subtle);
    border: 1.5px solid var(--bs-primary-border-subtle);
    color: var(--bs-primary-text-emphasis);
    font-weight: 700;
    font-size: var(--clinic-text-title);
}

.doc-inspector-identity {
    display: flex;
    flex-direction: column;
    gap: 0.2rem;
    min-width: 0;
}

.doc-inspector-name {
    font-weight: 700;
    color: var(--bs-emphasis-color);
    line-height: 1.2;
}

.doc-inspector-meta {
    display: flex;
    flex-wrap: wrap;
    gap: 0.2rem 0.35rem;
    color: var(--bs-secondary-color);
}

.doc-inspector-rep {
    color: var(--bs-secondary-color);
    font-weight: 600;
}

.doc-inspector-ctas {
    display: flex;
    flex-direction: column;
    gap: 0.45rem;
    flex-shrink: 0;
}

@media (max-width: 575.98px) {
    .doc-inspector-ctas {
        width: 100%;
    }
}

.doc-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.45rem;
    min-height: 2.75rem;
    padding: 0.5rem 1.05rem;
    border-radius: var(--bs-border-radius-lg);
    border: 1px solid transparent;
    font-size: var(--clinic-text-sm);
    font-weight: 600;
    text-decoration: none;
    cursor: pointer;
    white-space: nowrap;
    transition:
        background-color 160ms var(--clinic-ease-smooth),
        border-color 160ms var(--clinic-ease-smooth),
        color 160ms var(--clinic-ease-smooth),
        transform 140ms var(--clinic-ease-out);
}

.doc-btn:focus-visible {
    outline: 0;
    box-shadow: 0 0 0 var(--bs-focus-ring-width) var(--bs-focus-ring-color);
}

.doc-btn:active:not(:disabled) {
    transform: scale(0.985);
}

.doc-btn:disabled {
    background-color: var(--bs-secondary-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-secondary-color);
    cursor: not-allowed;
}

.doc-btn.is-primary {
    background-color: var(--bs-primary);
    border-color: var(--bs-primary);
    color: var(--clinic-primary-fg);
}

.doc-btn.is-primary:hover:not(:disabled) {
    background-color: color-mix(in srgb, var(--bs-primary) 88%, var(--bs-emphasis-color));
    transform: translate3d(0, -1px, 0);
}

.doc-btn.is-video {
    background-color: var(--bs-info);
    border-color: var(--bs-info);
    color: var(--clinic-primary-fg);
}

.doc-btn.is-video:hover:not(:disabled) {
    transform: translate3d(0, -1px, 0);
}

.doc-btn.is-secondary {
    background-color: var(--bs-tertiary-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-emphasis-color);
}

.doc-btn.is-secondary:hover:not(:disabled) {
    background-color: var(--bs-primary-bg-subtle);
    border-color: var(--bs-primary-border-subtle);
    color: var(--bs-primary-text-emphasis);
}

.doc-btn.is-outline-success {
    background-color: var(--bs-success-bg-subtle);
    border-color: var(--bs-success-border-subtle);
    color: var(--bs-success-text-emphasis);
    min-height: 2.35rem;
}

.doc-btn.is-outline-success:hover:not(:disabled) {
    background-color: var(--bs-success);
    color: var(--clinic-primary-fg);
}

.doc-vitals-strip {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.45rem;
    padding-top: 0.85rem;
    border-top: 1px solid var(--bs-border-color-translucent);
}

.doc-vital-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    padding: 0.32rem 0.7rem;
    border-radius: 9999px;
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-glass-subtle-bg);
    color: var(--bs-emphasis-color);
    font-weight: 600;
}

.doc-vital-chip.is-muted {
    color: var(--bs-secondary-color);
    font-weight: 500;
}

.doc-allergy-badge {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    padding: 0.32rem 0.75rem;
    border-radius: 9999px;
    border: 1px solid var(--bs-danger-border-subtle);
    background-color: var(--bs-danger-bg-subtle);
    color: var(--bs-danger-text-emphasis);
    font-weight: 700;
}

.doc-clinical-dl {
    display: flex;
    flex-direction: column;
    gap: 0.9rem;
    margin: 0;
}

.doc-clinical-block {
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
}

.doc-clinical-dt {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    font-weight: 700;
    color: var(--bs-emphasis-color);
}

.doc-clinical-dd {
    color: var(--bs-body-color);
    line-height: 1.5;
}

.doc-triage-extra {
    display: block;
    margin-top: 0.25rem;
    color: var(--bs-secondary-color);
}

.doc-muted-text {
    color: var(--bs-secondary-color);
}

.doc-inspector-foot {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    margin-top: auto;
    padding-top: 0.85rem;
    border-top: 1px solid var(--bs-border-color-translucent);
}

.doc-link-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    border: 0;
    background: transparent;
    color: var(--bs-primary-text-emphasis);
    font-weight: 600;
    padding: 0.25rem 0;
    cursor: pointer;
}

.doc-link-btn:hover {
    text-decoration: underline;
}

@media (prefers-reduced-motion: reduce) {
    .doc-queue-item,
    .doc-btn {
        transition: none;
    }
}
</style>
